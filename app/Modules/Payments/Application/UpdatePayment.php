<?php

namespace App\Modules\Payments\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Corrects a recorded payment: amount, transfer date, transaction code, note and screenshots. The booking, the kind
 * (payout or refund) and the video it pays for stay as recorded. Every change lands in the audit log (before → after),
 * and a screenshot taken out of the list stays on disk, so nothing that was forwarded to a KOC is lost.
 */
final class UpdatePayment
{
    public function __construct(private NotifyBookingOwnerOfPayment $notify) {}

    /**
     * @param  array{amount?: mixed, paid_at?: mixed, reference?: mixed, notes?: mixed, proof_images?: mixed}  $data
     *
     * @throws ValidationException
     */
    public function handle(Payment $payment, array $data): Payment
    {
        Gate::authorize('update', $payment);
        $data = Validator::make($data, [
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof_images' => ['nullable', 'array'],
        ])->validate();
        $data['amount'] = (int) $data['amount'];
        $images = PaymentProofs::clean($data['proof_images'] ?? []);
        $data['proof_images'] = $images ?: null;

        $added = 0;
        $payment = DB::transaction(function () use ($payment, $data, $images, &$added): Payment {
            $payment = Payment::with('request')->lockForUpdate()->findOrFail($payment->id);
            $booking = Booking::with(['videos', 'payments'])->lockForUpdate()->findOrFail($payment->booking_id);

            if ($payment->video_id !== null && $payment->hasProof() && $images === []) {
                throw ValidationException::withMessages(['data.proof_images' => 'Khoản chi theo video phải giữ ít nhất một ảnh chuyển khoản.']);
            }
            if (count($images) > Payment::MAX_PROOF_IMAGES) {
                throw ValidationException::withMessages(['data.proof_images' => 'Tối đa '.Payment::MAX_PROOF_IMAGES.' ảnh cho một lần chuyển.']);
            }
            if ($payment->request !== null && $data['amount'] !== $payment->request->amount) {
                throw ValidationException::withMessages(['data.amount' => 'Khoản này theo đề xuất đã duyệt nên số tiền phải giữ '.number_format($payment->request->amount, 0, ',', '.').'đ.']);
            }
            $this->assertAmountFits($booking, $payment, $data['amount']);

            $added = count(array_diff($images, $payment->proofImages()));
            $payment->update($data);

            return $payment;
        });
        if ($added > 0) {
            $this->notify->proofAdded($payment, $added);
        }

        return $payment;
    }

    /**
     * A changed amount must keep the booking between "nothing paid" and "fully paid", counting every other payment.
     * An unchanged amount always passes, so an old record can still get its code or screenshot fixed.
     *
     * @throws ValidationException
     */
    private function assertAmountFits(Booking $booking, Payment $payment, int $amount): void
    {
        if ($amount === $payment->amount) {
            return;
        }
        if ($booking->due === null) {
            throw ValidationException::withMessages(['data.amount' => 'Cần xác định phí của đợt trước khi sửa số tiền.']);
        }
        $paidByOthers = (int) $booking->payments->where('id', '!=', $payment->id)
            ->sum(fn (Payment $other) => $other->kind === 'refund' ? -$other->amount : $other->amount);

        if ($payment->kind === 'refund' && $amount > $paidByOthers) {
            throw ValidationException::withMessages(['data.amount' => 'Số tiền hoàn không vượt số đã trả ('.number_format(max(0, $paidByOthers), 0, ',', '.').'đ).']);
        }
        if ($payment->kind !== 'refund' && $amount > $booking->due - $paidByOthers) {
            throw ValidationException::withMessages(['data.amount' => 'Số tiền không vượt phần còn phải trả của đợt ('.number_format(max(0, $booking->due - $paidByOthers), 0, ',', '.').'đ).']);
        }
    }
}
