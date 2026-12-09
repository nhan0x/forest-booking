<?php

namespace App\Modules\Payments\Presentation\Filament\Resources;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Shared\Forms\MoneyInput;
use App\Shared\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $navigationLabel = 'Sổ đã chuyển';

    protected static ?string $modelLabel = 'thanh toán';

    protected static ?string $pluralModelLabel = 'Sổ đã chuyển';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 2;

    protected static string|\UnitEnum|null $navigationGroup = 'Thanh toán';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->label('Loại')->options(fn () => auth()->user()->role === 'manager' ? ['refund' => 'KOC hoàn tiền', 'payment' => 'Chi trực tiếp'] : ['refund' => 'KOC hoàn tiền'])->default('refund')->required()->live(),
            Select::make('booking_id')->label('Đợt')->searchable()->required()
                ->options(fn (Get $get) => Booking::whereNotNull('fee')->with(['creator', 'videos', 'payments'])->get()
                    ->filter(fn ($b) => $get('kind') === 'payment' ? $b->balance > 0 : $b->paid > 0)
                    ->mapWithKeys(fn ($b) => [$b->id => $b->code.' · @'.$b->creator->tiktok_id.' · '.($get('kind') === 'payment' ? 'còn '.number_format((int) $b->balance, 0, ',', '.') : 'đã trả '.number_format($b->paid, 0, ',', '.')).'đ'])),
            MoneyInput::make('amount')->label('Số tiền')->minValue(1)->required(),
            DatePicker::make('paid_at')->label('Ngày chuyển')->default(today())->required()->maxDate(today()),
            TextInput::make('reference')->label('Mã giao dịch')->maxLength(255),
            Textarea::make('notes')->label('Ghi chú')->rows(2)->maxLength(2000)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('booking.creator.name')->label('KOC')->weight('medium')->description(fn (Payment $r) => $r->booking->code)->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('booking', fn (Builder $booking) => $booking->matchingSearch($search))),
            TextColumn::make('booking.owner.name')->label('Phụ trách')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('amount')->label('Số tiền')->formatStateUsing(fn ($state) => Money::format($state))->sortable()->color(fn (Payment $r) => $r->kind === 'refund' ? 'danger' : null)
                ->description(fn (Payment $r) => $r->kind === 'refund' ? 'Hoàn tiền' : ($r->video_id ? 'Video #'.$r->video_id : ($r->payment_request_id ? 'Đề xuất #'.$r->payment_request_id : 'Chi trực tiếp'))),
            TextColumn::make('paid_at')->label('Ngày trả')->date('d/m/Y')->sortable(),
            TextColumn::make('reference')->label('Mã GD')->searchable()->placeholder('—'),
            TextColumn::make('recorder.name')->label('Người ghi')->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('paid_at', 'desc')->poll('60s');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('booking', fn ($q) => $q->visibleTo(auth()->user()))->with(['booking.creator', 'booking.owner', 'recorder']);
    }

    public static function getPages(): array
    {
        return ['index' => PaymentResource\Pages\ManagePayments::route('/')];
    }
}
