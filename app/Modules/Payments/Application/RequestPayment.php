<?php

namespace App\Modules\Payments\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Staff propose a payout; it waits for the manager. Open requests count against the balance, so the same debt
 * cannot be requested twice.
 */
final class RequestPayment
{
    public function handle(array $data): PaymentRequest
    {
        Gate::authorize('create', PaymentRequest::class);
        $data = Validator::make($data, [
            'booking_id' => ['required', 'integer', 'exists:bookings,id'], 'amount' => ['required', 'integer', 'min:1'],
            'payee' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return DB::transaction(function () use ($data) {
            $booking = Booking::visibleTo(auth()->user())->lockForUpdate()->findOrFail($data['booking_id']);
            $available = self::requestable($booking);
            if ($available === null) {
                throw ValidationException::withMessages(['data.booking_id' => 'Cần xác định phí của đợt trước khi đề xuất chi.']);
            }
            if ($data['amount'] > $available) {
                throw ValidationException::withMessages(['data.amount' => 'Chỉ còn có thể đề xuất '.number_format($available, 0, ',', '.').' đ (đã trừ khoản đã trả và đề xuất đang chờ).']);
            }

            return PaymentRequest::create([...$data, 'requested_by' => auth()->id(), 'status' => 'pending']);
        });
    }

    /**
     * Bank details staff already typed in the sheet ("Thông tin Thanh toán"), to prefill the request.
     */
    public static function suggestedPayee(Booking $booking): ?string
    {
        foreach (BookingSourceRow::where('booking_id', $booking->id)->orderBy('source_row')->get() as $row) {
            foreach ($row->payload['headers'] ?? [] as $column => $label) {
                $label = mb_strtolower((string) $label);
                if (str_contains($label, 'thông tin') && str_contains($label, 'thanh toán') && filled($row->payload['resolved'][$column] ?? null)) {
                    return trim($row->payload['resolved'][$column]);
                }
            }
        }

        return null;
    }

    /**
     * Balance still owed minus requests already waiting; null when the fee is unknown.
     */
    public static function requestable(Booking $booking, ?int $exceptRequestId = null): ?int
    {
        if ($booking->balance === null) {
            return null;
        }
        $open = (int) PaymentRequest::where('booking_id', $booking->id)->open()->when($exceptRequestId, fn ($q) => $q->whereKeyNot($exceptRequestId))->sum('amount');

        return max(0, $booking->balance - $open);
    }
}
