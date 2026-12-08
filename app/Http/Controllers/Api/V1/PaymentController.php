<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Mensa;
use App\\Models\\MensaUser;
use App\\Traits\\Logger;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class PaymentController extends Controller
{
    use Logger;

    public function toggle(Request $request, Mensa $mensa, MensaUser $registration): JsonResponse
    {
        abort_unless((string) $registration->mensa_id === (string) $mensa->id, 404);
        abort_if($mensa->isClosed(), 409, 'This dinner is closed.');

        DB::transaction(function () use ($registration) {
            $locked = MensaUser::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();
            $locked->paid = ((float) $locked->paid === (float) $locked->price()) ? 0 : $locked->price();
            $locked->save();
            $registration->setRawAttributes($locked->getAttributes(), true);
        });

        $this->log($mensa, ($registration->is_intro ? 'Intro van ' : '') . $registration->user->name . ($registration->paid ? ' heeft betaald.' : ' is op niet betaald gezet.'));

        return response()->json([
            'data' => [
                'id' => $registration->id,
                'paid' => (float) $registration->paid,
                'price' => (float) $registration->price(),
                'is_paid' => (float) $registration->paid === (float) $registration->price(),
            ],
        ]);
    }
}
