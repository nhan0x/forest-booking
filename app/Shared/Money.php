<?php

namespace App\Shared;

/**
 * Vietnamese money display used everywhere in the app: dot thousands separator, "đ" right after the number (300.000đ).
 */
final class Money
{
    public static function format(int|float|string|null $amount): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        return number_format((float) $amount, 0, ',', '.').'đ';
    }
}
