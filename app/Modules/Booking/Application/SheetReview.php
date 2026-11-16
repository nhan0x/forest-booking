<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Reconciliation of bookings that came from the Google Sheet, grouped per booking.
 *
 * A booking needs review while it has open source-row reasons or its money / clip commitment is still unclear.
 * Only a booking the app can prove finished (all promised clips in, the fee known, recorded payments equal to the fee)
 * leaves the default list. Nothing is assumed: an unknown fee is never 0 and a "paid" note in the Sheet is never
 * treated as a recorded payment.
 */
final class SheetReview
{
    public const MONEY = 'money';

    public const COMMITMENT = 'commitment';

    public const VIDEO = 'video';

    public const OTHER = 'other';

    /** @var array<string, string> */
    public const CATEGORIES = [
        self::MONEY => 'Tiền chưa rõ',
        self::COMMITMENT => 'Số clip cam kết chưa rõ',
        self::VIDEO => 'Video chưa khớp',
        self::OTHER => 'Khác',
    ];

    /** @var array<string, string> */
    public const SHORT_LABELS = [self::MONEY => 'Tiền', self::COMMITMENT => 'Cam kết', self::VIDEO => 'Video', self::OTHER => 'Khác'];

    /** Badge colour per to-do label prefix (money and commitment first). */
    public const TASK_COLORS = ['Nhập phí' => 'danger', 'Chọn cả đợt' => 'danger', 'Nhập số clip' => 'warning', 'Kiểm tra' => 'info', 'Xem' => 'gray', 'Kế toán' => 'gray'];

    /** Prefixes of the reasons the importer writes, per category. Anything else counts as "other". */
    private const MARKERS = [
        self::MONEY => ['Phí chưa đủ rõ để tính', 'Chưa rõ phí cả đợt hay mỗi clip'],
        self::VIDEO => ['Video đã tồn tại', 'Video xuất hiện ở nhiều đợt', 'Kênh trong link video khác ID KOC', 'ID khác đường dẫn kênh', 'Link rút gọn', 'Link cần đối chiếu'],
        self::OTHER => ['Thiếu ngày đăng', 'Thiếu hoặc sai ID KOC', 'Sản phẩm', 'Tab của', 'Chưa ghi người phụ trách', 'Năm đăng', 'Sheet đã sửa'],
    ];

    /** @var array<int, true>|null */
    private ?array $settled = null;

    public static function categoryOf(string $reason): string
    {
        foreach ([self::MONEY, self::VIDEO] as $category) {
            foreach (self::MARKERS[$category] as $marker) {
                if (str_starts_with($reason, $marker)) {
                    return $category;
                }
            }
        }

        return self::OTHER;
    }

    /**
     * Bookings created from the Sheet that the viewer may see; by default only those still needing reconciliation.
     */
    public function bookings(User $viewer, bool $includeSettled = false): Builder
    {
        $query = Booking::visibleTo($viewer)->whereExists(fn (QueryBuilder $q) => $q->select(DB::raw(1))->from('booking_source_rows')->whereColumn('booking_source_rows.booking_id', 'bookings.id'));

        return $includeSettled ? $query : $this->whereNeedsReview($query);
    }

    /**
     * Open source-row reasons, or money / clip commitment still unclear; bookings proven finished are left out.
     */
    public function whereNeedsReview(Builder $query): Builder
    {
        return $query->whereNotIn('bookings.id', array_keys($this->settledIds()))
            ->where(fn (Builder $q) => $q->whereExists($this->openRows())
                ->orWhere(fn (Builder $q) => $q->where('bookings.status', '!=', 'cancelled')
                    ->where(fn (Builder $q) => $q->whereNull('bookings.promised_clips')->orWhere('bookings.stage', 'done')->orWhere($this->moneyUnclear()))));
    }

    /**
     * Bookings where the owner still has something to fill in or check: fee, fee type, clip commitment, or open Sheet notes.
     */
    public function whereStaffWork(Builder $query): Builder
    {
        return $query->whereNotIn('bookings.id', array_keys($this->settledIds()))
            ->where(fn (Builder $q) => $q->whereExists($this->openRows())
                ->orWhere(fn (Builder $q) => $q->where('bookings.status', '!=', 'cancelled')
                    ->where(fn (Builder $q) => $q->whereNull('bookings.promised_clips')->orWhere($this->feeUnclear()))));
    }

