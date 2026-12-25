<?php

namespace App\Modules\Identity\Http;

use App\Modules\Tenancy\BusinessProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(BusinessProfile::normalise($this->all()));
    }

    public function rules(): array
    {
        return BusinessProfile::rules() + [
            'industry' => ['required', 'string', Rule::exists('industries', 'key')->where('is_active', true)],
            'invoice_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/\-]*$/'],
            'invoice_start' => ['sometimes', 'integer', 'between:1,99999999'],
            'reset_numbers_yearly' => ['sometimes', 'boolean'],
            'paper' => ['sometimes', Rule::in(['a4', 'thermal_80', 'thermal_58'])],
            'prices_include_tax' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return BusinessProfile::messages() + ['invoice_prefix.regex' => __('Use only letters, numbers, / and -.')];
    }

    public function after(): array
    {
        return [BusinessProfile::checkGstin(...)];
    }
}
