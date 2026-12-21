<?php

namespace App\Http\Controllers;

use App\Models\Mensa;
use App\Models\MensaSetting;
use App\Models\MensaUser;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class MensaWorkflowController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['calendar', 'showPublic', 'byDate']);
        $this->middleware('IsOperator')->only(['approveCook', 'cancel', 'uncancel']);
        $this->middleware('IsAdmin')->only(['archive']);
    }

    public function showPublic(string $publicId)
    {
        $mensa = Mensa::where('public_id', $publicId)->firstOrFail();

        abort_if($mensa->archived_at || ($mensa->cancelled && $mensa->visible_until?->isPast()), 404);

        return view('mensae.public', compact('mensa'));
    }

    public function byDate(string $date)
    {
        abort_unless(\Carbon\Carbon::hasFormat($date, 'Y-m-d'), 404);
        $mensa = Mensa::whereDate('date', $date)->orderBy('id')->firstOrFail();
        abort_if($mensa->archived_at || ($mensa->cancelled && $mensa->visible_until?->isPast()), 404);

        return view('mensae.public', compact('mensa'));
    }

    public function mySignups(int $mensaId)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $registrations = MensaUser::where('mensa_id', $mensa->id)
            ->where('user_id', Auth::id())
            ->orderBy('is_intro')
            ->get();

        return view('mensae.my-signups', compact('mensa', 'registrations'));
    }

    public function calendar(string $publicId)
    {
        $mensa = Mensa::where('public_id', $publicId)->firstOrFail();

        return redirect()->away($mensa->calendarUrl());
    }

    public function editAsCook(Request $request, int $mensaId)
    {
        $mensa = Mensa::findOrFail($mensaId);
        abort_if($mensa->cancelled || $mensa->archived_at, 403, 'Cancelled Mensas cannot be edited by cooks.');
        $registration = $mensa->users()
            ->where('user_id', Auth::id())
            ->where('is_intro', false)
            ->where('cooks', true)
            ->whereNotNull('cook_approved_at')
            ->firstOrFail();

        $deadline = $mensa->date->copy()->setTime(20, 0);
        abort_if($mensa->cook_confirmed_at || now()->greaterThanOrEqualTo($deadline), 403, 'Cook editing is locked.');

        if ($request->isMethod('get')) {
            return view('mensae.cook-edit', compact('mensa'));
        }

        $validated = $request->validate([
            'title' => 'required|string|max:191',
            'description' => 'nullable|string|max:5000',
            'menu' => 'sometimes|array',
            'menu.*' => 'nullable|string|max:191',
        ]);

        DB::transaction(function () use ($mensa, $validated) {
            $locked = Mensa::whereKey($mensa->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->cancelled || $locked->archived_at, 403, 'Cancelled Mensas cannot be edited by cooks.');
            abort_if($locked->cook_confirmed_at || now()->greaterThanOrEqualTo($locked->date->copy()->setTime(20, 0)), 403);

            $before = ['title' => $locked->title, 'description' => $locked->description];
            $locked->title = $validated['title'];
            $locked->description = $validated['description'] ?? null;
            $locked->save();

            $menuItems = collect($validated['menu'] ?? [])->filter(fn ($text) => filled($text))->values();
            $existing = $locked->menuItems()->orderBy('order')->get();
            foreach ($menuItems as $index => $text) {
                $item = $existing->get($index) ?? new \App\Models\MenuItem();
                $item->text = $text;
                $item->order = $index;
                $item->mensa()->associate($locked);
                $item->save();
            }
            $existing->slice($menuItems->count())->each(fn ($item) => $item->delete());

            Audit::record('mensa.cook.updated', $locked, $before, [
                'title' => $locked->title,
                'description' => $locked->description,
                'menu' => $menuItems->all(),
            ]);
        });

        return redirect()->route('mensa.overview', ['mensaId' => $mensa->id])->with('info', 'Mensa details updated.');
    }

    public function confirmCook(Request $request, int $mensaId)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $mensa->users()
            ->where('user_id', Auth::id())
            ->where('is_intro', false)
            ->where('cooks', true)
            ->whereNotNull('cook_approved_at')
            ->firstOrFail();

        abort_if($mensa->cook_confirmed_at, 409, 'Cook details are already confirmed.');
        $mensa->forceFill(['cook_confirmed_at' => now()])->save();
        Audit::record('mensa.cook.confirmed', $mensa, ['cook_confirmed_at' => null], ['cook_confirmed_at' => now()->toISOString()]);

        return back()->with('info', 'Cook details confirmed. Further editing is locked.');
    }

    public function requestCook(Request $request, string $publicId)
    {
        $mensa = Mensa::where('public_id', $publicId)->firstOrFail();
        abort_if($mensa->isClosed(), 409, 'This Mensa is not accepting cook requests.');

        $registration = null;
        DB::transaction(function () use ($mensa, &$registration): void {
            $lockedMensa = Mensa::whereKey($mensa->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedMensa->isClosed(), 409, 'This Mensa is not accepting cook requests.');

            $registration = MensaUser::withTrashed()
                ->where('mensa_id', $lockedMensa->id)
                ->where('user_id', Auth::id())
                ->where('is_intro', false)
                ->first();

            if ($registration && ($registration->cooks || $registration->cook_requested)) {
                abort(409, 'A cook request already exists or has been approved.');
            }

            if (!$registration) {
                abort_if($lockedMensa->users()->count() >= $lockedMensa->max_users, 409, 'This Mensa is full.');

                $registration = new MensaUser();
                $registration->mensa()->associate($lockedMensa);
                $registration->user()->associate(Auth::user());
                $registration->confirmed = true;
                $registration->paid = false;
                $registration->is_intro = false;
                $registration->cooks = false;
                $registration->dishwasher = false;
                $registration->confirmation_code = bin2hex(random_bytes(32));
                $registration->vegetarian = false;
                $registration->allergies = null;
                $registration->extra_info = null;
            } elseif ($registration->trashed()) {
                abort_if($lockedMensa->users()->count() >= $lockedMensa->max_users, 409, 'This Mensa is full.');
                $registration->restore();
            }

            $registration->cook_requested = true;
            $registration->save();
        });

        Audit::record('mensa.cook.requested', $registration, [], ['cook_requested' => true], ['mensa_id' => $mensa->id]);
        $adminEmail = config('mensa.contact.mail');
        if (is_string($adminEmail) && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            Mail::raw($registration->user->name . ' requested to cook for ' . $mensa->title . '.', function ($message) use ($adminEmail, $mensa): void {
                $message->to($adminEmail)->subject('Cook request: ' . $mensa->title);
            });
        }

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
        ], ['mensa_id' => $registration->mensa_id]);
        if ($registration->user?->email) {
            Mail::raw('Your cook request for ' . $registration->mensa->title . ' has been approved.', function ($message) use ($registration): void {
                $message->to($registration->user->email)->subject('Cook request approved');
            });
        }

        return back()->with('info', 'Cook request approved.');
    }

    public function cancel(Request $request, int $mensaId)
    {
        $mensa = Mensa::findOrFail($mensaId);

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

        $mensa->load('users.user');
        foreach ($mensa->users as $registration) {
            if ($registration->user?->email) {
                Mail::to($registration->user)->send(new \\App\\Mail\\MensaCancelled($registration));
            }
        }

        return redirect()->route('mensa.overview', ['mensaId' => $mensaId])->with('info', 'Mensa cancelled.');
    }

    public function uncancel(Request $request, int $mensaId)
    {
        DB::transaction(function () use ($mensaId, &$mensa): void {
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
        });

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
