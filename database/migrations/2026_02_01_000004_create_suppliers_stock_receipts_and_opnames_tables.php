<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->string('reference_no', 80);
            $table->dateTime('received_at');
            $table->decimal('shipping_cost', 15, 0)->default(0);
            $table->decimal('supplier_discount', 15, 0)->default(0);
            $table->decimal('total_cost', 15, 0)->default(0);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reversal_of')->nullable()->constrained('stock_receipts')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_receipt_id')->constrained('stock_receipts')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('unit_name', 50);
            $table->unsignedInteger('conversion')->default(1);
            $table->unsignedInteger('qty');
            $table->unsignedInteger('bonus_qty')->default(0);
            $table->decimal('line_total', 15, 0);
            $table->unsignedInteger('base_qty');
            $table->decimal('unit_cost', 15, 4);
            $table->timestamps();
        });

        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->enum('status', ['DRAFT', 'POSTED'])->default('DRAFT');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('posted_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained('stock_opnames')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->integer('system_qty');
            $table->integer('counted_qty');
            $table->integer('diff_qty');
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->enum('reason', ['RUSAK', 'HILANG', 'KEDALUWARSA', 'SALAH_CATAT', 'LAINNYA'])->default('LAINNYA');
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('last_movement_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_receipt_items');
        Schema::dropIfExists('stock_receipts');
        Schema::dropIfExists('suppliers');
    }
};
