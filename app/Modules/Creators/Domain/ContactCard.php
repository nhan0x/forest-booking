<?php

namespace App\Modules\Creators\Domain;

/**
 * Splits the free-text "SĐT và địa chỉ" field into phone numbers and an address for display and copying.
 * Display only: the stored text is never changed.
 */
final class ContactCard
{
    private const PHONE = '/(?<!\d)(?:\+?84|0)(?:[\s.\-]?\d){9}(?!\d)/u';

    /** A label is only removed when a colon or dash follows it ("SĐT:", "Địa chỉ -"), or when it stands alone at the start. */
    private const LABELS = '/(?:(?<![\p{L}\d])(?:số\s*điện\s*thoại|sđt|sdt|đt|phone|tel|địa\s*chỉ|đ\/c|đc)\s*[:\-–]\s*)|(?:^\s*(?:số\s*điện\s*thoại|sđt|sdt|địa\s*chỉ)\s+)/iu';

    /**
     * @return array{phones: list<string>, address: string|null}
     */
    public static function parse(?string $contact): array
    {
        $text = trim((string) $contact);
        if ($text === '') {
            return ['phones' => [], 'address' => null];
        }
        preg_match_all(self::PHONE, $text, $matches);
        $phones = array_values(array_unique(array_map(function (string $raw): string {
            $digits = preg_replace('/\D/', '', $raw);

            return str_starts_with($digits, '84') ? '0'.substr($digits, 2) : $digits;
        }, $matches[0])));
        $address = preg_replace(self::PHONE, ' ', $text);
        $address = preg_replace(self::LABELS, ' ', $address);
        $address = preg_replace('/\s*[\r\n]+\s*/u', ', ', $address);
        $address = preg_replace('/\s{2,}/u', ' ', $address);
        $address = preg_replace('/(\s*[,;\-–|]\s*){2,}/u', ', ', $address);
        $address = trim($address, " \t,;-–|:\"'");

        return ['phones' => $phones, 'address' => $address !== '' ? $address : null];
    }

    /**
     * "Name\nPhone\nAddress" ready to paste into a shipping order.
     */
    public static function shippingText(string $name, ?string $contact): string
    {
        $card = self::parse($contact);

        return implode("\n", array_filter([$name, implode(' / ', $card['phones']) ?: null, $card['address']]));
    }
}
