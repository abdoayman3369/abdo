<?php

namespace App\Support;

class BalanceLabel
{
    /**
     * Customer: positive = لينا (customer owes the store).
     * Manufacturer: positive = علينا (store owes the manufacturer).
     *
     * @return array{current_balance: string, balance_side: string, balance_label_ar: string, balance_amount: string}
     */
    public static function forCustomer(mixed $balance): array
    {
        $balance = Money::of($balance);
        $cmp = Money::cmp($balance, 0);

        return [
            'current_balance' => $balance,
            'balance_side' => $cmp > 0 ? 'receivable' : ($cmp < 0 ? 'payable' : 'settled'),
            'balance_label_ar' => $cmp > 0 ? 'لينا' : ($cmp < 0 ? 'علينا' : 'مسدد'),
            'balance_amount' => Money::abs($balance),
        ];
    }

    /**
     * @return array{current_balance: string, balance_side: string, balance_label_ar: string, balance_amount: string}
     */
    public static function forManufacturer(mixed $balance): array
    {
        $balance = Money::of($balance);
        $cmp = Money::cmp($balance, 0);

        return [
            'current_balance' => $balance,
            'balance_side' => $cmp > 0 ? 'payable' : ($cmp < 0 ? 'receivable' : 'settled'),
            'balance_label_ar' => $cmp > 0 ? 'علينا' : ($cmp < 0 ? 'لينا' : 'مسدد'),
            'balance_amount' => Money::abs($balance),
        ];
    }
}
