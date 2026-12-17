<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockReceipt extends Model
{
    protected $fillable = [
        'supplier_id',
        'reference_no',
        'received_at',
        'shipping_cost',
        'supplier_discount',
        'total_cost',
        'user_id',
        'reversal_of',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'shipping_cost' => 'decimal:0',
            'supplier_discount' => 'decimal:0',
            'total_cost' => 'decimal:0',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockReceiptItem::class);
    }

    public function originalReceipt(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of');
    }
}
