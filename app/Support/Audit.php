<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class Audit
{
    public static function record(string $event, ?Model $subject = null, array $before = [], array $after = [], array $metadata = []): AuditLog
    {
        return AuditLog::create([
            'event_id' => (string) Str::uuid(),
            'actor_id' => Auth::id(),
            'event' => $event,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey() === null ? null : (string) $subject->getKey(),
            'before' => $before ?: null,
            'after' => $after ?: null,
            'metadata' => $metadata ?: null,
            'created_at' => now(),
        ]);
    }
}
