<?php

namespace App\Services;

use App\Models\Mensa;
use App\Models\MensaSetting;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\MensaCancelled;

class MensaLifecycleService
{
    public function cancel(Mensa $mensa): void
    {
        DB::transaction(function () use ($mensa): void {
            $locked = Mensa::query()->lockForUpdate()->findOrFail($mensa->id);
            abort_if($locked->cancelled, 409, 'Mensa is already cancelled.');

            $before = ['cancelled' => false, 'max_users' => $locked->max_users];
            $days = max(0, (int) MensaSetting::value('cancellation_visibility_days', 1));
            $locked->forceFill([
                'capacity_before_cancellation' => $locked->max_users,
                'cancelled' => true,
                'cancelled_at' => now(),
                'visible_until' => now()->addDays($days),
            ])->save();

            Audit::record('mensa.cancelled', $locked, $before, [
                'cancelled' => true,
                'visible_until' => $locked->visible_until?->toISOString(),
            ]);
        });

        $mensa->refresh()->load('users.user');
        foreach ($mensa->users as $registration) {
            if ($registration->user?->email) {
                Mail::to($registration->user)->send(new MensaCancelled($registration));
            }
        }
    }

    public function uncancel(Mensa $mensa): void
    {
        DB::transaction(function () use ($mensa): void {
            $locked = Mensa::query()->lockForUpdate()->findOrFail($mensa->id);
            abort_unless($locked->cancelled, 409, 'Mensa is not cancelled.');

            $before = ['cancelled' => true, 'max_users' => $locked->max_users];
            $locked->forceFill([
                'cancelled' => false,
                'cancelled_at' => null,
                'visible_until' => null,
                'max_users' => $locked->capacity_before_cancellation ?? config('mensa.default.max_users'),
                'capacity_before_cancellation' => null,
            ])->save();

            Audit::record('mensa.uncancelled', $locked, $before, [
                'cancelled' => false,
                'max_users' => $locked->max_users,
            ]);
        });
    }

    public function archive(Mensa $mensa): void
    {
        DB::transaction(function () use ($mensa): void {
            $locked = Mensa::query()->lockForUpdate()->findOrFail($mensa->id);
            abort_if($locked->archived_at, 409, 'Mensa is already archived.');

            $before = ['archived_at' => null];
            $locked->forceFill(['archived_at' => now()])->save();
            Audit::record('mensa.archived', $locked, $before, [
                'archived_at' => $locked->archived_at?->toISOString(),
            ]);
        });
    }
}