    /**
     * Bookings where only a manager / accountant can act: payment noted in the Sheet but not recorded, or paid more than the fee.
     */
    public function wherePaymentWork(Builder $query): Builder
    {
        return $query->whereNotIn('bookings.id', array_keys($this->settledIds()))->where('bookings.status', '!=', 'cancelled')
            ->where(fn (Builder $q) => $q->where('bookings.stage', 'done')->orWhere($this->paymentUnclear()));
    }

    /**
     * Short to-do labels for one booking, in the order staff should do them.
     *
     * @return list<array{key: string, label: string, color: string}>
     */
    public function tasks(Booking $booking): array
    {
        $tasks = [];
        $open = $booking->sourceRows->filter(fn (BookingSourceRow $row) => self::isOpen($row));
        if ($booking->status !== 'cancelled') {
            if ($booking->fee === null) {
                $tasks[] = ['key' => 'fee', 'label' => 'Nhập phí', 'color' => 'danger'];
            } elseif ($booking->fee_type === 'unknown' && $booking->fee !== 0) {
                $tasks[] = ['key' => 'fee_type', 'label' => 'Chọn cả đợt / mỗi clip', 'color' => 'danger'];
            } elseif ($booking->fee_type === 'clip' && ($missing = $booking->videos->whereNull('clip_fee')->count()) > 0) {
                $tasks[] = ['key' => 'clip_fee', 'label' => "Nhập phí {$missing} clip", 'color' => 'danger'];
            }
            if ($booking->promised_clips === null) {
                $tasks[] = ['key' => 'commitment', 'label' => 'Nhập số clip cam kết', 'color' => 'warning'];
            }
        }
        $videoRows = $open->filter(fn (BookingSourceRow $row) => collect($row->issues)->contains(fn (string $r) => self::categoryOf($r) === self::VIDEO))->count();
        if ($videoRows) {
            $tasks[] = ['key' => 'video', 'label' => "Kiểm tra {$videoRows} link", 'color' => 'info'];
        }
        $noteRows = $open->filter(fn (BookingSourceRow $row) => collect($row->issues)->contains(fn (string $r) => self::categoryOf($r) !== self::VIDEO))->count();
        if ($noteRows) {
            $tasks[] = ['key' => 'notes', 'label' => "Xem {$noteRows} ghi chú Sheet", 'color' => 'gray'];
        }
        if ($booking->status !== 'cancelled') {
            $due = $booking->due;
            if (filled($booking->source_payment) && $booking->paid === 0 && $due !== 0) {
                $tasks[] = ['key' => 'payment', 'label' => 'Kế toán: đối chiếu thanh toán', 'color' => 'gray'];
            } elseif ($due !== null && $booking->paid > $due) {
                $tasks[] = ['key' => 'payment', 'label' => 'Kế toán: trả vượt phí', 'color' => 'gray'];
            }
        }

        return $tasks;
    }

