<?php

namespace App\Modules\Reporting\Application;

use App\Modules\Content\Application\ResolveTikTokLink;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Reporting\Infrastructure\Persistence\MetricImport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

/**
 * Loads a Seller Center "video performance" export (link, creator, GMV, items sold) for one period and links each
 * row to a booked clip by TikTok video ID. Periods may not overlap, so GMV is never counted twice; re-uploading the
 * exact same period replaces it.
 */
final class ImportVideoMetrics
{
    public const DEFAULT_SHEET = 'VIDEO ĐANG RA ĐƠN';

    /**
     * @return array{rows: int, matched: int, unmatched: int, skipped: int, duplicates: int, gmv: int, replaced: bool}
     */
    public function handle(string $path, string $fileName, string $periodStart, string $periodEnd, ?string $sheet = null): array
    {
        $start = CarbonImmutable::parse($periodStart)->startOfDay();
        $end = CarbonImmutable::parse($periodEnd)->startOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['data.period_end' => 'Ngày kết thúc phải sau ngày bắt đầu.']);
        }
        $table = $this->read($path, $fileName, $sheet ?: self::DEFAULT_SHEET);
        $columns = self::detectColumns($table['headers']);

        return DB::transaction(function () use ($table, $columns, $start, $end, $path, $fileName) {
            $same = MetricImport::whereDate('period_start', $start)->whereDate('period_end', $end)->first();
            $overlap = MetricImport::whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->when($same, fn ($q) => $q->whereKeyNot($same->id))->first();
            if ($overlap) {
                throw ValidationException::withMessages(['data.period_start' => 'Kỳ này chồng lên kỳ đã nhập '.$overlap->label.'. Chọn kỳ không trùng để GMV không bị cộng hai lần.']);
            }
            $same?->delete();
            $import = MetricImport::create(['period_start' => $start, 'period_end' => $end, 'file_name' => $fileName, 'file_sha256' => hash_file('sha256', $path), 'imported_by' => auth()->id()]);
            $stats = ['rows' => 0, 'matched' => 0, 'unmatched' => 0, 'skipped' => 0, 'duplicates' => 0, 'gmv' => 0, 'replaced' => (bool) $same];
            $seen = [];
            $records = [];
            foreach ($table['rows'] as $row) {
                $link = trim($row[$columns['link']] ?? '');
                $full = ResolveTikTokLink::parseFull($link);
                if (! $full) {
                    $stats['skipped']++;

                    continue;
                }
                if (isset($seen[$full['video_id']])) {
                    $stats['duplicates']++;

                    continue;
                }
                $seen[$full['video_id']] = true;
                $gmv = self::money($row[$columns['gmv']] ?? '');
                $records[] = [
                    'metric_import_id' => $import->id, 'video_key' => $full['video_id'], 'url' => $full['url'],
                    'creator_handle' => strtolower(ltrim(($columns['creator'] !== null ? ($row[$columns['creator']] ?? '') : '') ?: $full['handle'], '@')) ?: null,
                    'title' => $columns['title'] !== null ? mb_substr($row[$columns['title']] ?? '', 0, 500) : null,
                    'gmv' => $gmv, 'items_sold' => $columns['items'] !== null ? (int) round((float) self::number($row[$columns['items']] ?? '0')) : 0,
                    'created_at' => now(), 'updated_at' => now(),
                ];
                $stats['rows']++;
                $stats['gmv'] += $gmv;
            }
            $videoIds = Video::whereIn('video_key', array_keys($seen))->pluck('id', 'video_key');
            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('video_metrics')->insert(array_map(fn ($r) => [...$r, 'video_id' => $videoIds[$r['video_key']] ?? null], $chunk));
            }
            $stats['matched'] = count(array_intersect_key($seen, $videoIds->all()));
            $stats['unmatched'] = $stats['rows'] - $stats['matched'];
            $import->update(['rows' => $stats['rows'], 'matched' => $stats['matched'], 'gmv' => $stats['gmv']]);

            return $stats;
        });
    }

    /**
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    private function read(string $path, string $fileName, string $sheet): array
    {
        $isCsv = str_ends_with(strtolower($fileName), '.csv');
        $process = new Process(['python3', '-I', base_path('scripts/read_table.py'), $path, '--sheet', $sheet, ...($isCsv ? ['--csv'] : [])]);
        $process->setTimeout(120)->run();
        if (! $process->isSuccessful()) {
            throw ValidationException::withMessages(['data.file' => 'Không đọc được file. Dùng .xlsx hoặc .csv xuất từ Seller Center.']);
        }

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<string>  $headers
     * @return array{link: int, gmv: int, items: ?int, creator: ?int, title: ?int}
     */
    public static function detectColumns(array $headers): array
    {
        $find = function (array $needles) use ($headers): ?int {
            foreach ($headers as $i => $header) {
                $h = mb_strtolower($header);
                foreach ($needles as $needle) {
                    if (str_contains($h, $needle)) {
                        return $i;
                    }
                }
            }

            return null;
        };
        $columns = [
            'link' => $find(['link video', 'video link', 'liên kết video', 'link']),
            'gmv' => $find(['gmv', 'doanh thu', 'revenue']),
            'items' => $find(['số món', 'items sold', 'sản phẩm đã bán', 'sold']),
            'creator' => $find(['nhà sáng tạo', 'creator', 'tên kênh']),
            'title' => $find(['tiêu đề', 'title']),
        ];
        if ($columns['link'] === null || $columns['gmv'] === null) {
            throw ValidationException::withMessages(['data.file' => 'Không tìm thấy cột link video và cột GMV trong file (tiêu đề cột hiện có: '.implode(', ', array_filter($headers)).').']);
        }

        return $columns;
    }

    /**
     * "2.710.068₫", "2,710,068", "2710068.0" → 2710068.
     */
    public static function money(string $text): int
    {
        return (int) round((float) self::number($text));
    }

    private static function number(string $text): string
    {
        $text = trim(str_replace(['₫', 'đ', 'VND', ' '], '', $text));
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $text)) {
            return preg_replace('/\D/', '', $text);
        }
        if (preg_match('/^\d+(\.\d+)?$/', $text)) {
            return $text;
        }

        return preg_replace('/\D/', '', $text) ?: '0';
    }
}
