<?php

namespace App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource\Pages;

use App\Modules\Booking\Application\FixSheetBooking;
use App\Modules\Booking\Application\SheetReview;
use App\Modules\Booking\Domain\SheetFeeHint;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Shared\Forms\MoneyInput;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * One booking at a time: what the Sheet says next to the few fields still missing, then "save and next".
 */
class WorkOnBooking extends Page
{
    use InteractsWithRecord;

    /** Tab of the list the person came from, so "next" stays in the same group. */
    public const SCOPES = ['recent', 'older', 'all'];

    protected static string $resource = BookingReviewResource::class;

    protected string $view = 'filament.review.work';

    #[Url(as: 'nhom')]
    public string $scope = 'recent';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->scope = in_array($this->scope, self::SCOPES, true) ? $this->scope : 'recent';
        $this->form->fill([
            'cancelled' => false,
            'fee' => $this->booking()->fee,
            'fee_type' => in_array($this->booking()->fee_type, ['batch', 'clip'], true) ? $this->booking()->fee_type : null,
            'promised_clips' => $this->booking()->promised_clips,
            'rows_checked' => false,
        ]);
    }

    public function booking(): Booking
    {
        /** @var Booking */
        return $this->record->loadMissing(['creator', 'owner', 'videos', 'payments', 'sourceRows.resolver']);
    }

    public function getTitle(): string
    {
        return '@'.$this->booking()->creator->tiktok_id.' · tháng '.$this->booking()->cooperation_month->format('m/Y');
    }

    public function getSubheading(): ?string
    {
        $left = $this->queue()->count();

        return $this->booking()->creator->name.' · đợt '.$this->booking()->code.' · '.$this->booking()->owner->name.' · còn '.number_format($left, 0, ',', '.').' đợt trong nhóm này';
    }

    public function form(Schema $schema): Schema
    {
        $booking = $this->booking();
        $feeOpen = $booking->fee === null || ($booking->fee_type === 'unknown' && $booking->fee !== 0) || ($booking->fee_type === 'clip' && $booking->videos->whereNull('clip_fee')->isNotEmpty());
        $hint = SheetFeeHint::parse($booking->sourceRows->pluck('source_fee')->first(fn ($fee) => filled($fee)));
        $links = $booking->sourceRows->filter(fn (BookingSourceRow $row) => filled($row->source_url))->count();
        $hasOpenRows = $booking->sourceRows->contains(fn (BookingSourceRow $row) => SheetReview::isOpen($row));

        return $schema->statePath('data')->components([
            Toggle::make('cancelled')->label('KOC không làm / đợt đã hủy')->live()
                ->helperText('Bật nếu đợt này thực tế không diễn ra. Đợt sẽ chuyển sang "Đã hủy", không cần nhập phí hay số clip.')
                ->visible($booking->status !== 'cancelled'),
            MoneyInput::make('fee')->label('Phí đã thỏa thuận')
                ->helperText('Đối chiếu cột "Phí" của Sheet ở bảng trên. Nhập 0 nếu freecast. Chưa chắc thì để trống, hỏi KOC rồi quay lại.')
                ->visible(fn (Get $get) => $feeOpen && ! $get('cancelled'))
                ->hintAction($hint ? Action::make('useHint')->label('Dùng gợi ý: '.$hint['text'])->icon('heroicon-o-light-bulb')
                    ->action(function (Set $set) use ($hint): void {
                        $set('fee', $hint['fee']);
                        if ($hint['fee_type']) {
                            $set('fee_type', $hint['fee_type']);
                        }
                        if ($hint['clips'] && $this->booking()->promised_clips === null) {
                            $set('promised_clips', $hint['clips']);
                        }
                    }) : null),
            ToggleButtons::make('fee_type')->label('Phí tính theo')->inline()->options(['batch' => 'Cả đợt', 'clip' => 'Mỗi clip'])
                ->visible(fn (Get $get) => $feeOpen && ! $get('cancelled')),
            TextInput::make('promised_clips')->label('Số clip đã hẹn với KOC')->integer()->minValue(1)
                ->helperText("Sheet có {$links} link đã air. Nhập số clip đã thỏa thuận, không phải số link đang có.")
                ->visible(fn (Get $get) => $booking->promised_clips === null && $booking->status !== 'cancelled' && ! $get('cancelled')),
            Checkbox::make('rows_checked')->label('Tôi đã xem hết các ghi chú Sheet ở bảng trên')
                ->helperText('Tích khi đã kiểm tra link trùng, ngày đăng, sản phẩm… (sửa video ở mục Video nếu cần). Ghi chú sẽ được đánh dấu đã xử lý.')
                ->visible($hasOpenRows),
            Textarea::make('note')->label('Ghi chú (không bắt buộc)')->rows(2)->placeholder('VD: đã hỏi KOC, phí 300k cho 3 clip'),
        ]);
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('Về danh sách')->icon('heroicon-o-arrow-left')->color('gray')
                ->url(BookingReviewResource::getUrl(parameters: ['tab' => $this->scope])),
        ];
    }

    public function saveNextAction(): Action
    {
        return Action::make('saveNext')->label('Lưu & sang đợt tiếp theo')->icon('heroicon-o-arrow-right')->action(fn () => $this->persist(goNext: true));
    }

    public function saveAction(): Action
    {
        return Action::make('save')->label('Lưu')->color('gray')->action(fn () => $this->persist(goNext: false));
    }

    public function skipAction(): Action
    {
        return Action::make('skip')->label('Bỏ qua, làm sau')->color('gray')->link()->action(fn () => $this->redirect($this->nextUrl()));
    }

    private function persist(bool $goNext): void
    {
        $state = $this->form->getState();
        try {
            $result = app(FixSheetBooking::class)->handle($this->booking(), auth()->user(), $state);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Chưa lưu được')->body(collect($e->errors())->flatten()->implode("\n"))->send();

            return;
        }
        if ($result['changed'] === [] && $result['confirmed_rows'] === 0) {
            Notification::make()->warning()->title('Chưa có gì để lưu')->body('Điền ô còn thiếu hoặc tích "đã xem hết ghi chú". Không chắc thì bấm "Bỏ qua, làm sau".')->send();

            return;
        }
        $remaining = app(SheetReview::class)->tasks($this->record->fresh(['videos', 'payments', 'sourceRows']));
        $staffLeft = collect($remaining)->reject(fn (array $t) => $t['key'] === 'payment')->pluck('label')->implode(', ');
        Notification::make()->success()->title('Đã lưu đợt '.$this->booking()->code)
            ->body($staffLeft ? 'Đợt này còn: '.$staffLeft.'.' : 'Đợt này đã xong phần của nhân viên.')->send();
        $this->redirect($goNext ? $this->nextUrl() : static::getUrl(['record' => $this->record->getKey(), 'nhom' => $this->scope]));
    }

    /**
     * Bookings still needing the owner's work in the same group, newest month first.
     */
    public function queue(): Builder
    {
        $review = app(SheetReview::class);
        $query = $review->whereStaffWork($review->bookings(auth()->user(), includeSettled: true));

        return ListBookingReviews::applyScope($query, $this->scope)->orderByDesc('cooperation_month')->orderByDesc('bookings.id');
    }

    private function nextUrl(): string
    {
        $current = $this->booking();
        $next = (clone $this->queue())->whereKeyNot($current->getKey())
            ->where(fn (Builder $q) => $q->where('cooperation_month', '<', $current->cooperation_month->toDateString())
                ->orWhere(fn (Builder $q) => $q->where('cooperation_month', $current->cooperation_month->toDateString())->where('bookings.id', '<', $current->getKey())))
            ->value('bookings.id') ?? (clone $this->queue())->whereKeyNot($current->getKey())->value('bookings.id');

        if (! $next) {
            Notification::make()->success()->title('Đã hết đợt cần làm trong nhóm này')->send();

            return BookingReviewResource::getUrl(parameters: ['tab' => $this->scope]);
        }

        return static::getUrl(['record' => $next, 'nhom' => $this->scope]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $booking = $this->booking();

        return [
            'booking' => $booking,
            'tasks' => app(SheetReview::class)->tasks($booking),
            'rows' => $booking->sourceRows->sortBy('source_row'),
            'videosUrl' => VideoResource::getUrl(parameters: ['search' => $booking->code]),
            'bookingUrl' => BookingResource::getUrl(parameters: ['search' => $booking->code]),
            'rowsUrl' => BookingSourceRowResource::getUrl(parameters: ['filters' => ['booking' => ['code' => $booking->code], 'pending' => ['value' => '']]]),
        ];
    }
}
