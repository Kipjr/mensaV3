<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MensaSettingHistory extends Model
{
    protected $fillable = ['setting_key', 'old_value', 'new_value', 'is_encrypted', 'user_id'];

    protected $casts = ['is_encrypted' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
