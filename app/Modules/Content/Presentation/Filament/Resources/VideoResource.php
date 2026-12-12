<?php

namespace App\Modules\Content\Presentation\Filament\Resources;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\AddVideos;
use App\Modules\Content\Application\DeleteVideo;
use App\Modules\Content\Application\ResolveTikTokLink;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Creators\Application\FindDuplicateCreator;
use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Presentation\Filament\PaymentProofUi;
use App\Shared\Concerns\ReportsActionErrors;
use App\Shared\Forms\MoneyInput;
use App\Shared\Money;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

    /**
     * Booking choices for the video forms: the KOC and the cooperation month, without the internal booking code.
     * A KOC booked more than once in the same month gets "đợt 1", "đợt 2"… in the order the bookings were made.
     *
     * @param  Builder<Booking>  $bookings
     * @return array<int, string>
     */
    public static function bookingOptions(Builder $bookings): array
    {
        $bookings = $bookings->with('creator')->get();
        $label = fn (Booking $b): string => $b->creator->name.' (@'.$b->creator->tiktok_id.') · tháng '.$b->cooperation_month->format('m/Y');

        $numbers = [];
        foreach ($bookings->sortBy('id')->groupBy($label) as $sameKocAndMonth) {
            if ($sameKocAndMonth->count() > 1) {
                foreach ($sameKocAndMonth->values() as $index => $booking) {
                    $numbers[$booking->id] = $index + 1;
                }
            }
        }

        return $bookings->mapWithKeys(fn (Booking $b): array => [
            $b->id => $label($b).(isset($numbers[$b->id]) ? ' · đợt '.$numbers[$b->id] : ''),
        ])->all();
    }

    /**
     * A one-line box drops the line breaks of a pasted list, so catch a paste of several lines (or of two sheet
     * columns) and send it whole to the server, which spreads it over the rows.
     *
     * @return array<string, string>
     */
    private static function pasteListAttributes(TextInput $component): array
    {
        $statePath = Js::from($component->getStatePath());

        return ['x-on:paste' => "const text = (\$event.clipboardData || window.clipboardData).getData('text'); if (/[\\r\\n\\t]/.test(text.trim())) { \$event.preventDefault(); \$wire.set({$statePath}, text); }"];
    }

    /**
     * When a whole list lands in one row's link or ads code box, fill that row and the ones below with it.
     *
     * @param  'url'|'ads_code'  $field
     */
    private static function spreadPastedList(string $field, ?string $state, TextInput $component, Get $get, Set $set): void
    {
        if ($state === null || ! preg_match('/[\r\n\t]/', trim($state))) {
            return;
        }
        $row = Str::of($component->getStatePath())->beforeLast('.')->afterLast('.')->toString();
        $set('../../videos', AddVideos::spreadPastedList($get('../../videos') ?? [], $row, $field, $state));
    }

    /**
     * The "Thêm video" modal, shared by the video page and each booking row.
     */
    public static function configureAddVideos(Action $action): Action
    {
        return $action->label('Thêm video')->modalHeading('Thêm video')
            ->modalDescription('Mỗi dòng là một video. Dán cả danh sách link (mỗi link một dòng) vào ô Link là tự tách thành từng dòng; dán danh sách mã ads vào ô Mã ads thì mã thứ nhất vào video thứ nhất, lần lượt theo thứ tự. Copy 2 cột link + mã ads từ Sheet dán vào ô Link cũng được.')
            ->successNotificationTitle(fn (array $data) => 'Đã thêm '.count($data['videos'] ?? []).' video');
    }

    /**
     * Save every row of the "Thêm video" modal, pointing errors back at the row that caused them.
     *
     * @param  array<string, mixed>  $data
     * @return list<Video>
     *
     * @throws ValidationException
     */
    public static function addVideos(array $data, Action $action): array
    {
        $form = 'mountedActions.'.$action->getNestingIndex().'.data';
        // Saved data lists the rows as 0, 1, 2…; the form keys them by its own row ids, which errors must use.
        $rows = array_values($data['videos'] ?? []);
        $rowKeys = array_keys(data_get($action->getLivewire(), $form.'.videos') ?? []);
        if (count($rowKeys) === count($rows)) {
            $rows = array_combine($rowKeys, $rows);
        }
        unset($data['videos']);
        try {
            $videos = app(AddVideos::class)->handle($data, $rows);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $messages, string $field) => [$form.'.'.$field => $messages])->all());
        }

        return $videos;
    }

    public static function form(Schema $schema): Schema
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());

        return $schema->components([
            Select::make('booking_id')->label('Đợt hợp tác')
                ->options(fn () => self::bookingOptions(Booking::visibleTo(auth()->user())))
                ->searchable()->required()->dehydrated()->live()
                // Opened from a booking row, the booking is already chosen.
                ->disabled(fn (string $operation, ?Model $record): bool => $operation === 'edit' || $record instanceof Booking)
                ->afterStateUpdated(function (?string $state, ?string $old, Set $set, Get $get) use ($isSampleOwner): void {
                    $booking = $state ? Booking::find($state) : null;
                    if ($isSampleOwner || ! $booking) {
                        return;
                    }
                    // Switching to another KOC replaces the payment details filled in for the previous one; typed ones stay.
                    $previous = $old ? Booking::find($old) : null;
                    $payee = trim((string) $get('payee'));
                    if ($payee === '' || ($previous && $payee === SaveVideo::suggestedPayee($previous))) {
                        $set('payee', SaveVideo::suggestedPayee($booking));
                    }
                }),
            TextInput::make('url')->label('Link video TikTok')->url()->required()->maxLength(2000)->hiddenOn('create'),
            Select::make('product_id')->label('Sản phẩm gắn link')->options(function (?Model $record) use ($isSampleOwner): array {
                $current = [$record instanceof Video ? $record->product_id : null];

                return $isSampleOwner ? SampleBrandWorkspace::productOptions($current) : Product::options($current);
            })->required(),
            DatePicker::make('published_at')->label($isSampleOwner ? 'Ngày đăng (không bắt buộc)' : 'Ngày đăng thực tế')->default($isSampleOwner ? null : today())->required(! $isSampleOwner),
            Textarea::make('ads_code')->label($isSampleOwner ? 'Mã Spark Ads' : 'Mã ads')->maxLength(2000)->hiddenOn('create')
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Set $set, Get $get) use ($isSampleOwner): void {
                    if ($isSampleOwner || blank($state) || filled($get('payment_due_at'))) {
                        return;
                    }
                    $set('payment_due_at', today()->addDays(Video::PAYMENT_DUE_DAYS)->toDateString());
                }),
            MoneyInput::make('clip_fee')->label('Phí clip (không bắt buộc)')->placeholder('Để trống')
                ->visible(! $isSampleOwner),
            Repeater::make('videos')->label('Video')->visibleOn('create')->columnSpanFull()
                ->table([
                    TableColumn::make('Link video TikTok')->markAsRequired()->width('58%'),
                    TableColumn::make($isSampleOwner ? 'Mã Spark Ads (nếu có)' : 'Mã ads (nếu có)'),
                ])
                ->schema([
                    TextInput::make('url')->label('Link video TikTok')->url()->required()->maxLength(2000)
                        ->placeholder('Dán 1 link hoặc cả danh sách link')
                        ->extraInputAttributes(fn (TextInput $component): array => self::pasteListAttributes($component))
                        ->afterStateUpdated(fn (?string $state, TextInput $component, Get $get, Set $set) => self::spreadPastedList('url', $state, $component, $get, $set))
                        ->validationMessages(['required' => 'Dán link video vào dòng này hoặc xoá dòng đi.', 'url' => 'Link chưa đúng, cần bắt đầu bằng https://']),
                    TextInput::make('ads_code')->label($isSampleOwner ? 'Mã Spark Ads' : 'Mã ads')->maxLength(2000)
                        ->placeholder('Dán 1 mã hoặc cả danh sách mã')
                        ->extraInputAttributes(fn (TextInput $component): array => self::pasteListAttributes($component))
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, TextInput $component, Get $get, Set $set) use ($isSampleOwner): void {
                            self::spreadPastedList('ads_code', $state, $component, $get, $set);
                            $anyAdsCode = collect($get('../../videos') ?? [])->contains(fn (array $row): bool => filled($row['ads_code'] ?? null));
                            if ($isSampleOwner || ! $anyAdsCode || filled($get('../../payment_due_at'))) {
                                return;
                            }
                            $set('../../payment_due_at', today()->addDays(Video::PAYMENT_DUE_DAYS)->toDateString());
                        }),
                ])
                ->defaultItems(1)->minItems(1)->reorderable(false)->addActionLabel('Thêm link'),
            DatePicker::make('payment_due_at')->label('Hạn thanh toán')
                ->visible(! $isSampleOwner),
            Textarea::make('payee')->label('Thông tin thanh toán KOC')->rows(2)->maxLength(2000)
                ->visible(! $isSampleOwner),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());
        $isFinance = auth()->user()?->role === 'finance';

        return $table->columns([
            TextColumn::make('booking.creator.name')->label('KOC')->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('booking', fn (Builder $booking) => $booking->matchingSearch($search)))->description(fn (Video $r) => '@'.$r->booking->creator->tiktok_id),
            TextColumn::make('sample_brand')->label('Brand')
                ->visible($isSampleOwner)
                ->state(fn (Video $r) => SampleBrandWorkspace::brandOf($r->booking))
                ->badge()
                ->color(fn (string $state) => $state === SampleBrandWorkspace::BRAND_YONEYA ? 'info' : 'success'),
            TextColumn::make('booking.owner.name')->label('Phụ trách')->visible(! $isSampleOwner),
            TextColumn::make('product.name')->label('Sản phẩm')->badge()->color('info')->description(fn (Video $r) => $r->product?->brand)->placeholder('Chưa rõ'),
            TextColumn::make('published_at')->label('Ngày đăng')->date('d/m/Y')->placeholder('Chưa rõ ngày')->visible(! $isSampleOwner),
            TextColumn::make('url')->label('Link video')->formatStateUsing(fn () => 'Mở video ↗')->url(fn (Video $r) => $r->url)->openUrlInNewTab()->color('primary')
                ->description(fn (Video $r) => ($channel = self::otherChannel($r)) ? 'Kênh khác: @'.$channel : null),
            TextColumn::make('ads_code')->label($isSampleOwner ? 'Mã Spark Ads' : 'Mã ads')->limit(22)
                ->copyable()->copyableState(fn (?string $state): ?string => $state)->copyMessage('Đã chép mã ads')->placeholder($isSampleOwner ? 'Thiếu mã Spark' : 'Cần xin mã'),
            TextColumn::make('payable_amount')->label('Số tiền')
                ->state(fn (Video $r) => $r->payable_amount)
                ->formatStateUsing(fn ($state) => Money::format($state))
                ->description(fn (Video $r) => $r->booking->fee_type === 'batch' ? 'Phí cả đợt' : null)
                ->placeholder('Chưa rõ phí')
                ->visible(! $isSampleOwner),
            TextColumn::make('payee')->label('Thông tin thanh toán')->limit(40)->wrap()
                ->copyable()->copyableState(fn (?string $state): ?string => $state)->copyMessage('Đã chép thông tin thanh toán')
                ->placeholder('Chưa nhập')
                ->visible(! $isSampleOwner),
            TextColumn::make('payment_due_at')->label('Hạn thanh toán')->date('d/m/Y')
                ->placeholder('Chờ mã ads')
                ->color(fn (Video $r): ?string => match (true) {
                    $r->is_paid => 'success',
                    $r->payment_state === 'overdue' => 'danger',
                    $r->payment_state === 'pending' && $r->payment_due_at !== null && $r->payment_due_at->lte(today()->addDays(2)) => 'warning',
                    default => null,
                })
                ->description(function (Video $r): ?string {
                    if ($r->is_paid) {
                        return 'Đã chuyển'.($r->payment?->paid_at ? ' '.$r->payment->paid_at->format('d/m/Y') : '');
                    }
                    if ($r->payment_due_at === null) {
                        return null;
                    }
                    if ($r->payment_state === 'overdue') {
                        return 'Quá hạn '.$r->payment_due_at->diffInDays(today()).' ngày';
                    }

                    return 'Còn '.today()->diffInDays($r->payment_due_at).' ngày';
                })
                ->visible(! $isSampleOwner),
            TextColumn::make('payment_state')->label('Thanh toán')
                ->state(fn (Video $r) => $r->payment_state)
                ->formatStateUsing(fn (string $state) => match ($state) {
                    'paid' => 'Đã chuyển',
                    'overdue' => 'Quá hạn chuyển',
                    'pending' => 'Chờ chuyển khoản',
                    'missing_ads' => 'Thiếu mã ads',
                    'no_fee' => 'Không phí',
                    default => 'Chưa rõ phí',
                })
                ->badge()
                ->color(fn (string $state) => match ($state) {
                    'paid' => 'success',
                    'overdue' => 'danger',
                    'pending' => 'warning',
                    default => 'gray',
                })
                ->description(fn (Video $r) => $r->payment?->reference ? 'GD: '.$r->payment->reference : null)
                ->visible(! $isSampleOwner),
        ])->filters([
            SelectFilter::make('payment_status')->label('Trạng thái thanh toán')
                ->options([
                    'unpaid' => 'Chờ chuyển khoản',
                    'overdue' => 'Quá hạn thanh toán',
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
            Filter::make('period')->label('Ngày đăng')->schema([DatePicker::make('from')->label('Từ ngày'), DatePicker::make('until')->label('Đến ngày')])->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('published_at', '>=', $v))->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('published_at', '<=', $v)))->visible(! $isSampleOwner),
            Filter::make('missing_date')->label('Thiếu ngày đăng')->query(fn (Builder $query) => $query->whereNull('published_at'))->visible(! $isSampleOwner && ! $isFinance),
            Filter::make('missing_ads')->label($isSampleOwner ? 'Thiếu mã Spark Ads' : 'Thiếu mã ads')->query(fn (Builder $query) => $query->where(fn ($q) => $q->whereNull('ads_code')->orWhere('ads_code', '')))->visible(! $isFinance),
            Filter::make('other_channel')->label('Link của kênh khác KOC')->query(fn (Builder $query) => $query->whereKey(self::videosOnAnotherChannel()))->visible(! $isFinance),
        ])->recordActions([
            Action::make('markPaid')->label('Đã chuyển')->icon('heroicon-o-banknotes')->color('primary')
                ->visible(fn (Video $r) => ! $isSampleOwner && Gate::allows('pay', $r))
                ->modalHeading(fn (Video $r) => 'Xác nhận đã chuyển khoản · '.$r->booking->code)
                ->modalDescription(fn (Video $r) => '@'.$r->booking->creator->tiktok_id.' · '.Money::format($r->payable_amount).' → '.($r->payee ?: 'chưa có thông tin thanh toán'))
                ->schema([
                    MoneyInput::make('amount')->label('Số tiền chuyển')->default(fn (Video $r) => $r->payable_amount)->minValue(1)->required(),
                    DatePicker::make('paid_at')->label('Ngày chuyển')->default(today())->maxDate(today())->required(),
                    TextInput::make('reference')->label('Mã giao dịch')->required()->maxLength(255),
                    Textarea::make('notes')->label('Ghi chú')->rows(2)->maxLength(2000),
                    PaymentProofUi::upload()->required(),
                ])
                ->action(fn (Video $r, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(RecordPayment::class)->handle(['video_id' => $r->id, ...$data]))),
            PaymentProofUi::viewAction(fn (Video $r) => $isSampleOwner ? collect() : PaymentProofUi::paymentsForVideo($r)),
            PaymentProofUi::attachAction(fn (Video $r) => $isSampleOwner ? null : $r->payment),
            EditAction::make()->label('Sửa')->using(fn (Video $record, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveVideo::class)->handle($data, $record))),
            DeleteAction::make()->label('Xoá')
                ->modalHeading(fn (Video $r) => 'Xoá video của @'.$r->booking->creator->tiktok_id)
                ->modalDescription(fn (Video $r) => $r->url.' sẽ bị xoá hẳn khỏi đợt '.$r->booking->code.'.')
                ->successNotificationTitle('Đã xoá video')
                ->using(fn (Video $record, Action $action) => ReportsActionErrors::run($action, function () use ($record): bool {
                    app(DeleteVideo::class)->handle($record);

                    return true;
                })),
        ])->toolbarActions([
            DeleteBulkAction::make()->label('Xoá video đã chọn')
                ->modalHeading('Xoá các video đã chọn')
                ->modalDescription('Các video này sẽ bị xoá hẳn. Video đã ghi nhận chuyển khoản được giữ lại.')
                ->using(function (EloquentCollection $records, DeleteBulkAction $action): void {
                    foreach ($records as $video) {
                        try {
                            app(DeleteVideo::class)->handle($video);
                        } catch (ValidationException) {
                            $action->reportBulkProcessingFailure();
                        }
                    }
                }),
        ])->defaultSort($isFinance ? 'payment_due_at' : ($isSampleOwner ? 'id' : 'published_at'), $isFinance ? 'asc' : 'desc')->poll('60s')->striped();
    }

    /**
     * The channel in the video link when it is not the booking's KOC, e.g. a clip of another KOC added to the wrong booking.
     */
    private static function otherChannel(Video $video): ?string
    {
        $channel = FindDuplicateCreator::normalize(ResolveTikTokLink::parseFull((string) $video->url)['handle'] ?? '');
        $koc = FindDuplicateCreator::normalize($video->booking?->creator?->tiktok_id);

        return $channel !== '' && $channel !== $koc ? $channel : null;
    }

    /**
     * @return list<int> the visible videos whose link belongs to another channel than their booking's KOC
     */
    private static function videosOnAnotherChannel(): array
    {
        return Video::query()
            ->whereHas('booking', fn (Builder $q) => $q->visibleTo(auth()->user()))
            ->with(['booking:id,creator_id', 'booking.creator:id,tiktok_id'])
            ->get(['id', 'url', 'booking_id'])
            ->filter(fn (Video $video): bool => self::otherChannel($video) !== null)
            ->values()
            ->modelKeys();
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
