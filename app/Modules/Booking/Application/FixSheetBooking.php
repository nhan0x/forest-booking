<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the few facts missing on a booking imported from the Sheet (fee, fee type, clip commitment, cancelled),
 * without asking for the full booking form. Empty fields keep what is there; nothing is guessed.
 */
final class FixSheetBooking
{
    public function __construct(private SheetReview $review) {}

    /**
     * @param  array{cancelled?: bool|null, fee?: int|string|null, fee_type?: string|null, promised_clips?: int|string|null, rows_checked?: bool|null, note?: string|null}  $input
     * @return array{changed: list<string>, confirmed_rows: int}
     */
    public function handle(Booking $booking, User $by, array $input): array
    {
        Gate::forUser($by)->authorize('update', $booking);
        $data = Validator::make($input, [
            'cancelled' => ['nullable', 'boolean'],
            'fee' => ['nullable', 'integer', 'min:0'],
            'fee_type' => ['nullable', 'in:batch,clip'],
            'promised_clips' => ['nullable', 'integer', 'min:1', 'max:200'],
            'rows_checked' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['fee' => 'phí', 'fee_type' => 'cách tính phí', 'promised_clips' => 'số clip cam kết'])->validate();

        $changes = [];
        if ($data['cancelled'] ?? false) {
            $changes['status'] = 'cancelled';
        } else {
            if (isset($data['fee']) && $data['fee'] !== '') {
                $changes['fee'] = (int) $data['fee'];
            }
            $feeType = $data['fee_type'] ?? null;
            if (($changes['fee'] ?? null) === 0 && ! $feeType) {
                $feeType = 'batch'; // freecast: nothing to split per clip
            }
            if (isset($changes['fee']) && $changes['fee'] > 0 && ! $feeType && $booking->fee_type === 'unknown') {
                throw ValidationException::withMessages(['data.fee_type' => 'Chọn phí tính cả đợt hay mỗi clip.']);
            }
            if ($feeType) {
                $changes['fee_type'] = $feeType;
            }
            if (isset($data['promised_clips']) && $data['promised_clips'] !== '') {
                $changes['promised_clips'] = (int) $data['promised_clips'];
            }
        }

        return DB::transaction(function () use ($booking, $by, $changes, $data): array {
            $changed = [];
            if ($changes !== []) {
                $booking->fill($changes);
                $changed = array_keys($booking->getDirty());
                $booking->save();
            }
            $confirmed = ($data['rows_checked'] ?? false) ? $this->review->confirm($booking, $by, $data['note'] ?? null) : 0;

            return ['changed' => $changed, 'confirmed_rows' => $confirmed];
        });
    }
}
