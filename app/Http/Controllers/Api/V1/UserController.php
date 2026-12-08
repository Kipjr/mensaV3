<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

class UserController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => (bool) $user->mensa_admin,
                'is_operator' => (bool) ($user->mensa_admin || $user->service_user),
                'is_service_user' => (bool) $user->service_user,
                'settings' => [
                    'vegetarian' => (bool) $user->vegetarian,
                    'allergies' => $user->allergies,
                    'extra_info' => $user->extra_info,
                ],
            ],
        ]);
    }
}
