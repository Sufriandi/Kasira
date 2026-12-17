<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReceiptItem extends Model
{
    protected $fillable = [
        'stock_receipt_id',
        'product_id',
        'unit_name',
        'conversion',
        'qty',
        'bonus_qty',
        'line_total',
        'base_qty',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'conversion' => 'integer',
            'qty' => 'integer',
            'bonus_qty' => 'integer',
            'line_total' => 'decimal:0',
            'base_qty' => 'integer',
            'unit_cost' => 'decimal:4',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StockReceipt::class, 'stock_receipt_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
