<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MensaSetting extends Model
{
    protected $table = 'mensa_settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    public static function value(string $key, mixed $default = null): mixed
    {
        return static::query()->whereKey($key)->value('value') ?? $default;
    }
}
