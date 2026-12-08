<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Mail\\SigninCancelled;
use App\\Mail\\SigninConfirmed;
use App\\Models\\MensaUser;
use App\\Traits\\Logger;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Mail;

class ConfirmationController extends Controller
{
    use Logger;

    public function show(string $code): JsonResponse
    {
        $registrations = MensaUser::query()
            ->where('confirmation_code', $code)
            ->with(['mensa:id,title,date', 'user:id,name,email'])
            ->get();

        abort_if($registrations->isEmpty(), 404);

        return response()->json([
            'data' => [
                'mensa' => [
                    'id' => $registrations->first()->mensa->id,
                    'title' => $registrations->first()->mensa->title,
                    'date' => $registrations->first()->mensa->date,
                ],
                'registrations' => $registrations->map(fn ($registration) => [
                    'id' => $registration->id,
                    'name' => $registration->user->name,
                    'confirmed' => (bool) $registration->confirmed,
                    'is_intro' => (bool) $registration->is_intro,
                ]),
            ],
        ]);
    }

    public function confirm(string $code): JsonResponse
    {
        $registrations = MensaUser::query()->where('confirmation_code', $code)->get();
        abort_if($registrations->isEmpty(), 404);
        abort_if($registrations->every(fn ($registration) => $registration->confirmed), 409, 'Registration already confirmed.');

        DB::transaction(function () use ($registrations) {
            foreach ($registrations as $registration) {
                $registration->confirmed = true;
                $registration->save();
            }
        });

        $first = $registrations->first();
        $this->log($first->mensa, $first->user->name . ' heeft ' . $registrations->count() . ' inschrijving(en) bevestigd.');
        if ($first->user->email) {
            Mail::to($first->user)->send(new SigninConfirmed($first));
        }

        return response()->json(['message' => 'Registration confirmed.']);
    }

    public function cancel(Request $request, string $code): JsonResponse
    {
        $registration = MensaUser::query()->where('confirmation_code', $code)->firstOrFail();
        abort_if($registration->mensa->isClosed(), 409, 'This dinner is closed.');

        DB::transaction(function () use ($registration) {
            if (!$registration->is_intro) {
                $registration->intros()->delete();
            }
            $registration->delete();
        });

        $this->log($registration->mensa, $registration->user->name . ' heeft zich uitgeschreven.');
        if ($registration->user->email) {
            Mail::to($registration->user)->send(new SigninCancelled($registration));
        }

        return response()->json(['message' => 'Registration cancelled.']);
    }
}
