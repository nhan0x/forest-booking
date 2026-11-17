<?php

namespace App\Modules\Booking\Infrastructure\Persistence;

use App\Models\User;
use App\Modules\Booking\Domain\BookingAmounts;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn (self $booking) => $booking->refreshStage());
    }

    protected function casts(): array
    {
        return ['cooperation_month' => 'date', 'sent_at' => 'date', 'air_deadline' => 'date', 'sample_products' => 'array', 'fee' => 'integer', 'awaiting_demo' => 'boolean', 'stage' => BookingStage::class];
    }

    /**
     * Recompute the stage from clips, payments and sample status. Saved quietly: it is derived data, not an edit.
     */
    public function refreshStage(): BookingStage
    {
        $this->unsetRelation('videos')->unsetRelation('payments');
        $stage = BookingStage::derive($this->status, $this->sample_status, (bool) $this->awaiting_demo, $this->videos->count(), $this->promised_clips, $this->balance);
        if ($this->stage !== $stage) {
            $this->stage = $stage;
            $this->saveQuietly();
        }

        return $stage;
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->air_deadline !== null && $this->air_deadline->lt(today()) && in_array($this->stage, BookingStage::waitingForClips(), true);
    }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->whereDate('air_deadline', '<', today())->whereIn('stage', array_map(fn (BookingStage $s) => $s->value, BookingStage::waitingForClips()));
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

    /**
     * The Google Sheet rows this booking was imported from (kept for reconciliation history).
     */
    public function sourceRows(): HasMany
    {
        return $this->hasMany(BookingSourceRow::class);
    }

    /**
     * One search box for a booking: its code, the KOC's name, or the KOC's TikTok ID with or without "@".
     */
    public function scopeMatchingSearch(Builder $q, string $search): Builder
    {
        $term = trim($search);
        $handle = mb_strtolower(ltrim($term, '@'));

        return $q->where(fn (Builder $q) => $q->where('bookings.code', 'like', '%'.$term.'%')
            ->orWhereHas('creator', fn (Builder $c) => $c->where('name', 'like', '%'.$term.'%')->orWhere('tiktok_id', 'like', '%'.$handle.'%')));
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

    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class);
    }

    /**
     * Money actually out: transfers minus refunds the KOC sent back.
     */
    public function getPaidAttribute(): int
    {
        return (int) $this->payments->sum(fn (Payment $p) => $p->kind === 'refund' ? -$p->amount : $p->amount);
    }

    public function getBalanceAttribute(): ?int
    {
        return $this->due === null ? null : max(0, $this->due - $this->paid);
    }

    /**
     * Money still to come if the KOC posts every promised clip: per-clip bookings only (a batch fee is already owed in full).
     * Null when the fee or the commitment is unknown.
     */
    public function getUpcomingAttribute(): ?int
    {
        if ($this->fee_type !== 'clip') {
            return $this->fee === null ? null : 0;
        }
        if ($this->fee === null || $this->promised_clips === null) {
            return null;
        }

        return max(0, $this->promised_clips - $this->videos->count()) * $this->fee;
    }

    public function getPaymentStatusAttribute(): string
    {
        if ($this->source_payment && ! $this->paid) {
            return $this->source_payment.' (Sheet)';
        }

        $status = BookingAmounts::paymentStatus($this->due, $this->paid);
        if ($this->fee_type === 'clip' && $this->promised_clips !== null && $this->videos->count() < $this->promised_clips && in_array($status, ['Đã trả', 'Chưa trả', 'Đã trả một phần'], true)) {
            return $status.' · '.$this->videos->count().'/'.$this->promised_clips.' clip đã lên';
        }

        return $status;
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
