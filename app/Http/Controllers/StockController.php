<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('tab', 'produk');
        if (! in_array($tab, ['produk', 'masuk', 'opname', 'menipis', 'kartu'], true)) {
            $tab = 'produk';
        }

        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->query('category_id');
        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }

        $categories = Category::query()->withCount('products')->orderBy('name')->get();
        $lowStockCount = Product::query()->where('is_active', true)->whereColumn('stock', '<=', 'min_stock')->count();

        $productsQuery = Product::query()->with(['category', 'units'])->orderBy('name');
        if ($tab === 'menipis') {
            $productsQuery->where('is_active', true)->whereColumn('stock', '<=', 'min_stock');
        }
        if ($search !== '') {
            $productsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }
        if ($categoryId) {
            $productsQuery->where('category_id', $categoryId);
        }

        $products = in_array($tab, ['produk', 'menipis'], true)
            ? $productsQuery->paginate($perPage)->withQueryString()
            : collect();

        $allActiveProducts = in_array($tab, ['masuk', 'opname'], true)
            ? Product::query()->where('is_active', true)->with('activeUnits')->orderBy('name')->get()
            : collect();

        $suppliers = $tab === 'masuk'
            ? Supplier::query()->where('is_active', true)->orderBy('name')->get()
            : collect();

        $receipts = $tab === 'masuk'
            ? StockReceipt::query()
                ->with(['supplier:id,name', 'user:id,name', 'items.product:id,name,sku,unit', 'reversals'])
                ->latest('id')
                ->paginate($perPage)
                ->withQueryString()
            : collect();

        $opnames = $tab === 'opname'
            ? StockOpname::query()
                ->with(['user:id,name', 'poster:id,name'])
                ->withCount('items')
                ->latest('id')
                ->limit(20)
                ->get()
            : collect();

        $activeOpname = null;
        if ($tab === 'opname') {
            $requestedId = $request->query('opname_id');
            if ($requestedId) {
                $activeOpname = StockOpname::with(['items.product:id,name,sku,unit,stock', 'user:id,name', 'poster:id,name'])
                    ->find($requestedId);
            } else {
                $activeOpname = StockOpname::with(['items.product:id,name,sku,unit,stock', 'user:id,name', 'poster:id,name'])
                    ->where('status', 'DRAFT')
                    ->latest('id')
                    ->first();
            }
        }

        $movements = $tab === 'kartu'
            ? StockMovement::query()
                ->with(['product', 'user'])
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('reference_code', 'like', "%{$search}%")
                            ->orWhere('note', 'like', "%{$search}%")
                            ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
                    });
                })
                ->latest('id')
                ->paginate($perPage)
                ->withQueryString()
            : collect();

        return view('stock.index', compact(
            'tab',
            'search',
            'categoryId',
            'perPage',
            'categories',
            'lowStockCount',
            'products',
            'allActiveProducts',
            'suppliers',
            'receipts',
            'opnames',
            'activeOpname',
            'movements'
        ));
    }

    /**
     * Restock cepat 1 produk (tetap kompatibel dengan modal cepat + modal rata-rata bergerak).
     */
    public function restock(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'total_cost' => ['nullable', 'numeric', 'min:0'],
            'reference_code' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'product_id.required' => 'Produk wajib dipilih.',
            'qty.required' => 'Jumlah stok masuk wajib diisi.',
            'qty.min' => 'Jumlah stok masuk minimal 1.',
        ]);

        DB::transaction(function () use ($validated, $request) {
            /** @var Product $product */
            $product = Product::where('id', $validated['product_id'])->lockForUpdate()->firstOrFail();
            $qty = (int) $validated['qty'];
            $before = (int) $product->stock;
            $after = $before + $qty;

            $unitCost = (float) $product->buy_price;
            if (array_key_exists('total_cost', $validated) && $validated['total_cost'] !== null && $validated['total_cost'] !== '') {
                $unitCost = round(((float) $validated['total_cost']) / $qty, 4);
                $newBuy = $before <= 0
                    ? $unitCost
                    : round((($before * (float) $product->buy_price) + ($qty * $unitCost)) / $after, 4);
                $product->buy_price = $newBuy;
            }

            $product->stock = $after;
            $product->save();

            StockMovement::create([
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'type' => 'IN',
                'qty' => $qty,
                'stock_before' => $before,
                'stock_after' => $after,
                'unit_cost' => $unitCost,
                'reference_code' => $validated['reference_code'] ?: null,
                'reference_type' => 'quick_restock',
                'reference_id' => $product->id,
                'note' => $validated['note'] ?: 'Barang masuk (restock)',
            ]);

            AuditLogger::log('STOCK_IN', 'product', $product->id, ['stock' => $before], ['stock' => $after, 'qty' => $qty]);
        });

        return back()->with('success', 'Stok masuk dicatat.');
    }

    /**
     * Penyesuaian stok cepat (dengan alasan wajib + stock_before/stock_after).
     */
    public function adjust(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'new_stock' => ['required', 'integer', 'min:0'],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ], [
            'product_id.required' => 'Produk wajib dipilih.',
            'new_stock.required' => 'Stok fisik aktual wajib diisi.',
            'new_stock.min' => 'Stok tidak boleh kurang dari 0.',
            'note.required' => 'Alasan penyesuaian stok wajib diisi.',
            'note.min' => 'Alasan penyesuaian minimal 3 karakter.',
        ]);

        $errorMessage = null;

        DB::transaction(function () use ($validated, $request, &$errorMessage) {
            /** @var Product $product */
            $product = Product::where('id', $validated['product_id'])->lockForUpdate()->firstOrFail();
            $before = (int) $product->stock;
            $newStock = (int) $validated['new_stock'];
            $delta = $newStock - $before;

            if ($delta === 0) {
                $errorMessage = 'Stok baru sama dengan stok saat ini, tidak ada perubahan yang dicatat.';

                return;
            }

            $product->update(['stock' => $newStock]);

            StockMovement::create([
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'type' => 'ADJUSTMENT',
                'qty' => $delta,
                'stock_before' => $before,
                'stock_after' => $newStock,
                'unit_cost' => $product->buy_price,
                'reference_code' => null,
                'reference_type' => 'manual_adjustment',
                'reference_id' => $product->id,
                'note' => trim($validated['note']),
            ]);

            AuditLogger::log('STOCK_ADJUST', 'product', $product->id, ['stock' => $before], ['stock' => $newStock, 'delta' => $delta], trim($validated['note']));
        });

        if ($errorMessage) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', 'Penyesuaian stok disimpan.');
    }
}
