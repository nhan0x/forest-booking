<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SaveBooking
{
    public function __construct(private FindBookingConflicts $conflicts) {}

    public function handle(array $data, ?Booking $booking = null): Booking
    {
        $booking ? Gate::authorize('update', $booking) : Gate::authorize('create', Booking::class);
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());
        $data['status'] ??= $booking?->status ?? 'active';
        if (auth()->user()->role === 'staff') {
            $data['owner_id'] = $booking?->owner_id ?? auth()->id();
        }
        $data['owner_id'] ??= $booking?->owner_id ?? auth()->id();
        if ($isSampleOwner) {
            $data['fee'] ??= $booking?->fee ?? 0;
            $data['fee_type'] ??= $booking?->fee_type ?? 'batch';
            $data['promised_clips'] ??= $booking?->promised_clips ?? 1;
            $data['sample_status'] ??= $booking?->sample_status ?? 'sent';
            $data['sample_live_count'] = isset($data['sample_live_count']) && $data['sample_live_count'] !== '' ? (int) $data['sample_live_count'] : ($booking?->sample_live_count ?? 0);
        }
        if (preg_match('/^\d{4}-\d{2}$/', (string) ($data['cooperation_month'] ?? ''))) {
            $data['cooperation_month'] .= '-01';
        }
        $data = Validator::make($data, [
            'creator_id' => ['required', 'integer', 'exists:creators,id'], 'owner_id' => ['required', 'integer', 'exists:users,id'],
            'cooperation_month' => ['required', 'date'], 'fee' => [$booking && $booking->fee === null ? 'nullable' : 'required', 'integer', 'min:0'], 'fee_type' => ['required', 'in:batch,clip'],
            'promised_clips' => ['required', 'integer', 'min:1'], 'sample_products' => ['required', 'array', 'min:1'],
            'sample_products.*' => ['integer', 'exists:products,id'], 'sample_status' => ['required', 'in:pending,sent'],
            'sent_at' => ['nullable', 'date'], 'status' => ['required', 'in:active,cancelled'], 'notes' => ['nullable', 'string', 'max:10000'],
            'air_deadline' => ['nullable', 'date'], 'awaiting_demo' => ['nullable', 'boolean'], 'acknowledge_conflict' => ['nullable', 'boolean'],
            'sample_followers' => ['nullable', 'string', 'max:40'],
            'sample_revenue_30d' => ['nullable', 'string', 'max:60'],
            'sample_product_code' => ['nullable', 'string', 'max:60'],
            'sample_requested_item' => ['nullable', 'string', 'max:160'],
            'sample_order_status' => ['nullable', 'string', 'max:80'],
            'sample_tracking_status' => ['nullable', 'string', 'max:80'],
            'sample_live_count' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], ['fee.required' => 'Nhập phí đã thỏa thuận (0 nếu freecast).', 'fee_type.required' => 'Chọn phí tính cả đợt hay mỗi clip.'])->validate();
        $owner = User::whereKey($data['owner_id'])->whereIn('role', User::BOOKING_OWNER_ROLES)->first();
        if (! $owner) {
            throw ValidationException::withMessages(['data.owner_id' => 'Chọn nhân viên phụ trách.']);
        }
        if (auth()->user()->role === 'staff') {
            $data['owner_id'] = $booking?->owner_id ?? auth()->id();
        }
        if ($data['sample_status'] === 'sent' && empty($data['sent_at'])) {
            $data['sent_at'] = $booking?->sent_at ?? today()->toDateString();
        }
        if ($data['sample_status'] !== 'sent') {
            $data['sent_at'] = $booking?->sent_at;
        }
        $data['cooperation_month'] = Carbon::parse($data['cooperation_month'])->startOfMonth()->toDateString();
        $data['sample_products'] = array_values(array_map('intval', $data['sample_products']));
        if ($isSampleOwner && blank($data['sample_product_code'] ?? null)) {
            $data['sample_product_code'] = SampleBrandWorkspace::defaultProductCodeFor($data['sample_products'][0] ?? null);
        }
        if ($data['sample_status'] === 'sent' && empty($data['air_deadline']) && ! $isSampleOwner) {
            $data['air_deadline'] = $booking?->air_deadline?->toDateString() ?? Carbon::parse($data['sent_at'])->addDays(BookingStage::DEFAULT_AIR_DAYS)->toDateString();
        }
        $data['awaiting_demo'] = (bool) ($data['awaiting_demo'] ?? $booking?->awaiting_demo ?? false);
        $acknowledged = (bool) ($data['acknowledge_conflict'] ?? false);
        unset($data['acknowledge_conflict']);
        $isNewPairing = ! $booking || (int) $booking->creator_id !== (int) $data['creator_id'] || $booking->cooperation_month->toDateString() !== $data['cooperation_month'];
        if ($isNewPairing && $data['status'] === 'active') {
            $warnings = $this->conflicts->warnings((int) $data['creator_id'], $data['cooperation_month'], (int) $data['owner_id'], $booking?->id);
            if ($warnings && ! $acknowledged) {
                throw ValidationException::withMessages(['data.creator_id' => implode(' ', $warnings).' Tích "Đã trao đổi, vẫn book" để tiếp tục.']);
            }
            if ($warnings) {
                $data['notes'] = trim(($data['notes'] ?? '')."\n[".now()->format('d/m/Y').'] '.auth()->user()->name.' xác nhận vẫn book: '.implode(' ', $warnings));
            }
        }

        return DB::transaction(function () use ($data, $booking, $owner) {
            if (! $booking) {
                $data['code'] = 'FH-'.now()->format('ym').'-'.Str::upper(Str::random(8));
                $this->moveCreatorToBookingManager((int) $data['creator_id'], $owner);
            }
            $booking ??= new Booking;
            $booking->fill($data)->save();

            return $booking;
        });
    }

    /**
     * A manager who books a KOC personally takes the KOC over in the directory, so it is no longer listed under the staff member who added it.
     */
    private function moveCreatorToBookingManager(int $creatorId, User $owner): void
    {
        if ($owner->role !== 'manager') {
            return;
        }

        Creator::whereKey($creatorId)->where(fn ($q) => $q->whereNull('owner_id')->orWhere('owner_id', '!=', $owner->id))->first()?->update(['owner_id' => $owner->id]);
    }
}
