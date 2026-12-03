<?php

namespace App\Modules\Content\Presentation\Filament\Resources;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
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
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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

    public static function form(Schema $schema): Schema
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());

        return $schema->components([
            Select::make('booking_id')->label('Đợt hợp tác')->options(fn () => Booking::visibleTo(auth()->user())->with('creator')->get()->mapWithKeys(fn ($b) => [$b->id => $b->code.' · @'.$b->creator->tiktok_id.' · '.$b->cooperation_month->format('m/Y')]))->searchable()->required()->disabledOn('edit')->dehydrated(),
            TextInput::make('url')->label('Link video TikTok')->url()->required()->maxLength(2000)->helperText('Dán link đầy đủ hoặc link rút gọn vt.tiktok.com; hệ thống tự lấy ID để kiểm tra trùng.'),
            Select::make('product_id')->label('Sản phẩm gắn link')->options(fn (?Video $record) => $isSampleOwner ? SampleBrandWorkspace::productOptions([$record?->product_id]) : Product::options([$record?->product_id]))->required(),
            DatePicker::make('published_at')->label($isSampleOwner ? 'Ngày đăng (không bắt buộc)' : 'Ngày đăng thực tế')->default($isSampleOwner ? null : today())->required(! $isSampleOwner)->helperText($isSampleOwner ? 'Có thể để trống nếu lấy từ Sheet Tracking.' : 'Clip bù vẫn tính sản lượng theo ngày này.'),
            Textarea::make('ads_code')->label($isSampleOwner ? 'Mã Spark Ads' : 'Mã ads')->maxLength(2000),
            MoneyInput::make('clip_fee')->label('Phí clip (không bắt buộc)')->placeholder('Để trống')
                ->visible(! $isSampleOwner)
                ->helperText('Không nhập cũng không sao: web tự lấy giá trong Hợp tác. Chỉ nhập khi clip này có giá khác giá đã hẹn.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());

        return $table->columns([
            TextColumn::make('booking.creator.name')->label('KOC')->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('booking', fn (Builder $booking) => $booking->matchingSearch($search)))->description(fn (Video $r) => '@'.$r->booking->creator->tiktok_id),
            TextColumn::make('sample_brand')->label('Brand')
                ->visible($isSampleOwner)
                ->state(fn (Video $r) => SampleBrandWorkspace::brandOf($r->booking))
                ->badge()
                ->color(fn (string $state) => $state === SampleBrandWorkspace::BRAND_YONEYA ? 'info' : 'success'),
            TextColumn::make('booking.code')->label('Đợt hợp tác')->searchable()->visible(! $isSampleOwner),
            TextColumn::make('booking.owner.name')->label('Phụ trách')->visible(! $isSampleOwner),
            TextColumn::make('product.name')->label('Sản phẩm')->badge()->color('info')->description(fn (Video $r) => $r->product?->brand)->placeholder('Chưa rõ'),
            TextColumn::make('published_at')->label('Ngày đăng')->date('d/m/Y')->placeholder('Chưa rõ ngày')->sortable()->visible(! $isSampleOwner),
            TextColumn::make('url')->label('Link video')->formatStateUsing(fn () => 'Mở video ↗')->url(fn (Video $r) => $r->url)->openUrlInNewTab()->color('primary'),
            TextColumn::make('ads_code')->label($isSampleOwner ? 'Mã Spark Ads' : 'Mã ads')->limit(22)
                ->copyable()->copyableState(fn (?string $state): ?string => $state)->copyMessage('Đã chép mã ads')->placeholder($isSampleOwner ? 'Thiếu mã Spark' : 'Cần xin mã'),
            TextColumn::make('clip_fee')->label('Phí clip')->formatStateUsing(fn ($state) => Money::format($state))->placeholder('Phí cả đợt')->visible(! $isSampleOwner),
        ])->filters([
            SelectFilter::make('product_id')->label('Sản phẩm')->options(fn () => $isSampleOwner ? SampleBrandWorkspace::productOptions() : Product::options()),
            Filter::make('period')->label('Ngày đăng')->schema([DatePicker::make('from')->label('Từ ngày'), DatePicker::make('until')->label('Đến ngày')])->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('published_at', '>=', $v))->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('published_at', '<=', $v)))->visible(! $isSampleOwner),
            Filter::make('missing_date')->label('Thiếu ngày đăng')->query(fn (Builder $query) => $query->whereNull('published_at'))->visible(! $isSampleOwner),
            Filter::make('missing_ads')->label($isSampleOwner ? 'Thiếu mã Spark Ads' : 'Thiếu mã ads')->query(fn (Builder $query) => $query->where(fn ($q) => $q->whereNull('ads_code')->orWhere('ads_code', ''))),
        ])->recordActions([EditAction::make()->label('Sửa')->using(fn (Video $record, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveVideo::class)->handle($data, $record)))])->defaultSort($isSampleOwner ? 'id' : 'published_at', 'desc')->poll('60s')->striped();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('booking', fn ($q) => $q->visibleTo(auth()->user()))->with(['booking.creator', 'booking.owner', 'product']);
    }

    public static function getPages(): array
    {
        return ['index' => VideoResource\Pages\ManageVideos::route('/')];
    }
}
