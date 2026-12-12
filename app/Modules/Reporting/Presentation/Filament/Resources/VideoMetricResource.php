<?php

namespace App\Modules\Reporting\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Reporting\Infrastructure\Persistence\MetricImport;
use App\Modules\Reporting\Infrastructure\Persistence\VideoMetric;
use App\Shared\Money;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VideoMetricResource extends Resource
{
    protected static ?string $model = VideoMetric::class;

    protected static ?string $slug = 'video-sales';

    protected static ?string $navigationLabel = 'Doanh thu video';

    protected static ?string $modelLabel = 'doanh thu video';

    protected static ?string $pluralModelLabel = 'Doanh thu video';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-trending-up';

    /** Hidden while the project is scoped down to bookings, videos and payments. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'Báo cáo';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('import.label')->label('Kỳ dữ liệu')->state(fn (VideoMetric $r) => $r->import->label),
            TextColumn::make('creator_handle')->label('Kênh')->formatStateUsing(fn ($state) => '@'.$state)->searchable()->description(fn (VideoMetric $r) => mb_strimwidth((string) $r->title, 0, 60, '…')),
            TextColumn::make('url')->label('Video')->formatStateUsing(fn () => 'Mở ↗')->url(fn (VideoMetric $r) => $r->url)->openUrlInNewTab()->color('primary'),
            TextColumn::make('gmv')->label('GMV')->formatStateUsing(fn ($state) => Money::format($state))->sortable(),
            TextColumn::make('items_sold')->label('Số món')->numeric()->sortable(),
            TextColumn::make('video.booking.code')->label('Đợt booking')->placeholder('Chưa có trong booking')->description(fn (VideoMetric $r) => $r->video?->booking?->owner?->name)
                ->badge()->color(fn (VideoMetric $r) => $r->video_id ? 'success' : 'warning'),
        ])->filters([
            SelectFilter::make('metric_import_id')->label('Kỳ dữ liệu')->options(fn () => MetricImport::orderByDesc('period_start')->get()->mapWithKeys(fn (MetricImport $i) => [$i->id => $i->label])),
            TernaryFilter::make('matched')->label('Khớp booking')->trueLabel('Đã khớp')->falseLabel('Ra đơn nhưng chưa có trong booking')
                ->queries(true: fn (Builder $query) => $query->whereNotNull('video_id'), false: fn (Builder $query) => $query->whereNull('video_id')),
            SelectFilter::make('owner')->label('Nhân viên')->options(fn () => User::bookingOwners()->pluck('name', 'id'))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => $q->whereHas('video.booking', fn ($b) => $b->where('owner_id', $v))))
                ->visible(fn () => auth()->user()->role !== 'staff'),
        ])->defaultSort('gmv', 'desc')->striped()->emptyStateHeading('Chưa có dữ liệu GMV')->emptyStateDescription('Bấm "Tải file GMV" và chọn file xuất từ Seller Center.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with(['import', 'video.booking.owner']);
    }

    public static function getPages(): array
    {
        return ['index' => VideoMetricResource\Pages\ListVideoMetrics::route('/')];
    }
}
