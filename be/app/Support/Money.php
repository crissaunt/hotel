<?php

namespace App\Support;

/**
 * Money is added up in whole cents to avoid floating-point drift, then returned as a 2-decimal string.
 */
final class Money
{
    public static function cents(string|int|float|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** Tax on a taxable amount, rounded to the cent. */
    public static function tax(int $cents, string|float $rate): int
    {
        return (int) round($cents * (float) $rate);
    }
}
