<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class SyncController extends Controller
{
    public function index(): View
    {
        return view('sync.index');
    }

    /**
     * Sinkronisasi antrean transaksi offline ke server (atomik per item + idempoten).
     */
    public function syncOffline(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'transactions' => ['required', 'array', 'min:1'],
            'transactions.*.client_uuid' => ['nullable', 'uuid'],
            'transactions.*.invoice_code' => ['required', 'string', 'max:80'],
            'transactions.*.items' => ['required', 'array', 'min:1'],
            'transactions.*.items.*.product_id' => ['required', 'integer'],
            'transactions.*.items.*.product_unit_id' => ['nullable', 'integer'],
            'transactions.*.items.*.qty' => ['required', 'integer', 'min:1'],
            'transactions.*.payment_method' => ['required', 'in:TUNAI,QRIS,KASBON'],
            'transactions.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'transactions.*.paid_amount' => ['nullable', 'numeric', 'min:0'],
            'transactions.*.customer_name' => ['nullable', 'string', 'max:120'],
            'transactions.*.shift_id' => ['nullable', 'integer'],
            'transactions.*.transacted_at' => ['nullable', 'string'],
        ], [
            'transactions.required' => 'Daftar antrean transaksi wajib diisi.',
            'transactions.min' => 'Minimal satu transaksi untuk disinkronkan.',
        ]);

        $user = $request->user();
        $device = current_device();
        $results = [];

        foreach ($validated['transactions'] as $txData) {
            $invoiceCode = trim((string) $txData['invoice_code']);
            $clientUuid = ! empty($txData['client_uuid'])
                ? strtolower(trim((string) $txData['client_uuid']))
                : (string) Str::uuid();

            try {
                $outcome = DB::transaction(function () use ($txData, $invoiceCode, $clientUuid, $user, $device) {
                    // Idempotensi berdasarkan invoice_code atau client_uuid
                    if (
                        Transaction::where('invoice_code', $invoiceCode)->lockForUpdate()->exists()
                        || (! empty($txData['client_uuid']) && Transaction::where('client_uuid', $clientUuid)->lockForUpdate()->exists())
                    ) {
                        return [
                            'invoice_code' => $invoiceCode,
                            'status' => 'skipped',
                            'reason' => 'Transaksi sudah ada di server.',
                        ];
                    }

                    $productIds = collect($txData['items'])->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
                    $lockedProducts = Product::whereIn('id', $productIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    $unitIds = collect($txData['items'])->pluck('product_unit_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
                    $units = $unitIds ? ProductUnit::whereIn('id', $unitIds)->get()->keyBy('id') : collect();

                    $preparedLines = [];
                    $baseQtyPerProduct = [];
                    $subtotal = 0;

                    foreach ($txData['items'] as $line) {
                        $pid = (int) $line['product_id'];
                        $qty = (int) $line['qty'];
                        /** @var Product|null $product */
                        $product = $lockedProducts->get($pid);

                        if (! $product || ! $product->is_active) {
                            throw new \RuntimeException("Produk ID {$pid} tidak ditemukan atau tidak aktif.");
                        }

                        $unitName = $product->unit;
                        $conversion = 1;
                        $unitPrice = (int) round((float) $product->sell_price);

                        if (! empty($line['product_unit_id'])) {
                            /** @var ProductUnit|null $unit */
                            $unit = $units->get((int) $line['product_unit_id']);
                            if ($unit && $unit->product_id === $product->id) {
                                $unitName = $unit->name;
                                $conversion = (int) $unit->conversion;
                                $unitPrice = (int) round((float) $unit->sell_price);
                            }
                        }

                        $baseQty = $qty * $conversion;
                        $baseQtyPerProduct[$pid] = ($baseQtyPerProduct[$pid] ?? 0) + $baseQty;
                        $lineSubtotal = $unitPrice * $qty;
                        $subtotal += $lineSubtotal;

                        $preparedLines[] = [
                            'product' => $product,
                            'unit_name' => $unitName,
                            'conversion' => $conversion,
                            'qty' => $qty,
                            'base_qty' => $baseQty,
                            'unit_price' => $unitPrice,
                            'unit_cost' => (float) $product->buy_price,
                            'subtotal' => $lineSubtotal,
                        ];
                    }

                    foreach ($baseQtyPerProduct as $pid => $totalBaseQty) {
                        /** @var Product $product */
                        $product = $lockedProducts->get($pid);
                        if ($totalBaseQty > $product->stock) {
                            throw new \RuntimeException("Stok {$product->name} tidak mencukupi (tersedia {$product->stock}, diminta {$totalBaseQty}).");
                        }
                    }

                    $discountAmount = (int) round((float) ($txData['discount_amount'] ?? 0));
                    if ($discountAmount > 0 && ! $user->isOwner()) {
                        throw new \RuntimeException('Hanya Owner yang dapat memberikan diskon.');
                    }
                    if ($discountAmount < 0 || $discountAmount > $subtotal) {
                        throw new \RuntimeException('Nominal diskon tidak valid terhadap subtotal.');
                    }

                    $totalAmount = $subtotal - $discountAmount;
                    $paymentMethod = $txData['payment_method'];
                    $customerName = trim((string) ($txData['customer_name'] ?? '')) ?: null;

                    if ($paymentMethod === 'TUNAI') {
                        $paidAmount = (int) round((float) ($txData['paid_amount'] ?? 0));
                        if ($paidAmount < $totalAmount) {
                            throw new \RuntimeException('Nominal bayar tunai kurang dari total tagihan.');
                        }
                        $changeAmount = $paidAmount - $totalAmount;
                        $paymentStatus = 'LUNAS';
                    } elseif ($paymentMethod === 'QRIS') {
                        $paidAmount = $totalAmount;
                        $changeAmount = 0;
                        $paymentStatus = 'LUNAS';
                    } else {
                        if (! $customerName) {
                            throw new \RuntimeException('Nama pelanggan wajib diisi untuk transaksi kasbon.');
                        }
                        $paidAmount = (int) round((float) ($txData['paid_amount'] ?? 0));
                        if ($paidAmount >= $totalAmount) {
                            throw new \RuntimeException('Bayar di muka kasbon melebihi atau sama dengan total tagihan.');
                        }
                        $changeAmount = 0;
                        $paymentStatus = 'BELUM_LUNAS';
                    }

                    $shiftId = null;
                    if (! empty($txData['shift_id'])) {
                        $shiftExists = CashierShift::where('id', (int) $txData['shift_id'])
                            ->where('user_id', $user->id)
                            ->exists();
                        if ($shiftExists) {
                            $shiftId = (int) $txData['shift_id'];
                        }
                    }

                    $clientTransactedAt = now();
                    if (! empty($txData['transacted_at'])) {
                        try {
                            $clientTransactedAt = Carbon::parse($txData['transacted_at'])->setTimezone(config('app.timezone'));
                        } catch (Throwable) {
                            $clientTransactedAt = now();
                        }
                    }

                    $transaction = Transaction::create([
                        'client_uuid' => $clientUuid,
                        'invoice_code' => $invoiceCode,
                        'user_id' => $user->id,
                        'shift_id' => $shiftId,
                        'device_id' => $device?->id,
                        'customer_name' => $customerName,
                        'payment_method' => $paymentMethod,
                        'payment_status' => $paymentStatus,
                        'subtotal' => $subtotal,
                        'discount_amount' => $discountAmount,
                        'tax_amount' => 0,
                        'total_amount' => $totalAmount,
                        'paid_amount' => $paidAmount,
                        'change_amount' => $changeAmount,
                        'sync_source' => 'OFFLINE_SYNC',
                        'status' => 'COMPLETED',
                        'transacted_at' => $clientTransactedAt,
                        'client_transacted_at' => $clientTransactedAt,
                        'synced_at' => now(),
                    ]);

                    foreach ($preparedLines as $line) {
                        /** @var Product $product */
                        $product = $line['product'];
                        $before = (int) $product->stock;
                        $after = $before - $line['base_qty'];

                        TransactionItem::create([
                            'transaction_id' => $transaction->id,
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'sku' => $product->sku,
                            'unit_name' => $line['unit_name'],
                            'conversion' => $line['conversion'],
                            'qty' => $line['qty'],
                            'base_qty' => $line['base_qty'],
                            'unit_price' => $line['unit_price'],
                            'unit_cost' => $line['unit_cost'],
                            'subtotal' => $line['subtotal'],
                        ]);

                        $product->stock = $after;
                        $product->save();

                        StockMovement::create([
                            'product_id' => $product->id,
                            'user_id' => $user->id,
                            'type' => 'OUT',
                            'qty' => -1 * $line['base_qty'],
                            'stock_before' => $before,
                            'stock_after' => $after,
                            'unit_cost' => $line['unit_cost'],
                            'reference_code' => $invoiceCode,
                            'reference_type' => 'transaction',
                            'reference_id' => $transaction->id,
                            'note' => 'Sinkronisasi penjualan offline',
                        ]);
                    }

                    if ($paymentMethod === 'TUNAI' || $paymentMethod === 'QRIS') {
                        Payment::create([
                            'client_uuid' => (string) Str::uuid(),
                            'transaction_id' => $transaction->id,
                            'shift_id' => $shiftId,
                            'user_id' => $user->id,
                            'direction' => 'IN',
                            'purpose' => 'SALE',
                            'method' => $paymentMethod,
                            'amount' => $totalAmount,
                            'verification_status' => $paymentMethod === 'QRIS' ? 'PENDING' : 'VERIFIED',
                            'paid_at' => $clientTransactedAt,
                            'note' => 'Penjualan sinkronisasi offline',
                        ]);
                    } elseif ($paymentMethod === 'KASBON' && $paidAmount > 0) {
                        Payment::create([
                            'client_uuid' => (string) Str::uuid(),
                            'transaction_id' => $transaction->id,
                            'shift_id' => $shiftId,
                            'user_id' => $user->id,
                            'direction' => 'IN',
                            'purpose' => 'DP',
                            'method' => 'TUNAI',
                            'amount' => $paidAmount,
                            'verification_status' => 'VERIFIED',
                            'paid_at' => $clientTransactedAt,
                            'note' => 'Pembayaran awal (DP) offline',
                        ]);
                    }

                    return [
                        'invoice_code' => $invoiceCode,
                        'status' => 'synced',
                        'reason' => 'Berhasil disimpan ke server.',
                    ];
                });

                $results[] = $outcome;
            } catch (Throwable $e) {
                $results[] = [
                    'invoice_code' => $invoiceCode,
                    'status' => 'failed',
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'results' => $results,
            'summary' => [
                'synced' => collect($results)->where('status', 'synced')->count(),
                'skipped' => collect($results)->where('status', 'skipped')->count(),
                'failed' => collect($results)->where('status', 'failed')->count(),
            ],
        ]);
    }
}