    /**
     * Narrow a booking query to one problem category.
     */
    public function whereCategory(Builder $query, string $category): Builder
    {
        return match ($category) {
            self::COMMITMENT => $query->where('bookings.status', '!=', 'cancelled')->whereNull('bookings.promised_clips'),
            self::MONEY => $query->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('bookings.status', '!=', 'cancelled')->where($this->moneyUnclear()))
                ->orWhereExists($this->openRows(self::MARKERS[self::MONEY]))),
            self::VIDEO => $query->whereExists($this->openRows(self::MARKERS[self::VIDEO])),
            default => $query->whereExists($this->openRows(self::MARKERS[self::OTHER])),
        };
    }

    /**
     * Plain-language problems of one booking: booking-level first, then the open source-row reasons grouped by wording.
     *
     * @param  Collection<int, BookingSourceRow>  $rows  all source rows of the booking
     * @return list<array{category: string, text: string}>
     */
    public function problems(Booking $booking, Collection $rows): array
    {
        $problems = [];
        $moneyGap = false;
        if ($booking->status !== 'cancelled') {
            $clips = $booking->videos->count();
            if ($booking->fee === null) {
                $sheetFees = $rows->pluck('source_fee')->filter(fn ($fee) => filled($fee))->unique()->values();
                $problems[] = [self::MONEY, 'Chưa có phí. '.($sheetFees->isEmpty() ? 'Ô phí trên Sheet để trống.' : 'Sheet ghi: “'.$sheetFees->implode('”, “').'”.')];
                $moneyGap = true;
            } elseif ($booking->fee_type === 'unknown' && $booking->fee !== 0) {
                $problems[] = [self::MONEY, 'Phí '.self::money($booking->fee).' chưa rõ là cả đợt hay mỗi clip.'];
                $moneyGap = true;
            } elseif ($booking->fee_type === 'clip' && ($missing = $booking->videos->whereNull('clip_fee')->count()) > 0) {
                $problems[] = [self::MONEY, "{$missing}/{$clips} clip chưa có phí riêng, chưa tính được tổng phí."];
                $moneyGap = true;
            }
            $due = $booking->due;
            $paid = $booking->paid;
            if (filled($booking->source_payment) && $paid === 0 && $due !== 0) {
                $problems[] = [self::MONEY, 'Sheet ghi thanh toán “'.$booking->source_payment.'” nhưng web chưa ghi khoản chi nào.'];
            }
            if ($due !== null && $paid > $due) {
                $problems[] = [self::MONEY, 'Đã ghi trả '.self::money($paid).', nhiều hơn phí '.self::money($due).'.'];
            }
            if ($booking->promised_clips === null) {
                $problems[] = [self::COMMITMENT, "Chưa có số clip cam kết (đang có {$clips} link)."];
            }
        }

        $grouped = [];
        foreach ($rows->filter(fn (BookingSourceRow $row) => self::isOpen($row)) as $row) {
            foreach ($row->issues as $reason) {
                $category = self::categoryOf($reason);
                if ($category === self::MONEY && $moneyGap) {
                    continue; // already said above, with the Sheet values
                }
                $general = self::explain($reason, $row, withValues: false);
                $grouped[$general] ??= ['category' => $category, 'rows' => [], 'detailed' => self::explain($reason, $row)];
                $grouped[$general]['rows'][] = $row->source_row;
            }
        }
        foreach ($grouped as $general => $group) {
            $lines = array_values(array_unique($group['rows']));
            // One row: show its own cell values. Several rows: one sentence for all of them; values are in "Xem dòng nguồn".
            $problems[] = [$group['category'], (count($lines) === 1 ? $group['detailed'] : $general).' (dòng '.implode(', ', $lines).')'];
        }
        $order = array_flip(array_keys(self::CATEGORIES));
        usort($problems, fn (array $a, array $b) => $order[$a[0]] <=> $order[$b[0]]);

        return array_map(fn (array $p) => ['category' => $p[0], 'text' => $p[1]], $problems);
    }

    /**
     * One source-row reason in plain words, with the concrete cell values when the row has them.
     */
    public static function explain(string $reason, BookingSourceRow $row, bool $withValues = true): string
    {
        $url = $withValues && $row->source_url ? ' '.mb_strimwidth($row->source_url, 0, 70, '…') : '';

        return match (true) {
            $reason === 'Thiếu ngày đăng đầy đủ' && ! $withValues => 'Có link nhưng ngày đăng trống, thiếu hoặc không hợp lệ',
            $reason === 'Phí chưa đủ rõ để tính' && ! $withValues => 'Phí trên Sheet chưa tính được',
            $reason === 'Thiếu ngày đăng đầy đủ' => filled($row->source_date)
                ? 'Có link nhưng ngày đăng “'.$row->source_date.'” chưa đủ ngày/tháng/năm hoặc không hợp lệ'
                : 'Có link nhưng chưa ghi ngày đăng',
            $reason === 'Phí chưa đủ rõ để tính' => 'Phí trên Sheet “'.($row->source_fee ?: 'trống').'” chưa tính được',
            $reason === 'Chưa rõ phí cả đợt hay mỗi clip' => 'Phí “'.$row->source_fee.'” chưa rõ là cả đợt hay mỗi clip',
            $reason === 'Thiếu hoặc sai ID KOC' => 'ID KOC trên Sheet bị trống hoặc sai định dạng',
            str_starts_with($reason, 'Link rút gọn chưa xác minh') => 'Link rút gọn'.$url.' chưa mở được để lấy ID video, có thể trùng clip',
            $reason === 'Kênh trong link video khác ID KOC' => 'Link video'.$url.' thuộc kênh khác ID KOC @'.$row->koc,
            $reason === 'ID khác đường dẫn kênh' => 'ID KOC @'.$row->koc.' khác kênh trong cột Link TikTok',
            str_starts_with($reason, 'Video đã tồn tại') => 'Clip trùng với video đã có'.($withValues ? ' ('.self::after($reason, 'tới ').')' : '').', không tính thêm',
            str_starts_with($reason, 'Video xuất hiện ở nhiều đợt') => 'Cùng một clip nằm ở nhiều đợt/tháng, cần chọn đợt gốc',
            $reason === 'Link cần đối chiếu' => 'Link'.$url.' không phải link TikTok',
            default => rtrim($reason, '.'),
        };
    }

    /**
     * Marks every open source row of a booking as reconciled in one step, recording who did it.
     */
    public function confirm(Booking $booking, User $by, ?string $note): int
    {
        $rows = BookingSourceRow::where('booking_id', $booking->id)->needsReview()->get();
        foreach ($rows as $row) {
            Gate::forUser($by)->authorize('update', $row);
        }
        DB::transaction(function () use ($rows, $booking, $by, $note): void {
            foreach ($rows as $row) {
                $row->update(['resolved_at' => now(), 'resolved_by' => $by->id, 'resolution_note' => $note ?: $row->resolution_note]);
            }
            DB::table('audit_logs')->insert([
                'actor_id' => $by->id, 'entity_type' => 'review', 'entity_id' => $booking->id, 'event' => 'reviewed',
                'changes' => json_encode(['booking_code' => $booking->code, 'rows' => $rows->count(), 'note' => $note], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return $rows->count();
    }

    /**
     * Bookings the app can prove are finished: every promised clip is in and the recorded payments equal the known fee.
     *
     * @return array<int, true>
     */
    public function settledIds(): array
    {
        return $this->settled ??= Booking::where('stage', 'done')->where('status', '!=', 'cancelled')->whereNotNull('promised_clips')
            ->with(['videos', 'payments'])->get()
            ->filter(fn (Booking $b) => $b->videos->count() >= $b->promised_clips && $b->due !== null && $b->paid === $b->due)
            ->mapWithKeys(fn (Booking $b) => [$b->id => true])->all();
    }

    public static function isOpen(BookingSourceRow $row): bool
    {
        return $row->resolved_at === null && $row->issues !== [];
    }

    /**
     * Open source rows of the booking, optionally only those with a reason starting with one of the markers.
     *
     * @param  list<string>  $markers
     */
    private function openRows(array $markers = []): Closure
    {
        return function (QueryBuilder $q) use ($markers): void {
            $q->select(DB::raw(1))->from('booking_source_rows')->whereColumn('booking_source_rows.booking_id', 'bookings.id')
                ->whereNull('booking_source_rows.resolved_at')->where('booking_source_rows.issues', '!=', '[]');
            if ($markers !== []) {
                $q->where(function (QueryBuilder $q) use ($markers): void {
                    foreach ($markers as $marker) {
                        $q->orWhere('booking_source_rows.issues', 'like', '%"'.$marker.'%');
                    }
                });
            }
        };
    }

    /**
     * Fee unknown, fee type unknown, a per-clip fee missing, a Sheet payment note with no recorded payment, or more paid than the fee.
     */
    private function moneyUnclear(): Closure
    {
        return fn (Builder $q) => $q->where($this->feeUnclear())->orWhere($this->paymentUnclear());
    }

    /**
     * Fee unknown, fee type unknown, or a per-clip fee missing.
     */
    private function feeUnclear(): Closure
    {
        return fn (Builder $q) => $q->whereNull('bookings.fee')
            ->orWhere(fn (Builder $q) => $q->where('bookings.fee_type', 'unknown')->where('bookings.fee', '!=', 0))
            ->orWhere(fn (Builder $q) => $q->where('bookings.fee_type', 'clip')->whereExists(fn (QueryBuilder $v) => $v->select(DB::raw(1))->from('videos')->whereColumn('videos.booking_id', 'bookings.id')->whereNull('videos.clip_fee')));
    }

    /**
     * A Sheet payment note with no recorded payment, or more paid than the fee.
     */
    private function paymentUnclear(): Closure
    {
        $paid = "(select coalesce(sum(case when payments.kind = 'refund' then -payments.amount else payments.amount end), 0) from payments where payments.booking_id = bookings.id)";

        return fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNotNull('bookings.source_payment')->where('bookings.source_payment', '!=', '')
            ->where(fn (Builder $q) => $q->whereNull('bookings.fee')->orWhere('bookings.fee', '!=', 0))
            ->whereNotExists(fn (QueryBuilder $p) => $p->select(DB::raw(1))->from('payments')->whereColumn('payments.booking_id', 'bookings.id')))
            ->orWhere(fn (Builder $q) => $q->where('bookings.fee_type', 'batch')->whereRaw("{$paid} > bookings.fee"))
            ->orWhere(fn (Builder $q) => $q->where('bookings.fee_type', 'clip')->whereRaw("{$paid} > (select coalesce(sum(videos.clip_fee), 0) from videos where videos.booking_id = bookings.id)"));
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' đ';
    }

    private static function after(string $text, string $needle): string
    {
        return trim(str_contains($text, $needle) ? substr($text, strpos($text, $needle) + strlen($needle)) : $text);
    }
}
