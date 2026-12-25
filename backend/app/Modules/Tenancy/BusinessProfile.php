<?php

namespace App\Modules\Tenancy;

use App\Modules\Identity\Support\Gstin;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** What may be typed about a business, wherever it is typed: sign-up, its own settings or the console. */
class BusinessProfile
{
    public const FIELDS = ['business_name', 'owner_name', 'mobile', 'email', 'address', 'state_id', 'district', 'pin_code', 'gst_status', 'gstin', 'financial_year_start_month', 'language'];

    /** Only the platform's staff set these. */
    public const PLATFORM_FIELDS = ['business_code', 'timezone', 'currency'];

    public static function normalise(array $input): array
    {
        $text = fn (string $key) => is_string($input[$key] ?? null) ? trim($input[$key]) : '';

        $input['email'] = mb_strtolower($text('email'));
        $input['mobile'] = IndianMobile::normalise($text('mobile')) ?? $text('mobile');
        $input['gstin'] = ($input['gst_status'] ?? null) === 'unregistered' || $text('gstin') === '' ? null : Gstin::normalise($text('gstin'));
        if (isset($input['business_code'])) {
            $input['business_code'] = mb_strtoupper($text('business_code')) ?: null;
        }

        return $input;
    }

    public static function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'owner_name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'state_id' => ['required', 'integer', Rule::exists('states', 'id')],
            'district' => ['required', 'string', 'max:100'],
            'pin_code' => ['required', 'regex:/^[1-9]\d{5}$/'],
            'gst_status' => ['required', Rule::in(['registered', 'composition', 'unregistered'])],
            'gstin' => ['nullable', 'required_unless:gst_status,unregistered', 'string'],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
            'language' => ['required', Rule::in(['en', 'ta'])],
        ];
    }

    public static function platformRules(?Tenant $tenant = null): array
    {
        return [
            // Left empty, the business gets a code of its own.
            'business_code' => [$tenant ? 'required' : 'nullable', 'string', 'regex:/^[A-Z0-9][A-Z0-9-]{2,19}$/', Rule::unique('tenants', 'business_code')->ignore($tenant?->id)],
            'timezone' => ['required', 'timezone:all'],
            'currency' => ['required', Rule::in(array_keys(Currency::NAMES))],
        ];
    }

    public static function messages(): array
    {
        return [
            'required' => __('Please fill this in.'),
            'mobile.regex' => __('Enter a 10-digit Indian mobile number.'),
            'pin_code.regex' => __('Enter a 6-digit PIN code.'),
            'gstin.required_unless' => __('Enter the GSTIN, or choose Unregistered.'),
            'business_code.regex' => __('Use 3 to 20 letters, numbers and dashes, starting with a letter or number.'),
            'business_code.unique' => __('Another business has this code.'),
        ];
    }

    /** The GSTIN's own check digit, and that it belongs to the chosen state. */
    public static function checkGstin(Validator $validator): void
    {
        ['gstin' => $gstin, 'state_id' => $stateId] = $validator->getData() + ['gstin' => null, 'state_id' => null];
        if (! $gstin || $validator->errors()->hasAny(['gstin', 'state_id'])) {
            return;
        }
        if (! Gstin::isValid($gstin)) {
            $validator->errors()->add('gstin', __('This GSTIN is not valid. Please check each character.'));
        } elseif (Gstin::stateCode($gstin) !== State::find($stateId)?->gst_code) {
            $validator->errors()->add('gstin', __('This GSTIN belongs to a different state from the one chosen.'));
        }
    }

    /** The whole profile, so that changing the state alone still checks it against the GSTIN. */
    public static function validate(array $input, array $extraRules = []): array
    {
        return ValidatorFactory::make(self::normalise($input), $extraRules + self::rules(), self::messages())->after(self::checkGstin(...))->validate();
    }
}
