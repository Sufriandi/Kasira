<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function seedPosFixture(): array
    {
        $cashier = User::factory()->cashier()->create();
        $shift = CashierShift::create([
            'user_id' => $cashier->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'OPEN',
        ]);
        $cat = Category::create(['name' => 'Minuman', 'is_active' => true]);
        $p1 = Product::create([
            'category_id' => $cat->id,
            'sku' => 'MNM-01',
            'name' => 'Air Mineral',
            'buy_price' => 2000,
            'sell_price' => 4000,
            'stock' => 10,
            'min_stock' => 3,
            'unit' => 'botol',
        ]);
        $p2 = Product::create([
            'category_id' => $cat->id,
            'sku' => 'MNM-02',
            'name' => 'Teh Botol',
            'buy_price' => 3500,
            'sell_price' => 6000,
            'stock' => 5,
            'min_stock' => 2,
            'unit' => 'botol',
        ]);

        return [$cashier, $shift, $p1, $p2];
    }

    public function test_fr03_2_validation_rules_are_enforced(): void
    {
        [$cashier, $shift, $p1] = $this->seedPosFixture();

        // Keranjang kosong
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [],
            'payment_method' => 'TUNAI',
            'paid_amount' => 0,
        ])->assertStatus(422);

        // Qty 0
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 0]],
            'payment_method' => 'TUNAI',
            'paid_amount' => 4000,
        ])->assertStatus(422);

        // Qty melebihi stok
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 11]],
            'payment_method' => 'TUNAI',
            'paid_amount' => 50000,
        ])->assertStatus(422);

        // Diskon negatif
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 1]],
            'discount_amount' => -500,
            'payment_method' => 'TUNAI',
            'paid_amount' => 5000,
        ])->assertStatus(422);

        // Diskon melebihi subtotal
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 1]],
            'discount_amount' => 5000,
            'payment_method' => 'TUNAI',
            'paid_amount' => 0,
        ])->assertStatus(422);

        // Tanpa shift OPEN
        $shift->update(['status' => 'CLOSED', 'closed_at' => now()]);
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 1]],
            'payment_method' => 'TUNAI',
            'paid_amount' => 5000,
        ])->assertStatus(422);
    }

    public function test_tunai_qris_and_kasbon_checkout_deduct_stock_and_record_movements(): void
    {
        [$cashier, $shift, $p1, $p2] = $this->seedPosFixture();

        // TUNAI kurang bayar ditolak
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 2]],
            'payment_method' => 'TUNAI',
            'paid_amount' => 5000,
        ])->assertStatus(422);

        // Kasir tidak boleh memberi diskon -> ditolak 422
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 2]],
            'discount_amount' => 1000,
            'payment_method' => 'TUNAI',
            'paid_amount' => 10000,
        ])->assertStatus(422);

        // TUNAI valid tanpa diskon oleh kasir
        $resTunai = $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 2]],
            'discount_amount' => 0,
            'payment_method' => 'TUNAI',
            'paid_amount' => 10000,
        ])->assertCreated();

        $resTunai->assertJsonPath('receipt.total_amount', 8000)
            ->assertJsonPath('receipt.change_amount', 2000)
            ->assertJsonPath('receipt.payment_status', 'LUNAS');

        // Owner boleh memberikan diskon
        $owner = User::factory()->owner()->create();
        CashierShift::create([
            'user_id' => $owner->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'OPEN',
        ]);
        $this->actingAs($owner)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 1]],
            'discount_amount' => 1000,
            'payment_method' => 'TUNAI',
            'paid_amount' => 5000,
        ])->assertCreated()
            ->assertJsonPath('receipt.total_amount', 3000)
            ->assertJsonPath('receipt.change_amount', 2000);

        $this->assertSame(7, $p1->fresh()->stock);

        // QRIS otomatis LUNAS, kembalian 0
        $resQris = $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p2->id, 'qty' => 2]],
            'payment_method' => 'QRIS',
        ])->assertCreated();

        $resQris->assertJsonPath('receipt.paid_amount', 12000)
            ->assertJsonPath('receipt.change_amount', 0)
            ->assertJsonPath('receipt.payment_status', 'LUNAS');

        $this->assertSame(3, $p2->fresh()->stock);

        // KASBON tanpa nama pelanggan ditolak
        $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 1]],
            'payment_method' => 'KASBON',
            'paid_amount' => 0,
        ])->assertStatus(422);

        // KASBON dengan DP parsial
        $resKasbon = $this->actingAs($cashier)->postJson('/pos/checkout', [
            'items' => [['product_id' => $p1->id, 'qty' => 3]],
            'payment_method' => 'KASBON',
            'customer_name' => 'Pak Joko',
            'paid_amount' => 5000,
        ])->assertCreated();

        $resKasbon->assertJsonPath('receipt.payment_status', 'BELUM_LUNAS')
            ->assertJsonPath('receipt.paid_amount', 5000);

        $this->assertSame(4, $p1->fresh()->stock);
        $this->assertSame(4, StockMovement::where('type', 'OUT')->count());
        $txKasbon = Transaction::where('customer_name', 'Pak Joko')->firstOrFail();
        $this->assertDatabaseHas('payments', [
            'transaction_id' => $txKasbon->id,
            'purpose' => 'DP',
            'amount' => 5000,
        ]);
    }

    public function test_cashier_never_receives_buy_price_in_pos_payload(): void
    {
        [$cashier, $shift, $p1] = $this->seedPosFixture();
        $p1->update(['buy_price' => 98765]);

        $resHtml = $this->actingAs($cashier)->get('/pos')->assertOk();
        $resHtml->assertDontSee('98765');
        $resHtml->assertDontSee('buy_price');

        $resJson = $this->actingAs($cashier)->getJson('/pos/products')->assertOk();
        $first = $resJson->json('products.0');
        $this->assertArrayNotHasKey('buy_price', $first);
    }
}
