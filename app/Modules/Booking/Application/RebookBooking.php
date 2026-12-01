<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;

/**
 * Booking the same KOC again: a one-line history while choosing the KOC, and a new-booking form
 * pre-filled from the last booking (this month, same fee terms) that staff only review and save.
 */
final class RebookBooking
{
    /**
     * "Book lại: 3 lần · gần nhất 12/2026 (Thu An): 300.000 đ cả đợt, 3 clip, 3/3 đã lên, Đã trả"
     */
    public function history(?int $creatorId, ?int $exceptBookingId = null): ?string
    {
        if (! $creatorId) {
            return null;
        }
        $bookings = Booking::with(['owner', 'videos', 'payments'])->where('creator_id', $creatorId)
            ->when($exceptBookingId, fn ($q) => $q->whereKeyNot($exceptBookingId))
            ->orderByDesc('cooperation_month')->orderByDesc('id')->get();
        if ($bookings->isEmpty()) {
            return 'KOC mới: chưa hợp tác lần nào.';
        }
        $last = $bookings->first();

        return 'Book lại: đã hợp tác '.$bookings->count().' lần · gần nhất '.$last->cooperation_month->format('m/Y').' ('.$last->owner->name.'): '
            .self::terms($last).', '.($last->promised_clips === null ? $last->videos->count().' link' : $last->videos->count().'/'.$last->promised_clips.' clip đã lên').', '.explode(' · ', $last->payment_status)[0].($last->status === 'cancelled' ? ' (đợt đã hủy)' : '').'.';
    }

    /**
     * Form data for a new booking copied from a previous one (or from the KOC's latest booking).
     * Null when nothing visible to the viewer matches, so the form opens with its normal defaults.
     *
     * @return array<string, mixed>|null
     */
    public function prefill(User $viewer, mixed $fromBookingId = null, mixed $creatorId = null): ?array
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner($viewer);
        $source = null;
        if (filled($fromBookingId)) {
            $source = Booking::visibleTo($viewer)->find((int) $fromBookingId);
        } elseif (filled($creatorId) && Creator::whereKey((int) $creatorId)->exists()) {
            $source = Booking::where('creator_id', (int) $creatorId)->orderByDesc('cooperation_month')->orderByDesc('id')->first();
            if (! $source) {
                return [
                    'creator_id' => (int) $creatorId,
                    'cooperation_month' => today()->format('Y-m'),
                    'sample_status' => $isSampleOwner ? 'sent' : 'pending',
                    'sent_at' => today()->toDateString(),
                ];
            }
        }
        if (! $source) {
            return null;
        }

        $prefill = [
            'creator_id' => $source->creator_id,
            'owner_id' => $viewer->role === 'staff' ? $viewer->id : $source->owner_id,
            'cooperation_month' => today()->format('Y-m'),
            'fee' => $isSampleOwner ? 0 : $source->fee,
            'fee_type' => $isSampleOwner ? 'batch' : (in_array($source->fee_type, ['batch', 'clip'], true) ? $source->fee_type : null),
            'promised_clips' => $isSampleOwner ? 1 : $source->promised_clips,
            'sample_products' => $source->sample_products ?? [],
            'sample_status' => $isSampleOwner ? 'sent' : 'pending',
            'sent_at' => today()->toDateString(),
            'notes' => 'Book lại từ đợt '.$source->code.' (tháng '.$source->cooperation_month->format('m/Y').').',
        ];

        if ($isSampleOwner) {
            $prefill['sample_followers'] = $source->sample_followers;
            $prefill['sample_revenue_30d'] = $source->sample_revenue_30d;
            $prefill['sample_product_code'] = $source->sample_product_code;
            $prefill['sample_requested_item'] = $source->sample_requested_item;
            $prefill['sample_live_count'] = 0;
        }

        return $prefill;
    }

    private static function terms(Booking $booking): string
    {
        if ($booking->fee === null) {
            return 'phí chưa rõ';
        }

        return number_format($booking->fee, 0, ',', '.').'đ '.match ($booking->fee_type) {
            'batch' => 'cả đợt', 'clip' => 'mỗi clip', default => '(chưa rõ cách tính)'
        };
    }
}
