<?php

namespace App\Support;

class Money
{
    public static function of(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    public static function add(mixed $a, mixed $b): string
    {
        return bcadd(self::of($a), self::of($b), 2);
    }

    public static function sub(mixed $a, mixed $b): string
    {
        return bcsub(self::of($a), self::of($b), 2);
    }

    public static function mul(mixed $a, mixed $b): string
    {
        return bcmul(self::of($a), self::of($b), 2);
    }

    public static function cmp(mixed $a, mixed $b): int
    {
        return bccomp(self::of($a), self::of($b), 2);
    }

    public static function isZero(mixed $value): bool
    {
        return self::cmp($value, 0) === 0;
    }

    public static function max(mixed $a, mixed $b): string
    {
        return self::cmp($a, $b) >= 0 ? self::of($a) : self::of($b);
    }

    public static function min(mixed $a, mixed $b): string
    {
        return self::cmp($a, $b) <= 0 ? self::of($a) : self::of($b);
    }

    public static function abs(mixed $value): string
    {
        $value = self::of($value);

        return str_starts_with($value, '-') ? substr($value, 1) : $value;
    }
}
