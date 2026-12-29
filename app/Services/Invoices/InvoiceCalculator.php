<?php

namespace App\Services\Invoices;

use App\Support\Money;

class InvoiceCalculator
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{items: array<int, array<string, mixed>>, subtotal: string, discount: string, tax: string, shipping: string, total: string}
     */
    public function calculate(array $items, mixed $headerDiscount = 0, mixed $shipping = 0, mixed $taxRate = 0): array
    {
        $subtotal = '0.00';
        $lineDiscount = '0.00';
        $normalized = [];

        foreach ($items as $item) {
            $qty = (int) $item['quantity'];
            $unit = Money::of($item['unit_price']);
            $discount = Money::of($item['discount'] ?? 0);
            $gross = Money::mul($unit, $qty);
            $lineTotal = Money::sub($gross, $discount);
            $subtotal = Money::add($subtotal, $gross);
            $lineDiscount = Money::add($lineDiscount, $discount);
            $normalized[] = array_merge($item, [
                'quantity' => $qty,
                'unit_price' => $unit,
                'discount' => $discount,
                'line_total' => $lineTotal,
            ]);
        }

        $headerDiscount = Money::of($headerDiscount);
        $discount = Money::add($lineDiscount, $headerDiscount);
        $shipping = Money::of($shipping);
        $taxable = Money::add(Money::sub($subtotal, $discount), $shipping);
        $tax = Money::mul($taxable, Money::of($taxRate));
        $total = Money::add($taxable, $tax);

        foreach ($normalized as $i => $item) {
            $share = Money::isZero($subtotal) ? '0.00' : bcdiv(Money::mul($item['line_total'], $tax), $subtotal === '0.00' ? '1' : Money::sub($subtotal, $lineDiscount), 2);
            $normalized[$i]['tax'] = $share;
        }

        return [
            'items' => $normalized,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'shipping' => $shipping,
            'total' => $total,
        ];
    }
}
