<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class CashierShift extends Model
{
    protected $fillable = [
        'user_id',
        'device_id',
        'opened_at',
        'closed_at',
        'opening_cash',
        'expected_cash',
        'actual_cash',
        'cash_difference',
        'difference_note',
        'cash_deposited',
        'closing_float',
        'handover_note',
        'previous_shift_id',
        'status',
        'closed_by',
        'open_user_id',
        'open_device_id',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'decimal:0',
            'expected_cash' => 'decimal:0',
            'actual_cash' => 'decimal:0',
            'cash_difference' => 'decimal:0',
            'cash_deposited' => 'decimal:0',
            'closing_float' => 'decimal:0',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function previousShift(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_shift_id');
    }

    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'shift_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'shift_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'OPEN';
    }

    /**
     * Hitung kas ekspektasi sesuai FR-02.4:
     * opening_cash + pembayaran TUNAI masuk (SALE, DP, INSTALLMENT) - refund/reversal TUNAI keluar
     * (+ kas masuk - kas keluar - pengeluaran tunai laci saat tabel Tahap 3 hadir).
     *
     * @return array{opening_cash:int,cash_sales:int,kasbon_cash:int,cash_refunds:int,cash_in:int,cash_out:int,expected_cash:int}
     */
    public function cashSummary(): array
    {
        $openingCash = (int) round((float) $this->opening_cash);

        // Sumber kebenaran: tabel payments (PRD §4 & FR-02.4)
        $cashSales = (int) round((float) $this->payments()
            ->where('direction', 'IN')
            ->where('method', 'TUNAI')
            ->where('purpose', 'SALE')
            ->sum('amount'));

        $kasbonCash = (int) round((float) $this->payments()
            ->where('direction', 'IN')
            ->where('method', 'TUNAI')
            ->whereIn('purpose', ['DP', 'INSTALLMENT'])
            ->sum('amount'));

        $cashRefunds = (int) round((float) $this->payments()
            ->where('direction', 'OUT')
            ->where('method', 'TUNAI')
            ->whereIn('purpose', ['REFUND', 'REVERSAL'])
            ->sum('amount'));

        // Fallback untuk tes legacy yang langsung create Transaction tanpa Payment
        if ($cashSales === 0 && $this->transactions()->where('status', 'COMPLETED')->where('payment_method', 'TUNAI')->exists()) {
            $hasAnyPayment = $this->payments()->where('purpose', 'SALE')->exists();
            if (! $hasAnyPayment) {
                $cashSales = (int) round((float) $this->transactions()
                    ->where('status', 'COMPLETED')
                    ->where('payment_method', 'TUNAI')
                    ->sum('total_amount'));
            }
        }

        $cashIn = 0;
        $cashOut = 0;
        if (Schema::hasTable('cash_movements')) {
            $cashIn = (int) round((float) \Illuminate\Support\Facades\DB::table('cash_movements')
                ->where('shift_id', $this->id)->where('direction', 'IN')->sum('amount'));
            $cashOut = (int) round((float) \Illuminate\Support\Facades\DB::table('cash_movements')
                ->where('shift_id', $this->id)->where('direction', 'OUT')->sum('amount'));
        }
        if (Schema::hasTable('expenses')) {
            $cashOut += (int) round((float) \Illuminate\Support\Facades\DB::table('expenses')
                ->where('shift_id', $this->id)->where('method', 'TUNAI')->sum('amount'));
        }

        $expected = $openingCash + $cashSales + $kasbonCash - $cashRefunds + $cashIn - $cashOut;

        return [
            'opening_cash' => $openingCash,
            'cash_sales' => $cashSales,
            'kasbon_cash' => $kasbonCash,
            'cash_refunds' => $cashRefunds,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $expected,
        ];
    }
}
