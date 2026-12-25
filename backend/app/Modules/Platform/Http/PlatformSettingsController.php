<?php

namespace App\Modules\Platform\Http;

use App\Modules\Platform\PlatformAudit;
use App\Modules\Platform\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformSettingsController
{
    public function __construct(private PlatformSettings $settings) {}

    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => $this->settings->all()]);
    }

    public function update(Request $request, PlatformAudit $audit): JsonResponse
    {
        $data = $request->validate([
            'sign_up_open' => ['required', 'boolean'],
            'invitation_hours' => ['required', 'integer', 'between:1,720'],
            'expiry_warning_days' => ['required', 'integer', 'between:1,90'],
            'support_email' => ['present', 'nullable', 'email', 'max:255'],
            'support_phone' => ['present', 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9 -]{6,}$/'],
        ], ['support_phone.regex' => __('Enter a phone number, using digits, spaces and dashes.')]);
        settype($data['sign_up_open'], 'bool');
        settype($data['invitation_hours'], 'int');
        settype($data['expiry_warning_days'], 'int');

        $before = $this->settings->all();
        $changed = array_filter($data, fn ($value, $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH);
        if ($changed !== []) {
            DB::transaction(function () use ($data, $before, $changed, $audit) {
                $this->settings->save($data);
                $audit->record('platform.settings_changed', null, array_intersect_key($before, $changed), $changed);
            });
        }

        return $this->show();
    }
}
