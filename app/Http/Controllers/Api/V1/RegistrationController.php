<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Mail\\SigninCancelled;
use App\\Mail\\SigninConfirmed;
use App\\Models\\Mensa;
use App\\Models\\MensaUser;
use App\\Traits\\Logger;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Mail;
use Illuminate\\Validation\\ValidationException;

class RegistrationController extends Controller
{
    use Logger;

    public function store(Request $request, Mensa $mensa): JsonResponse
    {
        $user = $request->user();
        abort_if($user->service_user, 403, 'Service accounts cannot register themselves.');
        abort_if($mensa->isClosed() || $mensa->max_users <= 0, 409, 'This dinner is closed.');

        $validated = $request->validate([
            'vegetarian' => ['sometimes', 'boolean'],
            'dishwasher' => ['sometimes', 'boolean'],
            'allergies' => ['nullable', 'string', 'max:191'],
            'extra_info' => ['nullable', 'string', 'max:191'],
            'extra_options' => ['sometimes', 'array'],
            'extra_options.*' => ['integer'],
            'intro' => ['sometimes', 'array'],
            'intro.vegetarian' => ['sometimes', 'boolean'],
            'intro.allergies' => ['nullable', 'string', 'max:191'],
            'intro.extra_info' => ['nullable', 'string', 'max:191'],
            'intro.extra_options' => ['sometimes', 'array'],
            'intro.extra_options.*' => ['integer'],
        ]);

        $confirmationCode = bin2hex(random_bytes(32));
        $main = null;
        $intro = null;

        DB::transaction(function () use ($mensa, $user, $validated, $confirmationCode, &$main, &$intro) {
            $lockedMensa = Mensa::query()->whereKey($mensa->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedMensa->isClosed() || $lockedMensa->max_users <= 0, 409, 'This dinner is closed.');

            $main = $lockedMensa->users()->withTrashed()
                ->where('user_id', $user->id)
                ->where('is_intro', false)
                ->first();

            $restoreMain = $main && $main->trashed();
            if (!$main) {
                $main = new MensaUser();
                $main->mensa()->associate($lockedMensa);
                $main->user()->associate($user);
            }

            $introData = $validated['intro'] ?? null;
            if ($introData !== null) {
                $intro = $lockedMensa->users()->withTrashed()
                    ->where('user_id', $user->id)
                    ->where('is_intro', true)
                    ->first();

                if (!$intro) {
                    $intro = new MensaUser();
                    $intro->mensa()->associate($lockedMensa);
                    $intro->user()->associate($user);
                    $intro->is_intro = true;
                }
            }

            $added = (!$main->exists || $restoreMain ? 1 : 0);
            if ($introData !== null && (!$intro->exists || $intro->trashed())) {
                $added++;
            }

            if ($lockedMensa->users()->count() + $added > $lockedMensa->max_users) {
                throw ValidationException::withMessages([
                    'capacity' => 'This dinner has no remaining capacity.',
                ]);
            }

            if ($restoreMain) {
                $main->restore();
            }
            if ($intro && $intro->trashed()) {
                $intro->restore();
            }

            $main->confirmation_code = $confirmationCode;
            $main->is_intro = false;
            $main->confirmed = true;
            $main->paid = $main->paid ?? 0;
            $main->cooks = false;
            $main->dishwasher = (bool) ($validated['dishwasher'] ?? false);
            $main->vegetarian = (bool) ($validated['vegetarian'] ?? false);
            $main->allergies = $validated['allergies'] ?? null;
            $main->extra_info = $validated['extra_info'] ?? null;
            $main->save();
            $main->extraOptions()->sync($this->validOptionIds($lockedMensa, $validated['extra_options'] ?? []));

            if ($introData !== null) {
                $intro->confirmation_code = $confirmationCode;
                $intro->confirmed = true;
                $intro->paid = $intro->paid ?? 0;
                $intro->cooks = false;
                $intro->dishwasher = false;
                $intro->vegetarian = (bool) ($introData['vegetarian'] ?? false);
                $intro->allergies = $introData['allergies'] ?? null;
                $intro->extra_info = $introData['extra_info'] ?? null;
                $intro->save();
                $intro->extraOptions()->sync($this->validOptionIds($lockedMensa, $introData['extra_options'] ?? []));
            } elseif ($main->exists) {
                $main->intros()->delete();
            }
        });

        $this->log($mensa, $user->name . ' heeft zich ingeschreven.');
        if ($user->email) {
            Mail::to($user)->send(new SigninConfirmed($main));
        }

        return response()->json([
            'data' => [
                'registration' => $this->serialize($main),
                'introduction' => $intro ? $this->serialize($intro) : null,
            ],
        ], 201);
    }

