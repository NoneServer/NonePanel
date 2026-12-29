<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    /** müşteri sürecinde istek içi bellek (karar #158): yönetici önbelleğini göremez; kendi önbelleği bayatlardı */
    private static array $memo = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        if (\App\Support\Panel::isCustomerPool()) {
            if (! array_key_exists($key, self::$memo)) {
                self::$memo[$key] = static::find($key)?->value;
            }

            return self::$memo[$key] ?? $default;
        }

        return Cache::rememberForever('setting.'.$key, fn () => static::find($key)?->value) ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        if (\App\Support\Panel::isCustomerPool()) {
            throw new \LogicException('Setting müşteri sürecinde yazılamaz');
        }
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('setting.'.$key);
    }
}
