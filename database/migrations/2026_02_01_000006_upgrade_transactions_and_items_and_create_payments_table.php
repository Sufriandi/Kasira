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
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('client_uuid', 36)->nullable()->unique()->after('id');
            $table->string('payload_hash', 64)->nullable()->after('client_uuid');
            $table->foreignId('device_id')->nullable()->after('shift_id')->constrained('devices')->restrictOnDelete();
            $table->unsignedBigInteger('device_seq')->nullable()->after('device_id');
            $table->string('discount_reason', 255)->nullable()->after('discount_amount');
            $table->decimal('tax_amount', 15, 0)->default(0)->after('discount_reason');
            $table->date('due_date')->nullable()->after('change_amount');
            $table->json('flags')->nullable()->after('status');
            $table->foreignId('approved_by')->nullable()->after('flags')->constrained('users')->restrictOnDelete();
            $table->foreignId('voided_by')->nullable()->after('approved_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('voided_at')->nullable()->after('voided_by');
            $table->string('void_reason', 255)->nullable()->after('voided_at');
            $table->dateTime('client_transacted_at')->nullable()->after('transacted_at');
            $table->dateTime('synced_at')->nullable()->after('client_transacted_at');

            $table->unique(['device_id', 'device_seq']);
        });

        $defaultDeviceId = DB::table('devices')->where('device_code', 'DEV-01')->value('id');
        foreach (DB::table('transactions')->get() as $tx) {
            DB::table('transactions')->where('id', $tx->id)->update([
                'client_uuid' => (string) Str::uuid(),
                'device_id' => $defaultDeviceId,
                'synced_at' => $tx->sync_source === 'OFFLINE_SYNC' ? $tx->created_at : null,
            ]);
        }

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->string('product_name', 150)->default('')->after('product_id');
            $table->string('sku', 50)->default('')->after('product_name');
            $table->string('unit_name', 50)->default('pcs')->after('sku');
            $table->unsignedInteger('conversion')->default(1)->after('unit_name');
            $table->unsignedInteger('base_qty')->default(1)->after('qty');
            $table->decimal('unit_cost', 15, 4)->default(0)->after('unit_price');
        });

        // Backfill salinan nama/sku/satuan/modal pada transaction_items lama (AC-13)
        $products = DB::table('products')->get()->keyBy('id');
        foreach (DB::table('transaction_items')->get() as $item) {
            $prod = $products->get($item->product_id);
            DB::table('transaction_items')->where('id', $item->id)->update([
                'product_name' => $prod?->name ?? 'Produk',
                'sku' => $prod?->sku ?? '',
                'unit_name' => $prod?->unit ?? 'pcs',
                'conversion' => 1,
                'base_qty' => (int) $item->qty,
                'unit_cost' => $prod ? (float) $prod->buy_price : 0,
            ]);
        }

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('client_uuid', 36)->unique();
            $table->foreignId('transaction_id')->constrained('transactions')->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('cashier_shifts')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('direction', ['IN', 'OUT'])->default('IN');
            $table->enum('purpose', ['SALE', 'DP', 'INSTALLMENT', 'REFUND', 'REVERSAL']);
            $table->enum('method', ['TUNAI', 'QRIS']);
            $table->decimal('amount', 15, 0);
            $table->string('reference_no', 100)->nullable()->unique();
            $table->enum('verification_status', ['PENDING', 'VERIFIED', 'NOT_RECEIVED'])->nullable();
            $table->dateTime('paid_at');
            $table->foreignId('reversal_of')->nullable()->constrained('payments')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['shift_id', 'direction', 'method']);
            $table->index(['transaction_id', 'direction']);
        });

        // 1. Pindahkan seluruh isi kasbon_payments -> payments & cocokkan jumlah serta total nominalnya
        $oldKasbonRows = DB::table('kasbon_payments')->orderBy('id')->get();
        $oldCount = $oldKasbonRows->count();
        $oldSum = 0;

        foreach ($oldKasbonRows as $kp) {
            $tx = DB::table('transactions')->where('id', $kp->transaction_id)->first();
            $amt = (int) round((float) $kp->amount);
            $oldSum += $amt;
            $purpose = str_contains(strtolower((string) $kp->note), 'dp') ? 'DP' : 'INSTALLMENT';

            DB::table('payments')->insert([
                'client_uuid' => (string) Str::uuid(),
                'transaction_id' => $kp->transaction_id,
                'shift_id' => $tx?->shift_id,
                'user_id' => $kp->user_id,
                'direction' => 'IN',
                'purpose' => $purpose,
                'method' => 'TUNAI',
                'amount' => $amt,
                'reference_no' => null,
                'verification_status' => null,
                'paid_at' => $kp->paid_at,
                'note' => $kp->note,
                'created_at' => $kp->created_at ?? now(),
                'updated_at' => $kp->updated_at ?? now(),
            ]);
        }

        $migratedCount = DB::table('payments')->whereIn('purpose', ['DP', 'INSTALLMENT'])->count();
        $migratedSum = (int) round((float) DB::table('payments')->whereIn('purpose', ['DP', 'INSTALLMENT'])->sum('amount'));

        if ($migratedCount !== $oldCount || $migratedSum !== $oldSum) {
            throw new \RuntimeException("Verifikasi migrasi kasbon_payments -> payments gagal (lama: {$oldCount}/{$oldSum}, baru: {$migratedCount}/{$migratedSum}).");
        }

        // 2. Backfill pembayaran SALE untuk transaksi non-KASBON COMPLETED eksisting
        $nonKasbonTxs = DB::table('transactions')
            ->where('status', 'COMPLETED')
            ->whereIn('payment_method', ['TUNAI', 'QRIS'])
            ->where('total_amount', '>', 0)
            ->get();

        foreach ($nonKasbonTxs as $tx) {
            DB::table('payments')->insert([
                'client_uuid' => (string) Str::uuid(),
                'transaction_id' => $tx->id,
                'shift_id' => $tx->shift_id,
                'user_id' => $tx->user_id,
                'direction' => 'IN',
                'purpose' => 'SALE',
                'method' => $tx->payment_method,
                'amount' => (int) round((float) $tx->total_amount),
                'reference_no' => null,
                'verification_status' => $tx->payment_method === 'QRIS' ? 'VERIFIED' : null,
                'paid_at' => $tx->transacted_at,
                'note' => 'Migrasi pembayaran penjualan eksisting',
                'created_at' => $tx->created_at ?? now(),
                'updated_at' => $tx->updated_at ?? now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn(['product_name', 'sku', 'unit_name', 'conversion', 'base_qty', 'unit_cost']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['device_id', 'device_seq']);
            $table->dropUnique(['client_uuid']);
            $table->dropForeign(['device_id']);
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['voided_by']);
            $table->dropColumn([
                'client_uuid',
                'payload_hash',
                'device_id',
                'device_seq',
                'discount_reason',
                'tax_amount',
                'due_date',
                'flags',
                'approved_by',
                'voided_by',
                'voided_at',
                'void_reason',
                'client_transacted_at',
                'synced_at',
            ]);
        });
    }
};
