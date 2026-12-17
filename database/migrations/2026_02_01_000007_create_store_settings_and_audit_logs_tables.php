<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->default('Toko Kasira UMKM');
            $table->string('address', 255)->default('Jl. Merdeka No. 12, Kota Nusantara');
            $table->string('phone', 40)->default('0812-3456-7890');
            $table->string('receipt_footer', 255)->default('Terima kasih sudah berbelanja di toko kami.');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('cashier_discount_limit', 5, 2)->default(0);
            $table->unsignedInteger('offline_max_hours')->default(24);
            $table->unsignedInteger('offline_max_queue')->default(200);
            $table->boolean('offline_qris_enabled')->default(false);
            $table->unsignedSmallInteger('receipt_width')->default(58);
            $table->unsignedSmallInteger('idle_lock_minutes')->default(15);
            $table->timestamps();
        });

        // Impor pengaturan lama dari storage/app/store_settings.json bila tersedia
        $legacy = [
            'store_name' => 'Toko Kasira UMKM',
            'store_address' => 'Jl. Merdeka No. 12, Kota Nusantara',
            'store_phone' => '0812-3456-7890',
            'receipt_footer' => 'Terima kasih sudah berbelanja di toko kami.',
        ];
        $jsonPath = storage_path('app/store_settings.json');
        if (is_file($jsonPath)) {
            $decoded = json_decode((string) file_get_contents($jsonPath), true);
            if (is_array($decoded)) {
                $legacy = array_merge($legacy, array_intersect_key($decoded, $legacy));
            }
        }

        DB::table('store_settings')->insert([
            'name' => $legacy['store_name'],
            'address' => $legacy['store_address'],
            'phone' => $legacy['store_phone'],
            'receipt_footer' => $legacy['receipt_footer'],
            'timezone' => 'Asia/Jakarta',
            'tax_rate' => 0,
            'cashier_discount_limit' => 0,
            'offline_max_hours' => 24,
            'offline_max_queue' => 200,
            'offline_qris_enabled' => false,
            'receipt_width' => 58,
            'idle_lock_minutes' => 15,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('devices')->restrictOnDelete();
            $table->string('action', 80);
            $table->string('entity_type', 80);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('store_settings');
    }
};
