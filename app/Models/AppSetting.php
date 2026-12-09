<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Small key/value settings the staff can change from the app (for example, online ordering on/off). */
class AppSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public static function flag(string $key, bool $default = false): bool
    {
        $value = static::query()->whereKey($key)->value('value');

        return $value === null ? $default : $value === '1';
    }

    public static function putFlag(string $key, bool $value, ?int $userId = null): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value ? '1' : '0', 'updated_by' => $userId]);
    }
}
