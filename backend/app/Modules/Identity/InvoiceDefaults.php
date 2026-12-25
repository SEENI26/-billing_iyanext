<?php

namespace App\Modules\Identity;

use App\Modules\IndustryConfig\DocumentType;
use App\Modules\IndustryConfig\Models\Industry;

class InvoiceDefaults
{
    public static function make(array $data, Industry $industry): array
    {
        $series = [];
        foreach (DocumentType::cases() as $type) {
            $series[$type->value] = ['prefix' => $type->prefix().'/', 'next_number' => 1, 'digits' => 4, 'reset_yearly' => $data['reset_numbers_yearly'] ?? true];
        }
        $series['tax_invoice'] = ['prefix' => $data['invoice_prefix'] ?? 'INV/', 'next_number' => $data['invoice_start'] ?? 1] + $series['tax_invoice'];

        return [
            'series' => $series,
            'paper' => $data['paper'] ?? 'a4',
            'prices_include_tax' => $data['prices_include_tax'] ?? false,
            'columns' => $industry->documentLayouts->pluck('columns', 'document_type')->all(),
            'terms' => '', 'footer' => '', 'payment_details' => '', 'tax_presentation' => 'per_line',
        ];
    }
}
