<?php

namespace App\Modules\Content\Presentation\Filament\Resources;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Payments\Application\RecordPayment;
use App\Shared\Concerns\ReportsActionErrors;
use App\Shared\Forms\MoneyInput;
use App\Shared\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class VideoResource extends Resource
{
    protected static ?string $model = Video::class;

    protected static ?string $navigationLabel = 'Video';

    protected static ?string $modelLabel = 'video';

    protected static ?string $pluralModelLabel = 'Video';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        if (! $user || SampleBrandWorkspace::isOwner($user) || ! in_array($user->role, ['manager', 'finance'], true)) {
            return null;
        }

        $count = Video::whereHas('booking', fn ($q) => $q->visibleTo($user))
            ->awaitingPayment()
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());

        return $schema->components([
            Select::make('booking_id')->label('Đợt hợp tác')
                ->options(fn () => Booking::visibleTo(auth()->user())->with('creator')->get()->mapWithKeys(fn ($b) => [$b->id => $b->code.' · @'.$b->creator->tiktok_id.' · '.$b->cooperation_month->format('m/Y')]))
                ->searchable()->required()->disabledOn('edit')->dehydrated()->live()
                ->afterStateUpdated(function (?string $state, Set $set, Get $get) use ($isSampleOwner): void {
                    if ($isSampleOwner || ! $state || filled($get('payee'))) {
                        return;
                    }
                    $booking = Booking::find($state);
                    if ($booking) {
                        $set('payee', SaveVideo::suggestedPayee($booking));
                    }
                }),
            TextInput::make('url')->label('Link TikTok')->url()->required()->maxLength(2000)->placeholder('https://vt.tiktok.com/...'),
            Select::make('product_id')->label('Sản phẩm')->options(fn (?Video $record) => $isSampleOwner ? SampleBrandWorkspace::productOptions([$record?->product_id]) : Product::options([$record?->product_id]))->required(),
            DatePicker::make('published_at')->label('Ngày đăng')->default($isSampleOwner ? null : today())->required(! $isSampleOwner),
            Textarea::make('ads_code')->label($isSampleOwner ? 'Mã Spark Ads' : 'Mã ads')->rows(2)->maxLength(2000)->columnSpanFull()
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Set $set, Get $get) use ($isSampleOwner): void {
                    if ($isSampleOwner || blank($state) || filled($get('payment_due_at'))) {
                        return;
                    }
                    $set('payment_due_at', today()->addDays(Video::PAYMENT_DUE_DAYS)->toDateString());
                }),
            Section::make('Thanh toán')->columnSpanFull()->columns(2)
                ->collapsible()->collapsed(fn (string $operation) => $operation === 'create')
                ->visible(! $isSampleOwner)
                ->schema([
                    MoneyInput::make('clip_fee')->label('Phí riêng')->placeholder('Mặc định theo đợt'),
                    DatePicker::make('payment_due_at')->label('Hạn thanh toán')->placeholder('Mặc định +'.Video::PAYMENT_DUE_DAYS.' ngày'),
                    Textarea::make('payee')->label('Tài khoản nhận')->rows(2)->maxLength(2000)->columnSpanFull()->placeholder('Chủ TK · Số TK · Ngân hàng'),
                ]),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());
        $isFinance = auth()->user()?->role === 'finance';
        $showOwner = ! $isSampleOwner && auth()->user()?->role !== 'staff';

        return $table->columns([
            TextColumn::make('booking.creator.name')->label('KOC')->weight('medium')
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('booking', fn (Builder $booking) => $booking->matchingSearch($search)))
                ->description(fn (Video $r) => $isSampleOwner ? '@'.$r->booking->creator->tiktok_id : '@'.$r->booking->creator->tiktok_id.' · '.$r->booking->code),
            TextColumn::make('booking.owner.name')->label('Phụ trách')->toggleable(isToggledHiddenByDefault: true)->visible($showOwner),
            TextColumn::make('sample_brand')->label('Brand')
                ->visible($isSampleOwner)
                ->state(fn (Video $r) => SampleBrandWorkspace::brandOf($r->booking))
                ->badge()
                ->color(fn (string $state) => $state === SampleBrandWorkspace::BRAND_YONEYA ? 'info' : 'success'),
            TextColumn::make('product.name')->label('Sản phẩm')->badge()->color('info')->description(fn (Video $r) => $r->product?->brand)->placeholder('—'),
            TextColumn::make('published_at')->label('Ngày đăng')->date('d/m/Y')->placeholder('—')->sortable()->visible(! $isSampleOwner),
            TextColumn::make('url')->label('Link')->formatStateUsing(fn () => 'Mở')->icon('heroicon-m-arrow-top-right-on-square')->iconPosition('after')->url(fn (Video $r) => $r->url)->openUrlInNewTab()->color('primary'),
            TextColumn::make('ads_code')->label($isSampleOwner ? 'Spark Ads' : 'Mã ads')->limit(22)
                ->copyable()->copyableState(fn (?string $state): ?string => $state)->copyMessage('Đã chép mã ads')->placeholder($isSampleOwner ? 'Thiếu mã Spark' : '—'),
            TextColumn::make('payable_amount')->label('Số tiền')
                ->state(fn (Video $r) => $r->payable_amount)
                ->formatStateUsing(fn ($state) => Money::format($state))
                ->description(fn (Video $r) => $r->booking->fee_type === 'batch' ? 'Cả đợt' : null)
                ->placeholder('—')
                ->visible(! $isSampleOwner),
            TextColumn::make('payee')->label('Tài khoản nhận')->limit(36)->wrap()
                ->copyable()->copyableState(fn (?string $state): ?string => $state)->copyMessage('Đã chép thông tin thanh toán')
                ->placeholder('—')
                ->toggleable(isToggledHiddenByDefault: ! $isFinance)
                ->visible(! $isSampleOwner),
            TextColumn::make('payment_due_at')->label('Thanh toán')->sortable()
                ->state(fn (Video $r) => $r->payment_state)
                ->formatStateUsing(fn (string $state) => match ($state) {
                    'paid' => 'Đã chuyển',
                    'overdue' => 'Quá hạn',
                    'pending' => 'Chờ chuyển',
                    'missing_ads' => 'Thiếu mã',
                    'no_fee' => 'Freecast',
                    default => 'Chưa rõ phí',
                })
                ->badge()
                ->color(fn (string $state) => match ($state) {
                    'paid' => 'success',
                    'overdue' => 'danger',
                    'pending' => 'warning',
                    default => 'gray',
                })
                ->description(function (Video $r): ?string {
                    if ($r->is_paid) {
                        return collect([$r->payment?->paid_at ? $r->payment->paid_at->format('d/m') : null, $r->payment?->reference ?: null])->filter()->implode(' · ') ?: null;
                    }
                    if ($r->payment_due_at === null) {
                        return null;
                    }
                    if ($r->payment_state === 'overdue') {
                        return 'Quá '.$r->payment_due_at->diffInDays(today()).' ngày';
                    }

                    return 'Hạn '.$r->payment_due_at->format('d/m');
                })
                ->visible(! $isSampleOwner),
        ])->filters([
            SelectFilter::make('payment_status')->label('Thanh toán')
                ->options([
                    'unpaid' => 'Chờ chuyển',
                    'overdue' => 'Quá hạn',
                    'paid' => 'Đã chuyển',
                ])
                ->default($isFinance ? 'unpaid' : null)
                ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    'unpaid' => $query->awaitingPayment(),
                    'overdue' => $query->paymentOverdue(),
                    'paid' => $query->paid(),
                    default => $query,
                })
                ->visible(! $isSampleOwner),
            SelectFilter::make('product_id')->label('Sản phẩm')->options(fn () => $isSampleOwner ? SampleBrandWorkspace::productOptions() : Product::options()),
            Filter::make('period')->label('Ngày đăng')->schema([DatePicker::make('from')->label('Từ'), DatePicker::make('until')->label('Đến')])->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('published_at', '>=', $v))->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('published_at', '<=', $v)))->visible(! $isSampleOwner),
            Filter::make('missing_date')->label('Thiếu ngày đăng')->query(fn (Builder $query) => $query->whereNull('published_at'))->visible(! $isSampleOwner && ! $isFinance),
            Filter::make('missing_ads')->label($isSampleOwner ? 'Thiếu Spark Ads' : 'Thiếu mã ads')->query(fn (Builder $query) => $query->where(fn ($q) => $q->whereNull('ads_code')->orWhere('ads_code', '')))->visible(! $isFinance),
        ])->filtersTriggerAction(fn (Action $action) => $action->button()->label('Lọc'))
            ->recordActions([
                Action::make('markPaid')->label('Đã chuyển')->icon('heroicon-m-check')->color('primary')->button()->size('xs')->slideOver()
                    ->visible(fn (Video $r) => ! $isSampleOwner && Gate::allows('pay', $r))
                    ->modalHeading(fn (Video $r) => 'Đã chuyển · '.$r->booking->code)
                    ->modalDescription(fn (Video $r) => '@'.$r->booking->creator->tiktok_id.' · '.Money::format($r->payable_amount).($r->payee ? ' · '.$r->payee : ''))
                    ->schema([
                        MoneyInput::make('amount')->label('Số tiền')->default(fn (Video $r) => $r->payable_amount)->minValue(1)->required(),
                        DatePicker::make('paid_at')->label('Ngày chuyển')->default(today())->maxDate(today())->required(),
                        TextInput::make('reference')->label('Mã giao dịch')->required()->maxLength(255),
                        Textarea::make('notes')->label('Ghi chú')->rows(2)->maxLength(2000),
                    ])
                    ->action(fn (Video $r, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(RecordPayment::class)->handle(['video_id' => $r->id, ...$data]))),
                EditAction::make()->label('Sửa')->iconButton()->tooltip('Sửa')->slideOver()->using(fn (Video $record, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveVideo::class)->handle($data, $record))),
            ])->defaultSort($isFinance ? 'payment_due_at' : ($isSampleOwner ? 'id' : 'published_at'), $isFinance ? 'asc' : 'desc')->poll('60s');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('booking', fn ($q) => $q->visibleTo(auth()->user()))
            ->when(auth()->user()?->role === 'finance', fn (Builder $q) => $q->withAdsCode())
            ->with(['booking.creator', 'booking.owner', 'booking.videos', 'booking.payments', 'product', 'payment']);
    }

    public static function getPages(): array
    {
        return ['index' => VideoResource\Pages\ManageVideos::route('/')];
    }
}
