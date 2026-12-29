<?php

namespace App\Enums;

enum InvoiceType: string
{
    case Sale = 'sale';
    case Purchase = 'purchase';
    case SalesReturn = 'sales_return';
    case PurchaseReturn = 'purchase_return';

    public function counterpartyType(): string
    {
        return match ($this) {
            self::Sale, self::SalesReturn => 'customer',
            self::Purchase, self::PurchaseReturn => 'manufacturer',
        };
    }

    public function permission(): string
    {
        return match ($this) {
            self::Sale => 'invoices.sales.create',
            self::Purchase => 'invoices.purchase.create',
            self::SalesReturn => 'invoices.return_sales.create',
            self::PurchaseReturn => 'invoices.return_purchase.create',
        };
    }

    public function isReturn(): bool
    {
        return $this === self::SalesReturn || $this === self::PurchaseReturn;
    }

    public function prefix(): string
    {
        return match ($this) {
            self::Sale => 'SAL',
            self::Purchase => 'PUR',
            self::SalesReturn => 'SRT',
            self::PurchaseReturn => 'PRT',
        };
    }
}
