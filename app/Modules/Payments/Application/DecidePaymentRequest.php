<?php

namespace App\Modules\Payments\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecidePaymentRequest
{
    public function handle(PaymentRequest $request, bool $approve, ?string $note = null): PaymentRequest
    {
        Gate::authorize('decide', $request);
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['data.decision_note' => 'Ghi lý do từ chối để nhân viên biết cần sửa gì.']);
        }

        return DB::transaction(function () use ($request, $approve, $note) {
            $booking = Booking::lockForUpdate()->findOrFail($request->booking_id);
            if ($approve && $request->amount > (int) RequestPayment::requestable($booking, $request->id)) {
                throw ValidationException::withMessages(['data.amount' => 'Số tiền vượt số còn nợ của đợt; cần từ chối hoặc kiểm tra lại phí.']);
            }
            $request->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => auth()->id(), 'decided_at' => now(), 'decision_note' => $note]);

            return $request;
        });
    }
}
