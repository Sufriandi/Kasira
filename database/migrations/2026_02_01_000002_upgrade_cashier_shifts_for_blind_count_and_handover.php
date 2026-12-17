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
        Schema::table('cashier_shifts', function (Blueprint $table) {
            $table->foreignId('device_id')->nullable()->after('user_id')->constrained('devices')->restrictOnDelete();
            $table->decimal('cash_difference', 15, 0)->nullable()->after('actual_cash');
            $table->string('difference_note', 255)->nullable()->after('cash_difference');
            $table->decimal('cash_deposited', 15, 0)->default(0)->after('difference_note');
            $table->decimal('closing_float', 15, 0)->nullable()->after('cash_deposited');
            $table->string('handover_note', 255)->nullable()->after('closing_float');
            $table->foreignId('previous_shift_id')->nullable()->after('handover_note')->constrained('cashier_shifts')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->after('status')->constrained('users')->restrictOnDelete();
            // Penjaga integritas DB (FR-02.2): 1 shift OPEN per user & per perangkat
            $table->unsignedBigInteger('open_user_id')->nullable()->unique()->after('closed_by');
            $table->unsignedBigInteger('open_device_id')->nullable()->unique()->after('open_user_id');
        });

        $defaultDeviceId = DB::table('devices')->where('device_code', 'DEV-01')->value('id');
        if (! $defaultDeviceId) {
            $defaultDeviceId = DB::table('devices')->insertGetId([
                'device_code' => 'DEV-01',
                'name' => 'Kasir Utama',
                'token_hash' => hash('sha256', Str::random(32)),
                'last_seq' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Backfill shift eksisting tanpa kehilangan data
        $shifts = DB::table('cashier_shifts')->orderBy('id')->get();
        $usedOpenUsers = [];
        $usedOpenDevices = [];
        $extraDeviceCounter = 2;

        foreach ($shifts as $shift) {
            $assignedDeviceId = $defaultDeviceId;
            $openUserId = null;
            $openDeviceId = null;

            if ($shift->status === 'OPEN') {
                if (in_array($assignedDeviceId, $usedOpenDevices, true)) {
                    $code = 'DEV-' . str_pad((string) $extraDeviceCounter, 2, '0', STR_PAD_LEFT);
                    $extraDeviceCounter++;
                    $assignedDeviceId = DB::table('devices')->insertGetId([
                        'device_code' => $code,
                        'name' => 'Kasir ' . ($extraDeviceCounter - 1),
                        'token_hash' => hash('sha256', Str::random(32)),
                        'last_seq' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if (! in_array($shift->user_id, $usedOpenUsers, true)) {
                    $openUserId = $shift->user_id;
                    $openDeviceId = $assignedDeviceId;
                    $usedOpenUsers[] = $shift->user_id;
                    $usedOpenDevices[] = $assignedDeviceId;
                }
            }

            $diff = ($shift->status === 'CLOSED' && $shift->actual_cash !== null)
                ? (int) round((float) $shift->actual_cash - (float) $shift->expected_cash)
                : null;
            $closingFloat = ($shift->status === 'CLOSED' && $shift->actual_cash !== null)
                ? (int) round((float) $shift->actual_cash)
                : null;

            DB::table('cashier_shifts')->where('id', $shift->id)->update([
                'device_id' => $assignedDeviceId,
                'cash_difference' => $diff,
                'closing_float' => $closingFloat,
                'closed_by' => $shift->status === 'CLOSED' ? $shift->user_id : null,
                'open_user_id' => $openUserId,
                'open_device_id' => $openDeviceId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table) {
            $table->dropUnique(['open_user_id']);
            $table->dropUnique(['open_device_id']);
            $table->dropForeign(['device_id']);
            $table->dropForeign(['previous_shift_id']);
            $table->dropForeign(['closed_by']);
            $table->dropColumn([
                'device_id',
                'cash_difference',
                'difference_note',
                'cash_deposited',
                'closing_float',
                'handover_note',
                'previous_shift_id',
                'closed_by',
                'open_user_id',
                'open_device_id',
            ]);
        });
    }
};
