<?php

namespace App\Modules\Payments\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RecordPayment
{
    public function handle(array $data): Payment
    {
        Gate::authorize('create', Payment::class);
        $data = Validator::make($data, [
            'booking_id' => ['required', 'integer', 'exists:bookings,id'], 'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return DB::transaction(function () use ($data) {
            $booking = Booking::lockForUpdate()->findOrFail($data['booking_id']);
            if ($booking->due === null || $booking->balance === null) {
                throw ValidationException::withMessages(['data.booking_id' => 'Cần xác định phí trước khi ghi nhận thanh toán.']);
            }
            if ((int) $data['amount'] <= 0 || (int) $data['amount'] > $booking->balance) {
                throw ValidationException::withMessages(['data.amount' => 'Số tiền phải lớn hơn 0 và không vượt số còn thiếu.']);
            }

            return Payment::create([...$data, 'recorded_by' => auth()->id()]);
        });
    }
}
