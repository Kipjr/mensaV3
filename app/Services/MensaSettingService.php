<?php

namespace App\Services;

use App\Models\MensaSetting;
use App\Models\MensaSettingHistory;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class MensaSettingService
{
    public static function definitions(): array
    {
        return [
            'MENSA_DEFAULT_NAME' => ['path' => 'mensa.default.name', 'type' => 'text', 'group' => 'Dinner defaults'],
            'MENSA_DEFAULT_PRICE' => ['path' => 'mensa.default.price', 'type' => 'number', 'group' => 'Dinner defaults'],
            'MENSA_DEFAULT_MAX_USERS' => ['path' => 'mensa.default.max_users', 'type' => 'integer', 'group' => 'Dinner defaults'],
            'MENSA_DEFAULT_START_TIME' => ['path' => 'mensa.default.start_time', 'type' => 'time', 'group' => 'Dinner defaults'],
            'MENSA_DEFAULT_CLOSING_TIME' => ['path' => 'mensa.default.closing_time', 'type' => 'time', 'group' => 'Dinner defaults'],
            'MENSA_MINIMUM_PAYING_SIGNINS' => ['path' => 'mensa.minimum.paying_signins', 'type' => 'integer', 'group' => 'Restrictions'],
            'MENSA_SECOND_COOK' => ['path' => 'mensa.minimum.second_cook', 'type' => 'integer', 'group' => 'Restrictions'],
            'MENSA_SECOND_DISHWASHER' => ['path' => 'mensa.minimum.second_dishwasher', 'type' => 'integer', 'group' => 'Restrictions'],
            'MENSA_SUBTRACT_KITCHEN' => ['path' => 'mensa.price_reduction.kitchen', 'type' => 'number', 'group' => 'Financial deductions'],
            'MENSA_SUBTRACT_DISHWASHER' => ['path' => 'mensa.price_reduction.dishwasher', 'type' => 'number', 'group' => 'Financial deductions'],
            'MENSA_CONTACT_MAIL' => ['path' => 'mensa.contact.mail', 'type' => 'email', 'group' => 'Contact'],
            'MENSA_PRINTER_MAIL' => ['path' => 'mensa.contact.printer', 'type' => 'email', 'group' => 'Contact'],
            'MENSA_BAR_PHONE' => ['path' => 'mensa.contact.bar', 'type' => 'text', 'group' => 'Contact'],
            'MENSA_CONSUMPTIONS_COOK_BASE' => ['path' => 'mensa.consumptions.cook.base', 'type' => 'integer', 'group' => 'Cook consumptions'],
            'MENSA_CONSUMPTIONS_COOK_1_PER_X_GUESTS' => ['path' => 'mensa.consumptions.cook.1_per_x_guests', 'type' => 'integer', 'group' => 'Cook consumptions'],
            'MENSA_CONSUMPTIONS_COOK_MAX' => ['path' => 'mensa.consumptions.cook.max', 'type' => 'integer', 'group' => 'Cook consumptions'],
            'MENSA_CONSUMPTIONS_DISHWASHER_BASE' => ['path' => 'mensa.consumptions.dishwasher.base', 'type' => 'integer', 'group' => 'Dishwasher consumptions'],
            'MENSA_CONSUMPTIONS_DISHWASHER_SPLIT_1_PER_X_GUESTS' => ['path' => 'mensa.consumptions.dishwasher.split_1_per_x_guests', 'type' => 'integer', 'group' => 'Dishwasher consumptions'],
            'MENSA_CONSUMPTIONS_DISHWASHER_MAX' => ['path' => 'mensa.consumptions.dishwasher.max', 'type' => 'integer', 'group' => 'Dishwasher consumptions'],
            'MENSA_CONSUMPTIONS_PRICE' => ['path' => 'mensa.consumptions.price', 'type' => 'number', 'group' => 'Consumptions'],
            'MENSA_ACCOUNTURL_BAR001' => ['path' => 'mensa.service_users.users.0.token', 'type' => 'secret', 'group' => 'Service accounts', 'secret' => true],
            'MENSA_ACCOUNTURL_BAR002' => ['path' => 'mensa.service_users.users.1.token', 'type' => 'secret', 'group' => 'Service accounts', 'secret' => true],
            'MENSA_ACCOUNT_WHITELIST_IPS' => ['path' => 'mensa.service_users.whitelisted_ips', 'type' => 'ip_list', 'group' => 'Security'],
        ];
    }

    public function ensureDefaults(): void
    {
        foreach (self::definitions() as $key => $definition) {
            $value = config($definition['path']);
            if ($definition['type'] === 'ip_list') {
                $value = implode(',', (array) $value);
            }
            $value = (string) ($value ?? '');
            $encrypted = !empty($definition['secret']);
            MensaSetting::firstOrCreate(
                ['key' => $key],
                ['value' => $encrypted ? Crypt::encryptString($value) : $value, 'is_encrypted' => $encrypted]
            );
        }
    }

    public function apply(): void
    {
        if (!Schema::hasTable('mensa_settings')) {
            return;
        }

        $this->ensureDefaults();

        foreach (MensaSetting::all() as $setting) {
            $definition = self::definitions()[$setting->key] ?? null;
            if (!$definition) {
                continue;
            }

            $value = $setting->is_encrypted
                ? Crypt::decryptString($setting->value)
                : $setting->value;

            if ($definition['type'] === 'integer') {
                $value = (int) $value;
            } elseif ($definition['type'] === 'number') {
                $value = (float) $value;
            } elseif ($definition['type'] === 'ip_list') {
                $value = array_values(array_filter(array_map('trim', explode(',', $value))));
            }

            config([$definition['path'] => $value]);
        }
    }

    public function snapshot(): array
    {
        return [
            'default' => config('mensa.default'),
            'minimum' => config('mensa.minimum'),
            'price_reduction' => config('mensa.price_reduction'),
            'consumptions' => config('mensa.consumptions'),
        ];
    }

    public function displayValue(MensaSetting $setting): string
    {
        if ($setting->is_encrypted) {
            return $setting->value === '' ? '' : '********';
        }

        return (string) $setting->value;
    }

    public function update(string $key, string $value, User $user): void
    {
        $definition = self::definitions()[$key] ?? null;
        abort_unless($definition, 404);

        $setting = MensaSetting::where('key', $key)->lockForUpdate()->firstOrFail();
        $encrypted = !empty($definition['secret']);
        $oldPlain = $setting->is_encrypted ? Crypt::decryptString($setting->value) : $setting->value;
        if ($oldPlain === $value) {
            return;
        }

        $stored = $encrypted ? Crypt::encryptString($value) : $value;
        MensaSettingHistory::create([
            'setting_key' => $key,
            'old_value' => $setting->is_encrypted ? $setting->value : $oldPlain,
            'new_value' => $stored,
            'is_encrypted' => $encrypted,
            'user_id' => $user->id,
        ]);

        $setting->value = $stored;
        $setting->is_encrypted = $encrypted;
        $setting->save();
    }
}
