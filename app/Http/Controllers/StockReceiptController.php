<?php

namespace App\Http\Controllers;

use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\StockReceiptItem;
use App\Models\Supplier;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockReceiptController extends Controller
{
    public function storeSupplier(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
        ], [
            'name.required' => 'Nama pemasok wajib diisi.',
        ]);

        $supplier = Supplier::create([
            'name' => trim($validated['name']),
            'phone' => trim((string) ($validated['phone'] ?? '')) ?: null,
            'is_active' => true,
        ]);

        AuditLogger::log('SUPPLIER_CREATE', 'supplier', $supplier->id, null, [
            'name' => $supplier->name,
        ]);

        return back()->with('success', "Pemasok {$supplier->name} ditambahkan.");
    }

    /**
     * Catat dokumen penerimaan barang (stok masuk) dengan harga modal rata-rata bergerak (FR-03.4 & FR-03.9 / AC-17).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'reference_no' => ['nullable', 'string', 'max:80'],
            'received_at' => ['nullable', 'date'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'supplier_discount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:250'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.bonus_qty' => ['nullable', 'integer', 'min:0'],
            'items.*.line_total' => ['required', 'numeric', 'min:0'],
        ], [
            'items.required' => 'Minimal satu baris barang wajib diisi.',
            'items.min' => 'Minimal satu baris barang wajib diisi.',
            'items.*.product_id.required' => 'Produk pada baris barang wajib dipilih.',
            'items.*.qty.required' => 'Jumlah beli wajib diisi.',
            'items.*.qty.min' => 'Jumlah beli minimal 1.',
            'items.*.line_total.required' => 'Total harga beli baris wajib diisi.',
            'items.*.line_total.min' => 'Total harga beli tidak boleh negatif.',
        ]);

        $shippingCost = (int) round((float) ($validated['shipping_cost'] ?? 0));
        $supplierDiscount = (int) round((float) ($validated['supplier_discount'] ?? 0));
        $itemsInput = $validated['items'];

        $grossLinesTotal = array_sum(array_map(fn ($line) => (float) $line['line_total'], $itemsInput));
        $netReceiptTotal = $grossLinesTotal + $shippingCost - $supplierDiscount;

        if ($netReceiptTotal < 0) {
            throw ValidationException::withMessages([
                'supplier_discount' => ['Potongan pemasok tidak boleh melebihi total nilai barang ditambah ongkos kirim.'],
            ]);
        }

        $receivedAt = ! empty($validated['received_at'])
            ? Carbon::parse($validated['received_at'])
            : now();

        $receipt = DB::transaction(function () use (
            $validated,
            $itemsInput,
            $shippingCost,
            $supplierDiscount,
            $grossLinesTotal,
            $netReceiptTotal,
            $receivedAt,
            $request
        ) {
            $productIds = collect($itemsInput)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            $lockedProducts = Product::whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $unitIds = collect($itemsInput)->pluck('product_unit_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
            $units = $unitIds ? ProductUnit::whereIn('id', $unitIds)->get()->keyBy('id') : collect();

            $refNo = trim((string) ($validated['reference_no'] ?? '')) ?: ('RCV-' . now()->format('Ymd-His'));

            $receipt = StockReceipt::create([
                'supplier_id' => $validated['supplier_id'] ?? null,
                'reference_no' => $refNo,
                'received_at' => $receivedAt,
                'shipping_cost' => $shippingCost,
                'supplier_discount' => $supplierDiscount,
                'total_cost' => (int) round($netReceiptTotal),
                'user_id' => $request->user()->id,
                'note' => trim((string) ($validated['note'] ?? '')) ?: null,
            ]);

            $extraAdjustment = $shippingCost - $supplierDiscount;
            $lineCount = count($itemsInput);

            foreach ($itemsInput as $line) {
                $pid = (int) $line['product_id'];
                /** @var Product $product */
                $product = $lockedProducts->get($pid);

                $unitName = $product->unit;
                $conversion = 1;
                if (! empty($line['product_unit_id'])) {
                    /** @var ProductUnit|null $unit */
                    $unit = $units->get((int) $line['product_unit_id']);
                    if (! $unit || $unit->product_id !== $product->id) {
                        throw ValidationException::withMessages([
                            'items' => ["Satuan kemasan tidak sesuai dengan produk {$product->name}."],
                        ]);
                    }
                    $unitName = $unit->name;
                    $conversion = (int) $unit->conversion;
                }

                $qty = (int) $line['qty'];
                $bonusQty = (int) ($line['bonus_qty'] ?? 0);
                $lineTotal = (float) $line['line_total'];
                $baseQty = ($qty + $bonusQty) * $conversion;

                // Proporsional ongkir & diskon pemasok ke setiap baris (FR-03.9)
                $allocatedAdjustment = $grossLinesTotal > 0
                    ? $extraAdjustment * ($lineTotal / $grossLinesTotal)
                    : ($lineCount > 0 ? $extraAdjustment / $lineCount : 0.0);

                $effectiveLineCost = max(0.0, $lineTotal + $allocatedAdjustment);
                $unitCost = $baseQty > 0 ? round($effectiveLineCost / $baseQty, 4) : 0.0;

                // Hitung modal rata-rata bergerak (weighted moving average, FR-03.9)
                $oldStock = (int) $product->stock;
                $oldBuyPrice = (float) $product->buy_price;
                $newStock = $oldStock + $baseQty;

                if ($oldStock <= 0) {
                    $newBuyPrice = $unitCost;
                } else {
                    $newBuyPrice = round((($oldStock * $oldBuyPrice) + ($baseQty * $unitCost)) / $newStock, 4);
                }

                StockReceiptItem::create([
                    'stock_receipt_id' => $receipt->id,
                    'product_id' => $product->id,
                    'unit_name' => $unitName,
                    'conversion' => $conversion,
                    'qty' => $qty,
                    'bonus_qty' => $bonusQty,
                    'line_total' => (int) round($lineTotal),
                    'base_qty' => $baseQty,
                    'unit_cost' => $unitCost,
                ]);

                $product->stock = $newStock;
                $product->buy_price = $newBuyPrice;
                $product->save();

                if (abs($oldBuyPrice - $newBuyPrice) > 0.0001) {
                    PriceHistory::create([
                        'product_id' => $product->id,
                        'buy_price' => $newBuyPrice,
                        'sell_price' => (int) round((float) $product->sell_price),
                        'effective_at' => now(),
                        'changed_by' => $request->user()->id,
                    ]);
                }

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'type' => 'IN',
                    'qty' => $baseQty,
                    'stock_before' => $oldStock,
                    'stock_after' => $newStock,
                    'unit_cost' => $unitCost,
                    'reference_code' => $refNo,
                    'reference_type' => 'stock_receipt',
                    'reference_id' => $receipt->id,
                    'note' => trim((string) ($validated['note'] ?? '')) ?: "Stok masuk ({$qty} {$unitName}" . ($bonusQty > 0 ? " + bonus {$bonusQty}" : '') . ')',
                ]);
            }

            AuditLogger::log('STOCK_RECEIPT_CREATE', 'stock_receipt', $receipt->id, null, [
                'reference_no' => $receipt->reference_no,
                'total_cost' => (int) $receipt->total_cost,
                'items_count' => $lineCount,
            ]);

            return $receipt;
        });

        return back()->with('success', "Stok masuk {$receipt->reference_no} dicatat dan harga modal rata-rata diperbarui.");
    }

    /**
     * Koreksi/pembalikan dokumen stok masuk (FR-03.4: tidak diedit, dikoreksi dengan dokumen pembalik).
     */
    public function reverse(Request $request, StockReceipt $receipt): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ], [
            'reason.required' => 'Alasan pembalikan dokumen stok masuk wajib diisi.',
            'reason.min' => 'Alasan minimal 3 karakter.',
        ]);

        $errorMessage = null;

        DB::transaction(function () use ($receipt, $validated, $request, &$errorMessage) {
            /** @var StockReceipt $locked */
            $locked = StockReceipt::with('items')
                ->where('id', $receipt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->reversal_of !== null) {
                $errorMessage = 'Dokumen pembalik tidak dapat dibalik ulang.';

                return;
            }

            if ($locked->reversals()->exists()) {
                $errorMessage = 'Dokumen stok masuk ini sudah dibalik sebelumnya.';

                return;
            }

            $productIds = $locked->items->pluck('product_id')->unique()->sort()->values()->all();
            $lockedProducts = Product::whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($locked->items as $item) {
                $product = $lockedProducts->get($item->product_id);
                if (! $product || $product->stock < $item->base_qty) {
                    $errorMessage = "Stok {$product?->name} saat ini lebih kecil dari jumlah dokumen ({$item->base_qty}) sehingga tidak dapat dibalik.";

                    return;
                }
            }

            $revRef = 'REV-' . $locked->reference_no;
            $reversal = StockReceipt::create([
                'supplier_id' => $locked->supplier_id,
                'reference_no' => $revRef,
                'received_at' => now(),
                'shipping_cost' => 0,
                'supplier_discount' => 0,
                'total_cost' => -1 * (int) round((float) $locked->total_cost),
                'user_id' => $request->user()->id,
                'reversal_of' => $locked->id,
                'note' => trim($validated['reason']),
            ]);

            foreach ($locked->items as $item) {
                /** @var Product $product */
                $product = $lockedProducts->get($item->product_id);
                $before = (int) $product->stock;
                $after = $before - (int) $item->base_qty;

                $product->stock = $after;
                $product->save();

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'type' => 'ADJUSTMENT',
                    'qty' => -1 * (int) $item->base_qty,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'unit_cost' => $item->unit_cost,
                    'reference_code' => $revRef,
                    'reference_type' => 'stock_receipt_reversal',
                    'reference_id' => $reversal->id,
                    'note' => 'Pembalikan stok masuk: ' . trim($validated['reason']),
                ]);
            }

            AuditLogger::log('STOCK_RECEIPT_REVERSE', 'stock_receipt', $locked->id, null, [
                'reversal_id' => $reversal->id,
                'reference_no' => $revRef,
            ], trim($validated['reason']));
        });

        if ($errorMessage) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', 'Dokumen pembalik stok masuk berhasil dibuat.');
    }
}
