<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE stock_movements MODIFY COLUMN type ENUM('OPENING','IN','OUT','ADJUSTMENT','VOID_IN') NOT NULL");

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->integer('stock_before')->default(0)->after('qty');
            $table->integer('stock_after')->default(0)->after('stock_before');
            $table->decimal('unit_cost', 15, 4)->default(0)->after('stock_after');
            $table->string('reference_type', 60)->nullable()->after('reference_code');
            $table->unsignedBigInteger('reference_id')->nullable()->after('reference_type');
        });

        // Normalisasi mutasi lama: OUT bertanda negatif, backfill stock_before/stock_after/unit_cost
        $products = DB::table('products')->get()->keyBy('id');
        foreach ($products as $pid => $prod) {
            $movements = DB::table('stock_movements')->where('product_id', $pid)->orderBy('id')->get();
            $running = 0;

            foreach ($movements as $m) {
                $signedQty = (int) $m->qty;
                if ($m->type === 'OUT' && $signedQty > 0) {
                    $signedQty = -$signedQty;
                }
                $newType = $m->type;
                if ($m->type === 'IN' && $m->reference_code === 'INIT-SEED') {
                    $newType = 'OPENING';
                } elseif ($m->type === 'IN' && str_contains((string) $m->note, 'VOID')) {
                    $newType = 'VOID_IN';
                }

                $before = $running;
                $after = $running + $signedQty;
                $running = $after;

                DB::table('stock_movements')->where('id', $m->id)->update([
                    'type' => $newType,
                    'qty' => $signedQty,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'unit_cost' => (float) $prod->buy_price,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Kembalikan qty OUT ke positif dan tipe ke 3 enum awal
        DB::table('stock_movements')->where('type', 'OUT')->where('qty', '<', 0)->update([
            'qty' => DB::raw('ABS(qty)'),
        ]);
        DB::table('stock_movements')->whereIn('type', ['OPENING', 'VOID_IN'])->update(['type' => 'IN']);

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn(['stock_before', 'stock_after', 'unit_cost', 'reference_type', 'reference_id']);
        });

        DB::statement("ALTER TABLE stock_movements MODIFY COLUMN type ENUM('IN','OUT','ADJUSTMENT') NOT NULL");
    }
};
