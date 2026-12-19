<?php

namespace App\Http\Controllers;

use App\Mail\SigninCancelled;
use App\Mail\SigninConfirmed;
use App\Models\MensaUser;
use App\Traits\Logger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ConfirmController extends Controller
{
    use Logger;

    public function confirm(Request $request, $code)
    {
        $mensaUsers = MensaUser::where('confirmation_code', $code)->get();

        if ($mensaUsers->isEmpty()) {
            return redirect(route('home'))->with('error', 'Inschrijving niet gevonden!');
        }

        if ($request->isMethod('get')) {
            if ($mensaUsers->every(fn ($mensaUser) => $mensaUser->confirmed)) {
                return redirect(route('home'))->with('error', 'Deze inschrijving is al bevestigd!');
            }

            return view('signin-action', [
                'title' => 'Bevestig je inschrijving',
                'message' => 'Bevestig je inschrijving voor de mensa op ' .
                    formatDate($mensaUsers->first()->mensa->date, false, false) . '.',
                'action' => route('signin.confirm', [$code]),
                'button' => 'Bevestigen',
            ]);
        }

        $confirmedUsers = $mensaUsers->filter(fn ($mensaUser) => !$mensaUser->confirmed);

        if ($confirmedUsers->isEmpty()) {
            return redirect(route('home'))->with('error', 'Deze inschrijving is al bevestigd!');
        }

        foreach ($confirmedUsers as $mensaUser) {
            $mensaUser->confirmed = true;
            $mensaUser->save();
        }

        $firstUser = $confirmedUsers->first();
        $this->log(
            $firstUser->mensa,
            $firstUser->user->name . ' heeft ' . $confirmedUsers->count() . ' inschrijving(en) bevestigd.'
        );

        Mail::to($firstUser->user)->send(new SigninConfirmed($firstUser));

        return redirect(route('home'))->with('info', 'Inschrijving succesvol bevestigd!');
    }

    public function cancel(Request $request, $code)
    {
        try {
            $mensaUser = MensaUser::where('confirmation_code', $code)->firstOrFail();
        } catch (ModelNotFoundException $e) {
            return redirect(route('home'))->with('error', 'Inschrijving niet gevonden!');
        }

        if ($mensaUser->mensa->isClosed()) {
            return redirect(route('home'))
                ->with('error', 'Deze mensa is gesloten en je kan je hiervoor dus niet meer uitschrijven.');
        }

        if ($request->isMethod('get')) {
            return view('signin-action', [
                'title' => 'Uitschrijven voor de mensa',
                'message' => 'Weet je zeker dat je je wilt uitschrijven voor de mensa op ' .
                    formatDate($mensaUser->mensa->date, false, false) . '?',
                'action' => route('signin.cancel', [$code]),
                'button' => 'Uitschrijven',
            ]);
        }

        DB::transaction(function () use ($mensaUser) {
            $mensaUser->intros()->delete();
            $mensaUser->delete();
        });

        $this->log($mensaUser->mensa, $mensaUser->user->name . ' heeft zich uitgeschreven.');

        Mail::to($mensaUser->user)->send(new SigninCancelled($mensaUser));

        return redirect(route('home'))->with('info', 'Je hebt je succesvol uitgeschreven!');
    }

}
