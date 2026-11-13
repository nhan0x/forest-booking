<?php

namespace App\Modules\Booking\Infrastructure\Persistence;

use App\Models\User;
use App\Modules\Booking\Domain\BookingAmounts;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['cooperation_month' => 'date', 'sent_at' => 'date', 'sample_products' => 'array', 'fee' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Creator::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $user->role === 'staff' ? $q->where('owner_id', $user->id) : $q;
    }

    public function getDueAttribute(): ?int
    {
        if ($this->fee_type === 'unknown' && $this->fee !== 0) {
            return null;
        }

        return BookingAmounts::due($this->fee, $this->fee_type, $this->videos->pluck('clip_fee')->all());
    }

    public function getPaidAttribute(): int
    {
        return (int) $this->payments->sum('amount');
    }

    public function getBalanceAttribute(): ?int
    {
        return $this->due === null ? null : max(0, $this->due - $this->paid);
    }

    public function getPaymentStatusAttribute(): string
    {
        if ($this->source_payment && ! $this->paid) {
            return $this->source_payment.' (Sheet)';
        }

        return BookingAmounts::paymentStatus($this->due, $this->paid);
    }

    public function getProgressAttribute(): string
    {
        return $this->promised_clips === null ? $this->videos->count().' link · chưa rõ cam kết' : $this->videos->count().'/'.$this->promised_clips;
    }

    public function getNeedsReminderAttribute(): bool
    {
        return $this->status === 'active' && $this->sample_status === 'sent' && $this->sent_at && $this->sent_at->lte(today()->subDays(3)) && $this->videos->isEmpty();
    }
}
