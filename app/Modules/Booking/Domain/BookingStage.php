<?php

namespace App\Modules\Booking\Domain;

/**
 * Where a booking is in its life: sample → (demo) → air → paid. Derived from the booking's own data,
 * so staff never have to keep a free-text status column in sync by hand.
 */
enum BookingStage: string
{
    case Unknown = 'unknown';
    case New = 'new';
    case SampleSent = 'sample_sent';
    case Demo = 'demo';
    case Airing = 'airing';
    case Aired = 'aired';
    case Done = 'done';
    case Cancelled = 'cancelled';

    /** Days after sending the sample before the first clip is due, when staff leave the deadline empty. */
    public const DEFAULT_AIR_DAYS = 7;

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Chưa rõ (từ Sheet)',
            self::New => 'Chưa gửi mẫu',
            self::SampleSent => 'Đã gửi mẫu, chờ clip',
            self::Demo => 'Đang làm/duyệt demo',
            self::Airing => 'Đang air, chưa đủ clip',
            self::Aired => 'Đủ clip, chờ thanh toán',
            self::Done => 'Hoàn tất',
            self::Cancelled => 'Đã hủy',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Unknown, self::New => 'gray',
            self::SampleSent, self::Demo => 'info',
            self::Airing => 'warning',
            self::Aired => 'primary',
            self::Done => 'success',
            self::Cancelled => 'danger',
        };
    }

    /**
     * Stages where the KOC still owes clips, so an air deadline applies.
     *
     * @return list<self>
     */
    public static function waitingForClips(): array
    {
        return [self::SampleSent, self::Demo, self::Airing];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }

    public static function derive(string $status, ?string $sampleStatus, bool $awaitingDemo, int $videoCount, ?int $promisedClips, ?int $balance): self
    {
        if ($status === 'cancelled') {
            return self::Cancelled;
        }
        if ($promisedClips !== null && $videoCount >= $promisedClips) {
            return $balance === 0 ? self::Done : self::Aired;
        }
        if ($videoCount > 0) {
            return self::Airing;
        }
        if ($awaitingDemo) {
            return self::Demo;
        }

        return match ($sampleStatus) {
            'sent' => self::SampleSent,
            'pending' => self::New,
            default => self::Unknown,
        };
    }
}
