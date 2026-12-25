<?php

namespace App\Modules\Identity;

use App\Modules\IndustryConfig\DocumentType;
use App\Modules\IndustryConfig\Models\Industry;

class InvoiceDefaults
{
    /** @return array<string, array{prefix: ?string, next_number: int, digits: int, reset_yearly: bool}> by document type */
    public static function series(array $data): array
    {
        $series = [];
        foreach (DocumentType::cases() as $type) {
            $series[$type->value] = ['prefix' => $type->prefix().'/', 'next_number' => 1, 'digits' => 4, 'reset_yearly' => (bool) ($data['reset_numbers_yearly'] ?? true)];
        }
        $series['tax_invoice'] = ['prefix' => $data['invoice_prefix'] ?? 'INV/', 'next_number' => (int) ($data['invoice_start'] ?? 1)] + $series['tax_invoice'];

        return $series;
    }

    public static function make(array $data, Industry $industry): array
    {
        return [
            'series' => self::series($data),
            'paper' => $data['paper'] ?? 'a4',
            'prices_include_tax' => $data['prices_include_tax'] ?? false,
            'columns' => $industry->documentLayouts->pluck('columns', 'document_type')->all(),
            'terms' => '', 'footer' => '', 'payment_details' => '', 'tax_presentation' => 'per_line',
            'upi_id' => '', 'round_total' => true, 'discount_limit' => '10',
        ];
    }
}
