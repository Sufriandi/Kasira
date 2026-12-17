<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionItem extends Model
{
    protected $fillable = [
        'transaction_id',
        'product_id',
        'product_name',
        'sku',
        'unit_name',
        'conversion',
        'qty',
        'base_qty',
        'unit_price',
        'unit_cost',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'conversion' => 'integer',
            'qty' => 'integer',
            'base_qty' => 'integer',
            'unit_price' => 'decimal:0',
            'unit_cost' => 'decimal:4',
            'subtotal' => 'decimal:0',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
