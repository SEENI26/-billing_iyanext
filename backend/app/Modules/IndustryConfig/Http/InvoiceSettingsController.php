<?php

namespace App\Modules\IndustryConfig\Http;

use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\NumberFormat;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\DocumentType;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'paper' => ['sometimes', Rule::in(['a4', 'a5', 'thermal_80', 'thermal_58'])],
            'prices_include_tax' => ['sometimes', 'boolean'],
            'columns' => ['sometimes', 'array:default,'.implode(',', $types)],
            'columns.*' => ['array', 'list', 'min:1', 'max:12'],
            'columns.*.*' => ['string', 'distinct:strict', Rule::in($columns)],
            'terms' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'payment_details' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'tax_presentation' => ['sometimes', Rule::in(['per_line', 'summary'])],
            'upi_id' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-]{2,}@[A-Za-z][A-Za-z0-9.\-]+$/D'],
            'round_total' => ['sometimes', 'boolean'],
            'discount_limit' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], ['upi_id.regex' => __('A UPI ID looks like name@bank.')]);
        if (isset($data['discount_limit'])) {
            $data['discount_limit'] = (string) $data['discount_limit'];
        }

        $setting = TenantSetting::where('group', 'invoice')->sole();
        $value = $setting->value;
        $this->checkSeries($data['series'] ?? [], $value['series'] ?? []);
        foreach (['series', 'columns'] as $byType) {
            $data[$byType] = ($data[$byType] ?? []) + ($value[$byType] ?? []);
        }
        $setting->update(['value' => $data + $value]);
        $audit->record('settings.invoice_updated', null, array_intersect_key($value, $data), $data);
        $configurator->changed();

        return $this->respond($setting);
    }

    /** Every number must fit GST's limit, and two documents must never get the same one. */
    private function checkSeries(array $sent, array $saved): void
    {
        $month = $this->context->get()->financial_year_start_month;
        $prefixes = array_map(fn ($s) => mb_strtolower((string) $s['prefix']), array_diff_key($saved, $sent));
        $errors = [];
        foreach ($sent as $type => $series) {
            $same = array_search(mb_strtolower((string) $series['prefix']), $prefixes, true);
            if ($same !== false) {
                $errors["series.$type.prefix"] = __(':document already uses this prefix.', ['document' => DocumentType::from($same)->label()]);
            } elseif (! NumberFormat::fits($series, $month)) {
                $errors["series.$type.prefix"] = NumberFormat::tooLong();
            }
            $prefixes[$type] = mb_strtolower((string) $series['prefix']);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function respond(TenantSetting $setting): JsonResponse
    {
        return new JsonResponse(['data' => $setting->value, 'available_columns' => $this->resolver->for($this->context->get())->availableColumns]);
    }
}
