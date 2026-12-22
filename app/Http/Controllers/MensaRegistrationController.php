<?php

namespace App\Http\Controllers;

use App\Models\Mensa;
use App\Models\MensaUser;
use Illuminate\Support\Facades\Auth;

class MensaRegistrationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function mySignups(int $mensaId)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $registrations = MensaUser::query()
            ->where('mensa_id', $mensa->id)
            ->where('user_id', Auth::id())
            ->orderBy('is_intro')
            ->get();

        return view('mensae.my-signups', compact('mensa', 'registrations'));
    }
}
