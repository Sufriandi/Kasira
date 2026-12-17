<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    protected $fillable = [
        'client_uuid',
        'payload_hash',
        'invoice_code',
        'user_id',
        'shift_id',
        'device_id',
        'device_seq',
        'customer_name',
        'payment_method',
        'payment_status',
        'subtotal',
        'discount_amount',
        'discount_reason',
        'tax_amount',
        'total_amount',
        'paid_amount',
        'change_amount',
        'due_date',
        'sync_source',
        'status',
        'flags',
        'approved_by',
        'voided_by',
        'voided_at',
        'void_reason',
        'transacted_at',
        'client_transacted_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:0',
            'discount_amount' => 'decimal:0',
            'tax_amount' => 'decimal:0',
            'total_amount' => 'decimal:0',
            'paid_amount' => 'decimal:0',
            'change_amount' => 'decimal:0',
            'due_date' => 'date',
            'flags' => 'array',
            'voided_at' => 'datetime',
            'transacted_at' => 'datetime',
            'client_transacted_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'shift_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_at');
    }

    /**
     * Alias kompatibilitas untuk riwayat pembayaran kasbon (membaca dari tabel payments).
     */
    public function kasbonPayments(): HasMany
    {
        return $this->hasMany(Payment::class)
            ->where('direction', 'IN')
            ->whereIn('purpose', ['DP', 'INSTALLMENT'])
            ->orderByDesc('paid_at');
    }

    public function remainingDebt(): float
    {
        if ($this->payment_status === 'LUNAS' || $this->status === 'VOID') {
            return 0.0;
        }

        return max(0.0, (float) $this->total_amount - (float) $this->paid_amount);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'COMPLETED';
    }
}
