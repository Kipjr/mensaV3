<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Mail\\MensaCancelled;
use App\\Mail\\MensaPriceChanged;
use App\\Mail\\MensaState;
use App\\Models\\Mensa;
use App\\Models\\MensaExtraOption;
use App\\Models\\MenuItem;
use App\\Traits\\Logger;
use Carbon\\Carbon;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Mail;
use Illuminate\\Validation\\ValidationException;

class MensaManagementController extends Controller
{
    use Logger;

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->mensa_admin, 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'date' => ['required', 'date'],
            'closing_time' => ['required', 'date'],
            'price' => ['required', 'numeric', 'between:0,99'],
            'max_users' => ['required', 'integer', 'between:1,999'],
            'extra_options' => ['sometimes', 'array'],
            'extra_options.*.description' => ['required', 'string', 'max:191'],
            'extra_options.*.price' => ['required', 'numeric', 'between:0,99'],
            'menu' => ['sometimes', 'array'],
            'menu.*.text' => ['required', 'string', 'max:191'],
            'menu.*.order' => ['sometimes', 'integer'],
        ]);

        $date = Carbon::parse($data['date']);
        abort_if(Mensa::query()->whereDate('date', $date)->exists(), 409, 'A dinner already exists on this date.');
        abort_if(Carbon::parse($data['closing_time'])->gte($date), 422, 'Closing time must be before the dinner date.');

        $mensa = DB::transaction(function () use ($data, $date) {
            $mensa = new Mensa();
            $mensa->title = $data['title'];
            $mensa->date = $date;
            $mensa->closing_time = Carbon::parse($data['closing_time']);
            $mensa->price = $data['price'];
            $mensa->max_users = $data['max_users'];
            $mensa->closed = false;
            $mensa->save();

            $this->syncOptions($mensa, $data['extra_options'] ?? []);
            $this->syncMenu($mensa, $data['menu'] ?? []);

            return $mensa;
        });

        $this->log($mensa, 'Mensa aangemaakt');

        return response()->json(['data' => $this->serialize($mensa)], 201);
    }

    public function update(Request $request, Mensa $mensa): JsonResponse
    {
        $user = $request->user();
        $isAdmin = (bool) $user->mensa_admin;
        abort_unless($isAdmin || $user->service_user, 403);
        abort_if($mensa->closed, 409, 'This dinner is closed.');

        $rules = [
            'price' => ['required', 'numeric', 'between:0,99'],
            'max_users' => ['required', 'integer', 'between:' . $mensa->users()->count() . ',999'],
        ];
        if ($isAdmin) {
            $rules += [
                'title' => ['required', 'string', 'max:191'],
                'date' => ['required', 'date'],
                'closing_time' => ['required', 'date'],
                'extra_options' => ['sometimes', 'array'],
                'extra_options.*.description' => ['required', 'string', 'max:191'],
                'extra_options.*.price' => ['required', 'numeric', 'between:0,99'],
                'menu' => ['sometimes', 'array'],
                'menu.*.text' => ['required', 'string', 'max:191'],
                'menu.*.order' => ['sometimes', 'integer'],
            ];
        }
        $data = $request->validate($rules);
        abort_if($isAdmin && Carbon::parse($data['closing_time'])->gte(Carbon::parse($data['date'])), 422, 'Closing time must be before the dinner date.');

        $oldPrice = (float) $mensa->price;
        DB::transaction(function () use ($mensa, $data, $isAdmin) {
            $locked = Mensa::query()->whereKey($mensa->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->closed, 409, 'This dinner is closed.');

            $locked->price = $data['price'];
            $locked->max_users = $data['max_users'];
            if ($isAdmin) {
                $locked->title = $data['title'];
                $locked->date = Carbon::parse($data['date']);
                $locked->closing_time = Carbon::parse($data['closing_time']);
                if (array_key_exists('extra_options', $data)) {
                    $this->syncOptions($locked, $data['extra_options']);
                }
                if (array_key_exists('menu', $data)) {
                    $this->syncMenu($locked, $data['menu']);
                }
            }
            $locked->save();
        });

        $mensa->refresh();
        $this->log($mensa, 'Mensa gewijzigd');

        if ($oldPrice !== (float) $mensa->price) {
            foreach ($mensa->users()->with('user')->get() as $registration) {
                if ($registration->user->email) {
                    Mail::to($registration->user)->send(new MensaPriceChanged($registration));
                }
            }
        }

        return response()->json(['data' => $this->serialize($mensa)]);
    }

    public function close(Mensa $mensa): JsonResponse
    {
        abort_unless(request()->user()->mensa_admin, 403);
        $mensa->closed = true;
        $mensa->save();
        $this->log($mensa, 'Mensa gesloten voor wijzigingen');

        return response()->json(['data' => $this->serialize($mensa)]);
    }

    public function reopen(Mensa $mensa): JsonResponse
    {
        abort_unless(request()->user()->mensa_admin, 403);
        $mensa->closed = false;
        if ($mensa->max_users <= 0) {
            $mensa->max_users = config('mensa.default.max_users');
        }
        $mensa->save();
        $this->log($mensa, 'Mensa opnieuw geopend voor wijzigingen');

        return response()->json(['data' => $this->serialize($mensa)]);
    }

    public function cancel(Mensa $mensa): JsonResponse
    {
        abort_unless(request()->user()->mensa_admin || request()->user()->service_user, 403);
        abort_if($mensa->max_users <= 0, 409, 'This dinner is already cancelled.');

        $mensa->max_users = 0;
        $mensa->save();

        foreach ($mensa->users()->with('user')->get() as $registration) {
            if ($registration->user->email) {
                Mail::to($registration->user)->send(new MensaCancelled($registration));
            }
        }

        $this->log($mensa, 'Mensa geannuleerd');

        return response()->json(['data' => $this->serialize($mensa)]);
    }

    public function printState(Mensa $mensa): JsonResponse
    {
        abort_unless(request()->user()->mensa_admin, 403);

        DB::transaction(function () use ($mensa) {
            $locked = Mensa::query()->whereKey($mensa->id)->lockForUpdate()->firstOrFail();
            $locked->users()->where('confirmed', false)->delete();
            $locked->closed = true;
            $locked->save();
        });

        $mensa->refresh();
        Mail::to(config('mensa.contact.printer'))->send(new MensaState($mensa));
        $this->log($mensa, 'Het wijzigen van de mensa is geblokkeerd i.v.m. het printen van de mensastaat');
        $this->log($mensa, 'Mensastaat uitgeprint.');

        return response()->json(['message' => 'Dinner state sent to printer.', 'data' => $this->serialize($mensa)]);
    }

    public function logs(Mensa $mensa): JsonResponse
    {
        abort_unless(request()->user()->mensa_admin, 403);

        return response()->json([
            'data' => $mensa->logs()->with('user:id,name')->latest()->get()->map(fn ($log) => [
                'id' => $log->id,
                'description' => $log->description,
                'created_at' => $log->created_at,
                'user' => $log->user?->name,
            ]),
        ]);
    }

    private function syncOptions(Mensa $mensa, array $options): void
    {
        $ids = [];
        foreach ($options as $option) {
            $item = isset($option['id']) ? $mensa->extraOptions()->findOrFail($option['id']) : new MensaExtraOption();
            $item->description = $option['description'];
            $item->price = $option['price'];
            $item->mensa()->associate($mensa);
            $item->save();
            $ids[] = $item->id;
        }
        $mensa->extraOptions()->whereNotIn('id', $ids)->delete();
    }

    private function syncMenu(Mensa $mensa, array $items): void
    {
        $ids = [];
        foreach ($items as $item) {
            $menuItem = isset($item['id']) ? $mensa->menuItems()->findOrFail($item['id']) : new MenuItem();
            $menuItem->text = $item['text'];
            $menuItem->order = $item['order'] ?? 0;
            $menuItem->mensa()->associate($mensa);
            $menuItem->save();
            $ids[] = $menuItem->id;
        }
        $mensa->menuItems()->whereNotIn('id', $ids)->delete();
    }

    private function serialize(Mensa $mensa): array
    {
        return [
            'id' => $mensa->id,
            'title' => $mensa->title,
            'date' => $mensa->date,
            'closing_time' => $mensa->closing_time,
            'price' => (float) $mensa->price,
            'max_users' => (int) $mensa->max_users,
            'closed' => (bool) $mensa->closed,
            'registered_users' => $mensa->users()->count(),
        ];
    }
}
