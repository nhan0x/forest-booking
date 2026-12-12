<?php

namespace App\Modules\Reporting\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Reporting\Infrastructure\Persistence\AuditLog;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $slug = 'audit-logs';

    protected static ?string $navigationLabel = 'Nhật ký thay đổi';

    protected static ?string $modelLabel = 'nhật ký';

    protected static ?string $pluralModelLabel = 'Nhật ký thay đổi';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    /** Hidden while the project is scoped down to bookings, videos and payments. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'Quản trị';

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Thời điểm')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('actor.name')->label('Người thực hiện')->placeholder('Hệ thống'),
            TextColumn::make('entity_label')->label('Đối tượng')->badge()->color('info')->description(fn (AuditLog $r) => in_array($r->entity_type, ['import', 'review'], true) ? null : '#'.$r->entity_id),
            TextColumn::make('event_label')->label('Hành động')->badge()->color(fn (AuditLog $r) => match ($r->event) {
                'created' => 'success', 'updated' => 'warning', 'deleted' => 'danger', default => 'gray'
            }),
            TextColumn::make('change_lines')->label('Nội dung thay đổi')->listWithLineBreaks()->limitList(6)->expandableLimitedList()->wrap(),
        ])->filters([
            SelectFilter::make('entity_type')->label('Đối tượng')->options(AuditLog::ENTITY_LABELS),
            SelectFilter::make('event')->label('Hành động')->options(AuditLog::EVENT_LABELS),
            SelectFilter::make('actor_id')->label('Người thực hiện')->options(fn () => User::pluck('name', 'id')),
            Filter::make('period')->label('Khoảng ngày')->schema([DatePicker::make('from')->label('Từ ngày'), DatePicker::make('until')->label('Đến ngày')])
                ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))),
        ])->defaultSort('id', 'desc')->striped()->emptyStateHeading('Chưa có thay đổi nào');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('actor');
    }

    public static function getPages(): array
    {
        return ['index' => AuditLogResource\Pages\ListAuditLogs::route('/')];
    }
}
