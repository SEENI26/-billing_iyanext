<?php

namespace App\Modules\IndustryConfig;

enum DocumentType: string
{
    case TaxInvoice = 'tax_invoice';
    case BillOfSupply = 'bill_of_supply';
    case Proforma = 'proforma';
    case Quotation = 'quotation';
    case SalesOrder = 'sales_order';
    case DeliveryChallan = 'delivery_challan';
    case CreditNote = 'credit_note';
    case DebitNote = 'debit_note';

    /** @return array{0: string, 1: string} */
    public function labels(): array
    {
        return match ($this) {
            self::TaxInvoice => ['Tax invoice', 'வரி இன்வாய்ஸ்'],
            self::BillOfSupply => ['Bill of supply', 'சப்ளை பில்'],
            self::Proforma => ['Proforma invoice', 'முன்மாதிரி இன்வாய்ஸ்'],
            self::Quotation => ['Quotation', 'விலைப்புள்ளி'],
            self::SalesOrder => ['Sales order', 'விற்பனை ஆர்டர்'],
            self::DeliveryChallan => ['Delivery challan', 'டெலிவரி சலான்'],
            self::CreditNote => ['Credit note', 'கிரெடிட் நோட்'],
            self::DebitNote => ['Debit note', 'டெபிட் நோட்'],
        };
    }

    /** Its name in the reader's language. */
    public function label(): string
    {
        return $this->labels()[app()->getLocale() === 'ta' ? 1 : 0];
    }

    public function prefix(): string
    {
        return match ($this) {
            self::TaxInvoice => 'INV', self::BillOfSupply => 'BOS', self::Proforma => 'PI', self::Quotation => 'QT',
            self::SalesOrder => 'SO', self::DeliveryChallan => 'DC', self::CreditNote => 'CN', self::DebitNote => 'DN',
        };
    }

    /** A bill of supply never charges tax. */
    public function showsTax(): bool
    {
        return $this !== self::BillOfSupply;
    }
}
