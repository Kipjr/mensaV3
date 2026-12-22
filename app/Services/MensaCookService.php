<?php

namespace App\Services;

use App\Models\Mensa;
use App\Models\MensaUser;
use App\Models\MenuItem;
use App\Support\Audit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class MensaCookService
{
    public function assertCookCanEdit(Mensa $mensa, int $userId): void
    {
        abort_if($mensa->cancelled || $mensa->archived_at, 403, 'Cancelled Mensas cannot be edited by cooks.');

        $mensa->users()
            ->where('user_id', $userId)
            ->where('is_intro', false)
            ->where('cooks', true)
            ->whereNotNull('cook_approved_at')
            ->firstOrFail();

        $deadline = $mensa->date->copy()->setTime(20, 0);
        abort_if($mensa->cook_confirmed_at || now()->greaterThanOrEqualTo($deadline), 403, 'Cook editing is locked.');
    }

    public function updateDetails(Mensa $mensa, array $validated): void
    {
        DB::transaction(function () use ($mensa, $validated): void {
            $locked = Mensa::query()->lockForUpdate()->findOrFail($mensa->id);
            $this->assertCookCanEdit($locked, (int) auth()->id());

            $before = ['title' => $locked->title, 'description' => $locked->description];
            $locked->title = $validated['title'];
            $locked->description = $validated['description'] ?? null;
            $locked->save();

            $menuItems = collect($validated['menu'] ?? [])
                ->filter(fn ($text) => filled($text))
                ->values();
            $existing = $locked->menuItems()->orderBy('order')->get();

            foreach ($menuItems as $index => $text) {
                $item = $existing->get($index) ?? new MenuItem();
                $item->text = $text;
                $item->order = $index;
                $item->mensa()->associate($locked);
                $item->save();
            }

            $existing->slice($menuItems->count())->each(fn (MenuItem $item) => $item->delete());

            Audit::record('mensa.cook.updated', $locked, $before, [
                'title' => $locked->title,
                'description' => $locked->description,
                'menu' => $menuItems->all(),
            ]);
        });
    }

    public function confirm(Mensa $mensa, int $userId): void
    {
        DB::transaction(function () use ($mensa, $userId): void {
            $locked = Mensa::query()->lockForUpdate()->findOrFail($mensa->id);
            $locked->users()
                ->where('user_id', $userId)
                ->where('is_intro', false)
                ->where('cooks', true)
                ->whereNotNull('cook_approved_at')
                ->firstOrFail();

            abort_if($locked->cancelled || $locked->archived_at, 409, 'This Mensa is not active.');
            abort_if($locked->cook_confirmed_at, 409, 'Cook details are already confirmed.');

            $timestamp = now();
            $locked->forceFill(['cook_confirmed_at' => $timestamp])->save();
            Audit::record('mensa.cook.confirmed', $locked, ['cook_confirmed_at' => null], [
                'cook_confirmed_at' => $timestamp->toISOString(),
            ]);
        });
    }

    public function request(Mensa $mensa, User $user): MensaUser
    {
        $registration = DB::transaction(function () use ($mensa, $user): MensaUser {
            $lockedMensa = Mensa::query()->lockForUpdate()->findOrFail($mensa->id);
            abort_if($lockedMensa->isClosed(), 409, 'This Mensa is not accepting cook requests.');

            $registration = MensaUser::withTrashed()
                ->where('mensa_id', $lockedMensa->id)
                ->where('user_id', $user->id)
                ->where('is_intro', false)
                ->first();

            if ($registration && ($registration->cooks || $registration->cook_requested)) {
                abort(409, 'A cook request already exists or has been approved.');
            }

            if (!$registration) {
                abort_if($lockedMensa->users()->count() >= $lockedMensa->max_users, 409, 'This Mensa is full.');

                $registration = new MensaUser();
                $registration->mensa()->associate($lockedMensa);
                $registration->user()->associate($user);
                $registration->forceFill([
                    'confirmed' => true,
                    'paid' => false,
                    'is_intro' => false,
                    'cooks' => false,
                    'dishwasher' => false,
                    'confirmation_code' => bin2hex(random_bytes(32)),
                    'vegetarian' => false,
                    'allergies' => null,
                    'extra_info' => null,
                ]);
            } elseif ($registration->trashed()) {
                abort_if($lockedMensa->users()->count() >= $lockedMensa->max_users, 409, 'This Mensa is full.');
                $registration->restore();
            }

            $registration->cook_requested = true;
            $registration->save();

            return $registration->load('user');
        });

        Audit::record('mensa.cook.requested', $registration, [], ['cook_requested' => true], [
            'mensa_id' => $mensa->id,
        ]);

        $adminEmail = config('mensa.contact.mail');
        if (is_string($adminEmail) && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            Mail::raw($user->name . ' requested to cook for ' . $mensa->title . '.', function ($message) use ($adminEmail, $mensa): void {
                $message->to($adminEmail)->subject('Cook request: ' . $mensa->title);
            });
        }

        return $registration;
    }

    public function approve(MensaUser $registration, int $approvedBy): void
    {
        DB::transaction(function () use ($registration, $approvedBy): void {
            $lockedMensa = Mensa::query()
                ->lockForUpdate()
                ->findOrFail($registration->mensa_id);

            $locked = MensaUser::query()
                ->where('mensa_id', $lockedMensa->id)
                ->whereKey($registration->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($locked->cook_requested, 409, 'No cook request is pending.');
            abort_if($lockedMensa->cancelled || $lockedMensa->archived_at, 409, 'This Mensa is not active.');

            $before = ['cook_requested' => $locked->cook_requested, 'cooks' => $locked->cooks];
            $locked->forceFill([
                'cook_requested' => false,
                'cooks' => true,
                'cook_approved_at' => now(),
                'cook_approved_by' => $approvedBy,
            ])->save();

            Audit::record('mensa.cook.approved', $locked, $before, [
                'cook_requested' => false,
                'cooks' => true,
                'cook_approved_at' => $locked->cook_approved_at?->toISOString(),
            ], ['mensa_id' => $locked->mensa_id]);
        });

        $registration->refresh()->load(['user', 'mensa']);
        if ($registration->user?->email) {
            Mail::raw('Your cook request for ' . $registration->mensa->title . ' has been approved.', function ($message) use ($registration): void {
                $message->to($registration->user->email)->subject('Cook request approved');
            });
        }
    }
}
