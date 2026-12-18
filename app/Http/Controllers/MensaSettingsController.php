<?php

namespace App\\Http\\Controllers;

use App\\Models\\MensaSetting;
use App\\Support\\Audit;
use Illuminate\\Http\\Request;

class MensaSettingsController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'IsAdmin']);
    }

    public function edit()
    {
        $settings = [
            'default_food_options' => MensaSetting::value('default_food_options', ''),
            'default_location' => MensaSetting::value('default_location', ''),
            'cancellation_visibility_days' => MensaSetting::value('cancellation_visibility_days', 1),
            'cfo_email' => MensaSetting::value('cfo_email', ''),
        ];

        return view('settings.mensa', compact('settings'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'default_food_options' => 'nullable|string|max:5000',
            'default_location' => 'nullable|string|max:191',
            'cancellation_visibility_days' => 'required|integer|min:0|max:30',
            'cfo_email' => 'nullable|email|max:191',
        ]);

        foreach ($validated as $key => $value) {
            $before = MensaSetting::value($key);
            MensaSetting::updateOrCreate(['key' => $key], ['value' => $value]);
            Audit::record('setting.updated', null, ['key' => $key, 'value' => $before], ['key' => $key, 'value' => $value]);
        }

        return redirect()->route('mensa.settings')->with('info', 'Mensa settings saved.');
    }
}
