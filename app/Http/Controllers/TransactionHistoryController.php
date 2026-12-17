<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TransactionHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $dateFrom = $request->query('date_from', '');
        $dateTo = $request->query('date_to', '');
        $paymentMethod = $request->query('payment_method', '');
        $paymentStatus = $request->query('payment_status', '');
        $syncSource = $request->query('sync_source', '');
        $status = $request->query('status', '');
        $search = trim((string) $request->query('q', ''));
        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }

        $transactions = Transaction::query()
            ->with(['user:id,name', 'shift:id,status', 'items.product:id,name,sku,unit', 'kasbonPayments.user:id,name'])
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('transacted_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('transacted_at', '<=', $dateTo))
            ->when($paymentMethod !== '', fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($paymentStatus !== '', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->when($syncSource !== '', fn ($q) => $q->where('sync_source', $syncSource))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('transacted_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('history.index', compact(
            'transactions',
            'dateFrom',
            'dateTo',
            'paymentMethod',
            'paymentStatus',
            'syncSource',
            'status',
            'search',
            'perPage'
        ));
    }

    public function receipt(Request $request, Transaction $transaction): View
    {
        $transaction->load(['items.product', 'user', 'payments']);
        $storeSettings = store_settings();
        $isReprint = true;

        // FR-06.3: Cetak ulang struk dicatat ke audit_logs
        AuditLogger::log('REPRINT_RECEIPT', 'transaction', $transaction->id, null, [
            'invoice_code' => $transaction->invoice_code,
        ]);

        $qrisRef = $transaction->payments->firstWhere('method', 'QRIS')?->reference_no;

        $receipt = [
            'id' => $transaction->id,
            'invoice_code' => $transaction->invoice_code,
            'transacted_at' => $transaction->transacted_at->format('d/m/Y H:i'),
            'cashier_name' => $transaction->user?->name ?? '-',
            'customer_name' => $transaction->customer_name,
            'payment_method' => $transaction->payment_method,
            'payment_status' => $transaction->payment_status,
            'qris_reference_no' => $qrisRef,
            'due_date' => $transaction->due_date?->format('d/m/Y'),
            'sync_source' => $transaction->sync_source,
            'mode_label' => $transaction->sync_source === 'ONLINE' ? 'ONLINE' : 'OFFLINE',
            'status' => $transaction->status,
            'is_reprint' => $isReprint,
            'subtotal' => (int) round((float) $transaction->subtotal),
            'discount_amount' => (int) round((float) $transaction->discount_amount),
            'tax_amount' => (int) round((float) $transaction->tax_amount),
            'total_amount' => (int) round((float) $transaction->total_amount),
            'paid_amount' => (int) round((float) $transaction->paid_amount),
            'change_amount' => (int) round((float) $transaction->change_amount),
            'remaining_debt' => (int) round($transaction->remainingDebt()),
            'items' => $transaction->items->map(fn ($item) => [
                'name' => $item->product_name ?: ($item->product?->name ?? 'Produk'),
                'unit_name' => $item->unit_name ?: ($item->product?->unit ?? 'pcs'),
                'conversion' => (int) ($item->conversion ?? 1),
                'qty' => (int) $item->qty,
                'unit_price' => (int) round((float) $item->unit_price),
                'subtotal' => (int) round((float) $item->subtotal),
            ])->values()->all(),
        ];

        return view('pos.receipt', compact('transaction', 'receipt', 'storeSettings', 'isReprint'));
    }

    /**
     * Pembatalan transaksi oleh Owner (FR-08.1 & AC-15).
     * Hanya diizinkan selama shift transaksi masih OPEN; atomik + VOID_IN + refund payment + audit log.
     */
    public function void(Request $request, Transaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'void_reason' => ['nullable', 'string', 'max:250'],
        ]);

        $reason = trim((string) ($validated['void_reason'] ?? '')) ?: 'Pembatalan transaksi oleh Owner';
        $errorMessage = null;

        DB::transaction(function () use ($transaction, $request, $reason, &$errorMessage) {
            /** @var Transaction $lockedTx */
            $lockedTx = Transaction::with(['items', 'payments'])
                ->where('id', $transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTx->status !== 'COMPLETED') {
                $errorMessage = 'Transaksi ini sudah dibatalkan sebelumnya.';

                return;
            }

            // AC-15: Tolak VOID bila shift transaksi sudah CLOSED
            if ($lockedTx->shift_id !== null) {
                $txShift = CashierShift::where('id', $lockedTx->shift_id)->lockForUpdate()->first();
                if ($txShift && ! $txShift->isOpen()) {
                    $errorMessage = 'Transaksi pada shift yang sudah ditutup tidak dapat dibatalkan (VOID). Gunakan retur atau penyesuaian kas.';

                    return;
                }
            }

            $productIds = $lockedTx->items->pluck('product_id')->unique()->sort()->values()->all();
            $lockedProducts = Product::whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($lockedTx->items as $item) {
                $restoreQty = max((int) $item->base_qty, (int) $item->qty);
                /** @var Product|null $product */
                $product = $lockedProducts->get($item->product_id);
                $before = $product ? (int) $product->stock : 0;
                $after = $before + $restoreQty;

                if ($product) {
                    $product->stock = $after;
                    $product->save();
                }

                StockMovement::create([
                    'product_id' => $item->product_id,
                    'user_id' => $request->user()->id,
                    'type' => 'VOID_IN',
                    'qty' => $restoreQty,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'unit_cost' => (float) ($item->unit_cost > 0 ? $item->unit_cost : ($product?->buy_price ?? 0)),
                    'reference_code' => $lockedTx->invoice_code,
                    'reference_type' => 'transaction_void',
                    'reference_id' => $lockedTx->id,
                    'note' => 'Pembatalan transaksi (VOID): ' . $reason,
                ]);
            }

            // Catat pembayaran pembalik (REFUND) untuk semua pembayaran masuk agar kas ekspektasi shift tetap akurat
            foreach ($lockedTx->payments->where('direction', 'IN') as $origPayment) {
                Payment::create([
                    'client_uuid' => (string) Str::uuid(),
                    'transaction_id' => $lockedTx->id,
                    'shift_id' => $origPayment->shift_id ?? $lockedTx->shift_id,
                    'user_id' => $request->user()->id,
                    'direction' => 'OUT',
                    'purpose' => 'REFUND',
                    'method' => $origPayment->method,
                    'amount' => $origPayment->amount,
                    'verification_status' => 'VERIFIED',
                    'paid_at' => now(),
                    'reversal_of' => $origPayment->id,
                    'note' => 'Pengembalian dana VOID: ' . $reason,
                ]);
            }

            $lockedTx->update([
                'status' => 'VOID',
                'voided_by' => $request->user()->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            AuditLogger::log('TRANSACTION_VOID', 'transaction', $lockedTx->id, ['status' => 'COMPLETED'], [
                'status' => 'VOID',
                'invoice_code' => $lockedTx->invoice_code,
                'total_amount' => (int) round((float) $lockedTx->total_amount),
            ], $reason);
        });

        if ($errorMessage) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', 'Transaksi dibatalkan dan stok dikembalikan.');
    }
}
