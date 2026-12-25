<?php

namespace App\Modules\IndustryConfig\Http;

use App\Modules\Audit\AuditLogger;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\DocumentType;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceSettingsController
{
    public function __construct(private ConfigResolver $resolver, private TenantContext $context) {}

    public function show(): JsonResponse
    {
        return $this->respond(TenantSetting::where('group', 'invoice')->sole());
    }

    public function update(Request $request, TenantConfigurator $configurator, AuditLogger $audit): JsonResponse
    {
        $types = array_column(DocumentType::cases(), 'value');
        $columns = array_column($this->resolver->for($this->context->get())->availableColumns, 'key');

        $data = $request->validate([
            'series' => ['sometimes', 'array:'.implode(',', $types)],
            'series.*.prefix' => ['present', 'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/\-]*$/'],
            'series.*.next_number' => ['required', 'integer', 'between:1,99999999'],
            'series.*.digits' => ['required', 'integer', 'between:1,8'],
            'series.*.reset_yearly' => ['required', 'boolean'],
            'paper' => ['sometimes', Rule::in(['a4', 'thermal_80', 'thermal_58'])],
            'prices_include_tax' => ['sometimes', 'boolean'],
            'columns' => ['sometimes', 'array:default,'.implode(',', $types)],
            'columns.*' => ['array', 'list', 'min:1', 'max:12'],
            'columns.*.*' => ['string', 'distinct:strict', Rule::in($columns)],
            'terms' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'payment_details' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'tax_presentation' => ['sometimes', Rule::in(['per_line', 'summary'])],
        ]);

        $setting = TenantSetting::where('group', 'invoice')->sole();
        $value = $setting->value;
        foreach (['series', 'columns'] as $byType) {
            $data[$byType] = ($data[$byType] ?? []) + ($value[$byType] ?? []);
        }
        $setting->update(['value' => $data + $value]);
        $audit->record('settings.invoice_updated', null, array_intersect_key($value, $data), $data);
        $configurator->changed();

        return $this->respond($setting);
    }

    private function respond(TenantSetting $setting): JsonResponse
    {
        return new JsonResponse(['data' => $setting->value, 'available_columns' => $this->resolver->for($this->context->get())->availableColumns]);
    }
}
