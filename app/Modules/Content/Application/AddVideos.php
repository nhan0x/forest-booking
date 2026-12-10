<?php

namespace App\Modules\Content\Application;

use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Support\Facades\DB;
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
     * Point a SaveVideo error at the form: the link and ads code belong to the row, everything else is shared.
     */
    private static function errorKey(string $key, int|string $row): string
    {
        $field = str_starts_with($key, 'data.') ? substr($key, 5) : $key;

        return in_array($field, ['url', 'ads_code'], true) ? "videos.{$row}.{$field}" : $field;
    }
}
