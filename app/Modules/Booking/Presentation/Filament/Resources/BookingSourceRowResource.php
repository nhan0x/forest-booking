<?php

namespace App\Modules\Booking\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BookingSourceRowResource extends Resource
{
    protected static ?string $model = BookingSourceRow::class;

    protected static ?string $slug = 'source-rows';

    protected static ?string $navigationLabel = 'Đối chiếu dữ liệu nhập';

    protected static ?string $pluralModelLabel = 'Đối chiếu dữ liệu nhập';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static ?int $navigationSort = 9;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('sheet')->label('Tab nguồn')->searchable(), TextColumn::make('source_row')->label('Dòng')->sortable(), TextColumn::make('owner.name')->label('Phụ trách'), TextColumn::make('koc')->label('ID KOC')->searchable()->placeholder('Cần đối chiếu'), TextColumn::make('source_fee')->label('Phí gốc')->limit(35), TextColumn::make('source_status')->label('Trạng thái gốc'), TextColumn::make('issues')->label('Cần kiểm tra')->listWithLineBreaks()->wrap(),
        ])->filters([SelectFilter::make('sheet')->label('Tab / tháng')->options(fn () => BookingSourceRow::distinct()->pluck('sheet', 'sheet')), SelectFilter::make('owner_id')->label('Nhân viên')->options(User::where('role', 'staff')->pluck('name', 'id'))])->recordActions([
            ViewAction::make()->label('Xem dòng nguồn')->schema([
                TextEntry::make('sheet')->label('Tab'), TextEntry::make('source_row')->label('Dòng'), TextEntry::make('booking_id')->label('ID đợt đã ghép')->placeholder('Chưa ghép'), TextEntry::make('video_id')->label('ID video đã ghép')->placeholder('Chưa ghép'), TextEntry::make('source_date')->label('Ngày ghi trong sheet')->placeholder('Trống'), TextEntry::make('source_url')->label('Link gốc'), TextEntry::make('source_details')->label('Toàn bộ ô nguồn và ô kế thừa từ vùng gộp')->state(fn ($record) => json_encode($record->payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))->columnSpanFull(),
            ])])->defaultSort('id')->striped();
    }

    public static function getPages(): array
    {
        return ['index' => BookingSourceRowResource\Pages\ListSourceRows::route('/')];
    }
}
