<?php

namespace App\Modules\IndustryConfig;

enum FieldEntity: string
{
    case Product = 'product';
    case Customer = 'customer';
    case Supplier = 'supplier';
    case Document = 'document';
    case DocumentLine = 'document_line';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
