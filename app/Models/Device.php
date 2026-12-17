<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    protected $fillable = [
        'device_code',
        'name',
        'token_hash',
        'last_seq',
        'last_hash',
        'last_sync_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'last_seq' => 'integer',
            'last_sync_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }

    public function activeShift(): ?CashierShift
    {
        return $this->shifts()->where('status', 'OPEN')->latest('opened_at')->first();
    }

    public function lastClosedShift(): ?CashierShift
    {
        return $this->shifts()->where('status', 'CLOSED')->latest('closed_at')->first();
    }
}
