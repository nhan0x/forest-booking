<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The overview page's Excel file: every video with its full ads code, and the bookings of the month
 * (and staff member) picked on the page.
 */
final class OverviewExport
{
    public function fileName(string $month, ?int $owner = null): string
    {
        $name = $owner ? Str::slug((string) User::find($owner)?->name) : '';

        return 'forest-video-booking-'.$month.($name !== '' ? '-'.$name : '').'.xlsx';
    }

    /**
     * @return list<array{name: string, headers: list<string>, rows: list<list<string|int|null>>, widths: list<int>}>
     */
    public function sheets(User $viewer, string $month, ?int $owner = null): array
    {
        return [$this->videos($viewer), $this->bookings($viewer, $month, $owner)];
    }

    /**
     * All videos of every month and every staff member: an ads code is needed whenever the clip was posted.
     *
     * @return array{name: string, headers: list<string>, rows: list<list<string|int|null>>, widths: list<int>}
     */
    private function videos(User $viewer): array
    {
        $videos = Video::whereHas('booking', fn ($q) => $q->visibleTo($viewer))->with(['booking.creator', 'booking.owner', 'product'])
            ->orderByDesc('published_at')->orderByDesc('id')->get();

        return [
            'name' => 'Video + mã ads',
            'headers' => ['STT', 'Tên KOC', 'ID TikTok', 'Mã ads', 'Link video', 'Sản phẩm', 'Ngày đăng', 'Mã đợt', 'Phụ trách'],
            'widths' => [6, 24, 22, 74, 62, 24, 13, 20, 20],
            'rows' => $videos->values()->map(fn (Video $v, int $i) => [
                $i + 1, $v->booking?->creator?->name, '@'.($v->booking?->creator?->tiktok_id ?? ''), trim((string) $v->ads_code), $v->url,
                $v->product?->name, $v->published_at?->format('d/m/Y'), $v->booking?->code, $v->booking?->owner?->name,
            ])->all(),
        ];
    }

    /**
     * Bookings by cooperation month, the same set the overview counts for that month (cancelled ones keep their step).
     *
     * @return array{name: string, headers: list<string>, rows: list<list<string|int|null>>, widths: list<int>}
     */
    private function bookings(User $viewer, string $month, ?int $owner): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $bookings = Booking::visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner))
            ->whereBetween('cooperation_month', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->with(['creator', 'owner', 'videos', 'payments'])->get()
            ->sortBy([fn (Booking $a, Booking $b) => [$a->owner?->name, $a->id] <=> [$b->owner?->name, $b->id]]);
        $products = Product::pluck('name', 'id');

        return [
            'name' => 'Booking T'.$start->format('m-Y'),
            'headers' => ['STT', 'Mã đợt', 'Phụ trách', 'Tên KOC', 'ID TikTok', 'Sản phẩm gửi mẫu', 'Phí thỏa thuận (đ)', 'Phí tính theo', 'Số clip hẹn', 'Số clip đã đăng', 'Ngày gửi mẫu', 'Hạn air', 'Bước', 'Thanh toán', 'Đã trả (đ)', 'Còn thiếu (đ)', 'Ghi chú'],
            'widths' => [6, 20, 20, 24, 22, 32, 18, 14, 12, 15, 14, 13, 26, 22, 14, 15, 40],
            'rows' => $bookings->values()->map(fn (Booking $b, int $i) => [
                $i + 1, $b->code, $b->owner?->name, $b->creator?->name, '@'.($b->creator?->tiktok_id ?? ''),
                collect($b->sample_products)->map(fn ($id) => $products[$id] ?? null)->filter()->implode(', '),
                $b->fee, match ($b->fee_type) {
                    'batch' => 'Cả đợt', 'clip' => 'Mỗi clip', default => 'Chưa rõ'
                },
                $b->promised_clips, $b->videos->count(), $b->sent_at?->format('d/m/Y'), $b->air_deadline?->format('d/m/Y'),
                $b->stage?->label(), $b->payment_status, $b->paid, $b->balance, $b->notes,
            ])->all(),
        ];
    }
}
