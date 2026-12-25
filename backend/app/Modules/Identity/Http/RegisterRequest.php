<?php

namespace App\Modules\Identity\Http;

use App\Modules\Documents\NumberFormat;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\InvoiceDefaults;
use App\Modules\Identity\Support\Gstin;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\IndustryConfig\DocumentType;
use App\Modules\IndustryConfig\Models\State;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $text = fn (string $key) => is_string($this->input($key)) ? trim($this->input($key)) : '';

        $this->merge([
            'email' => mb_strtolower($text('email')),
            'mobile' => IndianMobile::normalise($text('mobile')) ?? $text('mobile'),
            'gstin' => $this->input('gst_status') === 'unregistered' || $text('gstin') === '' ? null : Gstin::normalise($text('gstin')),
        ]);
    }

    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'owner_name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'address' => ['required', 'string', 'max:500'],
            'state_id' => ['required', 'integer', Rule::exists('states', 'id')],
            'district' => ['required', 'string', 'max:100'],
            'pin_code' => ['required', 'regex:/^[1-9]\d{5}$/'],
            'industry' => ['required', 'string', Rule::exists('industries', 'key')->where('is_active', true)],
            'gst_status' => ['required', Rule::in(['registered', 'composition', 'unregistered'])],
            'gstin' => ['nullable', 'required_unless:gst_status,unregistered', 'string'],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
            'language' => ['required', Rule::in(['en', 'ta'])],
            'invoice_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/\-]*$/'],
            'invoice_start' => ['sometimes', 'integer', 'between:1,99999999'],
            'reset_numbers_yearly' => ['sometimes', 'boolean'],
            'paper' => ['sometimes', Rule::in(['a4', 'a5', 'thermal_80', 'thermal_58'])],
            'prices_include_tax' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'mobile.regex' => __('Enter a 10-digit Indian mobile number.'),
            'pin_code.regex' => __('Enter a 6-digit PIN code.'),
            'gstin.required_unless' => __('Enter the GSTIN, or choose Unregistered.'),
            'invoice_prefix.regex' => __('Use only letters, numbers, / and -.'),
        ];
    }

    public function after(IdentityLookup $identity): array
    {
        return [function (Validator $validator) use ($identity) {
            $failed = $validator->errors();
            $taken = __('This is already registered. Please sign in instead.');

            if (! $failed->has('email') && $identity->taken('email', $this->input('email'))) {
                $failed->add('email', $taken);
            }
            if (! $failed->has('mobile') && $identity->taken('mobile', $this->input('mobile'))) {
                $failed->add('mobile', $taken);
            }
            if ($this->input('gstin') && ! $failed->has('gstin') && ! $failed->has('state_id')) {
                self::checkGstin($validator, $this->input('gstin'), (int) $this->input('state_id'));
            }
            if ($failed->isEmpty()) {
                $this->checkFirstNumber($validator);
            }
        }];
    }

    private function checkFirstNumber(Validator $validator): void
    {
        $all = InvoiceDefaults::series($this->only(['invoice_prefix', 'invoice_start', 'reset_numbers_yearly']));
        $same = array_filter($all, fn ($s) => mb_strtolower((string) $s['prefix']) === mb_strtolower((string) $all['tax_invoice']['prefix']));
        if (count($same) > 1) {
            $validator->errors()->add('invoice_prefix', __(':document already uses this prefix.', ['document' => DocumentType::from(array_key_last($same))->label()]));
        } elseif (! NumberFormat::fits($all['tax_invoice'], (int) $this->input('financial_year_start_month'))) {
            $validator->errors()->add('invoice_prefix', NumberFormat::tooLong());
        }
    }

    public static function checkGstin(Validator $validator, string $gstin, int $stateId): void
    {
        if (! Gstin::isValid($gstin)) {
            $validator->errors()->add('gstin', __('This GSTIN is not valid. Please check each character.'));
        } elseif (Gstin::stateCode($gstin) !== State::find($stateId)?->gst_code) {
            $validator->errors()->add('gstin', __('This GSTIN belongs to a different state from the one chosen.'));
        }
    }
}
