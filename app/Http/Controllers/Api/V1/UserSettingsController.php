<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

class UserSettingsController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->service_user, 403);

        $validated = $request->validate([
            'vegetarian' => ['sometimes', 'boolean'],
            'allergies' => ['sometimes', 'nullable', 'string', 'max:191'],
            'extra_info' => ['sometimes', 'nullable', 'string', 'max:191'],
        ]);

        foreach (['vegetarian', 'allergies', 'extra_info'] as $field) {
            if (array_key_exists($field, $validated)) {
                $user->{$field} = $validated[$field];
            }
        }
        $user->save();

        return response()->json([
            'data' => [
                'vegetarian' => (bool) $user->vegetarian,
                'allergies' => $user->allergies,
                'extra_info' => $user->extra_info,
            ],
        ]);
    }
}
