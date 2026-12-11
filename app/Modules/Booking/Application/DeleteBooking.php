<?php

namespace App\Modules\Booking\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Application\DeleteVideo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Removes a booking created by mistake together with its videos. A booking that money already moved for
 * (a payment or a payment request) stays: it is cancelled instead, so the books still add up.
 */
final class DeleteBooking
{
    public function __construct(private DeleteVideo $deleteVideo) {}

    /**
     * @throws ValidationException when the booking has a payment or a payment request
     */
    public function handle(Booking $booking): void
    {
        Gate::authorize('update', $booking);
        if ($booking->payments()->exists() || $booking->paymentRequests()->exists()) {
            throw ValidationException::withMessages(['booking' => 'Đợt '.$booking->code.' đã có thanh toán hoặc đề xuất chi nên không xoá được. Nếu không hợp tác nữa, bấm Sửa và chọn trạng thái "Đã hủy".']);
        }

        DB::transaction(function () use ($booking): void {
            foreach ($booking->videos()->get() as $video) {
                $this->deleteVideo->handle($video);
            }
            $booking->sourceRows()->update(['booking_id' => null]);
            $booking->delete();
        });
    }
}
