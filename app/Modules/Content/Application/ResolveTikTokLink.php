<?php

namespace App\Modules\Content\Application;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Turns any TikTok video link (full or short vt./vm./tiktok.com/t/) into the canonical
 * https://www.tiktok.com/@handle/video/ID form. Only tiktok.com hosts are ever requested.
 */
final class ResolveTikTokLink
{
    private const MAX_REDIRECTS = 5;

    /**
     * @return array{url: string, video_id: string, handle: string}|null
     */
    public function resolve(string $link): ?array
    {
        $url = (string) preg_replace('~^http://~i', 'https://', trim($link));
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (! $this->isTikTokHost($url)) {
                return null;
            }
            if ($full = self::parseFull($url)) {
                return $full;
            }
            try {
                $response = Http::timeout(8)->withOptions(['allow_redirects' => false])
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36'])
                    ->get($url);
            } catch (Throwable) {
                return null;
            }
            $location = $response->header('Location');
            if (! $location) {
                return null;
            }
            $url = str_starts_with($location, '/') ? 'https://www.tiktok.com'.$location : (string) preg_replace('~^http://~i', 'https://', $location);
        }

        return null;
    }

    /**
     * @return array{url: string, video_id: string, handle: string}|null
     */
    public static function parseFull(string $url): ?array
    {
        if (! preg_match('~^https?://(?:www\.|m\.)?tiktok\.com/@([^/?#]*)/video/(\d+)~i', trim($url), $m)) {
            return null;
        }

        return ['url' => self::canonical($m[1], $m[2]), 'video_id' => $m[2], 'handle' => strtolower($m[1])];
    }

    /**
     * Short links often redirect to "/@/video/ID" without the channel; the caller may supply it.
     */
    public static function canonical(string $handle, string $videoId): string
    {
        return 'https://www.tiktok.com/@'.ltrim($handle, '@').'/video/'.$videoId;
    }

    public static function isShort(string $url): bool
    {
        return (bool) preg_match('~^https?://(?:vt|vm)\.tiktok\.com/\w+|^https?://(?:www\.)?tiktok\.com/t/\w+~i', trim($url));
    }

    private function isTikTokHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return parse_url($url, PHP_URL_SCHEME) === 'https' && ($host === 'tiktok.com' || str_ends_with($host, '.tiktok.com'));
    }
}
