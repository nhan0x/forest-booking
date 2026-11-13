<?php

namespace App\Modules\Payments\Infrastructure\Persistence;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentRequest extends Model
{
    /** @var array<string, string> */
    public const STATUSES = ['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt, chờ chuyển', 'paid' => 'Đã chuyển', 'rejected' => 'Từ chối'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'decided_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $q->whereHas('booking', fn ($b) => $b->visibleTo($user));
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', ['pending', 'approved']);
    }
}
