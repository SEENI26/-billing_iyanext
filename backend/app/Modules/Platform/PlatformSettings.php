<?php

namespace App\Modules\Platform;

use App\Modules\IndustryConfig\Models\PlatformSetting;

/** The few settings that hold for the whole platform. */
class PlatformSettings
{
    public const DEFAULTS = ['sign_up_open' => true, 'invitation_hours' => 72, 'expiry_warning_days' => 14, 'support_email' => null, 'support_phone' => null];

    public function get(string $key): mixed
    {
        return $this->all()[$key];
    }

    public function all(): array
    {
        return array_replace(self::DEFAULTS, PlatformSetting::whereIn('key', array_keys(self::DEFAULTS))->get()->mapWithKeys(fn ($s) => [$s->key => $s->value])->all());
    }

    public function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            // What is not set is not kept, so the default speaks.
            $value === self::DEFAULTS[$key]
                ? PlatformSetting::whereKey($key)->delete()
                : PlatformSetting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_at' => now()]);
        }
    }
}
