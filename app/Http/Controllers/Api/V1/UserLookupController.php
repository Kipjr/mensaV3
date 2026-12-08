<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Helpers\\MSGraphAPI\\Application as AzureAppInfo;
use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

class UserLookupController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        return response()->json([
            'data' => (new AzureAppInfo())->searchAzureUsers($validated['name'])->values(),
        ]);
    }
}
