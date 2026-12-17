<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Stage2CoreTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_rate_limit_inactive_user_revoked_device_and_idle_unlock(): void
    {
        $owner = User::factory()->owner()->create([
            'email' => 'owner@stage2.test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);

        $inactiveCashier = User::factory()->cashier()->create([
            'email' => 'nonaktif@stage2.test',
            'password' => Hash::make('secret123'),
            'is_active' => false,
        ]);

        $revokedDevice = Device::create([
            'device_code' => 'DEV-REV',
            'name' => 'Tablet Dicabut',
            'token_hash' => hash('sha256', Str::random(32)),
            'revoked_at' => now(),
        ]);

        // Saat hanya ada 1 perangkat (DEV-01), halaman login tidak menampilkan dropdown pilih perangkat
        $this->get('/login')->assertOk()->assertDontSee('<select id="device_code"', false);

        // 1. Akun nonaktif ditolak login
        $this->post('/login', [
            'email' => 'nonaktif@stage2.test',
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // 2. Perangkat dicabut ditolak login
        $this->post('/login', [
            'email' => 'owner@stage2.test',
            'password' => 'secret123',
            'device_code' => $revokedDevice->device_code,
        ])->assertSessionHasErrors('device_code');
        $this->assertGuest();

        // 3. Rate limit 5x percobaan gagal per menit
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'rate@stage2.test',
                'password' => 'salah',
            ])->assertSessionHasErrors('email');
        }
        $res6 = $this->post('/login', [
            'email' => 'rate@stage2.test',
            'password' => 'salah',
        ]);
        $res6->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));

        // 4. Owner terakhir aktif tidak boleh dinonaktifkan (FR-01.4)
        $this->actingAs($owner)
            ->patch(route('users.toggle', $owner))
            ->assertSessionHas('error');
        $this->assertTrue($owner->fresh()->is_active);

        // 5. Idle lockscreen unlock (FR-01.5)
        $this->actingAs($owner)
            ->postJson('/lock/unlock', ['password' => 'salah'])
            ->assertStatus(422);

        $this->actingAs($owner)
            ->postJson('/lock/unlock', ['password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('unlocked', true);
    }

    public function test_shift_blind_count_handover_device_lock_and_offline_block_ac11_ac14(): void
    {
        $owner = User::factory()->owner()->create();
        $cashierA = User::factory()->cashier()->create(['name' => 'Kasir Pagi']);
        $cashierB = User::factory()->cashier()->create(['name' => 'Kasir Sore']);
        $device = Device::firstOrCreate(['device_code' => 'DEV-01'], [
            'name' => 'Kasir Utama',
            'token_hash' => hash('sha256', Str::random(32)),
        ]);

        // Kasir A buka shift di DEV-01 dengan modal awal Rp200.000
        $this->actingAs($cashierA)
            ->withSession(['device_code' => 'DEV-01'])
            ->postJson('/shift/buka', ['opening_cash' => 200000])
            ->assertCreated();

        // AC-11: Kasir B ditolak membuka shift di perangkat yang sama saat shift A masih OPEN
        $this->actingAs($cashierB)
            ->withSession(['device_code' => 'DEV-01'])
            ->postJson('/shift/buka', ['opening_cash' => 200000])
            ->assertStatus(422);

        // Hitung buta: GET /shift/saat-ini tidak membocorkan expected_cash
        $cur = $this->actingAs($cashierA)->getJson('/shift/saat-ini')->assertOk();
        $this->assertArrayNotHasKey('expected_cash', $cur->json('shift'));

        // AC-14: Menutup shift ditolak jika masih ada antrean offline
        $this->actingAs($cashierA)
            ->postJson('/shift/tutup/hitung', [
                'actual_cash' => 200000,
                'cash_deposited' => 50000,
                'offline_queue_count' => 2,
            ])
            ->assertStatus(422);

        // Kasir A menutup shift pas (actual 200.000, setor Owner 50.000 -> closing_float 150.000) & otomatis logout
        $this->actingAs($cashierA)
            ->postJson('/shift/tutup/hitung', [
                'actual_cash' => 200000,
                'cash_deposited' => 50000,
                'offline_queue_count' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('closed', true)
            ->assertJsonPath('logged_out', true)
            ->assertJsonPath('closing_float', 150000);

        $this->assertGuest();

        // Transparansi serah terima: Kasir B menerima info handover closing_float 150.000
        $this->actingAs($cashierB)
            ->withSession(['device_code' => 'DEV-01'])
            ->getJson('/shift/saat-ini')
            ->assertOk()
            ->assertJsonPath('handover.closing_float', 150000)
            ->assertJsonPath('handover.previous_cashier', 'Kasir Pagi');

        // Jika Kasir B ubah modal awal jadi 250.000 tanpa catatan serah terima -> ditolak 422
        $this->actingAs($cashierB)
            ->withSession(['device_code' => 'DEV-01'])
            ->postJson('/shift/buka', ['opening_cash' => 250000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('handover_note');

        // Dengan catatan serah terima -> diterima dan previous_shift_id terhubung
        $openB = $this->actingAs($cashierB)
            ->withSession(['device_code' => 'DEV-01'])
            ->postJson('/shift/buka', [
                'opening_cash' => 250000,
                'handover_note' => 'Tambah modal receh Rp100.000 dari Owner',
            ])
            ->assertCreated();

        $shiftBId = $openB->json('shift.id');
        $this->assertNotNull(CashierShift::find($shiftBId)->previous_shift_id);

        // Owner dapat menutup paksa shift Kasir B (FR-02.8)
        $this->actingAs($owner)
            ->post(route('shifts.force-close', $shiftBId), [
                'difference_note' => 'Kasir lupa menutup shift di akhir hari',
            ])
            ->assertSessionHas('success');

        $shiftB = CashierShift::find($shiftBId);
        $this->assertSame('CLOSED', $shiftB->status);
        $this->assertSame($owner->id, $shiftB->closed_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SHIFT_FORCE_CLOSE',
            'entity_id' => $shiftBId,
        ]);
    }

    public function test_multi_unit_stock_receipt_weighted_moving_average_and_reconcile_ac17(): void
    {
        $owner = User::factory()->owner()->create();
        $cat = Category::create(['name' => 'Minuman', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'sku' => 'AIR-600',
            'name' => 'Air Mineral 600ml',
            'buy_price' => 0,
            'sell_price' => 3000,
            'stock' => 0,
            'min_stock' => 6,
            'unit' => 'botol',
        ]);

        // Tambah satuan kemasan: 1 dus = 24 botol
        $this->actingAs($owner)
            ->post(route('product-units.store', $product), [
                'name' => 'dus',
                'conversion' => 24,
                'sell_price' => 65000,
                'barcode' => '899000111222',
            ])
            ->assertSessionHas('success');

        $dusUnit = ProductUnit::where('product_id', $product->id)->firstOrFail();

        // AC-17: Beli 1 dus Rp22.000 -> stok +24 botol, modal rata-rata = 22000/24 = 916.6667
        $this->actingAs($owner)
            ->post(route('stock-receipts.store'), [
                'reference_no' => 'DO-AC17-01',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'product_unit_id' => $dusUnit->id,
                        'qty' => 1,
                        'bonus_qty' => 0,
                        'line_total' => 22000,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $product->refresh();
        $this->assertSame(24, $product->stock);
        $this->assertEqualsWithDelta(916.6667, (float) $product->buy_price, 0.0002);

        // Buka shift dan jual 1 botol -> stok jadi 23
        $this->actingAs($owner)->postJson('/shift/buka', ['opening_cash' => 100000])->assertCreated();
        $this->actingAs($owner)->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'TUNAI',
            'paid_amount' => 5000,
        ])->assertCreated();

        $this->assertSame(23, $product->fresh()->stock);

        // Jual 1 dus (butuh 24 botol) saat stok 23 -> ditolak 422!
        $this->actingAs($owner)->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'product_unit_id' => $dusUnit->id, 'qty' => 1]],
            'payment_method' => 'TUNAI',
            'paid_amount' => 70000,
        ])->assertStatus(422);

        // Stok masuk kedua: 1 dus (24 botol) Rp24.000 -> stok 47, modal rata-rata bergerak
        $this->actingAs($owner)
            ->post(route('stock-receipts.store'), [
                'reference_no' => 'DO-AC17-02',
                'items' => [
                    [
                        'product_id' => $product->id,
                        'product_unit_id' => $dusUnit->id,
                        'qty' => 1,
                        'bonus_qty' => 0,
                        'line_total' => 24000,
                    ],
                ],
            ])
            ->assertSessionHas('success');

        $product->refresh();
        $expectedAvg = round(((23 * 916.6667) + (24 * 1000.0)) / 47, 4);
        $this->assertSame(47, $product->stock);
        $this->assertEqualsWithDelta($expectedAvg, (float) $product->buy_price, 0.0005);

        // Jual 1 dus (24 botol) -> stok 23
        $this->actingAs($owner)->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'product_unit_id' => $dusUnit->id, 'qty' => 1]],
            'payment_method' => 'TUNAI',
            'paid_amount' => 70000,
        ])->assertCreated();

        $this->assertSame(23, $product->fresh()->stock);

        // Rekonsiliasi stok wajib lulus 100% (FR-03.6)
        $this->artisan('kasira:reconcile-stock')->assertSuccessful();
    }

    public function test_stock_opname_draft_rejects_posting_if_stock_changed_midway(): void
    {
        $owner = User::factory()->owner()->create();
        $cat = Category::create(['name' => 'Snack', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'sku' => 'OPN-01',
            'name' => 'Keripik Kentang',
            'buy_price' => 5000,
            'sell_price' => 8000,
            'stock' => 10,
            'min_stock' => 2,
            'unit' => 'bungkus',
        ]);
        StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $owner->id,
            'type' => 'OPENING',
            'qty' => 10,
            'stock_before' => 0,
            'stock_after' => 10,
            'unit_cost' => 5000,
            'reference_code' => 'INIT',
        ]);

        // 1. Buat draft opname
        $this->actingAs($owner)->post(route('stock-opnames.store'))->assertRedirect();
        $opname = StockOpname::with('items')->latest('id')->firstOrFail();
        $opItem = $opname->items->first();

        // 2. Simpan hasil hitung fisik: 8 bungkus (selisih -2 RUSAK)
        $this->actingAs($owner)->put(route('stock-opnames.update', $opname), [
            'items' => [
                [
                    'id' => $opItem->id,
                    'counted_qty' => 8,
                    'reason' => 'RUSAK',
                    'note' => 'Kemasan sobek',
                ],
            ],
        ])->assertSessionHas('success');

        // 3. Simulasikan mutasi stok baru saat draft belum diposting (stok berkurang 1)
        $product->update(['stock' => 9]);
        StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $owner->id,
            'type' => 'OUT',
            'qty' => -1,
            'stock_before' => 10,
            'stock_after' => 9,
            'unit_cost' => 5000,
            'reference_code' => 'INV-MID',
        ]);

        // 4. Posting harus ditolak dengan pesan "Stok berubah. Hitung ulang." (FR-03.5)
        $this->actingAs($owner)
            ->post(route('stock-opnames.post', $opname))
            ->assertSessionHas('error');
        $this->assertStringContainsString('Stok berubah. Hitung ulang.', session('error'));
        $this->assertSame('DRAFT', $opname->fresh()->status);

        // 5. Segarkan snapshot lalu posting ulang -> berhasil
        $this->actingAs($owner)->post(route('stock-opnames.refresh', $opname))->assertSessionHas('success');
        $this->actingAs($owner)->put(route('stock-opnames.update', $opname), [
            'items' => [
                [
                    'id' => $opItem->id,
                    'counted_qty' => 7,
                    'reason' => 'RUSAK',
                    'note' => 'Hitung ulang pasca transaksi',
                ],
            ],
        ])->assertSessionHas('success');

        $this->actingAs($owner)->post(route('stock-opnames.post', $opname))->assertSessionHas('success');
        $this->assertSame('POSTED', $opname->fresh()->status);
        $this->assertSame(7, $product->fresh()->stock);
        $this->artisan('kasira:reconcile-stock')->assertSuccessful();
    }

    public function test_ac02_price_change_409_ac04_idempotency_qris_unique_ac13_historical_profit_and_ac15_void_closed_shift(): void
    {
        $owner = User::factory()->owner()->create();
        $cat = Category::create(['name' => 'Sembako', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'sku' => 'SMB-T2',
            'name' => 'Gula Pasir 1kg',
            'buy_price' => 10000,
            'sell_price' => 15000,
            'stock' => 20,
            'min_stock' => 5,
            'unit' => 'kg',
        ]);

        $this->actingAs($owner)->postJson('/shift/buka', ['opening_cash' => 100000])->assertCreated();

        // AC-02: expected_unit_price tidak cocok harga server -> 409 PRICE_CHANGED
        $this->actingAs($owner)->postJson('/pos/checkout', [
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'expected_unit_price' => 12000],
            ],
            'payment_method' => 'TUNAI',
            'paid_amount' => 30000,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'PRICE_CHANGED')
            ->assertJsonPath('changes.0.new_price', 15000);
        $this->assertSame(20, $product->fresh()->stock);

        // AC-04: Idempotensi client_uuid -> kirim 2x dengan UUID sama hanya membuat 1 transaksi & 1 kali potong stok
        $uuid = (string) Str::uuid();
        $payload = [
            'client_uuid' => $uuid,
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'expected_unit_price' => 15000],
            ],
            'payment_method' => 'TUNAI',
            'paid_amount' => 50000,
        ];

        $res1 = $this->actingAs($owner)->postJson('/pos/checkout', $payload)->assertCreated();
        $res2 = $this->actingAs($owner)->postJson('/pos/checkout', $payload)->assertCreated();

        $this->assertSame($res1->json('receipt.invoice_code'), $res2->json('receipt.invoice_code'));
        $this->assertSame(18, $product->fresh()->stock);
        $this->assertSame(1, Transaction::where('client_uuid', $uuid)->count());
        $this->assertSame(1, Payment::where('purpose', 'SALE')->count());

        $txId = $res1->json('receipt.id');

        // QRIS unique reference_no mencegah duplikasi bukti bayar
        $this->actingAs($owner)->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'QRIS',
            'qris_reference_no' => 'QRIS-UNIK-001',
        ])->assertCreated();

        $this->actingAs($owner)->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'QRIS',
            'qris_reference_no' => 'QRIS-UNIK-001',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('qris_reference_no');

        // AC-13: Ubah buy_price produk setelah transaksi -> laporan historis tetap pakai snapshot modal Rp10.000!
        // Total terjual: 3 kg x Rp15.000 = Rp45.000, HPP historis = 3 x Rp10.000 = Rp30.000, Laba = Rp15.000
        $product->update(['buy_price' => 14000]);

        $this->actingAs($owner)
            ->get('/laporan?date_from=' . now()->toDateString() . '&date_to=' . now()->toDateString())
            ->assertOk()
            ->assertSee('Rp45.000')
            ->assertSee('Rp30.000')
            ->assertSee('Rp15.000');

        // AC-15: Tutup shift lalu coba VOID transaksi dari shift yang sudah tutup -> ditolak!
        $this->actingAs($owner)->postJson('/shift/tutup/hitung', [
            'actual_cash' => 130000, // modal 100.000 + tunai 30.000 (QRIS 15.000 tidak masuk kas laci)
            'cash_deposited' => 0,
        ])->assertOk()->assertJsonPath('closed', true);

        $this->actingAs($owner)
            ->post(route('history.void', $txId), ['void_reason' => 'Uji AC-15'])
            ->assertSessionHas('error');

        $this->assertSame('COMPLETED', Transaction::find($txId)->status);
    }
}
