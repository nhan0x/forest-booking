<?php

namespace App\Modules\Booking\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Application\SheetReview;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * "Dòng cần xử lý": reconciliation of Sheet data, one line per booking instead of one line per source row.
 */
class BookingReviewResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static ?string $slug = 'sheet-review';

    protected static ?string $navigationLabel = 'Dòng cần xử lý';

    protected static ?string $modelLabel = 'đợt cần đối chiếu';

    protected static ?string $pluralModelLabel = 'Đối chiếu dữ liệu từ Sheet';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static ?int $navigationSort = 4;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    public static function canViewAny(): bool
    {
        return Gate::allows('viewAny', BookingSourceRow::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = app(SheetReview::class)->bookings(auth()->user())->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('creator.name')->label('Đợt / KOC')->weight('medium')
                ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query->where('bookings.code', 'like', "%{$search}%")
                    ->orWhereHas('creator', fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('tiktok_id', 'like', '%'.ltrim($search, '@').'%'))))
                ->description(fn (Booking $r) => '@'.$r->creator->tiktok_id.' · '.$r->code.' · '.$r->cooperation_month->format('m/Y')),
            TextColumn::make('owner.name')->label('Phụ trách')->visible(fn () => auth()->user()->role !== 'staff'),
            TextColumn::make('payment_status')->label('Phí / thanh toán')->badge()->color('gray')
                ->description(fn (Booking $r) => $r->fee === null ? 'Phí chưa rõ' : number_format($r->fee, 0, ',', '.').' đ · '.match ($r->fee_type) {
                    'batch' => 'cả đợt', 'clip' => 'mỗi clip', default => 'chưa rõ cách tính'
                }),
            TextColumn::make('progress')->label('Clip')->badge()->color('info')
                ->description(fn (Booking $r) => $r->stage->label()),
            TextColumn::make('problems')->label('Cần đối chiếu')
                ->state(fn (Booking $r) => array_map(fn (array $p) => SheetReview::SHORT_LABELS[$p['category']].' · '.$p['text'], app(SheetReview::class)->problems($r, $r->sourceRows)))
                ->listWithLineBreaks()->bulleted()->limitList(4)->expandableLimitedList()->wrap()->placeholder('Không còn vấn đề')
                ->extraHeaderAttributes(['style' => 'min-width: 26rem']),
            TextColumn::make('source_rows_state')->label('Dòng nguồn')
                ->state(fn (Booking $r) => $r->sourceRows->filter(fn (BookingSourceRow $row) => SheetReview::isOpen($row))->count().'/'.$r->sourceRows->count().' chưa xác nhận'),
        ])->filters([
            SelectFilter::make('scope')->label('Phạm vi')->options(['open' => 'Cần đối chiếu', 'all' => 'Tất cả đợt từ Sheet (gồm đợt đã hoàn tất, đã trả đủ)'])
                ->default('open')->selectablePlaceholder(false)
                ->query(fn (Builder $query, array $data) => ($data['value'] ?? 'open') === 'all' ? $query : app(SheetReview::class)->whereNeedsReview($query)),
            SelectFilter::make('category')->label('Loại vấn đề')->options(SheetReview::CATEGORIES)
                ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? app(SheetReview::class)->whereCategory($query, $data['value']) : $query),
            SelectFilter::make('owner_id')->label('Nhân viên')->options(fn () => User::where('role', 'staff')->pluck('name', 'id'))->visible(fn () => auth()->user()->role !== 'staff'),
            SelectFilter::make('cooperation_month')->label('Tháng hợp tác')->options(fn () => Booking::select('cooperation_month')->distinct()->orderByDesc('cooperation_month')->pluck('cooperation_month', 'cooperation_month')->map(fn ($s) => Carbon::parse($s)->format('m/Y'))),
            SelectFilter::make('stage')->label('Bước')->options(BookingStage::options())->multiple(),
        ])->recordActions([
            ActionGroup::make([
                Action::make('sourceRows')->label('Xem dòng nguồn')->icon('heroicon-o-document-text')->color('gray')
                    ->modalHeading(fn (Booking $r) => 'Dòng nguồn của đợt '.$r->code)->modalWidth('5xl')->modalSubmitAction(false)->modalCancelActionLabel('Đóng')
                    ->modalContent(fn (Booking $r) => view('filament.review.source-rows', [
                        'rows' => $r->sourceRows->sortBy('source_row'),
                        'rowsUrl' => BookingSourceRowResource::getUrl(parameters: ['filters' => ['booking' => ['code' => $r->code], 'pending' => ['value' => '']]]),
                    ])),
                Action::make('openBooking')->label('Sửa đợt')->icon('heroicon-o-pencil-square')->color('gray')
                    ->url(fn (Booking $r) => BookingResource::getUrl(parameters: ['search' => $r->code])),
            ])->label('Xem / sửa')->button()->color('gray'),
            Action::make('confirm')->label('Xác nhận đã đối chiếu')->icon('heroicon-o-check')->color('success')
                ->visible(fn (Booking $r) => $r->sourceRows->contains(fn (BookingSourceRow $row) => SheetReview::isOpen($row)) && Gate::allows('update', $r))
                ->modalHeading('Xác nhận đã đối chiếu đợt này?')
                ->modalDescription(fn (Booking $r) => 'Đánh dấu '.$r->sourceRows->filter(fn (BookingSourceRow $row) => SheetReview::isOpen($row))->count().' dòng nguồn của đợt là đã đối chiếu. Phí, số clip cam kết và thanh toán còn thiếu vẫn hiện ở đây cho tới khi được nhập trong đợt.')
                ->schema([Textarea::make('note')->label('Đã làm gì?')->placeholder('VD: đã sửa phí trong Hợp tác, đã gộp clip trùng…')])
                ->action(function (Booking $r, array $data): void {
                    $count = app(SheetReview::class)->confirm($r, auth()->user(), $data['note'] ?? null);
                    Notification::make()->success()->title("Đã xác nhận {$count} dòng nguồn của đợt {$r->code}")->send();
                }),
        ])->defaultSort('cooperation_month', 'desc')->striped()
            ->emptyStateHeading('Không còn đợt nào cần đối chiếu')
            ->emptyStateDescription('Dòng chưa ghép được vào đợt nằm ở nút "Dòng chưa ghép đợt" phía trên.');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(SheetReview::class)->bookings(auth()->user(), includeSettled: true)->with(['creator', 'owner', 'videos', 'payments', 'sourceRows']);
    }

    public static function getPages(): array
    {
        return ['index' => BookingReviewResource\Pages\ListBookingReviews::route('/')];
    }
}
