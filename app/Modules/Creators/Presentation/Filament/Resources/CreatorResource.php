<?php

namespace App\Modules\Creators\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Modules\Creators\Application\CreatorHistory;
use App\Modules\Creators\Application\FindDuplicateCreator;
use App\Modules\Creators\Domain\ContactCard;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Shared\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
use Illuminate\Database\Eloquent\Builder;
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
            TextInput::make('name')->label('Tên KOC')->required()->maxLength(255)
                ->validationMessages(['required' => 'Nhập tên KOC.', 'max' => 'Tên KOC tối đa 255 ký tự.']),
            TextInput::make('tiktok_id')->label('ID TikTok')->required()->maxLength(255)->regex('/^@?[a-zA-Z0-9._]+$/')
                ->rule(fn (?Creator $record) => function (string $attribute, $value, \Closure $fail) use ($record): void {
                    if ($duplicate = app(FindDuplicateCreator::class)->message($value, auth()->user(), $record?->id)) {
                        $fail($duplicate);
                    }
                })
                ->dehydrateStateUsing(fn (?string $state) => FindDuplicateCreator::normalize($state))
                ->validationMessages([
                    'required' => 'Nhập ID TikTok của KOC.',
                    'regex' => 'ID TikTok chỉ gồm chữ không dấu, số, dấu chấm và gạch dưới, không dán đường dẫn. Ví dụ: linhan.review',
                    'max' => 'ID TikTok tối đa 255 ký tự.',
                ]),
            Textarea::make('contact')->label('SĐT và địa chỉ')->rows(3)->columnSpanFull(),
            Select::make('owner_id')->label('Nhân viên phụ trách')->options(fn () => User::whereIn('role', ['staff', 'manager'])->where('is_active', true)->orderBy('name')->get()->pluck('display_name', 'id'))
                ->required(fn () => auth()->user()->role === 'manager')->visible(fn (string $operation) => auth()->user()->role === 'manager' && $operation === 'edit')
                ->validationMessages(['required' => 'Chọn nhân viên phụ trách.']),
            Select::make('rating')->label('Đánh giá')->options(self::RATINGS)->default('normal')->required()->validationMessages(['required' => 'Chọn đánh giá.']),
            Textarea::make('rating_note')->label('Lý do đánh giá'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('KOC')->weight('medium')->searchable()->wrap(),
            TextColumn::make('owner.display_name')->label('Phụ trách')->placeholder('Chưa rõ')->wrap()->badge()->color(fn ($state) => $state ? 'gray' : 'warning')
                ->visible(fn () => ! SampleBrandWorkspace::isOwner(auth()->user()))
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('owner', fn ($owner) => $owner->where('name', 'like', '%'.$search.'%')->orWhere('zalo_name', 'like', '%'.$search.'%'))),
            TextColumn::make('tiktok_id')->label('ID TikTok')
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('tiktok_id', 'like', '%'.ltrim(trim($search), '@').'%'))
                ->copyable()->copyMessage('Đã chép ID TikTok')->icon('heroicon-o-clipboard-document')->iconPosition('after')->color('gray'),
            TextColumn::make('sample_brands')->label('Brand đang làm')
                ->visible(fn () => SampleBrandWorkspace::isOwner(auth()->user()))
                ->state(fn (Creator $r): array => SampleBrandWorkspace::brandsForCreator(auth()->user(), $r->id))
                ->badge()
                ->color(fn (string $state) => $state === SampleBrandWorkspace::BRAND_YONEYA ? 'info' : 'success')
                ->description(fn (Creator $r): ?string => count(SampleBrandWorkspace::brandsForCreator(auth()->user(), $r->id)) >= 2 ? 'Nhận cả 2 Brand' : null),
            TextColumn::make('phone')->label('SĐT')
                ->state(fn (Creator $r) => ContactCard::parse($r->contact)['phones'] ?: null)
                ->listWithLineBreaks()->fontFamily('mono')->placeholder('Chưa có SĐT')
                ->copyable()->copyMessage('Đã chép SĐT')->icon('heroicon-o-clipboard-document')->iconPosition('after')
                ->searchable(query: fn (Builder $query, string $search): Builder => static::phoneSearch($query, $search)),
            TextColumn::make('address')->label('Địa chỉ nhận mẫu')
                ->state(fn (Creator $r) => ContactCard::parse($r->contact)['address'])
                ->wrap()->placeholder('Chưa có địa chỉ')
                ->copyable()->copyMessage('Đã chép địa chỉ')
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('contact', 'like', '%'.$search.'%'))
                ->extraHeaderAttributes(['style' => 'min-width: 15rem']),
            TextColumn::make('shipping')->label('Gửi mẫu')
                ->state('Chép cả 3')->tooltip('Chép tên, SĐT và địa chỉ để dán vào đơn gửi mẫu')
                ->copyable()->copyableState(fn (Creator $r) => ContactCard::shippingText($r->name, $r->contact))->copyMessage('Đã chép, dán vào đơn gửi mẫu')
                ->icon('heroicon-o-clipboard-document-list')->color('primary')->size('sm')
                ->visible(fn () => auth()->user()->role !== 'finance'),
            TextColumn::make('bookings_count')->counts('bookings')->label('Số đợt')->sortable(),
            TextColumn::make('rating')->label('Đánh giá')->formatStateUsing(fn ($state) => self::RATINGS[$state] ?? $state)->badge()->color(fn ($state) => match ($state) {
                'trusted' => 'success', 'blacklist' => 'danger', default => 'gray'
            })->tooltip(fn (Creator $r) => $r->rating_note),
        ])->filters([
            SelectFilter::make('rating')->label('Đánh giá')->options(self::RATINGS),
            SelectFilter::make('owner_id')->label('Nhân viên phụ trách')->options(fn () => User::whereIn('role', ['staff', 'manager'])->orderBy('name')->get()->pluck('display_name', 'id'))
                ->visible(fn () => auth()->user()->role === 'manager'),
        ])->recordActions([
            Action::make('rebook')->label('Book KOC này')->icon('heroicon-o-arrow-path')->button()->size('sm')
                ->visible(fn () => Gate::allows('create', Booking::class))
                ->url(fn (Creator $r) => BookingResource::getUrl(parameters: ['action' => 'create', 'actionArguments' => ['creator' => $r->id]])),
            ActionGroup::make([
                ViewAction::make()->label('Hồ sơ')->modalHeading(fn (Creator $r) => 'Hồ sơ @'.$r->tiktok_id)->schema([
                    Section::make('Liên hệ')->schema([
                        TextEntry::make('name')->label('Tên KOC')->copyable()->copyMessage('Đã chép tên'),
                        TextEntry::make('owner.display_name')->label('Nhân viên phụ trách')->placeholder('Chưa rõ'),
                        TextEntry::make('tiktok_id')->label('TikTok')->formatStateUsing(fn ($state) => '@'.$state)
                            ->url(fn (Creator $r) => 'https://www.tiktok.com/@'.$r->tiktok_id)->openUrlInNewTab()->color('primary'),
                        TextEntry::make('contact_phone')->label('SĐT')->state(fn (Creator $r) => ContactCard::parse($r->contact)['phones'] ?: null)
                            ->listWithLineBreaks()->placeholder('Chưa có SĐT')->copyable()->copyMessage('Đã chép SĐT'),
                        TextEntry::make('contact_address')->label('Địa chỉ nhận mẫu')->state(fn (Creator $r) => ContactCard::parse($r->contact)['address'])
                            ->placeholder('Chưa có địa chỉ')->copyable()->copyMessage('Đã chép địa chỉ')->columnSpan(2),
                        TextEntry::make('contact')->label('Ghi đúng như đã nhập')->placeholder('—')->columnSpanFull()->color('gray'),
                    ])->columns(3),
                    Section::make('Tóm tắt')->schema([
                        TextEntry::make('summary.bookings')->label('Số đợt đã book')->state(fn (Creator $r) => static::summary($r)['bookings']),
                        TextEntry::make('summary.clips')->label('Số clip đã air')->state(fn (Creator $r) => static::summary($r)['clips']),
                        TextEntry::make('summary.last_month')->label('Tháng gần nhất')->state(fn (Creator $r) => static::summary($r)['last_month'])->placeholder('—'),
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
                        TextEntry::make('owner.display_name')->label('Phụ trách'),
                        TextEntry::make('code')->label('Mã đợt'),
                        TextEntry::make('fee')->label('Phí')->formatStateUsing(fn ($state) => Money::format($state))->placeholder('Chưa rõ'),
                        TextEntry::make('progress')->label('Clip'),
                        TextEntry::make('stage')->label('Bước')->formatStateUsing(fn (BookingStage $state) => $state->label())->badge()->color(fn (BookingStage $state) => $state->color()),
                        TextEntry::make('payment_status')->label('Thanh toán'),
                    ])->columns(4),
                ]),
                EditAction::make()->label('Sửa'),
            ])->tooltip('Hồ sơ / sửa'),
        ])->defaultSort('id', 'desc')->striped();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user());
    }

    /**
     * Match by phone only when the search looks like a phone number (digits, spaces, dots, dashes, +).
     * Stripping letters from any search would turn "ulatrou55" into "55" and flood the list with unrelated KOCs.
     */
    public static function phoneSearch(Builder $query, string $search): Builder
    {
        $digits = preg_replace('/\D/', '', $search);
        if (! preg_match('/^[\d\s.\-+()]+$/', trim($search)) || strlen($digits) < 3) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('contact', 'like', '%'.$digits.'%');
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
