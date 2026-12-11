<?php

namespace App\Modules\Payments\Application;

use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Adds transfer screenshots to a payment already in the ledger: one recorded before screenshots existed, or a page
 * left out. Screenshots are only ever added, so what the staff member already forwarded to the KOC stays visible.
 */
final class AttachPaymentProof
{
    public function __construct(private NotifyBookingOwnerOfPayment $notify) {}

    /**
     * @param  mixed  $paths  stored paths from the upload field
     *
     * @throws ValidationException
     */
    public function handle(Payment $payment, mixed $paths): Payment
    {
        Gate::authorize('attachProof', $payment);
        $paths = PaymentProofs::clean($paths);
        if ($paths === []) {
            throw ValidationException::withMessages(['data.proof_images' => 'Chọn ít nhất một ảnh chuyển khoản.']);
        }

        $payment = DB::transaction(function () use ($payment, $paths): Payment {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $images = [...$payment->proofImages(), ...$paths];
            if (count($images) > Payment::MAX_PROOF_IMAGES) {
                throw ValidationException::withMessages(['data.proof_images' => 'Khoản này đã có '.count($payment->proofImages()).' ảnh, chỉ thêm được tối đa '.Payment::MAX_PROOF_IMAGES.' ảnh.']);
            }
            $payment->update(['proof_images' => $images]);

            return $payment;
        });
        $this->notify->proofAdded($payment, count($paths));

        return $payment;
    }
}
