<?php

namespace App\Modules\Booking\Domain;

/**
 * Reads what staff wrote in the Sheet's fee cell ("300/3vid", "250k/vid", "1tr", "freecast") into a suggestion.
 * Only ever offered as a suggestion the person must click to apply; never saved on its own.
 */
final class SheetFeeHint
{
    /**
     * @return array{fee: int, fee_type: string|null, clips: int|null, text: string}|null
     */
    public static function parse(?string $cell): ?array
    {
        $text = mb_strtolower(trim((string) $cell));
        if ($text === '') {
            return null;
        }
        if (preg_match('/^(0(?:[.,]0+)?|free\s*cast|freecast|free)\b/u', $text)) {
            return ['fee' => 0, 'fee_type' => 'batch', 'clips' => null, 'text' => 'Freecast: 0 đ'];
        }
        $unit = '(\d+(?:[.,]\d+)?)\s*(k|tr|m|triệu)?';
        $clip = '(?:vid|video|clip|v)s?';
        if (preg_match('~^'.$unit.'\s*/\s*(\d+)\s*'.$clip.'$~u', $text, $m)) {
            [$fee, $guessed] = self::amount($m[1], $m[2] ?? '');

            return ['fee' => $fee, 'fee_type' => 'batch', 'clips' => (int) $m[3], 'text' => self::money($fee).' cả đợt cho '.(int) $m[3].' clip'.$guessed];
        }
        if (preg_match('~^'.$unit.'\s*/\s*(?:1\s*)?'.$clip.'$~u', $text, $m)) {
            [$fee, $guessed] = self::amount($m[1], $m[2] ?? '');

            return ['fee' => $fee, 'fee_type' => 'clip', 'clips' => null, 'text' => self::money($fee).' mỗi clip'.$guessed];
        }
        if (preg_match('~^'.$unit.'$~u', $text, $m)) {
            [$fee, $guessed] = self::amount($m[1], $m[2] ?? '');

            return ['fee' => $fee, 'fee_type' => null, 'clips' => null, 'text' => self::money($fee).', chưa rõ cả đợt hay mỗi clip'.$guessed];
        }

        return null;
    }

    /**
     * @return array{0: int, 1: string} amount in VND and a note when the unit was guessed
     */
    private static function amount(string $number, string $unit): array
    {
        $value = (float) str_replace(',', '.', $number);
        if (in_array($unit, ['tr', 'm', 'triệu'], true)) {
            return [(int) round($value * 1_000_000), ''];
        }
        if ($unit === 'k' || $value < 10_000) {
            return [(int) round($value * 1000), $unit === 'k' ? '' : ' (hiểu '.$number.' là '.self::money((int) round($value * 1000)).')'];
        }

        return [(int) round($value), ''];
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' đ';
    }
}
