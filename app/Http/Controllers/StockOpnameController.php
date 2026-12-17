<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StockOpnameController extends Controller
{
    /**
     * Buat draft stock opname baru dengan snapshot system_qty dan last_movement_id (FR-03.5).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:250'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ]);

        $opname = DB::transaction(function () use ($validated, $request) {
            $opname = StockOpname::create([
                'status' => 'DRAFT',
                'user_id' => $request->user()->id,
                'note' => trim((string) ($validated['note'] ?? '')) ?: 'Stock opname berkala',
            ]);

            $productsQuery = Product::query()->where('is_active', true)->orderBy('name');
            if (! empty($validated['product_ids'])) {
                $productsQuery->whereIn('id', $validated['product_ids']);
            }
            $products = $productsQuery->get();

            $latestMovements = StockMovement::query()
                ->whereIn('product_id', $products->pluck('id'))
                ->selectRaw('product_id, MAX(id) as max_id')
                ->groupBy('product_id')
                ->pluck('max_id', 'product_id');

            foreach ($products as $product) {
                StockOpnameItem::create([
                    'stock_opname_id' => $opname->id,
                    'product_id' => $product->id,
                    'system_qty' => (int) $product->stock,
                    'counted_qty' => (int) $product->stock,
                    'diff_qty' => 0,
                    'unit_cost' => $product->buy_price,
                    'last_movement_id' => $latestMovements->get($product->id) ? (int) $latestMovements->get($product->id) : null,
                ]);
            }

            AuditLogger::log('OPNAME_DRAFT_CREATE', 'stock_opname', $opname->id, null, [
                'items_count' => $products->count(),
            ]);

            return $opname;
        });

        return redirect()->route('stock.index', ['tab' => 'opname', 'opname_id' => $opname->id])
            ->with('success', "Draft Stock Opname #{$opname->id} dibuat. Silakan isi hasil hitung fisik.");
    }

    /**
     * Simpan angka hitung fisik pada draft opname.
     */
    public function update(Request $request, StockOpname $opname): RedirectResponse
    {
        if ($opname->status !== 'DRAFT') {
            return back()->with('error', 'Stock opname yang sudah diposting tidak dapat diubah.');
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:250'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.counted_qty' => ['required', 'integer', 'min:0'],
            'items.*.reason' => ['nullable', Rule::in(['RUSAK', 'HILANG', 'KEDALUWARSA', 'SALAH_CATAT', 'LAINNYA'])],
            'items.*.note' => ['nullable', 'string', 'max:200'],
        ], [
            'items.*.counted_qty.required' => 'Jumlah hitung fisik wajib diisi.',
            'items.*.counted_qty.min' => 'Jumlah hitung fisik tidak boleh negatif.',
        ]);

        DB::transaction(function () use ($opname, $validated) {
            if (array_key_exists('note', $validated)) {
                $opname->update(['note' => trim((string) ($validated['note'] ?? '')) ?: $opname->note]);
            }

            $existingItems = $opname->items()->get()->keyBy('id');

            foreach ($validated['items'] as $row) {
                /** @var StockOpnameItem|null $item */
                $item = $existingItems->get((int) $row['id']);
                if (! $item) {
                    continue;
                }

                $counted = (int) $row['counted_qty'];
                $diff = $counted - (int) $item->system_qty;

                $item->update([
                    'counted_qty' => $counted,
                    'diff_qty' => $diff,
                    'reason' => $diff !== 0 ? ($row['reason'] ?? 'SALAH_CATAT') : null,
                    'note' => trim((string) ($row['note'] ?? '')) ?: null,
                ]);
            }
        });

        return back()->with('success', "Draft Stock Opname #{$opname->id} disimpan.");
    }

    /**
     * Posting stock opname oleh Owner (FR-03.5):
     * Jika ada stock_movements baru sejak draft dibuat, tolak posting ("Stok berubah. Hitung ulang.").
     */
    public function post(Request $request, StockOpname $opname): RedirectResponse
    {
        $errorMessage = null;
        $adjustedCount = 0;

        DB::transaction(function () use ($opname, $request, &$errorMessage, &$adjustedCount) {
            /** @var StockOpname $lockedOpname */
            $lockedOpname = StockOpname::with('items')
                ->where('id', $opname->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOpname->status !== 'DRAFT') {
                $errorMessage = 'Stock opname ini sudah diposting sebelumnya.';

                return;
            }

            // Pastikan semua baris yang memiliki selisih punya alasan
            foreach ($lockedOpname->items as $item) {
                $diff = (int) $item->counted_qty - (int) $item->system_qty;
                if ($diff !== 0 && empty($item->reason)) {
                    $errorMessage = 'Setiap produk yang memiliki selisih stok wajib dipilih alasannya sebelum posting.';

                    return;
                }
            }

            $productIds = $lockedOpname->items->pluck('product_id')->unique()->sort()->values()->all();
            $lockedProducts = Product::whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Cek mutasi stok baru sejak draft dibuat (FR-03.5)
            $latestMovements = StockMovement::query()
                ->whereIn('product_id', $productIds)
                ->selectRaw('product_id, MAX(id) as max_id')
                ->groupBy('product_id')
                ->pluck('max_id', 'product_id');

            $changedProducts = [];
            foreach ($lockedOpname->items as $item) {
                $currentMaxId = (int) ($latestMovements->get($item->product_id) ?? 0);
                $snapshotMaxId = (int) ($item->last_movement_id ?? 0);
                $product = $lockedProducts->get($item->product_id);

                if ($currentMaxId > $snapshotMaxId || ($product && (int) $product->stock !== (int) $item->system_qty)) {
                    $changedProducts[] = $product?->name ?? "Produk #{$item->product_id}";
                }
            }

            if (! empty($changedProducts)) {
                $list = implode(', ', array_slice($changedProducts, 0, 3));
                $errorMessage = "Stok berubah. Hitung ulang. ({$list})";

                return;
            }

            foreach ($lockedOpname->items as $item) {
                /** @var Product|null $product */
                $product = $lockedProducts->get($item->product_id);
                if (! $product) {
                    continue;
                }

                $diff = (int) $item->counted_qty - (int) $product->stock;
                if ($diff === 0) {
                    continue;
                }

                $before = (int) $product->stock;
                $after = (int) $item->counted_qty;
                $product->stock = $after;
                $product->save();

                $item->update([
                    'diff_qty' => $diff,
                    'unit_cost' => $product->buy_price,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'type' => 'ADJUSTMENT',
                    'qty' => $diff,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'unit_cost' => $product->buy_price,
                    'reference_code' => 'OPN-' . str_pad((string) $lockedOpname->id, 5, '0', STR_PAD_LEFT),
                    'reference_type' => 'stock_opname',
                    'reference_id' => $lockedOpname->id,
                    'note' => trim(($item->reason ?? 'OPNAME') . ($item->note ? ': ' . $item->note : '')),
                ]);

                $adjustedCount++;
            }

            $lockedOpname->update([
                'status' => 'POSTED',
                'posted_by' => $request->user()->id,
                'posted_at' => now(),
            ]);

            AuditLogger::log('OPNAME_POST', 'stock_opname', $lockedOpname->id, null, [
                'adjusted_items' => $adjustedCount,
            ], $lockedOpname->note);
        });

        if ($errorMessage) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', "Stock Opname #{$opname->id} berhasil diposting ({$adjustedCount} produk disesuaikan).");
    }

    /**
     * Muat ulang snapshot draft opname bila stok sempat berubah di tengah jalan.
     */
    public function refreshSnapshot(StockOpname $opname): RedirectResponse
    {
        if ($opname->status !== 'DRAFT') {
            return back()->with('error', 'Opname sudah diposting.');
        }

        DB::transaction(function () use ($opname) {
            $opname->load('items.product');
            $productIds = $opname->items->pluck('product_id')->all();
            $latestMovements = StockMovement::query()
                ->whereIn('product_id', $productIds)
                ->selectRaw('product_id, MAX(id) as max_id')
                ->groupBy('product_id')
                ->pluck('max_id', 'product_id');

            foreach ($opname->items as $item) {
                if (! $item->product) {
                    continue;
                }
                $sys = (int) $item->product->stock;
                $item->update([
                    'system_qty' => $sys,
                    'diff_qty' => (int) $item->counted_qty - $sys,
                    'last_movement_id' => $latestMovements->get($item->product_id) ? (int) $latestMovements->get($item->product_id) : null,
                ]);
            }
        });

        return back()->with('success', 'Snapshot stok sistem diperbarui. Periksa ulang angka hitung fisik sebelum posting.');
    }
}
