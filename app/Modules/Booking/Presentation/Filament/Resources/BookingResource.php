<?php

namespace App\Modules\Booking\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Application\FindBookingConflicts;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Shared\Concerns\ReportsActionErrors;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static ?string $navigationLabel = 'Hợp tác';

    protected static ?string $modelLabel = 'hợp tác';

    protected static ?string $pluralModelLabel = 'Hợp tác';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin hợp tác')->description('Một đợt hợp tác, nhiều video. Tháng hợp tác độc lập với ngày đăng.')->schema([
                Select::make('creator_id')->label('KOC')->options(fn () => Creator::orderBy('tiktok_id')->get()->mapWithKeys(fn (Creator $c) => [$c->id => ($c->rating === 'blacklist' ? '⛔ ' : ($c->rating === 'trusted' ? '★ ' : '')).'@'.$c->tiktok_id.' · '.$c->name]))->searchable()->required()->live()
                    ->helperText(fn (Get $get, ?Booking $record) => implode(' ', static::conflictWarnings($get, $record)) ?: 'Tìm theo ID TikTok. Hệ thống báo nếu nhân viên khác đang book KOC này.'),
                Checkbox::make('acknowledge_conflict')->label('Đã trao đổi với người đang book / quản lý, vẫn book')->visible(fn (Get $get, ?Booking $record) => static::conflictWarnings($get, $record) !== [])->dehydrated()->columnSpanFull(),
                Select::make('owner_id')->label('Người phụ trách')->options(User::where('role', 'staff')->pluck('name', 'id'))->default(fn () => auth()->id())->disabled(fn () => auth()->user()->role === 'staff')->dehydrated()->required()->live(),
                DatePicker::make('cooperation_month')->label('Tháng hợp tác')->displayFormat('m/Y')->default(fn () => today()->startOfMonth()->toDateString())->required()->live(),
                TextInput::make('promised_clips')->label('Số clip đã hẹn')->integer()->minValue(1)->required(),
                TextInput::make('fee')->label('Phí cast (VND)')->integer()->minValue(0)->required(fn (?Booking $record) => $record?->fee !== null || $record === null)->helperText('Bắt buộc. Nhập 0 nếu freecast.'),
                Select::make('fee_type')->label('Cách tính phí')->options(['batch' => 'Cả đợt', 'clip' => 'Mỗi clip'])->required()->helperText('Bắt buộc chọn để tính công nợ đúng.'),
            ])->columns(2),
            Section::make('Mẫu gửi & theo dõi')->schema([
                Select::make('sample_products')->label('Sản phẩm mẫu gửi')->multiple()->options(['Dầu ủ' => 'Dầu ủ', 'Xịt' => 'Xịt', 'Cặp gội xả' => 'Cặp gội xả', 'Combo ủ xịt' => 'Combo ủ xịt'])->required(),
                Select::make('sample_status')->label('Trạng thái gửi mẫu')->options(['pending' => 'Chưa gửi', 'sent' => 'Đã gửi'])->default('pending')->required(),
                DatePicker::make('sent_at')->label('Ngày gửi mẫu')->helperText('Tự lưu ngày hôm nay khi chọn Đã gửi nếu đang trống.'),
                DatePicker::make('air_deadline')->label('Hạn air clip')->helperText('Để trống: tự đặt '.BookingStage::DEFAULT_AIR_DAYS.' ngày sau ngày gửi mẫu.'),
                Toggle::make('awaiting_demo')->label('Đang làm / chờ duyệt demo')->inline(false),
                Select::make('status')->label('Trạng thái đợt')->options(['active' => 'Đang hợp tác', 'cancelled' => 'Đã hủy'])->default('active')->required(),
                Textarea::make('notes')->label('Ghi chú')->columnSpanFull(),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('Mã đợt')->searchable()->copyable()->description(fn (Booking $r) => $r->cooperation_month->format('m/Y')),
            TextColumn::make('creator.name')->label('KOC')->searchable()->description(fn (Booking $r) => '@'.$r->creator->tiktok_id),
            TextColumn::make('owner.name')->label('Phụ trách')->searchable(),
            TextColumn::make('fee')->label('Phí thỏa thuận')->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.').' đ')->placeholder('Chưa rõ')->description(fn (Booking $r) => match ($r->fee_type) {
                'batch' => 'Cả đợt','clip' => 'Mỗi clip',default => 'Chưa rõ cách tính'
            }),
            TextColumn::make('stage')->label('Bước')->formatStateUsing(fn (BookingStage $state) => $state->label())->badge()->color(fn (BookingStage $state) => $state->color())
                ->description(fn (Booking $r) => $r->air_deadline ? ($r->is_overdue ? 'Quá hạn ' : 'Hạn ').$r->air_deadline->format('d/m') : null),
            TextColumn::make('progress')->label('Tiến độ')->badge()->color(fn (Booking $r) => $r->promised_clips !== null && $r->videos->count() >= $r->promised_clips ? 'success' : 'info'),
            TextColumn::make('sample_status')->label('Gửi mẫu')->formatStateUsing(fn ($state) => match ($state) {
                'sent' => 'Đã gửi','pending' => 'Chưa gửi',default => 'Chưa rõ'
            })->description(fn (Booking $r) => $r->sent_at?->format('d/m/Y'))->badge()->color(fn ($state) => $state === 'sent' ? 'success' : 'gray'),
            TextColumn::make('payment_status')->label('Thanh toán')->badge()->color(fn ($state) => match ($state) {
                'Đã trả' => 'success','Đã trả một phần' => 'warning','Chưa trả' => 'danger',default => 'gray'
            }),
            TextColumn::make('needs_reminder')->label('Nhắc KOC')->formatStateUsing(fn ($state) => $state ? 'Cần nhắc' : '—')->badge()->color(fn ($state) => $state ? 'warning' : 'gray'),
        ])->filters([
            SelectFilter::make('owner_id')->label('Nhân viên')->options(User::where('role', 'staff')->pluck('name', 'id'))->visible(fn () => auth()->user()->role !== 'staff'),
            SelectFilter::make('cooperation_month')->label('Tháng hợp tác')->options(fn () => Booking::select('cooperation_month')->distinct()->orderBy('cooperation_month')->pluck('cooperation_month', 'cooperation_month')->map(fn ($s) => Carbon::parse($s)->format('m/Y'))),
            SelectFilter::make('stage')->label('Bước')->options(BookingStage::options())->multiple(),
            Filter::make('overdue')->label('Quá hạn air')->query(fn (Builder $q) => $q->overdue())->toggle(),
            SelectFilter::make('sample_status')->label('Gửi mẫu')->options(['pending' => 'Chưa gửi', 'sent' => 'Đã gửi']),
        ])->recordActions([
            ViewAction::make()->label('Chi tiết')->schema([
                Section::make('Tổng quan đợt')->schema([TextEntry::make('code')->label('Mã đợt'), TextEntry::make('creator.tiktok_id')->label('ID TikTok'), TextEntry::make('progress')->label('Tiến độ'), TextEntry::make('due')->label('Phí ghi nhận')->money('VND')->placeholder('Chưa rõ'), TextEntry::make('paid')->label('Đã trả')->money('VND'), TextEntry::make('balance')->label('Còn thiếu')->money('VND')->placeholder('Chưa rõ')])->columns(3),
                RepeatableEntry::make('videos')->label('Các video của đợt')->schema([TextEntry::make('product')->label('Sản phẩm'), TextEntry::make('published_at')->label('Ngày đăng')->date('d/m/Y'), TextEntry::make('url')->label('Link')->url(fn ($record) => $record->url)->openUrlInNewTab()->limit(45), TextEntry::make('ads_code')->label('Mã ads')->placeholder('Cần xin mã')])->columns(2),
                RepeatableEntry::make('payments')->label('Lịch sử thanh toán')->schema([TextEntry::make('paid_at')->label('Ngày trả')->date('d/m/Y'), TextEntry::make('amount')->label('Số tiền')->money('VND'), TextEntry::make('reference')->label('Mã giao dịch')])->columns(3),
            ]),
            EditAction::make()->label('Sửa')->using(fn (Booking $record, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveBooking::class)->handle($data, $record))),
        ])->recordClasses(fn (Booking $record) => $record->is_overdue ? 'forest-overdue-row' : ($record->needs_reminder ? 'forest-reminder-row' : null))->defaultSort('id', 'desc')->poll('15s')->emptyStateHeading('Chưa có đợt hợp tác')->striped();
    }

    /**
     * @return list<string>
     */
    public static function conflictWarnings(Get $get, ?Booking $record): array
    {
        return app(FindBookingConflicts::class)->warnings(
            $get('creator_id') ? (int) $get('creator_id') : null,
            $get('cooperation_month'),
            auth()->user()->role === 'staff' ? auth()->id() : ((int) $get('owner_id') ?: null),
            $record?->id,
        );
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with(['creator', 'owner', 'videos', 'payments']);
    }

    public static function getPages(): array
    {
        return ['index' => BookingResource\Pages\ManageBookings::route('/')];
    }
}
