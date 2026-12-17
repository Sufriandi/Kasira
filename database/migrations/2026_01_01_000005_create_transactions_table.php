<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_code')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('cashier_shifts')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->enum('payment_method', ['TUNAI', 'QRIS', 'KASBON']);
            $table->enum('payment_status', ['LUNAS', 'BELUM_LUNAS']);
            $table->decimal('subtotal', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->decimal('paid_amount', 15, 2);
            $table->decimal('change_amount', 15, 2)->default(0);
            $table->enum('sync_source', ['ONLINE', 'OFFLINE_SYNC'])->default('ONLINE');
            $table->enum('status', ['COMPLETED', 'VOID'])->default('COMPLETED');
            $table->dateTime('transacted_at');
            $table->timestamps();

            $table->index(['transacted_at', 'status']);
            $table->index(['payment_status', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
