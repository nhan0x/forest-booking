<?php

namespace App\Modules\Content\Application;

use Illuminate\Validation\ValidationException;

/**
 * Adds many TikTok links to one booking in a single paste. Each link is saved on its own,
 * so one bad or duplicate link never blocks the rest.
 */
final class BulkAddVideos
{
    public function __construct(private SaveVideo $saveVideo) {}

    /**
     * @param  array{booking_id: int|string, product_id: int|string, published_at?: ?string, ads_code?: ?string, payee?: ?string, payment_due_at?: ?string, links: string}  $data
     * @return array{added: list<string>, failed: list<array{link: string, reason: string}>}
     */
    public function handle(array $data): array
    {
        $result = ['added' => [], 'failed' => []];
        $links = self::extractLinks($data['links']);
        $codes = self::extractAdsCodes((string) ($data['ads_code'] ?? ''));

        foreach ($links as $idx => $link) {
            $adsCode = $codes !== [] ? ($codes[$idx] ?? (count($codes) === 1 && count($links) === 1 ? $codes[0] : null)) : ($data['ads_code'] ?? null);
            try {
                $payload = [
                    'booking_id' => $data['booking_id'],
                    'url' => $link,
                    'product_id' => $data['product_id'],
                    'published_at' => $data['published_at'] ?? null,
                    'ads_code' => $adsCode,
                ];
                if (array_key_exists('payee', $data)) {
                    $payload['payee'] = $data['payee'];
                }
                if (array_key_exists('payment_due_at', $data)) {
                    $payload['payment_due_at'] = $data['payment_due_at'];
                }
                $video = $this->saveVideo->handle($payload);
                $result['added'][] = $video->url;
            } catch (ValidationException $e) {
                $result['failed'][] = ['link' => $link, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }

        return $result;
    }

    /**
     * Extract TikTok Spark Ads codes (#...=) when pasted from the Tracking sheet (supports multiple codes).
     *
     * @return list<string>
     */
    public static function extractAdsCodes(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }

        preg_match_all('/#[A-Za-z0-9+\/_-]{20,}=*/', $text, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    /**
     * Pull every http(s) link out of pasted text (one per line, or mixed with notes), without repeats.
     *
     * @return list<string>
     */
    public static function extractLinks(string $text): array
    {
        preg_match_all('~https?://[^\s,;"\'<>]+~i', $text, $matches);

        return array_values(array_unique(array_map(fn (string $link) => rtrim($link, '.)'), $matches[0])));
    }
}
