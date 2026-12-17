<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(Request $request): View
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('name')
            ->get();

        $products = $this->catalogPayload();
        $activeShift = CashierShift::where('user_id', $request->user()->id)
            ->where('status', 'OPEN')
            ->latest('opened_at')
            ->first();

        $storeSettings = store_settings();
        $currentDevice = current_device();

        return view('pos.index', compact(
            'categories',
            'products',
            'activeShift',
            'storeSettings',
            'currentDevice'
        ));
    }

    public function products(): JsonResponse
    {
        return response()->json([
            'products' => $this->catalogPayload(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.expected_unit_price' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:200'],
            'payment_method' => ['required', Rule::in(['TUNAI', 'QRIS', 'KASBON'])],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'qris_reference_no' => ['nullable', 'string', 'max:80'],
            'dp_method' => ['nullable', Rule::in(['TUNAI', 'QRIS'])],
            'due_date' => ['nullable', 'date'],
        ], [
            'client_uuid.uuid' => 'Identitas transaksi klien tidak valid.',
            'items.required' => 'Keranjang tidak boleh kosong.',
            'items.min' => 'Keranjang tidak boleh kosong.',
            'items.*.product_id.required' => 'Produk tidak valid.',
            'items.*.product_id.exists' => 'Produk tidak ditemukan.',
            'items.*.product_unit_id.exists' => 'Satuan kemasan tidak ditemukan.',
            'items.*.qty.required' => 'Kuantitas item wajib diisi.',
            'items.*.qty.integer' => 'Kuantitas harus berupa bilangan bulat.',
            'items.*.qty.min' => 'Kuantitas minimal 1.',
            'discount_amount.min' => 'Diskon tidak boleh negatif.',
            'payment_method.required' => 'Metode pembayaran wajib dipilih.',
            'payment_method.in' => 'Metode pembayaran harus TUNAI, QRIS, atau KASBON.',
            'paid_amount.min' => 'Nominal bayar tidak boleh negatif.',
            'due_date.date' => 'Format tanggal jatuh tempo tidak valid.',
        ]);

        $user = $request->user();
        $clientUuid = ! empty($data['client_uuid'])
            ? strtolower(trim((string) $data['client_uuid']))
            : (string) Str::uuid();

        $existing = Transaction::where('client_uuid', $clientUuid)->first();
        if ($existing) {
            return response()->json([
                'message' => 'Transaksi berhasil disimpan.',
                'receipt' => $this->formatReceipt($existing->load(['items.product', 'user', 'payments'])),
                'products' => $this->catalogPayload(),
            ], 201);
        }

        $activeShift = CashierShift::where('user_id', $user->id)
            ->where('status', 'OPEN')
            ->latest('opened_at')
            ->first();

        if (! $activeShift) {
            throw ValidationException::withMessages([
                'shift' => ['Shift belum dibuka. Buka shift kasir terlebih dahulu.'],
            ]);
        }

        $device = $activeShift->device ?? current_device();
        if ($device && $device->isRevoked()) {
            throw ValidationException::withMessages([
                'device' => ["Perangkat {$device->device_code} telah dicabut aksesnya oleh Owner."],
            ]);
        }

        $preparedLines = [];
        $priceChanges = [];
        $subtotal = 0;

        foreach ($data['items'] as $rawLine) {
            $pid = (int) $rawLine['product_id'];
            $qty = (int) $rawLine['qty'];
            /** @var Product|null $product */
            $product = Product::find($pid);

            if (! $product || ! $product->is_active) {
                throw ValidationException::withMessages([
                    'items' => ["Produk ID {$pid} tidak aktif atau tidak ditemukan."],
                ]);
            }

            $unitName = $product->unit;
            $conversion = 1;
            $unitPrice = (int) round((float) $product->sell_price);

            if (! empty($rawLine['product_unit_id'])) {
                /** @var ProductUnit|null $unit */
                $unit = ProductUnit::where('id', (int) $rawLine['product_unit_id'])
                    ->where('is_active', true)
                    ->first();
                if (! $unit || $unit->product_id !== $product->id) {
                    throw ValidationException::withMessages([
                        'items' => ["Satuan kemasan tidak valid untuk produk {$product->name}."],
                    ]);
                }
                $unitName = $unit->name;
                $conversion = (int) $unit->conversion;
                $unitPrice = (int) round((float) $unit->sell_price);
            }

            if (array_key_exists('expected_unit_price', $rawLine) && $rawLine['expected_unit_price'] !== null) {
                $expectedPrice = (int) round((float) $rawLine['expected_unit_price']);
                if ($expectedPrice !== $unitPrice) {
                    $priceChanges[] = [
                        'product_id' => $product->id,
                        'product_unit_id' => $rawLine['product_unit_id'] ?? null,
                        'name' => $product->name,
                        'unit_name' => $unitName,
                        'old_price' => $expectedPrice,
                        'new_price' => $unitPrice,
                    ];
                }
            }

            $baseQty = $qty * $conversion;
            if ($baseQty > $product->stock) {
                throw ValidationException::withMessages([
                    'items' => ["Stok {$product->name} tidak mencukupi (tersedia {$product->stock} {$product->unit}, dibutuhkan {$baseQty} {$product->unit})."],
                ]);
            }

            $lineSubtotal = $unitPrice * $qty;
            $subtotal += $lineSubtotal;

            $preparedLines[] = [
                'product' => $product,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'unit_name' => $unitName,
                'conversion' => $conversion,
                'qty' => $qty,
                'base_qty' => $baseQty,
                'unit_price' => $unitPrice,
                'unit_cost' => (float) $product->buy_price,
                'subtotal' => $lineSubtotal,
            ];
        }

        if (! empty($priceChanges)) {
            return response()->json([
                'code' => 'PRICE_CHANGED',
                'message' => 'Harga beberapa produk telah diperbarui. Periksa ulang total belanja.',
                'changes' => $priceChanges,
                'products' => $this->catalogPayload(),
            ], 409);
        }

        $discountAmount = (int) round((float) ($data['discount_amount'] ?? 0));
        $discountReason = trim((string) ($data['discount_reason'] ?? '')) ?: null;

        if ($discountAmount > 0 && ! $user->isOwner()) {
            throw ValidationException::withMessages([
                'discount_amount' => ['Hanya Owner yang dapat memberikan diskon.'],
            ]);
        }
        if ($discountAmount > $subtotal) {
            throw ValidationException::withMessages([
                'discount_amount' => ['Diskon tidak boleh melebihi subtotal.'],
            ]);
        }

        $settings = store_settings();
        $taxRate = max(0.0, (float) ($settings['tax_rate'] ?? 0));
        $taxable = max(0, $subtotal - $discountAmount);
        $taxAmount = $taxRate > 0 ? (int) round($taxable * ($taxRate / 100)) : 0;
        $totalAmount = $taxable + $taxAmount;

        $paymentMethod = $data['payment_method'];
        $customerName = trim((string) ($data['customer_name'] ?? '')) ?: null;
        $qrisRef = trim((string) ($data['qris_reference_no'] ?? '')) ?: null;
        $dpMethod = $data['dp_method'] ?? 'TUNAI';
        $dueDate = ! empty($data['due_date']) ? $data['due_date'] : null;

        if ($paymentMethod === 'TUNAI') {
            $paidAmount = (int) round((float) ($data['paid_amount'] ?? 0));
            if ($paidAmount < $totalAmount) {
                throw ValidationException::withMessages([
                    'paid_amount' => ['Uang diterima kurang dari total tagihan. Minimal ' . rupiah($totalAmount) . '.'],
                ]);
            }
            $changeAmount = $paidAmount - $totalAmount;
            $paymentStatus = 'LUNAS';
        } elseif ($paymentMethod === 'QRIS') {
            if ($qrisRef && Payment::where('reference_no', $qrisRef)->exists()) {
                throw ValidationException::withMessages([
                    'qris_reference_no' => ['Nomor referensi QRIS ini sudah pernah dipakai pada transaksi lain.'],
                ]);
            }
            $paidAmount = $totalAmount;
            $changeAmount = 0;
            $paymentStatus = 'LUNAS';
        } else {
            if (! $customerName) {
                throw ValidationException::withMessages([
                    'customer_name' => ['Nama pelanggan wajib diisi untuk pembayaran kasbon.'],
                ]);
            }
            $paidAmount = (int) round((float) ($data['paid_amount'] ?? 0));
            if ($paidAmount >= $totalAmount) {
                throw ValidationException::withMessages([
                    'paid_amount' => ['Bayar di muka kasbon harus lebih kecil dari total tagihan.'],
                ]);
            }
            if ($paidAmount > 0 && $dpMethod === 'QRIS' && $qrisRef && Payment::where('reference_no', $qrisRef)->exists()) {
                throw ValidationException::withMessages([
                    'qris_reference_no' => ['Nomor referensi QRIS ini sudah pernah dipakai pada transaksi lain.'],
                ]);
            }
            $changeAmount = 0;
            $paymentStatus = 'BELUM_LUNAS';
        }

        $prefix = 'INV-SRV-' . now()->format('Ymd') . '-';
        $lastCode = Transaction::where('invoice_code', 'like', $prefix . '%')
            ->orderByDesc('invoice_code')
            ->value('invoice_code');
        $nextSeq = $lastCode ? ((int) substr($lastCode, strlen($prefix))) + 1 : 1;
        $invoiceCode = $prefix . str_pad((string) $nextSeq, 6, '0', STR_PAD_LEFT);
        $transactedAt = now();

        $transaction = Transaction::create([
            'client_uuid' => $clientUuid,
            'invoice_code' => $invoiceCode,
            'user_id' => $user->id,
            'shift_id' => $activeShift->id,
            'device_id' => $device?->id,
            'customer_name' => $customerName,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'discount_reason' => $discountAmount > 0 ? ($discountReason ?: 'Diskon Owner') : null,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'paid_amount' => $paidAmount,
            'change_amount' => $changeAmount,
            'due_date' => $paymentMethod === 'KASBON' ? $dueDate : null,
            'sync_source' => 'ONLINE',
            'status' => 'COMPLETED',
            'approved_by' => $discountAmount > 0 ? $user->id : null,
            'transacted_at' => $transactedAt,
        ]);

        foreach ($preparedLines as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $stockBefore = (int) $product->stock;
            $stockAfter = $stockBefore - $line['base_qty'];

            TransactionItem::create([
                'transaction_id' => $transaction->id,
                'product_id' => $product->id,
                'product_name' => $line['product_name'],
                'sku' => $line['sku'],
                'unit_name' => $line['unit_name'],
                'conversion' => $line['conversion'],
                'qty' => $line['qty'],
                'base_qty' => $line['base_qty'],
                'unit_price' => $line['unit_price'],
                'unit_cost' => $line['unit_cost'],
                'subtotal' => $line['subtotal'],
            ]);

            $product->stock = $stockAfter;
            $product->save();

            StockMovement::create([
                'product_id' => $product->id,
                'user_id' => $user->id,
                'type' => 'OUT',
                'qty' => -1 * $line['base_qty'],
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'unit_cost' => $line['unit_cost'],
                'reference_code' => $invoiceCode,
                'reference_type' => 'transaction',
                'reference_id' => $transaction->id,
                'note' => "Penjualan POS ({$line['qty']} {$line['unit_name']})",
            ]);
        }

        if ($paymentMethod === 'TUNAI') {
            Payment::create([
                'client_uuid' => (string) Str::uuid(),
                'transaction_id' => $transaction->id,
                'shift_id' => $activeShift->id,
                'user_id' => $user->id,
                'direction' => 'IN',
                'purpose' => 'SALE',
                'method' => 'TUNAI',
                'amount' => $totalAmount,
                'verification_status' => 'VERIFIED',
                'paid_at' => $transactedAt,
                'note' => 'Penjualan tunai',
            ]);
        } elseif ($paymentMethod === 'QRIS') {
            Payment::create([
                'client_uuid' => (string) Str::uuid(),
                'transaction_id' => $transaction->id,
                'shift_id' => $activeShift->id,
                'user_id' => $user->id,
                'direction' => 'IN',
                'purpose' => 'SALE',
                'method' => 'QRIS',
                'amount' => $totalAmount,
                'reference_no' => $qrisRef,
                'verification_status' => 'PENDING',
                'paid_at' => $transactedAt,
                'note' => 'Penjualan QRIS',
            ]);
        } elseif ($paymentMethod === 'KASBON' && $paidAmount > 0) {
            Payment::create([
                'client_uuid' => (string) Str::uuid(),
                'transaction_id' => $transaction->id,
                'shift_id' => $activeShift->id,
                'user_id' => $user->id,
                'direction' => 'IN',
                'purpose' => 'DP',
                'method' => $dpMethod,
                'amount' => $paidAmount,
                'reference_no' => $dpMethod === 'QRIS' ? $qrisRef : null,
                'verification_status' => $dpMethod === 'QRIS' ? 'PENDING' : 'VERIFIED',
                'paid_at' => $transactedAt,
                'note' => 'Pembayaran awal (DP) kasbon',
            ]);
        }

        if ($discountAmount > 0) {
            AuditLogger::log('TRANSACTION_DISCOUNT', 'transaction', $transaction->id, null, [
                'invoice_code' => $invoiceCode,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
            ], $discountReason ?: 'Diskon Owner', $user->id, $device?->id);
        }

        $transaction->load(['items.product', 'user', 'payments']);

        return response()->json([
            'message' => 'Transaksi berhasil disimpan.',
            'receipt' => $this->formatReceipt($transaction),
            'products' => $this->catalogPayload(),
        ], 201);
    }

    /**
     * Payload katalog untuk POS (AC-09: dilarang mengirim buy_price ke klien kasir).
     *
     * @return array<int, array<string, mixed>>
     */
    private function catalogPayload(): array
    {
        return Product::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->with(['category:id,name', 'activeUnits'])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'category_id' => $p->category_id,
                'category_name' => $p->category?->name ?? '',
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'name' => $p->name,
                'sell_price' => (int) round((float) $p->sell_price),
                'stock' => (int) $p->stock,
                'min_stock' => (int) $p->min_stock,
                'unit' => $p->unit,
                'units' => $p->activeUnits->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'conversion' => (int) $u->conversion,
                    'sell_price' => (int) round((float) $u->sell_price),
                    'barcode' => $u->barcode,
                ])->values()->all(),
                'initials' => $p->initials(),
                'image_url' => $p->image_path ? asset('storage/' . $p->image_path) : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatReceipt(Transaction $tx): array
    {
        $qrisRef = $tx->payments?->firstWhere('method', 'QRIS')?->reference_no;

        return [
            'id' => $tx->id,
            'invoice_code' => $tx->invoice_code,
            'transacted_at' => $tx->transacted_at->format('d/m/Y H:i'),
            'cashier_name' => $tx->user?->name ?? '-',
            'customer_name' => $tx->customer_name,
            'payment_method' => $tx->payment_method,
            'payment_status' => $tx->payment_status,
            'qris_reference_no' => $qrisRef,
            'due_date' => $tx->due_date?->format('d/m/Y'),
            'sync_source' => $tx->sync_source,
            'mode_label' => $tx->sync_source === 'ONLINE' ? 'ONLINE' : 'OFFLINE',
            'status' => $tx->status,
            'subtotal' => (int) round((float) $tx->subtotal),
            'discount_amount' => (int) round((float) $tx->discount_amount),
            'tax_amount' => (int) round((float) $tx->tax_amount),
            'total_amount' => (int) round((float) $tx->total_amount),
            'paid_amount' => (int) round((float) $tx->paid_amount),
            'change_amount' => (int) round((float) $tx->change_amount),
            'remaining_debt' => (int) round($tx->remainingDebt()),
            'items' => $tx->items->map(fn ($item) => [
                'name' => $item->product_name ?: ($item->product?->name ?? 'Produk'),
                'unit_name' => $item->unit_name ?: ($item->product?->unit ?? 'pcs'),
                'conversion' => (int) ($item->conversion ?? 1),
                'qty' => (int) $item->qty,
                'unit_price' => (int) round((float) $item->unit_price),
                'subtotal' => (int) round((float) $item->subtotal),
            ])->values()->all(),
        ];
    }
}
