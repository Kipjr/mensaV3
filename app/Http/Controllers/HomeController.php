<?php

namespace App\Http\Controllers;

use App\Models\Mensa;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    public function index($page = 0)
    {
        if(!is_numeric($page)) {
            return redirect(route('home'));
        }

        $page = intval($page);

        $query = Mensa::whereBetween('date', [Carbon::today()->addWeeks($page * 2), Carbon::today()->addWeeks($page * 2 + 2)]);

        if (!Auth::check() || (!Auth::user()->mensa_admin && !Auth::user()->service_user)) {
            $query->whereNull('archived_at')
                ->where(function ($visibility) {
                    $visibility->where('cancelled', false)
                        ->orWhere('visible_until', '>', now());
                });
        }

        $mensae = $query->orderBy('date', 'ASC')->get();
        return view('home', compact('mensae', 'page'));
    }
}
