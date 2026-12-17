<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pin_hash')->nullable()->after('role');
            $table->boolean('is_active')->default(true)->after('pin_hash');
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_code', 40)->unique();
            $table->string('name', 120);
            $table->string('token_hash', 64)->nullable();
            $table->unsignedBigInteger('last_seq')->default(0);
            $table->string('last_hash', 64)->nullable();
            $table->dateTime('last_sync_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });

        // Buat perangkat kasir utama bawaan untuk data eksisting
        DB::table('devices')->insert([
            'device_code' => 'DEV-01',
            'name' => 'Kasir Utama',
            'token_hash' => hash('sha256', Str::random(32)),
            'last_seq' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pin_hash', 'is_active']);
        });
    }
};
