<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthShiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_logout_with_valid_credentials(): void
    {
        $cashier = User::factory()->cashier()->create([
            'email' => 'kasir@toko.test',
            'password' => Hash::make('rahasia123'),
        ]);

        $this->post('/login', [
            'email' => 'kasir@toko.test',
            'password' => 'salah',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->post('/login', [
            'email' => 'kasir@toko.test',
            'password' => 'rahasia123',
        ])->assertRedirect(route('pos.index'));

        $this->assertAuthenticatedAs($cashier);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_cashier_can_open_and_close_shift_with_expected_cash_calculation(): void
    {
        $cashier = User::factory()->cashier()->create();

        $this->actingAs($cashier)
            ->post('/shift/buka', ['opening_cash' => -1000])
            ->assertSessionHasErrors('opening_cash');

        $this->actingAs($cashier)
            ->post('/shift/buka', ['opening_cash' => 150000])
            ->assertSessionHasNoErrors();

        $shift = CashierShift::where('user_id', $cashier->id)->where('status', 'OPEN')->firstOrFail();
        $this->assertEquals(150000, (float) $shift->opening_cash);

        // Penjualan tunai COMPLETED + QRIS COMPLETED (QRIS tidak masuk kas laci)
        Transaction::create([
            'invoice_code' => 'INV-SHIFT-001',
            'user_id' => $cashier->id,
            'shift_id' => $shift->id,
            'payment_method' => 'TUNAI',
            'payment_status' => 'LUNAS',
            'subtotal' => 45000,
            'discount_amount' => 0,
            'total_amount' => 45000,
            'paid_amount' => 50000,
            'change_amount' => 5000,
            'sync_source' => 'ONLINE',
            'status' => 'COMPLETED',
            'transacted_at' => now(),
        ]);

        Transaction::create([
            'invoice_code' => 'INV-SHIFT-002',
            'user_id' => $cashier->id,
            'shift_id' => $shift->id,
            'payment_method' => 'QRIS',
            'payment_status' => 'LUNAS',
            'subtotal' => 30000,
            'discount_amount' => 0,
            'total_amount' => 30000,
            'paid_amount' => 30000,
            'change_amount' => 0,
            'sync_source' => 'ONLINE',
            'status' => 'COMPLETED',
            'transacted_at' => now(),
        ]);

        // Langkah 1: Hitung buta wajib tidak menampilkan expected_cash saat shift OPEN
        $currentRes = $this->actingAs($cashier)->getJson('/shift/saat-ini')->assertOk();
        $this->assertArrayNotHasKey('expected_cash', $currentRes->json('shift'));

        // Menutup shift dengan selisih tanpa catatan ditolak 422 (FR-02.6)
        $this->actingAs($cashier)
            ->postJson('/shift/tutup', ['actual_cash' => 190000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('difference_note');

        // Melengkapi catatan selisih menutup shift dengan nilai actual_cash yang sudah terkunci
        $response = $this->actingAs($cashier)
            ->postJson('/shift/tutup', ['difference_note' => 'Uang receh selisih Rp5.000']);

        $response->assertOk()
            ->assertJsonPath('difference', -5000)
            ->assertJsonPath('logged_out', true);

        $this->assertGuest();

        $shift->refresh();
        $this->assertSame('CLOSED', $shift->status);
        $this->assertEquals(195000, (float) $shift->expected_cash);
        $this->assertEquals(190000, (float) $shift->actual_cash);
    }
}
