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
     * @param  array{booking_id: int|string, product_id: int|string, published_at: string, ads_code?: ?string, links: string}  $data
     * @return array{added: list<string>, failed: list<array{link: string, reason: string}>}
     */
    public function handle(array $data): array
    {
        $result = ['added' => [], 'failed' => []];
        foreach (self::extractLinks($data['links']) as $link) {
            try {
                $video = $this->saveVideo->handle([
                    'booking_id' => $data['booking_id'], 'url' => $link, 'product_id' => $data['product_id'],
                    'published_at' => $data['published_at'], 'ads_code' => $data['ads_code'] ?? null,
                ]);
                $result['added'][] = $video->url;
            } catch (ValidationException $e) {
                $result['failed'][] = ['link' => $link, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }

        return $result;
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
