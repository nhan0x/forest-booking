<?php

namespace App\Modules\Payments\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Records money that actually moved. Payouts are recorded directly from a video with an ads code (or a legacy
 * approved request; the manager may also record directly); refunds are money the KOC sent back and reduce what was paid.
 * A payout for a video must carry the transfer screenshot; the staff member in charge is notified and can open it.
 */
final class RecordPayment
{
    public function __construct(private NotifyBookingOwnerOfPayment $notify) {}

    public function handle(array $data): Payment
    {
        Gate::authorize('create', Payment::class);
        $data = Validator::make($data, [
            'booking_id' => ['required_without_all:payment_request_id,video_id', 'nullable', 'integer', 'exists:bookings,id'],
            'payment_request_id' => ['nullable', 'integer', 'exists:payment_requests,id'],
            'video_id' => ['nullable', 'integer', 'exists:videos,id'],
            'kind' => ['nullable', 'in:payment,refund'],
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof_images' => ['nullable', 'array'],
        ])->validate();
        $data['kind'] ??= 'payment';
        $data['proof_images'] = PaymentProofs::clean($data['proof_images'] ?? []) ?: null;
        if (isset($data['video_id']) && $data['proof_images'] === null) {
            throw ValidationException::withMessages(['data.proof_images' => 'Đính kèm ảnh chuyển khoản để nhân viên gửi lại cho KOC.']);
        }

        $payment = DB::transaction(function () use ($data) {
            $request = isset($data['payment_request_id']) ? PaymentRequest::lockForUpdate()->findOrFail($data['payment_request_id']) : null;
            $video = isset($data['video_id']) ? Video::with(['booking.videos', 'booking.payments', 'payment'])->lockForUpdate()->findOrFail($data['video_id']) : null;

            if ($video) {
                Gate::authorize('pay', $video);
                if (Payment::where('video_id', $video->id)->exists()) {
                    throw ValidationException::withMessages(['data.video_id' => 'Video này đã được ghi nhận chuyển khoản.']);
                }
                $data['booking_id'] = $video->booking_id;
                $data['kind'] = 'payment';
            } elseif ($request) {
                Gate::authorize('pay', $request);
                $data['booking_id'] = $request->booking_id;
                $data['kind'] = 'payment';
                if ($data['amount'] !== $request->amount) {
                    throw ValidationException::withMessages(['data.amount' => 'Số tiền phải đúng số đã duyệt ('.number_format($request->amount, 0, ',', '.').'đ). Cần khác thì đề xuất lại.']);
                }
            } elseif ($data['kind'] === 'payment' && auth()->user()->role !== 'manager') {
                throw ValidationException::withMessages(['data.video_id' => 'Chọn video đã có mã ads để ghi nhận chuyển khoản.']);
            }
            $booking = Booking::lockForUpdate()->findOrFail($data['booking_id']);
            if ($booking->due === null || $booking->balance === null) {
                throw ValidationException::withMessages(['data.booking_id' => 'Cần xác định phí trước khi ghi nhận thanh toán.']);
            }
            if ($data['kind'] === 'refund' && $data['amount'] > $booking->paid) {
                throw ValidationException::withMessages(['data.amount' => 'Số tiền hoàn không vượt số đã trả ('.number_format($booking->paid, 0, ',', '.').'đ).']);
            }
            if ($data['kind'] === 'payment' && $data['amount'] > $booking->balance) {
                throw ValidationException::withMessages(['data.amount' => 'Số tiền phải lớn hơn 0 và không vượt số còn thiếu.']);
            }
            $payment = Payment::create([...$data, 'recorded_by' => auth()->id()]);
            $request?->update(['status' => 'paid']);

            return $payment;
        });
        $this->notify->paid($payment);

        return $payment;
    }
}
