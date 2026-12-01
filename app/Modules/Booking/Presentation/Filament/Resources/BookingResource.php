<?php

namespace App\Modules\Booking\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Application\FindBookingConflicts;
use App\Modules\Booking\Application\RebookBooking;
use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\BulkAddVideos;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Shared\Concerns\ReportsActionErrors;
use App\Shared\Forms\MoneyInput;
use App\Shared\Money;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static ?string $navigationLabel = 'Hợp tác';

    protected static ?string $modelLabel = 'hợp tác';

    protected static ?string $pluralModelLabel = 'Hợp tác';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin chính')->schema([
                Select::make('creator_id')->label('KOC')->required()->live()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Creator::where('tiktok_id', 'like', '%'.ltrim($search, '@').'%')->orWhere('name', 'like', '%'.$search.'%')->orderBy('tiktok_id')->limit(30)->get()->mapWithKeys(fn (Creator $c) => [$c->id => static::creatorLabel($c)]))
                    ->getOptionLabelUsing(fn ($value) => ($c = Creator::find($value)) ? static::creatorLabel($c) : null)
                    ->createOptionForm([
                        TextInput::make('tiktok_id')->label('ID TikTok')->required()->maxLength(255)->regex('/^@?[a-zA-Z0-9._]+$/')->helperText('VD: linhan.review (có hoặc không có @).')
                            ->rule(fn () => function (string $attribute, $value, \Closure $fail): void {
                                if (Creator::where('tiktok_id', strtolower(ltrim((string) $value, '@')))->exists()) {
                                    $fail('KOC này đã có trong danh bạ, hãy gõ ID vào ô tìm kiếm để chọn.');
                                }
                            }),
                        TextInput::make('name')->label('Tên KOC')->required()->maxLength(255),
                        Textarea::make('contact')->label('SĐT và địa chỉ nhận mẫu')->rows(3),
                    ])
                    ->createOptionModalHeading('Thêm KOC mới')
                    ->createOptionUsing(fn (array $data, Get $get) => Creator::create([...$data, 'tiktok_id' => strtolower(ltrim($data['tiktok_id'], '@')), 'created_by' => auth()->id(), 'owner_id' => auth()->user()->role === 'staff' ? auth()->id() : ($get('owner_id') ?: null)])->getKey())
                    ->helperText(fn (Get $get, ?Booking $record) => implode(' ', static::conflictWarnings($get, $record)) ?: (app(RebookBooking::class)->history($get('creator_id') ? (int) $get('creator_id') : null, $record?->id) ?? 'Gõ ID TikTok để tìm. KOC mới: bấm dấu + bên cạnh.')),
                Checkbox::make('acknowledge_conflict')->label('Đã trao đổi với người đang book / quản lý, vẫn book')->visible(fn (Get $get, ?Booking $record) => static::conflictWarnings($get, $record) !== [])->dehydrated()->columnSpanFull(),
                Select::make('owner_id')->label('Người phụ trách')->options(fn () => User::where('role', 'staff')->pluck('name', 'id'))->required()->live()->visible(fn () => auth()->user()->role !== 'staff'),
                TextInput::make('cooperation_month')->label('Tháng hợp tác')->type('month')->required()->live(onBlur: true)
                    ->default(fn () => today()->format('Y-m'))->formatStateUsing(fn ($state) => $state ? Carbon::parse($state)->format('Y-m') : null),
                MoneyInput::make('fee')->label('Phí đã thỏa thuận')->required(fn (?Booking $record) => $record === null || $record->fee !== null)->helperText('Nhập 0 nếu freecast.'),
                Select::make('fee_type')->label('Phí tính theo')->options(['batch' => 'Cả đợt', 'clip' => 'Mỗi clip'])->required(),
                TextInput::make('promised_clips')->label('Số clip đã hẹn')->integer()->minValue(1)->required(),
                Select::make('sample_products')->label('Sản phẩm gửi mẫu')->multiple()->options(fn (?Booking $record) => Product::options($record?->sample_products ?? []))->required(),
                Select::make('sample_status')->label('Gửi mẫu')->options(['pending' => 'Chưa gửi', 'sent' => 'Đã gửi'])->default('pending')->required()->live(),
                DatePicker::make('sent_at')->label('Ngày gửi mẫu')->default(today())->visible(fn (Get $get) => $get('sample_status') === 'sent'),
                DatePicker::make('air_deadline')->label('Hạn air clip')->visible(fn (Get $get) => $get('sample_status') === 'sent')->helperText('Để trống: tự đặt '.BookingStage::DEFAULT_AIR_DAYS.' ngày sau ngày gửi mẫu.'),
            ])->columns(2),
            Section::make('Khác')->schema([
                Textarea::make('notes')->label('Ghi chú')->rows(2)->columnSpanFull(),
                Toggle::make('awaiting_demo')->label('KOC đang làm / chờ duyệt demo')->inline(false)->visibleOn('edit'),
                Select::make('status')->label('Trạng thái đợt')->options(['active' => 'Đang hợp tác', 'cancelled' => 'Đã hủy'])->required()->visibleOn('edit'),
            ])->columns(2)->collapsible()->collapsed(fn (string $operation) => $operation === 'create'),
        ])->columns(1);
    }

    public static function creatorLabel(Creator $creator): string
    {
        return ($creator->rating === 'blacklist' ? '⛔ ' : ($creator->rating === 'trusted' ? '★ ' : '')).'@'.$creator->tiktok_id.' · '.$creator->name;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('creator.name')->label('KOC')->searchable(query: fn (Builder $query, string $search): Builder => $query->matchingSearch($search))->weight('medium')
                ->description(fn (Booking $r) => '@'.$r->creator->tiktok_id.' · '.$r->code.' · '.$r->cooperation_month->format('m/Y')),
            TextColumn::make('sample_brand')->label('Brand')
                ->visible(fn () => SampleBrandWorkspace::isOwner(auth()->user()))
                ->state(fn (Booking $r) => SampleBrandWorkspace::brandOf($r))
                ->badge()
                ->color(fn (string $state) => $state === SampleBrandWorkspace::BRAND_YONEYA ? 'info' : 'success')
                ->description(function (Booking $r): ?string {
                    $user = auth()->user();
                    if (! $user || ! SampleBrandWorkspace::isOwner($user)) {
                        return null;
                    }

                    return in_array($r->creator_id, SampleBrandWorkspace::dualBrandCreatorIds($user), true) ? 'Nhận cả 2 Brand' : null;
                }),
            TextColumn::make('sample_product_names')->label('Sản phẩm')
                ->visible(fn () => SampleBrandWorkspace::isOwner(auth()->user()))
                ->state(fn (Booking $r) => implode(', ', SampleBrandWorkspace::productNamesOf($r)) ?: '—')
                ->wrap(),
            TextColumn::make('owner.name')->label('Phụ trách')->visible(fn () => auth()->user()->role !== 'staff'),
            TextColumn::make('fee')->label('Phí')
                ->visible(fn () => ! SampleBrandWorkspace::isOwner(auth()->user()))
                ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.').'đ')->placeholder('Chưa rõ')->description(fn (Booking $r) => match ($r->fee_type) {
                    'batch' => 'cả đợt', 'clip' => 'mỗi clip', default => 'chưa rõ cách tính'
                }),
            TextColumn::make('stage')->label('Bước')->formatStateUsing(fn (BookingStage $state) => $state->label())->badge()->color(fn (Booking $r) => $r->is_overdue ? 'danger' : $r->stage->color())
                ->description(fn (Booking $r) => collect([$r->sent_at ? 'Gửi '.$r->sent_at->format('d/m') : null, $r->air_deadline ? ($r->is_overdue ? 'Quá hạn ' : 'Hạn ').$r->air_deadline->format('d/m') : null])->filter()->implode(' · ') ?: null),
            TextColumn::make('progress')->label('Clip')->badge()->color(fn (Booking $r) => $r->promised_clips !== null && $r->videos->count() >= $r->promised_clips ? 'success' : 'info'),
            TextColumn::make('payment_status')->label('Thanh toán')
                ->visible(fn () => ! SampleBrandWorkspace::isOwner(auth()->user()))
                ->badge()->color(fn (string $state) => match (true) {
                    str_starts_with($state, 'Đã trả một phần') => 'warning', str_starts_with($state, 'Đã trả') => 'success', $state === 'Chưa trả' => 'danger', default => 'gray'
                }),
        ])->filters([
            SelectFilter::make('owner_id')->label('Nhân viên')->options(User::where('role', 'staff')->pluck('name', 'id'))->visible(fn () => auth()->user()->role !== 'staff'),
            SelectFilter::make('cooperation_month')->label('Tháng hợp tác')->options(fn () => Booking::select('cooperation_month')->distinct()->orderBy('cooperation_month')->pluck('cooperation_month', 'cooperation_month')->map(fn ($s) => Carbon::parse($s)->format('m/Y'))),
            SelectFilter::make('stage')->label('Bước')->options(BookingStage::options())->multiple(),
        ])->filtersTriggerAction(fn (Action $action) => $action->button()->label('Lọc'))
            ->recordActions([
                Action::make('addVideos')->label('Thêm video')->icon('heroicon-o-plus')->button()->size('sm')->color('primary')
                    ->visible(fn (Booking $r) => $r->status === 'active' && Gate::allows('update', $r))
                    ->modalHeading(fn (Booking $r) => 'Thêm video · @'.$r->creator->tiktok_id)
                    ->modalDescription('Dán một hoặc nhiều link, mỗi link một dòng. Link rút gọn vt.tiktok.com tự được mở để lấy ID.')
                    ->schema([
                        Textarea::make('links')->label('Link video')->rows(4)->required()->placeholder("https://vt.tiktok.com/...\nhttps://www.tiktok.com/@koc/video/..."),
                        Select::make('product_id')->label('Sản phẩm gắn link')->options(fn () => Product::options())->default(fn (Booking $record) => $record->sample_products[0] ?? null)->required(),
                        DatePicker::make('published_at')->label('Ngày đăng')->default(today())->maxDate(today())->required(),
                        TextInput::make('ads_code')->label('Mã ads (nếu có)'),
                    ])
                    ->action(function (Booking $record, array $data): void {
                        $result = app(BulkAddVideos::class)->handle([...$data, 'booking_id' => $record->id]);
                        Notification::make()->title('Đã thêm '.count($result['added']).' video'.($result['failed'] ? ', '.count($result['failed']).' link không thêm được' : ''))
                            ->body(collect($result['failed'])->map(fn ($f) => '• '.$f['link'].' — '.$f['reason'])->implode("\n") ?: null)
                            ->{$result['failed'] ? 'warning' : 'success'}()->persistent((bool) $result['failed'])->send();
                    }),
                ActionGroup::make([
                    ViewAction::make()->label('Chi tiết')->schema([
                        Section::make('Tổng quan đợt')->schema([TextEntry::make('code')->label('Mã đợt'), TextEntry::make('creator.tiktok_id')->label('ID TikTok'), TextEntry::make('progress')->label('Tiến độ'), TextEntry::make('due')->label('Phí ghi nhận')->formatStateUsing(fn ($state) => Money::format($state))->placeholder('Chưa rõ'), TextEntry::make('paid')->label('Đã trả')->formatStateUsing(fn ($state) => Money::format($state)), TextEntry::make('balance')->label('Còn thiếu')->formatStateUsing(fn ($state) => Money::format($state))->placeholder('Chưa rõ')])->columns(3),
                        RepeatableEntry::make('videos')->label('Các video của đợt')->schema([TextEntry::make('product.label')->label('Sản phẩm')->placeholder('Chưa rõ'), TextEntry::make('published_at')->label('Ngày đăng')->date('d/m/Y'), TextEntry::make('url')->label('Link')->url(fn ($record) => $record->url)->openUrlInNewTab()->limit(45), TextEntry::make('ads_code')->label('Mã ads')->placeholder('Cần xin mã')])->columns(2),
                        RepeatableEntry::make('payments')->label('Lịch sử thanh toán')->schema([TextEntry::make('paid_at')->label('Ngày trả')->date('d/m/Y'), TextEntry::make('amount')->label('Số tiền')->formatStateUsing(fn ($state) => Money::format($state)), TextEntry::make('reference')->label('Mã giao dịch')])->columns(3),
                    ]),
                    Action::make('rebook')->label('Book lại KOC này')->icon('heroicon-o-arrow-path')
                        ->visible(fn () => Gate::allows('create', Booking::class))
                        ->url(fn (Booking $r) => static::getUrl(parameters: ['action' => 'create', 'actionArguments' => ['from' => $r->id]])),
                    EditAction::make()->label('Sửa')->using(fn (Booking $record, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveBooking::class)->handle($data, $record))),
                ])->tooltip('Xem / sửa'),
            ])->recordAction('view')->recordClasses(fn (Booking $record) => $record->is_overdue ? 'forest-overdue-row' : ($record->needs_reminder ? 'forest-reminder-row' : null))->defaultSort('id', 'desc')->poll('15s')->emptyStateHeading('Chưa có đợt hợp tác')->striped();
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
