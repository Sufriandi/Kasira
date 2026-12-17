<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptAndKasbonTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_and_owner_can_reprint_receipt_and_record_kasbon_installments(): void
    {
        $cashier = User::factory()->cashier()->create(['name' => 'Kasir Uji']);

        $kasbon = Transaction::create([
            'invoice_code' => 'INV-KBN-001',
            'user_id' => $cashier->id,
            'customer_name' => 'Ibu Tini',
            'payment_method' => 'KASBON',
            'payment_status' => 'BELUM_LUNAS',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'total_amount' => 50000,
            'paid_amount' => 10000,
            'change_amount' => 0,
            'sync_source' => 'ONLINE',
            'status' => 'COMPLETED',
            'transacted_at' => now(),
        ]);

        // Cetak ulang struk (FR-05.2)
        $this->actingAs($cashier)
            ->get(route('history.receipt', $kasbon))
            ->assertOk()
            ->assertSee('INV-KBN-001')
            ->assertSee('Ibu Tini')
            ->assertSee('BELUM LUNAS');

        // Daftar kasbon (FR-06.1)
        $this->actingAs($cashier)
            ->get(route('kasbon.index'))
            ->assertOk()
            ->assertSee('Ibu Tini')
            ->assertSee('Rp40.000');

        // Tolak nominal <= 0 dan nominal melebihi sisa utang
        $this->actingAs($cashier)
            ->post(route('kasbon.pay', $kasbon), ['amount' => 0])
            ->assertSessionHasErrors('amount');

        $this->actingAs($cashier)
            ->post(route('kasbon.pay', $kasbon), ['amount' => 45000])
            ->assertSessionHas('error');

        // Cicilan parsial Rp 25.000 -> tetap BELUM_LUNAS (sisa 15.000)
        $this->actingAs($cashier)
            ->post(route('kasbon.pay', $kasbon), ['amount' => 25000, 'note' => 'Cicilan 1'])
            ->assertSessionHas('success');

        $kasbon->refresh();
        $this->assertEquals(35000, (float) $kasbon->paid_amount);
        $this->assertSame('BELUM_LUNAS', $kasbon->payment_status);

        // Pelunasan Rp 15.000 -> otomatis LUNAS
        $this->actingAs($cashier)
            ->post(route('kasbon.pay', $kasbon), ['amount' => 15000, 'note' => 'Pelunasan'])
            ->assertSessionHas('success');

        $kasbon->refresh();
        $this->assertEquals(50000, (float) $kasbon->paid_amount);
        $this->assertSame('LUNAS', $kasbon->payment_status);
        $this->assertSame(2, Payment::where('transaction_id', $kasbon->id)->where('purpose', 'INSTALLMENT')->count());

        // Tolak bayar transaksi yang sudah LUNAS
        $this->actingAs($cashier)
            ->post(route('kasbon.pay', $kasbon), ['amount' => 1000])
            ->assertSessionHas('error');
    }
}
