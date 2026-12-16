<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MensaSetting;
use App\Models\MensaSettingHistory;
use App\Services\MensaSettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MensaSettingsController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'IsAdmin']);
    }

    public function index(MensaSettingService $service)
    {
        $service->ensureDefaults();
        $definitions = MensaSettingService::definitions();
        $settings = MensaSetting::all()->keyBy('key');
        $history = MensaSettingHistory::with('user')->latest()->get()->groupBy('setting_key');

        foreach ($definitions as $key => &$definition) {
            $setting = $settings->get($key);
            $definition['value'] = $setting ? $service->displayValue($setting) : '';
            $definition['history'] = $history->get($key, collect())->map(function ($item) {
                return [
                    'time' => $item->created_at,
                    'user' => $item->user->name ?? 'Systeem',
                    'old' => $item->is_encrypted ? '********' : ($item->old_value ?? ''),
                    'value' => $item->is_encrypted ? '********' : $item->new_value,
                ];
            });
        }
        unset($definition);

        $groups = collect($definitions)->groupBy('group');
        $minimumGuests = (int) config('mensa.minimum.paying_signins');
        $netContribution = (float) config('mensa.default.price') - (float) config('mensa.price_reduction.kitchen') - (float) config('mensa.price_reduction.dishwasher');
        $cookConsumptions = min((int) config('mensa.consumptions.cook.base') + (int) floor($minimumGuests / max((int) config('mensa.consumptions.cook.1_per_x_guests'), 1)), (int) config('mensa.consumptions.cook.max'));
        $dishwasherConsumptions = min((int) config('mensa.consumptions.dishwasher.base') + (int) floor(floor($minimumGuests / max((int) config('mensa.consumptions.dishwasher.split_1_per_x_guests'), 1)) / 1), (int) config('mensa.consumptions.dishwasher.max'));
        $calculation = compact('minimumGuests', 'netContribution', 'cookConsumptions', 'dishwasherConsumptions');
        return view('admin.mensa-settings', compact('groups', 'calculation'));
    }

    public function update(Request $request, MensaSettingService $service)
    {
        $definitions = MensaSettingService::definitions();
        $rules = [];
        foreach ($definitions as $key => $definition) {
            $rules['settings.' . $key] = match ($definition['type']) {
                'integer' => in_array($key, ['MENSA_DEFAULT_MAX_USERS', 'MENSA_MINIMUM_PAYING_SIGNINS', 'MENSA_CONSUMPTIONS_COOK_1_PER_X_GUESTS', 'MENSA_CONSUMPTIONS_DISHWASHER_SPLIT_1_PER_X_GUESTS'], true) ? 'required|integer|min:1|max:100000' : 'required|integer|min:0|max:100000',
                'number' => 'required|numeric|min:0|max:100000',
                'time' => 'required|date_format:H:i',
                'email' => 'nullable|email|max:191',
                'ip_list' => 'nullable|string|max:2000',
                'secret' => 'nullable|string|max:4096',
                default => 'nullable|string|max:191',
            };
        }

        $validated = $request->validate($rules);
        $values = $validated['settings'] ?? [];

        $ips = array_values(array_filter(array_map('trim', explode(',', $values['MENSA_ACCOUNT_WHITELIST_IPS'] ?? ''))));
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                return back()->withErrors(['settings.MENSA_ACCOUNT_WHITELIST_IPS' => 'Ongeldig IP-adres: ' . $ip])->withInput();
            }
        }

        DB::transaction(function () use ($values, $definitions, $service) {
            foreach ($definitions as $key => $definition) {
                if (!array_key_exists($key, $values)) {
                    continue;
                }
                $value = (string) ($values[$key] ?? '');
                if (!empty($definition['secret']) && $value === '') {
                    continue;
                }
                $service->update($key, $value, Auth::user());
            }
        });

        $service->apply();
        return redirect()->route('admin.mensa-settings')->with('info', 'Mensa-instellingen opgeslagen.');
    }
}
