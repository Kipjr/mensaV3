<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Mensa;
use Carbon\\Carbon;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

class MensaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:0', 'max:52'],
        ]);

        $page = (int) ($validated['page'] ?? 0);
        $start = Carbon::today()->addWeeks($page * 2);
        $end = Carbon::today()->addWeeks(($page * 2) + 2);

        $mensae = Mensa::query()
            ->whereBetween('date', [$start, $end])
            ->orderBy('date')
            ->get();

        return response()->json([
            'data' => $mensae->map(fn (Mensa $mensa) => $this->summary($mensa)),
            'meta' => [
                'page' => $page,
                'from' => $start->toDateString(),
                'until' => $end->toDateString(),
            ],
        ]);
    }

    public function show(Request $request, Mensa $mensa): JsonResponse
    {
        abort_unless($request->user()->can('softEdit', $mensa), 403);

        return response()->json([
            'data' => array_merge($this->summary($mensa), [
                'closing_time' => $mensa->closing_time,
                'closed' => (bool) $mensa->closed,
                'menu' => $mensa->menuItems()->get(['id', 'text', 'order']),
                'extra_options' => $mensa->extraOptions()->get(['id', 'description', 'price']),
                'staff' => $mensa->staff()->map(fn ($registration) => [
                    'id' => $registration->id,
                    'name' => $registration->user->name,
                    'is_cook' => (bool) $registration->cooks,
                    'is_dishwasher' => (bool) $registration->dishwasher,
                ])->values(),
            ]),
        ]);
    }

    private function summary(Mensa $mensa): array
    {
        return [
            'id' => $mensa->id,
            'title' => $mensa->title,
            'date' => $mensa->date,
            'closing_time' => $mensa->closing_time,
            'price' => (float) $mensa->price,
            'max_users' => (int) $mensa->max_users,
            'registered_users' => $mensa->users()->count(),
            'is_full' => $mensa->max_users > 0 && $mensa->users()->count() >= $mensa->max_users,
            'is_closed' => (bool) $mensa->isClosed(),
        ];
    }
}
