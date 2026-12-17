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

class OfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_sync_is_idempotent_and_atomic_per_transaction(): void
    {
        $cashier = User::factory()->cashier()->create();
        $shift = CashierShift::create([
            'user_id' => $cashier->id,
            'opened_at' => now()->subHour(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'OPEN',
        ]);
        $cat = Category::create(['name' => 'Sembako', 'is_active' => true]);
        $p1 = Product::create([
            'category_id' => $cat->id,
            'sku' => 'OFF-01',
            'name' => 'Gula Merah',
            'buy_price' => 10000,
            'sell_price' => 14000,
            'stock' => 6,
            'min_stock' => 2,
            'unit' => 'kg',
        ]);

        // 1. Sinkronisasi sukses
        $payload = [
            'transactions' => [
                [
                    'invoice_code' => 'OFF-20261216-ABCD',
                    'shift_id' => $shift->id,
                    'transacted_at' => now()->subMinutes(10)->toIso8601String(),
                    'payment_method' => 'TUNAI',
                    'discount_amount' => 0,
                    'paid_amount' => 50000,
                    'items' => [
                        ['product_id' => $p1->id, 'qty' => 3],
                    ],
                ],
            ],
        ];

        $res1 = $this->actingAs($cashier)->postJson('/pos/sync-offline', $payload)->assertOk();
        $res1->assertJsonPath('summary.synced', 1)
            ->assertJsonPath('results.0.status', 'synced');

        $this->assertSame(3, $p1->fresh()->stock);
        $this->assertDatabaseHas('transactions', [
            'invoice_code' => 'OFF-20261216-ABCD',
            'sync_source' => 'OFFLINE_SYNC',
            'status' => 'COMPLETED',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $p1->id,
            'type' => 'OUT',
            'qty' => -3,
            'reference_code' => 'OFF-20261216-ABCD',
        ]);

        // 2. Idempotensi: kirim ulang invoice_code yang sama -> skipped, stok tetap 3
        $res2 = $this->actingAs($cashier)->postJson('/pos/sync-offline', $payload)->assertOk();
        $res2->assertJsonPath('summary.skipped', 1)
            ->assertJsonPath('results.0.status', 'skipped');
        $this->assertSame(3, $p1->fresh()->stock);
        $this->assertSame(1, Transaction::where('invoice_code', 'OFF-20261216-ABCD')->count());

        // 3. Batch campuran: 1 skipped + 1 kasbon valid (2 pcs -> sisa stok 1) + 1 gagal stok tidak cukup (minta 5 pcs)
        $res3 = $this->actingAs($cashier)->postJson('/pos/sync-offline', [
            'transactions' => [
                $payload['transactions'][0],
                [
                    'invoice_code' => 'OFF-20261216-KBN1',
                    'shift_id' => $shift->id,
                    'payment_method' => 'KASBON',
                    'customer_name' => 'Bu Dewi',
                    'paid_amount' => 10000,
                    'items' => [['product_id' => $p1->id, 'qty' => 2]],
                ],
                [
                    'invoice_code' => 'OFF-20261216-FAIL',
                    'shift_id' => $shift->id,
                    'payment_method' => 'TUNAI',
                    'paid_amount' => 100000,
                    'items' => [['product_id' => $p1->id, 'qty' => 5]],
                ],
            ],
        ])->assertOk();

        $res3->assertJsonPath('summary.skipped', 1)
            ->assertJsonPath('summary.synced', 1)
            ->assertJsonPath('summary.failed', 1);

        $this->assertSame(1, $p1->fresh()->stock);
        $this->assertDatabaseMissing('transactions', ['invoice_code' => 'OFF-20261216-FAIL']);
        $this->assertDatabaseHas('transactions', ['invoice_code' => 'OFF-20261216-KBN1', 'payment_status' => 'BELUM_LUNAS']);
        $this->assertSame(2, StockMovement::where('type', 'OUT')->count());
    }
}
