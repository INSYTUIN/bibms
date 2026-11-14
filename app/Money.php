<?php

namespace App;

use InvalidArgumentException;

final class Money
{
    public static function parse(string $amount): int
    {
        if (! preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', $amount)) {
            throw new InvalidArgumentException('Enter a positive peso amount with no commas and at most two decimal places.');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        if ($cents < 1) {
            throw new InvalidArgumentException('The amount must be at least ₱0.01.');
        }

        return $cents;
    }

    public static function decimal(int $cents): string
    {
        $absolute = abs($cents);

        return ($cents < 0 ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function format(int $cents): string
    {
        $absolute = abs($cents);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) intdiv($absolute, 100));

        return ($cents < 0 ? '-' : '').'₱'.$whole.'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
