<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'client_uuid',
        'transaction_id',
        'shift_id',
        'user_id',
        'direction',
        'purpose',
        'method',
        'amount',
        'reference_no',
        'verification_status',
        'paid_at',
        'reversal_of',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:0',
            'paid_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'shift_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function originalPayment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of');
    }
}
