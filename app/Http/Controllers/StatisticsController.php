<?php

namespace App\Http\Controllers;
use App\Models\Mensa;
use App\Models\MensaUser;
use Illuminate\Support\Facades\Auth;

class StatisticsController extends Controller
{
    public function __construct() { $this->middleware('auth'); }

    public function index()
    {
        $registrations = MensaUser::with(['mensa', 'extraOptions'])->where('user_id', Auth::id())->whereHas('mensa')->get();
        $personal = [
            'registrations' => $registrations->count(),
            'confirmed' => $registrations->where('confirmed', true)->count(),
            'charged' => 0.0, 'paid' => 0.0, 'outstanding' => 0.0,
            'cook_count' => $registrations->where('cooks', true)->count(),
            'dishwasher_count' => $registrations->where('dishwasher', true)->count(),
            'consumptions' => 0,
        ];
        foreach ($registrations as $registration) {
            $charged = $registration->isStaff()
                ? 0.0
                : (float) $registration->mensa->price + (float) $registration->extraOptions->sum('price');
            $paid = (float) $registration->paid;
            $personal['charged'] += $charged;
            $personal['paid'] += $paid;
            $personal['outstanding'] += max($charged - $paid, 0);
            $personal['consumptions'] += (int) $registration->consumptions();
        }
        $publicDinnerCount = Mensa::count();
        $publicRegistrationCount = MensaUser::count();
        $public = [
            'dinners' => $publicDinnerCount,
            'registrations' => $publicRegistrationCount,
            'vegetarian_registrations' => MensaUser::where('vegetarian', true)->count(),
            'average_attendance' => $publicDinnerCount > 0 ? round($publicRegistrationCount / $publicDinnerCount, 1) : 0,
            'cook_registrations' => MensaUser::where('cooks', true)->count(),
            'dishwasher_registrations' => MensaUser::where('dishwasher', true)->count(),
        ];
        return view('statistics.index', compact('personal', 'public'));
    }

    public function financial()
    {
        $registrations = MensaUser::with(['mensa', 'extraOptions'])->whereHas('mensa')->get();
        $total = ['charged' => 0.0, 'paid' => 0.0, 'outstanding' => 0.0];
        $byDinner = [];
        foreach ($registrations as $registration) {
            $charged = $registration->isStaff()
                ? 0.0
                : (float) $registration->mensa->price + (float) $registration->extraOptions->sum('price');
            $paid = (float) $registration->paid;
            $total['charged'] += $charged;
            $total['paid'] += $paid;
            $total['outstanding'] += max($charged - $paid, 0);
            $id = $registration->mensa_id;
            if (!isset($byDinner[$id])) {
                $byDinner[$id] = ['title' => $registration->mensa->title, 'date' => $registration->mensa->date, 'registrations' => 0, 'charged' => 0.0, 'paid' => 0.0];
            }
            $byDinner[$id]['registrations']++;
            $byDinner[$id]['charged'] += $charged;
            $byDinner[$id]['paid'] += $paid;
        }
        usort($byDinner, fn ($a, $b) => strtotime($b['date']) <=> strtotime($a['date']));
        return view('statistics.financial', compact('total', 'byDinner'));
    }
}
