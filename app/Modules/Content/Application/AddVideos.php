<?php

namespace App\Modules\Content\Application;

use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds one or more videos of the same booking from the "Thêm video" form, each link with its own ads code.
 * All or nothing: when one link is a duplicate or cannot be opened, nothing is saved and the error names that row,
 * so the staff fixes it and submits again without creating half of the batch twice.
 */
final class AddVideos
{
    public function __construct(private SaveVideo $saveVideo) {}

    /**
     * @param  array<string, mixed>  $shared  booking, product, publish date, clip fee, payment due date and payee, the same for every video
     * @param  array<int|string, array{url?: ?string, ads_code?: ?string}>  $rows  the videos, keyed by their form row
     * @return list<Video>
     *
     * @throws ValidationException keyed "videos.{row}.url" / "videos.{row}.ads_code" for a row, or by the shared field name
     */
    public function handle(array $shared, array $rows): array
    {
        $firstRowOfLink = [];
        foreach ($rows as $row => $video) {
            $url = trim((string) ($video['url'] ?? ''));
            if ($url !== '' && isset($firstRowOfLink[$url])) {
                throw ValidationException::withMessages(["videos.{$row}.url" => 'Link này đã nhập ở một dòng phía trên.']);
            }
            $firstRowOfLink[$url] = $row;
        }

        return DB::transaction(function () use ($shared, $rows): array {
            $saved = [];
            foreach ($rows as $row => $video) {
                $adsCode = trim((string) ($video['ads_code'] ?? ''));
                $payload = [...$shared, 'url' => $video['url'] ?? null, 'ads_code' => $adsCode !== '' ? $adsCode : null];
                if ($adsCode === '' && array_key_exists('payment_due_at', $shared)) {
                    // The payment clock starts with the ads code: a video still waiting for its code gets no due date yet.
                    $payload['payment_due_at'] = null;
                }

                try {
                    $saved[] = $this->saveVideo->handle($payload);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(collect($e->errors())
                        ->mapWithKeys(fn (array $messages, string $key): array => [self::errorKey($key, $row) => $messages])
                        ->all());
                }
            }

            return $saved;
        });
    }

    /**
     * Spread a pasted list over the form rows, one line per video, starting at the row it was pasted into
     * and adding rows when the list is longer. Pasted into "url", every line with a link fills a row; pasted into
     * "ads_code", line N (blank lines included) goes to the Nth row. Two columns copied together from a sheet
     * (link and ads code, separated by a tab) fill both fields of each row.
     *
     * @param  array<int|string, array{url?: ?string, ads_code?: ?string}>  $rows  the form rows, in order
     * @param  'url'|'ads_code'  $field  the field the list was pasted into
     * @return array<int|string, array{url?: ?string, ads_code?: ?string}>
     */
    public static function spreadPastedList(array $rows, int|string $fromRow, string $field, string $text): array
    {
        $entries = [];
        foreach (preg_split('/\R/', trim($text, "\r\n")) as $line) {
            preg_match('~https?://[^\s,;"\'<>]+~i', $line, $match);
            $link = isset($match[0]) ? rtrim($match[0], '.)') : null;
            $cells = array_values(array_filter(array_map('trim', explode("\t", $line)), fn (string $cell): bool => $cell !== ''));
            $others = array_values(array_filter($cells, fn (string $cell): bool => $link === null || ! str_contains($cell, $link)));
            $twoColumns = count($cells) > 1;

            if ($field === 'url' && $link === null) {
                continue;
            }
            $entry = [];
            if ($field === 'url' || ($twoColumns && $link !== null)) {
                $entry['url'] = $link;
            }
            if ($field === 'ads_code' || $twoColumns) {
                $entry['ads_code'] = $others[0] ?? null;
            }
            $entries[] = $entry;
        }

        $keys = array_map('strval', array_keys($rows));
        $rows = array_combine($keys, array_values($rows));
        $index = array_search((string) $fromRow, $keys, true);
        $index = $index === false ? count($keys) : $index;
        foreach ($entries as $entry) {
            $key = $keys[$index] ?? (string) Str::uuid();
            $keys[$index] = $key;
            $rows[$key] = [...['url' => null, 'ads_code' => null], ...($rows[$key] ?? []), ...$entry];
            $index++;
        }

        return $rows;
    }

    /**
     * Point a SaveVideo error at the form: the link and ads code belong to the row, everything else is shared.
     */
    private static function errorKey(string $key, int|string $row): string
    {
        $field = str_starts_with($key, 'data.') ? substr($key, 5) : $key;

        return in_array($field, ['url', 'ads_code'], true) ? "videos.{$row}.{$field}" : $field;
    }
}
