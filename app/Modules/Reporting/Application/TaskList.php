<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Booking\Application\SheetReview;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The "what do I chase today" list: each group is a query over live data, so nothing has to be ticked off by hand.
 */
final class TaskList
{
    public const SHOWN_PER_GROUP = 15;

    public const REMIND_AFTER_DAYS = 3;

    public const DUE_SOON_DAYS = 2;

    public const RECENT_DAYS = 30;

    /**
     * @return array{groups: list<array{key: string, title: string, hint: string, tone: string, icon: string, total: int, items: Collection<int, array{code: string, koc: string, owner: string, detail: string}>}>, review: int}
     */
    public function for(User $viewer, ?int $owner = null): array
    {
        $bookings = fn (): Builder => Booking::visibleTo($viewer)->where('status', 'active')->when($owner, fn ($q) => $q->where('owner_id', $owner))->with(['creator', 'owner', 'videos', 'payments']);
        $waiting = array_map(fn (BookingStage $s) => $s->value, BookingStage::waitingForClips());
        $groups = [
            $this->group('overdue', 'Quá hạn air', 'Đã qua hạn mà KOC chưa đủ clip', 'red', '!', $bookings()->overdue()->orderBy('air_deadline'),
                fn (Booking $b) => 'Hạn '.$b->air_deadline->format('d/m').' · trễ '.$b->air_deadline->diffInDays(today()).' ngày · '.$b->progress),
            $this->group('due_soon', 'Sắp đến hạn', 'Hạn air trong '.self::DUE_SOON_DAYS.' ngày tới', 'amber', '◷', $bookings()->whereIn('stage', $waiting)->whereBetween('air_deadline', [today()->toDateString(), today()->addDays(self::DUE_SOON_DAYS)->toDateString()])->orderBy('air_deadline'),
                fn (Booking $b) => 'Hạn '.$b->air_deadline->format('d/m').' · '.$b->progress),
            $this->group('remind', 'Nhắc KOC trả clip', 'Đã gửi mẫu ≥ '.self::REMIND_AFTER_DAYS.' ngày, chưa có clip', 'amber', '✉', $bookings()->where('stage', BookingStage::SampleSent->value)->whereDate('sent_at', '<=', today()->subDays(self::REMIND_AFTER_DAYS))->where(fn ($q) => $q->whereNull('air_deadline')->orWhereDate('air_deadline', '>=', today()))->orderBy('sent_at'),
                fn (Booking $b) => 'Gửi mẫu '.$b->sent_at->format('d/m').' · '.$b->sent_at->diffInDays(today()).' ngày'),
            $this->group('no_deadline', 'Chưa đặt hạn air', 'Đợt từ tháng trước đến nay đã gửi mẫu/demo nhưng chưa có hạn', 'gray', '⌚', $bookings()->whereIn('stage', [BookingStage::SampleSent->value, BookingStage::Demo->value])->whereNull('air_deadline')->whereDate('cooperation_month', '>=', today()->subMonth()->startOfMonth())->orderByDesc('cooperation_month'),
                fn (Booking $b) => 'Tháng '.$b->cooperation_month->format('m/Y').($b->sent_at ? ' · gửi '.$b->sent_at->format('d/m') : ' · chưa có ngày gửi')),
            $this->group('demo', 'Demo cần theo dõi', 'KOC đang làm demo hoặc chờ duyệt', 'blue', '▣', $bookings()->where('stage', BookingStage::Demo->value)->orderBy('updated_at'),
                fn (Booking $b) => 'Cập nhật '.$b->updated_at->format('d/m')),
            $this->group('awaiting_payment', 'Đủ clip, chờ thanh toán', 'Cần đối chiếu và chuyển khoản', 'green', '₫', $bookings()->where('stage', BookingStage::Aired->value)->orderBy('cooperation_month'),
                fn (Booking $b) => 'Còn thiếu '.number_format((int) $b->balance, 0, ',', '.').'đ · '.$b->progress),
            $this->group('unknown_fee', 'Chưa rõ phí', 'Đợt từ tháng trước đến nay chưa có phí', 'gray', '?', $bookings()->whereNull('fee')->whereDate('cooperation_month', '>=', today()->subMonth()->startOfMonth())->orderByDesc('cooperation_month'),
                fn (Booking $b) => 'Tháng '.$b->cooperation_month->format('m/Y')),
        ];
        $paymentOverdue = Video::whereHas('booking', fn ($q) => $q->visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner)))
            ->paymentOverdue()
            ->with(['booking.creator', 'booking.owner', 'booking.videos', 'booking.payments', 'payment'])
            ->orderBy('payment_due_at');
        $groups[] = [
            'key' => 'payment_overdue',
            'title' => 'Quá hạn thanh toán',
            'hint' => 'Video đã qua hạn thanh toán chưa chuyển khoản',
            'tone' => 'red',
            'icon' => '₫',
            'total' => (clone $paymentOverdue)->count(),
            'items' => $paymentOverdue->limit(self::SHOWN_PER_GROUP)->get()->map(fn (Video $v) => [
                'code' => $v->booking->code,
                'koc' => '@'.$v->booking->creator->tiktok_id,
                'owner' => $v->booking->owner->name,
                'detail' => 'Hạn '.$v->payment_due_at->format('d/m').' · trễ '.$v->payment_due_at->diffInDays(today()).' ngày · '.number_format((int) $v->payable_amount, 0, ',', '.').'đ',
            ]),
        ];
        $paymentDueSoon = Video::whereHas('booking', fn ($q) => $q->visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner)))
            ->awaitingPayment()
            ->whereBetween('payment_due_at', [today()->toDateString(), today()->addDays(self::DUE_SOON_DAYS)->toDateString()])
            ->with(['booking.creator', 'booking.owner', 'booking.videos', 'booking.payments', 'payment'])
            ->orderBy('payment_due_at');
        $groups[] = [
            'key' => 'payment_due_soon',
            'title' => 'Sắp đến hạn thanh toán',
            'hint' => 'Hạn thanh toán trong '.self::DUE_SOON_DAYS.' ngày tới',
            'tone' => 'amber',
            'icon' => '◷',
            'total' => (clone $paymentDueSoon)->count(),
            'items' => $paymentDueSoon->limit(self::SHOWN_PER_GROUP)->get()->map(fn (Video $v) => [
                'code' => $v->booking->code,
                'koc' => '@'.$v->booking->creator->tiktok_id,
                'owner' => $v->booking->owner->name,
                'detail' => 'Hạn '.$v->payment_due_at->format('d/m').' · '.number_format((int) $v->payable_amount, 0, ',', '.').'đ',
            ]),
        ];
        $ads = Video::whereHas('booking', fn ($q) => $q->visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner)))
            ->where(fn ($q) => $q->whereNull('ads_code')->orWhere('ads_code', ''))->whereDate('published_at', '>=', today()->subDays(self::RECENT_DAYS))
            ->with(['booking.creator', 'booking.owner', 'product'])->orderByDesc('published_at');
        $groups[] = ['key' => 'missing_ads', 'title' => 'Xin mã ads', 'hint' => 'Video đăng trong '.self::RECENT_DAYS.' ngày còn thiếu mã', 'tone' => 'blue', 'icon' => '⌘',
            'total' => (clone $ads)->count(),
            'items' => $ads->limit(self::SHOWN_PER_GROUP)->get()->map(fn (Video $v) => ['code' => $v->booking->code, 'koc' => '@'.$v->booking->creator->tiktok_id, 'owner' => $v->booking->owner->name, 'detail' => 'Đăng '.$v->published_at->format('d/m').' · '.($v->product?->name ?? 'chưa rõ sản phẩm')])];

        return [
            'groups' => $groups,
            'review' => app(SheetReview::class)->bookings($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner))->count()
                + BookingSourceRow::visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner))->whereNull('booking_id')->needsReview()->count(),
        ];
    }

    /**
     * @param  callable(Booking): string  $detail
     * @return array{key: string, title: string, hint: string, tone: string, icon: string, total: int, items: Collection<int, array{code: string, koc: string, owner: string, detail: string}>}
     */
    private function group(string $key, string $title, string $hint, string $tone, string $icon, Builder $query, callable $detail): array
    {
        return ['key' => $key, 'title' => $title, 'hint' => $hint, 'tone' => $tone, 'icon' => $icon, 'total' => (clone $query)->count(),
            'items' => $query->limit(self::SHOWN_PER_GROUP)->get()->map(fn (Booking $b) => ['code' => $b->code, 'koc' => '@'.$b->creator->tiktok_id, 'owner' => $b->owner->name, 'detail' => $detail($b)])];
    }
}
