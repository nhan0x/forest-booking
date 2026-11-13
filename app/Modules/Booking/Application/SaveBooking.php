<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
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
    public function handle(array $data, ?Booking $booking = null): Booking
    {
        $booking ? Gate::authorize('update', $booking) : Gate::authorize('create', Booking::class);
        $data = Validator::make($data, [
            'creator_id' => ['required', 'integer', 'exists:creators,id'], 'owner_id' => ['required', 'integer', 'exists:users,id'],
            'cooperation_month' => ['required', 'date'], 'fee' => [$booking && $booking->fee === null ? 'nullable' : 'required', 'integer', 'min:0'], 'fee_type' => ['required', 'in:batch,clip'],
            'promised_clips' => ['required', 'integer', 'min:1'], 'sample_products' => ['required', 'array', 'min:1'],
            'sample_products.*' => ['in:Dầu ủ,Xịt,Cặp gội xả,Combo ủ xịt'], 'sample_status' => ['required', 'in:pending,sent'],
            'sent_at' => ['nullable', 'date'], 'status' => ['required', 'in:active,cancelled'], 'notes' => ['nullable', 'string', 'max:10000'],
        ], ['fee.required' => 'Nhập phí đã thỏa thuận (0 nếu freecast).', 'fee_type.required' => 'Chọn phí tính cả đợt hay mỗi clip.'])->validate();
        if (! User::whereKey($data['owner_id'])->where('role', 'staff')->exists()) {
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
        if (! Creator::whereKey($data['creator_id'])->when(auth()->user()->role === 'staff', fn ($q) => $q->where(fn ($q) => $q->where('created_by', auth()->id())->orWhereHas('bookings', fn ($b) => $b->where('owner_id', auth()->id()))))->exists()) {
            throw ValidationException::withMessages(['data.creator_id' => 'Không có quyền dùng KOC này.']);
        }
        $data['cooperation_month'] = Carbon::parse($data['cooperation_month'])->startOfMonth()->toDateString();

        return DB::transaction(function () use ($data, $booking) {
            if (! $booking) {
                $data['code'] = 'FH-'.now()->format('ym').'-'.Str::upper(Str::random(8));
            }
            $booking ??= new Booking;
            $booking->fill($data)->save();

            return $booking;
        });
    }
}
