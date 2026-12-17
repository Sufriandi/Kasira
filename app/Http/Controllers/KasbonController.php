<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Payment;
use App\Models\Transaction;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class KasbonController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }

        $kasbons = Transaction::query()
            ->with(['user:id,name', 'kasbonPayments.user:id,name'])
            ->where('status', 'COMPLETED')
            ->where('payment_status', 'BELUM_LUNAS')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('customer_name', 'like', "%{$search}%")
                        ->orWhere('invoice_code', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('transacted_at')
            ->paginate($perPage)
            ->withQueryString();

        $totalOutstanding = (float) Transaction::query()
            ->where('status', 'COMPLETED')
            ->where('payment_status', 'BELUM_LUNAS')
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as sisa')
            ->value('sisa');

        return view('kasbon.index', compact('kasbons', 'search', 'perPage', 'totalOutstanding'));
    }

    public function pay(Request $request, Transaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'method' => ['nullable', Rule::in(['TUNAI', 'QRIS'])],
            'reference_no' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'amount.required' => 'Nominal pembayaran cicilan wajib diisi.',
            'amount.numeric' => 'Nominal harus berupa angka.',
            'amount.gt' => 'Nominal pembayaran harus lebih besar dari Rp0.',
        ]);

        $method = $validated['method'] ?? 'TUNAI';
        $refNo = trim((string) ($validated['reference_no'] ?? '')) ?: null;

        if ($method === 'QRIS' && $refNo && Payment::where('reference_no', $refNo)->exists()) {
            return back()->with('error', 'Nomor referensi QRIS ini sudah pernah digunakan.');
        }

        $activeShift = CashierShift::where('user_id', $request->user()->id)
            ->where('status', 'OPEN')
            ->latest('opened_at')
            ->first();

        $errorMessage = null;
        $isPaidOff = false;

        DB::transaction(function () use ($validated, $transaction, $request, $method, $refNo, $activeShift, &$errorMessage, &$isPaidOff) {
            /** @var Transaction $locked */
            $locked = Transaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'COMPLETED') {
                $errorMessage = 'Transaksi yang sudah dibatalkan tidak dapat menerima pembayaran.';

                return;
            }

            if ($locked->payment_status === 'LUNAS') {
                $errorMessage = 'Piutang transaksi ini sudah lunas.';

                return;
            }

            $remaining = max(0, (int) round((float) $locked->total_amount - (float) $locked->paid_amount));
            $amount = (int) round((float) $validated['amount']);

            if ($amount > $remaining) {
                $errorMessage = 'Nominal pembayaran melebihi sisa utang (' . rupiah($remaining) . ').';

                return;
            }

            $payment = Payment::create([
                'client_uuid' => (string) Str::uuid(),
                'transaction_id' => $locked->id,
                'shift_id' => $activeShift?->id,
                'user_id' => $request->user()->id,
                'direction' => 'IN',
                'purpose' => 'INSTALLMENT',
                'method' => $method,
                'amount' => $amount,
                'reference_no' => $method === 'QRIS' ? $refNo : null,
                'verification_status' => $method === 'QRIS' ? 'PENDING' : 'VERIFIED',
                'paid_at' => now(),
                'note' => trim((string) ($validated['note'] ?? '')) ?: 'Pembayaran cicilan kasbon',
            ]);

            $newPaid = (int) round((float) $locked->paid_amount) + $amount;
            $newStatus = $newPaid >= (int) round((float) $locked->total_amount) ? 'LUNAS' : 'BELUM_LUNAS';
            $isPaidOff = $newStatus === 'LUNAS';

            $locked->update([
                'paid_amount' => $newPaid,
                'payment_status' => $newStatus,
            ]);

            AuditLogger::log('KASBON_PAYMENT', 'payment', $payment->id, null, [
                'transaction_id' => $locked->id,
                'invoice_code' => $locked->invoice_code,
                'amount' => $amount,
                'method' => $method,
                'new_status' => $newStatus,
            ], $payment->note);
        });

        if ($errorMessage) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', $isPaidOff ? 'Kasbon dilunasi.' : 'Pembayaran cicilan dicatat.');
    }
}
