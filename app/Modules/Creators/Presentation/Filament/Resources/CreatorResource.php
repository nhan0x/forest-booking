<?php

namespace App\Modules\Creators\Presentation\Filament\Resources;

use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Modules\Creators\Application\CreatorHistory;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Shared\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class CreatorResource extends Resource
{
    protected static ?string $model = Creator::class;

    protected static ?string $navigationLabel = 'Danh bạ KOC';

    protected static ?string $modelLabel = 'danh bạ koc';

    protected static ?string $pluralModelLabel = 'Danh bạ KOC';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 3;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Tên KOC')->required()->maxLength(255),
            TextInput::make('tiktok_id')->label('ID TikTok')->required()->maxLength(255)->regex('/^[a-zA-Z0-9._]+$/')->unique(ignoreRecord: true)->validationMessages(['unique' => 'KOC này đã có trong danh bạ. Vào Hợp tác → Thêm hợp tác và tìm theo ID để book; hệ thống sẽ báo nếu nhân viên khác đang làm với KOC này.'])->helperText('Không nhập @ hoặc đường dẫn.'),
            Textarea::make('contact')->label('SĐT và địa chỉ')->columnSpanFull(),
            Select::make('rating')->label('Đánh giá')->options(self::RATINGS)->default('normal')->required()->disabled(fn () => auth()->user()->role !== 'manager')->helperText('Chỉ quản lý đổi. "Không book" sẽ chặn tạo đợt mới nếu chưa xác nhận.'),
            Textarea::make('rating_note')->label('Lý do đánh giá')->disabled(fn () => auth()->user()->role !== 'manager'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Tên KOC')->searchable(),
            TextColumn::make('tiktok_id')->label('ID TikTok')->searchable()->copyable(),
            TextColumn::make('contact')->label('Liên hệ')->limit(65)->wrap(),
            TextColumn::make('bookings_count')->counts('bookings')->label('Số đợt')->sortable(),
            TextColumn::make('rating')->label('Đánh giá')->formatStateUsing(fn ($state) => self::RATINGS[$state] ?? $state)->badge()->color(fn ($state) => match ($state) {
                'trusted' => 'success', 'blacklist' => 'danger', default => 'gray'
            })->tooltip(fn (Creator $r) => $r->rating_note),
        ])->filters([
            SelectFilter::make('rating')->label('Đánh giá')->options(self::RATINGS),
        ])->recordActions([
            ViewAction::make()->label('Hồ sơ')->modalHeading(fn (Creator $r) => 'Hồ sơ @'.$r->tiktok_id)->schema([
                Section::make('Tóm tắt')->schema([
                    TextEntry::make('summary.bookings')->label('Số đợt đã book')->state(fn (Creator $r) => static::summary($r)['bookings']),
                    TextEntry::make('summary.clips')->label('Số clip đã air')->state(fn (Creator $r) => static::summary($r)['clips']),
                    TextEntry::make('summary.last_month')->label('Tháng gần nhất')->state(fn (Creator $r) => static::summary($r)['last_month'])->placeholder('—'),
                    TextEntry::make('summary.owners')->label('Nhân viên từng làm')->state(fn (Creator $r) => static::summary($r)['owners'])->placeholder('—'),
                    TextEntry::make('summary.fees')->label('Mức phí đã thỏa thuận')->state(fn (Creator $r) => static::summary($r)['fees']),
                    TextEntry::make('summary.paid')->label('Đã trả')->state(fn (Creator $r) => static::summary($r)['paid'])->formatStateUsing(fn ($state) => Money::format($state)),
                    TextEntry::make('summary.on_time')->label('Đúng hạn')->state(fn (Creator $r) => static::summary($r)['on_time']),
                    TextEntry::make('summary.ghosted')->label('Gửi mẫu > '.CreatorHistory::GHOSTED_AFTER_DAYS.' ngày chưa có clip')->state(fn (Creator $r) => static::summary($r)['ghosted'])->color(fn ($state) => $state ? 'danger' : null),
                    TextEntry::make('rating')->label('Đánh giá')->formatStateUsing(fn ($state) => self::RATINGS[$state] ?? $state)->badge()->color(fn ($state) => match ($state) {
                        'trusted' => 'success', 'blacklist' => 'danger', default => 'gray'
                    })->helperText(fn (Creator $r) => $r->rating_note),
                ])->columns(3),
                RepeatableEntry::make('bookings')->label('Các đợt hợp tác')->state(fn (Creator $r) => $r->bookings()->with(['owner', 'videos', 'payments'])->orderByDesc('cooperation_month')->get())->schema([
                    TextEntry::make('cooperation_month')->label('Tháng')->date('m/Y'),
                    TextEntry::make('owner.name')->label('Phụ trách'),
                    TextEntry::make('code')->label('Mã đợt'),
                    TextEntry::make('fee')->label('Phí')->formatStateUsing(fn ($state) => Money::format($state))->placeholder('Chưa rõ'),
                    TextEntry::make('progress')->label('Clip'),
                    TextEntry::make('stage')->label('Bước')->formatStateUsing(fn (BookingStage $state) => $state->label())->badge()->color(fn (BookingStage $state) => $state->color()),
                    TextEntry::make('payment_status')->label('Thanh toán'),
                ])->columns(4),
            ]),
            Action::make('rebook')->label('Book KOC này')->icon('heroicon-o-arrow-path')->color('primary')
                ->visible(fn () => Gate::allows('create', Booking::class))
                ->url(fn (Creator $r) => BookingResource::getUrl(parameters: ['action' => 'create', 'actionArguments' => ['creator' => $r->id]])),
            EditAction::make()->label('Sửa'),
        ])->defaultSort('id', 'desc')->striped();
    }

    /** @var array<string, string> */
    public const RATINGS = ['trusted' => 'Tin cậy', 'normal' => 'Bình thường', 'blacklist' => 'Không book'];

    /**
     * @return array<string, mixed>
     */
    public static function summary(Creator $creator): array
    {
        $key = 'creator-summary-'.$creator->id;
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, app(CreatorHistory::class)->summary($creator));
        }

        return request()->attributes->get($key);
    }

    public static function getPages(): array
    {
        return ['index' => CreatorResource\Pages\ManageCreators::route('/')];
    }
}
