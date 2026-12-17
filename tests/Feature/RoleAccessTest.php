<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_cannot_access_owner_only_user_and_settings_endpoints(): void
    {
        $cashier = User::factory()->cashier()->create();
        $owner = User::factory()->owner()->create();

        $this->actingAs($cashier)->get('/pengguna')->assertForbidden();
        $this->actingAs($cashier)->post('/pengguna', [
            'name' => 'Kasir Baru',
            'email' => 'baru@kasira.test',
            'password' => 'password',
            'role' => 'cashier',
        ])->assertForbidden();

        $this->actingAs($cashier)->put('/pengaturan', [
            'store_name' => 'Toko Diretas',
            'store_address' => 'Alamat',
            'store_phone' => '0812',
            'receipt_footer' => 'Footer',
        ])->assertForbidden();

        $this->actingAs($cashier)->get('/pengaturan')->assertOk();

        $this->actingAs($owner)->get('/pengguna')->assertOk();
        $this->actingAs($owner)->post('/pengguna', [
            'name' => 'Kasir Dua',
            'email' => 'kasir2@kasira.test',
            'password' => 'password',
            'role' => 'cashier',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'kasir2@kasira.test', 'role' => 'cashier']);
    }
}
