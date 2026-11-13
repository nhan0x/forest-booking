<?php

namespace App\Console\Commands;

use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Content\Application\ResolveTikTokLink;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Console\Command;

class ResolveShortVideoLinks extends Command
{
    protected $signature = 'videos:resolve-short-links {--limit=500 : Số link tối đa mỗi lần chạy} {--dry-run : Chỉ báo cáo, không lưu}';

    protected $description = 'Mở các link rút gọn đã nhập (vt.tiktok.com) để lấy ID video thật và phát hiện clip trùng';

    public function handle(ResolveTikTokLink $resolver): int
    {
        $stats = ['resolved' => 0, 'duplicates' => 0, 'failed' => 0];
        $duplicates = [];
        $videos = Video::with('booking.creator')->where('video_key', 'like', 'SHORT-%')->orderBy('id')->limit((int) $this->option('limit'))->get();
        $this->withProgressBar($videos, function (Video $video) use ($resolver, &$stats, &$duplicates): void {
            $resolved = $resolver->resolve($video->url);
            usleep(200_000);
            if (! $resolved) {
                $stats['failed']++;

                return;
            }
            $original = Video::with('booking')->where('video_key', $resolved['video_id'])->first();
            if ($original) {
                $stats['duplicates']++;
                $duplicates[] = [$video->id, $video->booking->code, $original->id, $original->booking->code, $resolved['video_id']];
                if (! $this->option('dry-run')) {
                    $this->flagDuplicate($video, $original);
                }

                return;
            }
            $stats['resolved']++;
            if (! $this->option('dry-run')) {
                $video->update(['video_key' => $resolved['video_id'], 'url' => ResolveTikTokLink::canonical($resolved['handle'] ?: $video->booking->creator->tiktok_id, $resolved['video_id'])]);
            }
        });
        $this->newLine(2);
        $this->table(['Đã lấy ID', 'Trùng clip khác', 'Không mở được'], [array_values($stats)]);
        if ($duplicates) {
            $this->warn('Các link rút gọn trỏ tới clip đã có (giữ nguyên để đối chiếu, không tự xóa):');
            $this->table(['Video', 'Đợt', 'Trùng với video', 'Đợt gốc', 'ID TikTok'], $duplicates);
        }

        return self::SUCCESS;
    }

    /**
     * Put the sheet rows behind a duplicate clip back into the review queue, once.
     */
    private function flagDuplicate(Video $video, Video $original): void
    {
        $issue = 'Link rút gọn là cùng clip với video #'.$original->id.' (đợt '.$original->booking->code.'); clip đang bị đếm 2 lần, cần gỡ bản trùng';
        BookingSourceRow::where('video_id', $video->id)->get()->each(function (BookingSourceRow $row) use ($issue): void {
            if (! in_array($issue, $row->issues, true)) {
                $row->update(['issues' => [...$row->issues, $issue], 'resolved_at' => null, 'resolved_by' => null]);
            }
        });
    }
}
