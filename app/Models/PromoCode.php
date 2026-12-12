<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A discount code for online orders. Only the Super Admin creates codes and sets their percentage.
 * The percentage is copied onto each order that uses the code, so editing a code never changes past orders.
 */
class PromoCode extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'percent' => 'decimal:2',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
