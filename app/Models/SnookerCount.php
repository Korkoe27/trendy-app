<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The coins counted on the snooker table at the end of a business day, checked against the coins given out. */
class SnookerCount extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'business_date' => 'date:Y-m-d',
            'expected_amount' => 'decimal:2',
            'difference_amount' => 'decimal:2',
            'counted_at' => 'datetime',
        ];
    }
}
