<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Mensa;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

class MensaRegistrationController extends Controller
{
    public function index(Request $request, Mensa $mensa): JsonResponse
    {
        abort_unless($request->user()->can('softEdit', $mensa), 403);

        $registrations = $mensa->users()->with(['user', 'extraOptions'])->get();

        return response()->json([
            'data' => $registrations->map(fn ($registration) => [
                'id' => $registration->id,
                'user' => [
                    'id' => $registration->user->id,
                    'name' => $registration->user->name,
                    'email' => $registration->user->email,
                ],
                'is_intro' => (bool) $registration->is_intro,
                'confirmed' => (bool) $registration->confirmed,
                'paid' => (float) $registration->paid,
                'price' => (float) $registration->price(),
                'vegetarian' => (bool) $registration->vegetarian,
                'allergies' => $registration->allergies,
                'extra_info' => $registration->extra_info,
                'is_cook' => (bool) $registration->cooks,
                'is_dishwasher' => (bool) $registration->dishwasher,
                'extra_options' => $registration->extraOptions->map(fn ($option) => [
                    'id' => $option->id,
                    'description' => $option->description,
                    'price' => (float) $option->price,
                ])->values(),
            ]),
        ]);
    }
}
