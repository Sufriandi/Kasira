<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductUnitController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'conversion' => ['required', 'integer', 'min:2', 'max:100000'],
            'sell_price' => ['required', 'numeric', 'min:0'],
            'barcode' => ['nullable', 'string', 'max:80', 'unique:product_units,barcode', 'unique:products,barcode'],
        ], [
            'name.required' => 'Nama satuan kemasan wajib diisi (contoh: dus, pak, renceng).',
            'conversion.required' => 'Isi per kemasan wajib diisi.',
            'conversion.min' => 'Konversi satuan kemasan harus lebih dari 1 satuan dasar.',
            'sell_price.required' => 'Harga jual kemasan wajib diisi.',
            'barcode.unique' => 'Barcode kemasan sudah digunakan produk atau satuan lain.',
        ]);

        $unit = ProductUnit::create([
            'product_id' => $product->id,
            'name' => trim($validated['name']),
            'conversion' => (int) $validated['conversion'],
            'sell_price' => (int) round((float) $validated['sell_price']),
            'barcode' => trim((string) ($validated['barcode'] ?? '')) ?: null,
            'is_active' => true,
        ]);

        AuditLogger::log('PRODUCT_UNIT_CREATE', 'product_unit', $unit->id, null, [
            'product_id' => $product->id,
            'name' => $unit->name,
            'conversion' => $unit->conversion,
            'sell_price' => (int) $unit->sell_price,
        ]);

        return back()->with('success', "Satuan kemasan {$unit->name} (isi {$unit->conversion} {$product->unit}) ditambahkan.");
    }

    public function update(Request $request, Product $product, ProductUnit $unit): RedirectResponse
    {
        abort_if($unit->product_id !== $product->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'conversion' => ['required', 'integer', 'min:2', 'max:100000'],
            'sell_price' => ['required', 'numeric', 'min:0'],
            'barcode' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('product_units', 'barcode')->ignore($unit->id),
                'unique:products,barcode',
            ],
        ], [
            'name.required' => 'Nama satuan kemasan wajib diisi.',
            'conversion.min' => 'Konversi satuan kemasan harus lebih dari 1.',
            'sell_price.required' => 'Harga jual kemasan wajib diisi.',
            'barcode.unique' => 'Barcode sudah dipakai.',
        ]);

        $old = [
            'name' => $unit->name,
            'conversion' => $unit->conversion,
            'sell_price' => (int) $unit->sell_price,
        ];

        $unit->update([
            'name' => trim($validated['name']),
            'conversion' => (int) $validated['conversion'],
            'sell_price' => (int) round((float) $validated['sell_price']),
            'barcode' => trim((string) ($validated['barcode'] ?? '')) ?: null,
        ]);

        AuditLogger::log('PRODUCT_UNIT_UPDATE', 'product_unit', $unit->id, $old, [
            'name' => $unit->name,
            'conversion' => $unit->conversion,
            'sell_price' => (int) $unit->sell_price,
        ]);

        return back()->with('success', "Satuan kemasan {$unit->name} diperbarui.");
    }

    public function toggle(Product $product, ProductUnit $unit): RedirectResponse
    {
        abort_if($unit->product_id !== $product->id, 404);

        $unit->update(['is_active' => ! $unit->is_active]);

        AuditLogger::log('PRODUCT_UNIT_TOGGLE', 'product_unit', $unit->id, null, [
            'is_active' => $unit->is_active,
        ]);

        return back()->with('success', $unit->is_active ? 'Satuan kemasan diaktifkan.' : 'Satuan kemasan dinonaktifkan.');
    }
}
