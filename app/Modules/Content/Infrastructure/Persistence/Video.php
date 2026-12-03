<?php

namespace App\Modules\Content\Infrastructure\Persistence;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Video extends Model
{
    public const PAYMENT_DUE_DAYS = 7;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn (self $model) => $model->booking?->refreshStage());
        static::deleted(fn (self $model) => $model->booking?->refreshStage());
    }

    protected function casts(): array
    {
        return [
            'published_at' => 'date',
            'clip_fee' => 'integer',
            'ads_code_added_at' => 'datetime',
            'payment_due_at' => 'date',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function hasAdsCode(): bool
    {
        return filled(trim((string) $this->ads_code));
    }

    public function getIsPaidAttribute(): bool
    {
        if ($this->payment !== null) {
            return true;
        }

        return $this->booking !== null
            && $this->booking->due !== null
            && $this->booking->due > 0
            && $this->booking->balance === 0;
    }

    public function getPayableAmountAttribute(): ?int
    {
        if ($this->booking === null || $this->booking->due === null) {
            return null;
        }

        if ($this->payment !== null) {
            return $this->payment->amount;
        }

        if ($this->booking->balance === 0) {
            return 0;
        }

        if ($this->booking->fee_type === 'clip') {
            $fee = $this->clip_fee ?? $this->booking->fee;

            return $fee === null ? null : min($fee, $this->booking->balance);
        }

        return $this->booking->balance;
    }

    public function getPaymentStateAttribute(): string
    {
        if ($this->is_paid) {
            return 'paid';
        }

        if (! $this->hasAdsCode()) {
            return 'missing_ads';
        }

        if ($this->booking === null || $this->booking->due === null) {
            return 'unknown_fee';
        }

        if ($this->booking->due === 0) {
            return 'no_fee';
        }

        if ($this->payment_due_at !== null && $this->payment_due_at->lt(today())) {
            return 'overdue';
        }

        return 'pending';
    }

    public function scopeWithAdsCode(Builder $query): Builder
    {
        return $query->whereNotNull('ads_code')->where('ads_code', '!=', '');
    }

    public function scopeAwaitingPayment(Builder $query): Builder
    {
        return $query->withAdsCode()
            ->whereDoesntHave('payment')
            ->whereHas('booking', function (Builder $booking): void {
                $booking->where('status', 'active')
                    ->where('fee', '>', 0)
                    ->whereRaw(
                        "COALESCE((SELECT SUM(CASE WHEN kind = 'refund' THEN -amount ELSE amount END) FROM payments WHERE payments.booking_id = bookings.id), 0) < CASE WHEN bookings.fee_type = 'clip' THEN COALESCE((SELECT SUM(COALESCE(v.clip_fee, bookings.fee)) FROM videos v WHERE v.booking_id = bookings.id), 0) ELSE bookings.fee END"
                    );
            });
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereHas('payment')
                ->orWhereHas('booking', function (Builder $booking): void {
                    $booking->where('fee', '>', 0)
                        ->whereRaw(
                            "COALESCE((SELECT SUM(CASE WHEN kind = 'refund' THEN -amount ELSE amount END) FROM payments WHERE payments.booking_id = bookings.id), 0) >= CASE WHEN bookings.fee_type = 'clip' THEN COALESCE((SELECT SUM(COALESCE(v.clip_fee, bookings.fee)) FROM videos v WHERE v.booking_id = bookings.id), 0) ELSE bookings.fee END"
                        );
                });
        });
    }

    public function scopePaymentOverdue(Builder $query): Builder
    {
        return $query->awaitingPayment()->whereDate('payment_due_at', '<', today());
    }
}
