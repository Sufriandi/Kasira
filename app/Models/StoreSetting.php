<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    protected $fillable = [
        'name',
        'address',
        'phone',
        'receipt_footer',
        'timezone',
        'tax_rate',
        'cashier_discount_limit',
        'offline_max_hours',
        'offline_max_queue',
        'offline_qris_enabled',
        'receipt_width',
        'idle_lock_minutes',
    ];

    protected function casts(): array
    {
        return [
            'tax_rate' => 'decimal:2',
            'cashier_discount_limit' => 'decimal:2',
            'offline_max_hours' => 'integer',
            'offline_max_queue' => 'integer',
            'offline_qris_enabled' => 'boolean',
            'receipt_width' => 'integer',
            'idle_lock_minutes' => 'integer',
        ];
    }
}
