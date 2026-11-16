<?php

namespace App\Modules\Booking\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class BookingSourceRowResource extends Resource
{
    protected static ?string $model = BookingSourceRow::class;

    protected static ?string $slug = 'source-rows';

    protected static ?string $navigationLabel = 'Dòng cần xử lý';

    protected static ?string $pluralModelLabel = 'Dòng nguồn từ Sheet';

    /** Reached from "Dòng cần xử lý" (grouped per booking), which is the menu entry. */
    protected static bool $shouldRegisterNavigation = false;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static ?int $navigationSort = 4;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('sheet')->label('Tab nguồn')->searchable()->description(fn (BookingSourceRow $r) => 'Dòng '.$r->source_row),
            TextColumn::make('owner.name')->label('Phụ trách'),
            TextColumn::make('koc')->label('ID KOC')->searchable()->placeholder('Cần đối chiếu'),
            TextColumn::make('source_fee')->label('Phí gốc')->limit(25),
            TextColumn::make('source_status')->label('Trạng thái gốc')->limit(20),
            TextColumn::make('issues')->label('Cần kiểm tra')->listWithLineBreaks()->limitList(3)->expandableLimitedList()->wrap(),
            TextColumn::make('resolved_at')->label('Xử lý')->formatStateUsing(fn ($state, BookingSourceRow $r) => 'Xong '.$state->format('d/m'))->description(fn (BookingSourceRow $r) => $r->resolver?->name)->placeholder('Chưa')->badge()->color(fn ($state) => $state ? 'success' : 'warning'),
        ])->filters([
            TernaryFilter::make('pending')->label('Trạng thái')->placeholder('Tất cả')->trueLabel('Cần xử lý')->falseLabel('Đã xử lý hoặc không có vấn đề')
                ->queries(true: fn (Builder $query) => $query->needsReview(), false: fn (Builder $query) => $query->where(fn ($q) => $q->whereNotNull('resolved_at')->orWhere('issues', '[]')))->default(true),
            SelectFilter::make('issue')->label('Loại vấn đề')->options([
                'Phí' => 'Phí chưa rõ', 'ngày đăng' => 'Thiếu/sai ngày đăng', 'Link rút gọn' => 'Link rút gọn', 'ID KOC' => 'Thiếu/sai ID KOC',
                'Video đã tồn tại' => 'Video trùng', 'Sheet đã sửa' => 'Sheet đã sửa sau khi nhập',
            ])->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => $q->where('issues', 'like', '%'.$v.'%'))),
            TernaryFilter::make('linked')->label('Ghép đợt')->placeholder('Tất cả')->trueLabel('Đã ghép vào đợt')->falseLabel('Chưa ghép được vào đợt')
                ->queries(true: fn (Builder $query) => $query->whereNotNull('booking_id'), false: fn (Builder $query) => $query->whereNull('booking_id')),
            Filter::make('booking')->schema([TextInput::make('code')->label('Mã đợt')])
                ->query(fn (Builder $query, array $data) => $query->when($data['code'] ?? null, fn (Builder $q, string $code) => $q->whereHas('booking', fn (Builder $b) => $b->where('code', $code))))
                ->indicateUsing(fn (array $data) => filled($data['code'] ?? null) ? 'Đợt '.$data['code'] : null),
            SelectFilter::make('sheet')->label('Tab / tháng')->options(fn () => BookingSourceRow::visibleTo(auth()->user())->distinct()->orderBy('sheet')->pluck('sheet', 'sheet')),
            SelectFilter::make('owner_id')->label('Nhân viên')->options(fn () => User::where('role', 'staff')->pluck('name', 'id'))->visible(fn () => auth()->user()->role !== 'staff'),
        ])->recordActions([
            ViewAction::make()->label('Xem dòng nguồn')->schema([
                TextEntry::make('sheet')->label('Tab'), TextEntry::make('source_row')->label('Dòng'),
                TextEntry::make('booking_id')->label('ID đợt đã ghép')->placeholder('Chưa ghép'), TextEntry::make('video_id')->label('ID video đã ghép')->placeholder('Chưa ghép'),
                TextEntry::make('source_date')->label('Ngày ghi trong sheet')->placeholder('Trống'), TextEntry::make('source_url')->label('Link gốc')->placeholder('Trống'),
                TextEntry::make('issues')->label('Vấn đề')->listWithLineBreaks()->columnSpanFull(),
                TextEntry::make('resolution_note')->label('Ghi chú xử lý')->placeholder('—')->columnSpanFull(),
                TextEntry::make('source_details')->label('Toàn bộ ô nguồn và ô kế thừa từ vùng gộp')->state(fn ($record) => json_encode($record->payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))->columnSpanFull(),
            ]),
            Action::make('resolve')->label('Đã xử lý')->icon('heroicon-o-check')->color('success')
                ->visible(fn (BookingSourceRow $r) => $r->resolved_at === null && $r->issues !== [] && Gate::allows('update', $r))
                ->schema([Textarea::make('resolution_note')->label('Đã làm gì?')->placeholder('VD: đã sửa phí trong Hợp tác, đã gộp clip trùng…')])
                ->action(fn (BookingSourceRow $r, array $data) => static::markResolved(collect([$r]), $data['resolution_note'] ?? null)),
            Action::make('reopen')->label('Mở lại')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (BookingSourceRow $r) => $r->resolved_at !== null && Gate::allows('update', $r))
                ->action(fn (BookingSourceRow $r) => $r->update(['resolved_at' => null, 'resolved_by' => null])),
        ])->toolbarActions([
            BulkAction::make('resolveMany')->label('Đánh dấu đã xử lý')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                ->schema([Textarea::make('resolution_note')->label('Ghi chú chung')])
                ->action(fn (Collection $records, array $data) => static::markResolved($records, $data['resolution_note'] ?? null))
                ->deselectRecordsAfterCompletion(),
        ])->defaultSort('id')->striped()->emptyStateHeading('Không còn dòng nào cần xử lý');
    }

    /**
     * @param  Collection<int, BookingSourceRow>  $records
     */
    public static function markResolved(Collection $records, ?string $note): void
    {
        foreach ($records as $record) {
            Gate::authorize('update', $record);
            $record->update(['resolved_at' => now(), 'resolved_by' => auth()->id(), 'resolution_note' => $note ?: $record->resolution_note]);
        }
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with(['owner', 'resolver']);
    }

    public static function getPages(): array
    {
        return ['index' => BookingSourceRowResource\Pages\ListSourceRows::route('/')];
    }
}
