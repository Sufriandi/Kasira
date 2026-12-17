<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('barcode', 64)->nullable()->unique()->after('sku');
            $table->decimal('buy_price', 15, 4)->change();
            $table->index('name');
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('name', 50);
            $table->unsignedInteger('conversion');
            $table->decimal('sell_price', 15, 0);
            $table->string('barcode', 64)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'name']);
        });

        Schema::create('price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('buy_price', 15, 4);
            $table->decimal('sell_price', 15, 0);
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('effective_at');
            $table->timestamps();

            $table->index(['product_id', 'effective_at']);
        });

        // Catat riwayat harga awal untuk produk eksisting bila ada owner
        $ownerId = DB::table('users')->where('role', 'owner')->value('id') ?? DB::table('users')->value('id');
        if ($ownerId) {
            $now = now();
            foreach (DB::table('products')->get() as $p) {
                DB::table('price_histories')->insert([
                    'product_id' => $p->id,
                    'buy_price' => $p->buy_price,
                    'sell_price' => (int) round((float) $p->sell_price),
                    'changed_by' => $ownerId,
                    'effective_at' => $p->created_at ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_histories');
        Schema::dropIfExists('product_units');

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropUnique(['barcode']);
            $table->dropColumn('barcode');
            $table->decimal('buy_price', 15, 2)->change();
        });
    }
};
