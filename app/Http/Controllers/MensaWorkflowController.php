<?php

namespace App\\Http\\Controllers;

use App\\Models\\Mensa;
use App\\Models\\MensaSetting;
use App\\Models\\MensaUser;
use App\\Support\\Audit;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Auth;
use Illuminate\\Support\\Facades\\DB;

class MensaWorkflowController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['calendar']);
        $this->middleware('IsOperator')->only(['approveCook', 'cancel', 'uncancel', 'archive']);
    }

    public function public(string $publicId)
    {
        $mensa = Mensa::where('public_id', $publicId)->firstOrFail();

        return redirect()->route('mensa.overview', ['mensaId' => $mensa->id]);
    }

    public function byDate(string $date)
    {
        abort_unless(\\Carbon\\Carbon::hasFormat($date, 'Y-m-d'), 404);
        $mensa = Mensa::whereDate('date', $date)->orderBy('id')->firstOrFail();

        return redirect()->route('mensa.overview', ['mensaId' => $mensa->id]);
    }

    public function calendar(string $publicId)
    {
        $mensa = Mensa::where('public_id', $publicId)->firstOrFail();

        return redirect()->away($mensa->calendarUrl());
    }

    public function requestCook(Request $request, string $publicId)
    {
        $mensa = Mensa::where('public_id', $publicId)->firstOrFail();

        abort_if($mensa->isClosed() || $mensa->cancelled, 409, 'This Mensa is not accepting cook requests.');

        $registration = $mensa->users()
            ->where('user_id', Auth::id())
            ->where('is_intro', false)
            ->firstOrFail();

        abort_if($registration->trashed(), 403);

        $registration->forceFill(['cook_requested' => true])->save();
        Audit::record('mensa.cook.requested', $registration, [], ['cook_requested' => true], ['mensa_id' => $mensa->id]);

        return back()->with('info', 'Your cook request was sent for approval.');
    }

    public function approveCook(Request $request, int $mensaId, int $mensaUserId)
    {
        $registration = MensaUser::where('mensa_id', $mensaId)->whereKey($mensaUserId)->firstOrFail();
        abort_unless($registration->cook_requested, 409, 'No cook request is pending.');

        $before = ['cook_requested' => $registration->cook_requested, 'cooks' => $registration->cooks];
        $registration->forceFill([
            'cook_requested' => false,
            'cooks' => true,
            'cook_approved_at' => now(),
            'cook_approved_by' => Auth::id(),
        ])->save();

        Audit::record('mensa.cook.approved', $registration, $before, [
            'cook_requested' => false,
            'cooks' => true,
            'cook_approved_at' => $registration->cook_approved_at?->toISOString(),
        ]);

        return back()->with('info', 'Cook request approved.');
    }

    public function cancel(Request $request, int $mensaId)
    {
        $mensa = Mensa::whereKey($mensaId)->lockForUpdate()->firstOrFail();

        DB::transaction(function () use ($mensa) {
            $mensa = Mensa::whereKey($mensa->id)->lockForUpdate()->firstOrFail();
            abort_if($mensa->cancelled, 409, 'Mensa is already cancelled.');

            $before = ['cancelled' => false, 'max_users' => $mensa->max_users];
            $days = max(0, (int) MensaSetting::value('cancellation_visibility_days', 1));
            $mensa->forceFill([
                'capacity_before_cancellation' => $mensa->max_users,
                'cancelled' => true,
                'cancelled_at' => now(),
                'visible_until' => now()->addDays($days),
            ])->save();

            Audit::record('mensa.cancelled', $mensa, $before, [
                'cancelled' => true,
                'visible_until' => $mensa->visible_until?->toISOString(),
            ]);
        });

        return back()->with('info', 'Mensa cancelled.');
    }

    public function uncancel(Request $request, int $mensaId)
    {
        $mensa = Mensa::whereKey($mensaId)->lockForUpdate()->firstOrFail();
        abort_unless($mensa->cancelled, 409, 'Mensa is not cancelled.');

        $before = ['cancelled' => true, 'max_users' => $mensa->max_users];
        $mensa->forceFill([
            'cancelled' => false,
            'cancelled_at' => null,
            'visible_until' => null,
            'max_users' => $mensa->capacity_before_cancellation ?? config('mensa.default.max_users'),
            'capacity_before_cancellation' => null,
        ])->save();

        Audit::record('mensa.uncancelled', $mensa, $before, [
            'cancelled' => false,
            'max_users' => $mensa->max_users,
        ]);

        return back()->with('info', 'Mensa cancellation reverted.');
    }

    public function archive(Request $request, int $mensaId)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $before = ['archived_at' => $mensa->archived_at?->toISOString()];
        $mensa->forceFill(['archived_at' => now()])->save();
        Audit::record('mensa.archived', $mensa, $before, ['archived_at' => $mensa->archived_at?->toISOString()]);

        return back()->with('info', 'Mensa hidden from regular users.');
    }
}
