<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistoryVoidReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_void_transaction_restoring_stock_and_cashier_is_forbidden(): void
    {
        $owner = User::factory()->owner()->create();
        $cashier = User::factory()->cashier()->create();
        $cat = Category::create(['name' => 'Sembako', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'sku' => 'VOID-01',
            'name' => 'Minyak Kemasan',
            'buy_price' => 14000,
            'sell_price' => 18000,
            'stock' => 7,
            'min_stock' => 3,
            'unit' => 'pouch',
        ]);

        $tx = Transaction::create([
            'invoice_code' => 'INV-VOID-001',
            'user_id' => $cashier->id,
            'payment_method' => 'TUNAI',
            'payment_status' => 'LUNAS',
            'subtotal' => 54000,
            'discount_amount' => 0,
            'total_amount' => 54000,
            'paid_amount' => 60000,
            'change_amount' => 6000,
            'sync_source' => 'ONLINE',
            'status' => 'COMPLETED',
            'transacted_at' => now(),
        ]);

        TransactionItem::create([
            'transaction_id' => $tx->id,
            'product_id' => $product->id,
            'qty' => 3,
            'unit_price' => 18000,
            'subtotal' => 54000,
        ]);

        // Cashier dapat melihat riwayat tapi dilarang void & dilarang melihat laporan
        $this->actingAs($cashier)->get('/riwayat')->assertOk()->assertSee('INV-VOID-001');
        $this->actingAs($cashier)->post("/riwayat/{$tx->id}/void")->assertForbidden();
        $this->actingAs($cashier)->get('/laporan')->assertForbidden();

        // Owner membatalkan transaksi -> status VOID, stok 7 + 3 = 10, mutasi IN tercatat
        $this->actingAs($owner)->post("/riwayat/{$tx->id}/void")->assertSessionHas('success');

        $this->assertSame('VOID', $tx->fresh()->status);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'VOID_IN',
            'qty' => 3,
            'reference_code' => 'INV-VOID-001',
        ]);

        // Double void dicegah dan stok tidak bertambah lagi
        $this->actingAs($owner)->post("/riwayat/{$tx->id}/void")->assertSessionHas('error');
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_reports_calculate_gross_net_cogs_and_profit_excluding_void(): void
    {
        $owner = User::factory()->owner()->create();
        $cat = Category::create(['name' => 'Minuman', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'sku' => 'RPT-01',
            'name' => 'Kopi Botol',
            'buy_price' => 5000,
            'sell_price' => 8000,
            'stock' => 20,
            'min_stock' => 5,
            'unit' => 'botol',
        ]);

        // 1. Transaksi COMPLETED: qty 3 -> subtotal 24.000, diskon 2.000, net 22.000, HPP 15.000, laba 7.000
        $txOk = Transaction::create([
            'invoice_code' => 'INV-RPT-OK',
            'user_id' => $owner->id,
            'payment_method' => 'TUNAI',
            'payment_status' => 'LUNAS',
            'subtotal' => 24000,
            'discount_amount' => 2000,
            'total_amount' => 22000,
            'paid_amount' => 25000,
            'change_amount' => 3000,
            'sync_source' => 'ONLINE',
            'status' => 'COMPLETED',
            'transacted_at' => now(),
        ]);
        TransactionItem::create([
            'transaction_id' => $txOk->id,
            'product_id' => $product->id,
            'qty' => 3,
            'unit_price' => 8000,
            'subtotal' => 24000,
        ]);

        // 2. Transaksi VOID (harus diabaikan dari rekap omzet/HPP/laba)
        $txVoid = Transaction::create([
            'invoice_code' => 'INV-RPT-VOID',
            'user_id' => $owner->id,
            'payment_method' => 'QRIS',
            'payment_status' => 'LUNAS',
            'subtotal' => 80000,
            'discount_amount' => 0,
            'total_amount' => 80000,
            'paid_amount' => 80000,
            'change_amount' => 0,
            'sync_source' => 'ONLINE',
            'status' => 'VOID',
            'transacted_at' => now(),
        ]);
        TransactionItem::create([
            'transaction_id' => $txVoid->id,
            'product_id' => $product->id,
            'qty' => 10,
            'unit_price' => 8000,
            'subtotal' => 80000,
        ]);

        $res = $this->actingAs($owner)->get('/laporan?date_from=' . now()->toDateString() . '&date_to=' . now()->toDateString());
        $res->assertOk()
            ->assertSee('Rp24.000')
            ->assertSee('Rp22.000')
            ->assertSee('Rp15.000')
            ->assertSee('Rp7.000')
            ->assertSee('1');
    }
}
