<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_categories_products_restock_and_adjustment(): void
    {
        $owner = User::factory()->owner()->create();

        // Buat kategori
        $this->actingAs($owner)
            ->post('/kategori', ['name' => 'Bahan Kue'])
            ->assertRedirect();

        $category = Category::where('name', 'Bahan Kue')->firstOrFail();

        // Buat produk baru dengan stok awal 10
        $this->actingAs($owner)
            ->post('/produk', [
                'category_id' => $category->id,
                'sku' => 'KUE-001',
                'name' => 'Tepung Terigu 1 kg',
                'buy_price' => 10000,
                'sell_price' => 13000,
                'stock' => 10,
                'min_stock' => 5,
                'unit' => 'bungkus',
            ])->assertSessionHasNoErrors();

        $product = Product::where('sku', 'KUE-001')->firstOrFail();
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'OPENING',
            'qty' => 10,
        ]);

        // Tolak SKU duplikat
        $this->actingAs($owner)
            ->post('/produk', [
                'category_id' => $category->id,
                'sku' => 'KUE-001',
                'name' => 'Duplikat',
                'buy_price' => 5000,
                'sell_price' => 7000,
                'stock' => 1,
                'min_stock' => 1,
                'unit' => 'pcs',
            ])->assertSessionHasErrors('sku');

        // Restock +5 -> stok jadi 15
        $this->actingAs($owner)
            ->post('/stok/masuk', [
                'product_id' => $product->id,
                'qty' => 5,
                'reference_code' => 'DO-100',
                'note' => 'Kiriman distributor',
            ])->assertSessionHasNoErrors();

        $this->assertSame(15, $product->fresh()->stock);

        // Penyesuaian tanpa alasan wajib ditolak
        $this->actingAs($owner)
            ->post('/stok/penyesuaian', [
                'product_id' => $product->id,
                'new_stock' => 4,
                'note' => '',
            ])->assertSessionHasErrors('note');

        // Penyesuaian dengan alasan -> stok jadi 4 (sekaligus masuk kategori menipis <= 5)
        $this->actingAs($owner)
            ->post('/stok/penyesuaian', [
                'product_id' => $product->id,
                'new_stock' => 4,
                'note' => 'Rusak saat penyimpanan',
            ])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(4, $product->stock);
        $this->assertTrue($product->isLowStock());

        $adj = StockMovement::where('product_id', $product->id)->where('type', 'ADJUSTMENT')->firstOrFail();
        $this->assertSame(-11, $adj->qty);
        $this->assertSame('Rusak saat penyimpanan', $adj->note);

        // Tab menipis menampilkan produk tersebut
        $this->actingAs($owner)
            ->get('/stok?tab=menipis')
            ->assertOk()
            ->assertSee('Tepung Terigu 1 kg');
    }

    public function test_cashier_is_forbidden_from_stock_and_product_endpoints(): void
    {
        $cashier = User::factory()->cashier()->create();
        $cat = Category::create(['name' => 'Sembako', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'sku' => 'TST-01',
            'name' => 'Garam Dapur',
            'buy_price' => 2000,
            'sell_price' => 3500,
            'stock' => 10,
            'min_stock' => 3,
            'unit' => 'pcs',
        ]);

        $this->actingAs($cashier)->get('/stok')->assertForbidden();
        $this->actingAs($cashier)->post('/kategori', ['name' => 'Baru'])->assertForbidden();
        $this->actingAs($cashier)->post('/produk', [
            'category_id' => $cat->id,
            'sku' => 'X-01',
            'name' => 'Ilegal',
            'buy_price' => 1000,
            'sell_price' => 2000,
            'stock' => 1,
            'min_stock' => 1,
            'unit' => 'pcs',
        ])->assertForbidden();
        $this->actingAs($cashier)->post('/stok/masuk', ['product_id' => $product->id, 'qty' => 5])->assertForbidden();
        $this->actingAs($cashier)->post('/stok/penyesuaian', ['product_id' => $product->id, 'new_stock' => 1, 'note' => 'Tes'])->assertForbidden();
    }
}
