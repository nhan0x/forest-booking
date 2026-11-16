<?php

namespace App\Modules\Booking\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Application\SheetReview;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use Carbon\Carbon;
use Filament\Actions\Action;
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

    /** The company works on the web from December 2026; the Sheet tools stay reachable by URL but leave the menu. */
    protected static bool $shouldRegisterNavigation = false;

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
                ->description(fn (Booking $r) => '@'.$r->creator->tiktok_id.' · tháng '.$r->cooperation_month->format('m/Y')),
            TextColumn::make('owner.name')->label('Phụ trách')->visible(fn () => auth()->user()->role !== 'staff'),
            TextColumn::make('tasks')->label('Việc cần làm')
                ->state(fn (Booking $r) => array_column(app(SheetReview::class)->tasks($r), 'label'))
                ->badge()->color(fn (string $state) => collect(app(SheetReview::class)::TASK_COLORS)->first(fn (string $color, string $prefix) => str_starts_with($state, $prefix)) ?? 'gray')
                ->placeholder('Xong'),
            TextColumn::make('sheet')->label('Sheet ghi')
                ->state(fn (Booking $r) => 'Phí: '.($r->sourceRows->pluck('source_fee')->first(fn ($fee) => filled($fee)) ?: 'trống'))
                ->description(fn (Booking $r) => $r->sourceRows->count().' dòng · '.$r->sourceRows->filter(fn (BookingSourceRow $row) => filled($row->source_url))->count().' link'.(filled($r->source_payment) ? ' · TT: '.$r->source_payment : '')),
        ])->filters([
            SelectFilter::make('owner_id')->label('Nhân viên')->options(fn () => User::where('role', 'staff')->pluck('name', 'id'))->visible(fn () => auth()->user()->role !== 'staff'),
            SelectFilter::make('cooperation_month')->label('Tháng hợp tác')->options(fn () => Booking::select('cooperation_month')->distinct()->orderByDesc('cooperation_month')->pluck('cooperation_month', 'cooperation_month')->map(fn ($s) => Carbon::parse($s)->format('m/Y'))),
            SelectFilter::make('category')->label('Loại việc')->options(SheetReview::CATEGORIES)
                ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? app(SheetReview::class)->whereCategory($query, $data['value']) : $query),
        ])->recordActions([
            Action::make('work')->label('Làm')->icon('heroicon-o-arrow-right')->button()
                ->url(fn (Booking $r, $livewire) => BookingReviewResource\Pages\WorkOnBooking::getUrl(['record' => $r, 'nhom' => in_array($livewire->activeTab ?? null, BookingReviewResource\Pages\WorkOnBooking::SCOPES, true) ? $livewire->activeTab : 'all'])),
        ])->recordUrl(fn (Booking $r, $livewire) => BookingReviewResource\Pages\WorkOnBooking::getUrl(['record' => $r, 'nhom' => in_array($livewire->activeTab ?? null, BookingReviewResource\Pages\WorkOnBooking::SCOPES, true) ? $livewire->activeTab : 'all']))
            ->defaultSort('cooperation_month', 'desc')->striped()
            ->emptyStateHeading('Nhóm này đã xong')
            ->emptyStateDescription('Xem các nhóm khác ở thanh phía trên. Dòng chưa ghép được vào đợt nằm ở nút "Dòng chưa ghép đợt".');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(SheetReview::class)->bookings(auth()->user(), includeSettled: true)->with(['creator', 'owner', 'videos', 'payments', 'sourceRows']);
    }

    public static function getPages(): array
    {
        return [
            'index' => BookingReviewResource\Pages\ListBookingReviews::route('/'),
            'work' => BookingReviewResource\Pages\WorkOnBooking::route('/{record}/lam'),
        ];
    }
}
