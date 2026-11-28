<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line the kitchen bought, recorded when its shopping list was marked as bought. */
class FoodstuffPurchase extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'cost' => 'decimal:2',
            'line_total' => 'decimal:2',
            'bought_on' => 'date:Y-m-d',
            'bought_at' => 'datetime',
        ];
    }

    public function foodstuff(): BelongsTo
    {
        return $this->belongsTo(Foodstuff::class);
    }

    public function shoppingList(): BelongsTo
    {
        return $this->belongsTo(ShoppingList::class);
    }
}
