<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnit extends Model
{
    protected $fillable = [
        'product_id',
        'name',
        'conversion',
        'sell_price',
        'barcode',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'conversion' => 'integer',
            'sell_price' => 'decimal:0',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
