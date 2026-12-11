<?php

namespace App\Modules\Payments\Infrastructure\Persistence;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    /** Folder on the private disk that holds the transfer screenshots. */
    public const PROOF_DIRECTORY = 'payment-proofs';

    /** At most this many screenshots per payment: a transfer split over a few banking screens. */
    public const MAX_PROOF_IMAGES = 5;

    /** Screenshots are deleted this many days after upload (payments:prune-proofs, nightly) and never backed up. */
    public const PROOF_RETENTION_DAYS = 30;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn (self $model) => $model->booking?->refreshStage());
        static::deleted(fn (self $model) => $model->booking?->refreshStage());
    }

    protected function casts(): array
    {
        return ['paid_at' => 'date', 'amount' => 'integer', 'proof_images' => 'array'];
    }

    /**
     * @return list<string> paths on the private disk, in upload order
     */
    public function proofImages(): array
    {
        return array_values(array_filter((array) $this->proof_images, 'is_string'));
    }

    public function hasProof(): bool
    {
        return $this->proofImages() !== [];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class, 'payment_request_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
