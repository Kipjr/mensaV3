<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MensaSetting extends Model
{
    protected $fillable = ['key', 'value', 'is_encrypted'];

    protected $casts = ['is_encrypted' => 'boolean'];

    public function histories()
    {
        return $this->hasMany(MensaSettingHistory::class, 'setting_key', 'key');
    }
}
