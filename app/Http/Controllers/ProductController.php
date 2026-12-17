<?php

namespace App\Http\Controllers;

use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'sku' => ['required', 'string', 'max:50', 'unique:products,sku'],
            'barcode' => ['nullable', 'string', 'max:80', 'unique:products,barcode', 'unique:product_units,barcode'],
            'name' => ['required', 'string', 'max:150'],
            'buy_price' => ['required', 'numeric', 'min:0'],
            'sell_price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'unit' => ['required', 'string', 'max:40'],
            'image' => ['nullable', 'image', 'max:2048'],
        ], [
            'category_id.required' => 'Kategori wajib dipilih.',
            'sku.required' => 'Kode SKU wajib diisi.',
            'sku.unique' => 'Kode SKU sudah terdaftar pada produk lain.',
            'barcode.unique' => 'Barcode sudah digunakan produk atau satuan lain.',
            'name.required' => 'Nama produk wajib diisi.',
            'buy_price.required' => 'Harga beli wajib diisi.',
            'buy_price.min' => 'Harga beli tidak boleh negatif.',
            'sell_price.required' => 'Harga jual wajib diisi.',
            'sell_price.min' => 'Harga jual tidak boleh negatif.',
            'stock.required' => 'Stok awal wajib diisi.',
            'stock.min' => 'Stok awal tidak boleh negatif.',
            'min_stock.required' => 'Batas stok minimum wajib diisi.',
            'min_stock.min' => 'Batas stok minimum tidak boleh negatif.',
            'unit.required' => 'Satuan dasar wajib diisi.',
            'image.image' => 'Berkas harus berupa gambar (JPG, PNG, WebP).',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('products', 'public');
        }

        $warning = null;
        if ((float) $validated['sell_price'] < (float) $validated['buy_price']) {
            $warning = 'Perhatian: harga jual lebih rendah dari harga beli.';
        }

        DB::transaction(function () use ($validated, $imagePath, $request) {
            $barcode = trim((string) ($validated['barcode'] ?? '')) ?: null;

            $product = Product::create([
                'category_id' => $validated['category_id'],
                'sku' => trim($validated['sku']),
                'barcode' => $barcode,
                'name' => trim($validated['name']),
                'buy_price' => round((float) $validated['buy_price'], 4),
                'sell_price' => (int) round((float) $validated['sell_price']),
                'stock' => (int) $validated['stock'],
                'min_stock' => (int) $validated['min_stock'],
                'unit' => trim($validated['unit']),
                'image_path' => $imagePath,
                'is_active' => true,
            ]);

            PriceHistory::create([
                'product_id' => $product->id,
                'buy_price' => $product->buy_price,
                'sell_price' => $product->sell_price,
                'effective_at' => now(),
                'changed_by' => $request->user()->id,
            ]);

            if ($product->stock > 0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'type' => 'OPENING',
                    'qty' => $product->stock,
                    'stock_before' => 0,
                    'stock_after' => $product->stock,
                    'unit_cost' => $product->buy_price,
                    'reference_code' => 'INIT-' . $product->sku,
                    'reference_type' => 'product',
                    'reference_id' => $product->id,
                    'note' => 'Stok awal produk',
                ]);
            }

            AuditLogger::log('PRODUCT_CREATE', 'product', $product->id, null, [
                'sku' => $product->sku,
                'name' => $product->name,
                'buy_price' => (float) $product->buy_price,
                'sell_price' => (int) $product->sell_price,
                'stock' => $product->stock,
            ]);
        });

        $msg = 'Produk ditambahkan.' . ($warning ? ' ' . $warning : '');

        return back()->with('success', $msg);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($product->id)],
            'barcode' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('products', 'barcode')->ignore($product->id),
                'unique:product_units,barcode',
            ],
            'name' => ['required', 'string', 'max:150'],
            'buy_price' => ['required', 'numeric', 'min:0'],
            'sell_price' => ['required', 'numeric', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'unit' => ['required', 'string', 'max:40'],
            'price_reason' => ['nullable', 'string', 'max:200'],
            'image' => ['nullable', 'image', 'max:2048'],
        ], [
            'category_id.required' => 'Kategori wajib dipilih.',
            'sku.required' => 'Kode SKU wajib diisi.',
            'sku.unique' => 'Kode SKU sudah digunakan produk lain.',
            'barcode.unique' => 'Barcode sudah digunakan produk atau satuan lain.',
            'name.required' => 'Nama produk wajib diisi.',
            'buy_price.min' => 'Harga beli tidak boleh negatif.',
            'sell_price.min' => 'Harga jual tidak boleh negatif.',
            'min_stock.min' => 'Batas stok minimum tidak boleh negatif.',
            'unit.required' => 'Satuan dasar wajib diisi.',
            'image.image' => 'Berkas harus berupa gambar.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        $imagePath = $product->image_path;
        if ($request->hasFile('image')) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = $request->file('image')->store('products', 'public');
        }

        $warning = null;
        if ((float) $validated['sell_price'] < (float) $validated['buy_price']) {
            $warning = 'Perhatian: harga jual lebih rendah dari harga beli.';
        }

        // FR-03.2: stok produk bersifat read-only saat edit (diubah hanya melalui transaksi, stok masuk, atau opname)
        DB::transaction(function () use ($product, $validated, $imagePath, $request) {
            $oldBuy = (float) $product->buy_price;
            $oldSell = (int) round((float) $product->sell_price);
            $newBuy = round((float) $validated['buy_price'], 4);
            $newSell = (int) round((float) $validated['sell_price']);
            $barcode = trim((string) ($validated['barcode'] ?? '')) ?: null;

            $oldSnapshot = [
                'sku' => $product->sku,
                'name' => $product->name,
                'buy_price' => $oldBuy,
                'sell_price' => $oldSell,
            ];

            $product->update([
                'category_id' => $validated['category_id'],
                'sku' => trim($validated['sku']),
                'barcode' => $barcode,
                'name' => trim($validated['name']),
                'buy_price' => $newBuy,
                'sell_price' => $newSell,
                'min_stock' => (int) $validated['min_stock'],
                'unit' => trim($validated['unit']),
                'image_path' => $imagePath,
            ]);

            if (abs($oldBuy - $newBuy) > 0.0001 || $oldSell !== $newSell) {
                PriceHistory::create([
                    'product_id' => $product->id,
                    'buy_price' => $newBuy,
                    'sell_price' => $newSell,
                    'effective_at' => now(),
                    'changed_by' => $request->user()->id,
                ]);
            }

            AuditLogger::log('PRODUCT_UPDATE', 'product', $product->id, $oldSnapshot, [
                'sku' => $product->sku,
                'name' => $product->name,
                'buy_price' => $newBuy,
                'sell_price' => $newSell,
            ], trim((string) ($validated['price_reason'] ?? '')) ?: null);
        });

        $msg = 'Perubahan produk disimpan.' . ($warning ? ' ' . $warning : '');

        return back()->with('success', $msg);
    }

    public function toggle(Product $product): RedirectResponse
    {
        $old = (bool) $product->is_active;
        $product->update(['is_active' => ! $old]);

        AuditLogger::log(
            $product->is_active ? 'PRODUCT_ACTIVATE' : 'PRODUCT_DEACTIVATE',
            'product',
            $product->id,
            ['is_active' => $old],
            ['is_active' => $product->is_active]
        );

        return back()->with('success', $product->is_active ? 'Produk diaktifkan.' : 'Produk dinonaktifkan.');
    }
}