    public function update(Request $request, Mensa $mensa, MensaUser $registration): JsonResponse
    {
        abort_unless((string) $registration->mensa_id === (string) $mensa->id, 404);
        $user = $request->user();
        $isOperator = $user->mensa_admin || $user->service_user;
        abort_unless($isOperator || (string) $registration->user_id === (string) $user->id, 403);

        if ($user->service_user) {
            $allowedIps = array_filter(config('mensa.service_users.whitelisted_ips', []));
            abort_unless(in_array($request->ip(), $allowedIps, true), 403);
        }
        abort_if($mensa->isClosed(), 409, 'This dinner is closed.');

        $validated = $request->validate([
            'vegetarian' => ['sometimes', 'boolean'],
            'dishwasher' => ['sometimes', 'boolean'],
            'cooks' => ['sometimes', 'boolean'],
            'allergies' => ['nullable', 'string', 'max:191'],
            'extra_info' => ['nullable', 'string', 'max:191'],
            'extra_options' => ['sometimes', 'array'],
            'extra_options.*' => ['integer'],
        ]);

        DB::transaction(function () use ($mensa, $registration, $validated, $isOperator) {
            $lockedMensa = Mensa::query()->whereKey($mensa->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedMensa->isClosed(), 409, 'This dinner is closed.');

            foreach (['vegetarian', 'dishwasher', 'allergies', 'extra_info'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $registration->{$field} = $validated[$field];
                }
            }
            if ($isOperator && array_key_exists('cooks', $validated)) {
                $registration->cooks = (bool) $validated['cooks'];
            }
            $registration->save();

            if (array_key_exists('extra_options', $validated)) {
                $registration->extraOptions()->sync($this->validOptionIds($lockedMensa, $validated['extra_options']));
            }
        });

        $this->log($mensa, 'De inschrijving van ' . $registration->user->name . ' is aangepast.');

        return response()->json(['data' => $this->serialize($registration->fresh(['user', 'extraOptions']))]);
    }

    public function destroy(Request $request, Mensa $mensa, MensaUser $registration): JsonResponse
    {
        abort_unless((string) $registration->mensa_id === (string) $mensa->id, 404);
        $user = $request->user();
        $isOperator = $user->mensa_admin || $user->service_user;
        abort_unless($isOperator || (string) $registration->user_id === (string) $user->id, 403);
        if ($user->service_user) {
            $allowedIps = array_filter(config('mensa.service_users.whitelisted_ips', []));
            abort_unless(in_array($request->ip(), $allowedIps, true), 403);
        }
        abort_if($mensa->isClosed(), 409, 'This dinner is closed.');

        DB::transaction(function () use ($registration) {
            if (!$registration->is_intro) {
                $registration->intros()->delete();
            }
            $registration->delete();
        });

        $this->log($mensa, $registration->user->name . ' is uitgeschreven.');
        if ($registration->user->email) {
            Mail::to($registration->user)->send(new SigninCancelled($registration));
        }

        return response()->json(['message' => 'Registration cancelled.']);
    }

    private function validOptionIds(Mensa $mensa, array $optionIds): array
    {
        $validIds = $mensa->extraOptions()->whereIn('id', $optionIds)->pluck('id')->all();
        if (count($validIds) !== count(array_unique($optionIds))) {
            throw ValidationException::withMessages([
                'extra_options' => 'One or more selected options do not belong to this dinner.',
            ]);
        }

        return $validIds;
    }

    private function serialize(MensaUser $registration): array
    {
        $registration->loadMissing(['user', 'extraOptions']);

        return [
            'id' => $registration->id,
            'user_id' => $registration->user_id,
            'name' => $registration->user->name,
            'is_intro' => (bool) $registration->is_intro,
            'confirmed' => (bool) $registration->confirmed,
            'vegetarian' => (bool) $registration->vegetarian,
            'dishwasher' => (bool) $registration->dishwasher,
            'cooks' => (bool) $registration->cooks,
            'allergies' => $registration->allergies,
            'extra_info' => $registration->extra_info,
            'price' => (float) $registration->price(),
            'paid' => (float) $registration->paid,
            'extra_options' => $registration->extraOptions->map(fn ($option) => [
                'id' => $option->id,
                'description' => $option->description,
                'price' => (float) $option->price,
            ])->values(),
        ];
    }
}
