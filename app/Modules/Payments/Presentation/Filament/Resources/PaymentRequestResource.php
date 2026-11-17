<?php

namespace App\Modules\Payments\Presentation\Filament\Resources;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Application\DecidePaymentRequest;
use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Application\RequestPayment;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use App\Shared\Concerns\ReportsActionErrors;
use App\Shared\Forms\MoneyInput;
use App\Shared\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PaymentRequestResource extends Resource
{
    protected static ?string $model = PaymentRequest::class;

    protected static ?string $slug = 'payment-requests';

    protected static ?string $navigationLabel = 'Đề xuất chi';

    protected static ?string $modelLabel = 'đề xuất chi';

    protected static ?string $pluralModelLabel = 'Đề xuất chi';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'Thanh toán';

    public static function getNavigationBadge(): ?string
    {
        $status = match (auth()->user()->role) {
            'manager' => 'pending', 'finance' => 'approved', default => null
        };
        $count = $status ? PaymentRequest::visibleTo(auth()->user())->where('status', $status)->count() : 0;

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('booking_id')->label('Đợt cần trả')->searchable()->required()->live()
                ->options(fn () => Booking::visibleTo(auth()->user())->whereNotNull('fee')->with(['creator', 'videos', 'payments'])->get()
                    ->filter(fn (Booking $b) => (int) RequestPayment::requestable($b) > 0)
                    ->mapWithKeys(fn (Booking $b) => [$b->id => $b->code.' · @'.$b->creator->tiktok_id.' · '.$b->progress.' · còn '.number_format((int) RequestPayment::requestable($b), 0, ',', '.').'đ']))
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    $booking = $state ? Booking::with(['videos', 'payments'])->find($state) : null;
                    $set('amount', $booking ? RequestPayment::requestable($booking) : null);
                    $set('payee', $booking ? RequestPayment::suggestedPayee($booking) : null);
                }),
            MoneyInput::make('amount')->label('Số tiền đề xuất')->minValue(1)->required(),
            Textarea::make('payee')->label('Thông tin nhận tiền')->helperText('Tên, số tài khoản, ngân hàng. Tự điền từ Sheet nếu có.')->rows(3),
            Textarea::make('notes')->label('Ghi chú cho quản lý')->rows(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Ngày đề xuất')->date('d/m/Y')->sortable(),
            TextColumn::make('booking.code')->label('Đợt')->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('booking', fn (Builder $booking) => $booking->matchingSearch($search)))->description(fn (PaymentRequest $r) => '@'.$r->booking->creator->tiktok_id.' · '.$r->booking->progress),
            TextColumn::make('booking.owner.name')->label('Phụ trách'),
            TextColumn::make('amount')->label('Số tiền')->formatStateUsing(fn ($state) => Money::format($state))->sortable(),
            TextColumn::make('payee')->label('Nhận tiền')->limit(40)->wrap()->placeholder('Chưa có'),
            TextColumn::make('status')->label('Trạng thái')->formatStateUsing(fn ($state) => PaymentRequest::STATUSES[$state] ?? $state)->badge()
                ->color(fn ($state) => match ($state) {
                    'pending' => 'warning', 'approved' => 'info', 'paid' => 'success', default => 'danger'
                })->description(fn (PaymentRequest $r) => $r->decider ? $r->decider->name.($r->decision_note ? ': '.$r->decision_note : '') : null),
        ])->filters([
            SelectFilter::make('status')->label('Trạng thái')->options(PaymentRequest::STATUSES)->default(match (auth()->user()->role) {
                'manager' => 'pending', 'finance' => 'approved', default => null
            }),
            SelectFilter::make('owner')->label('Nhân viên')->options(fn () => User::where('role', 'staff')->pluck('name', 'id'))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $v) => $q->whereHas('booking', fn ($b) => $b->where('owner_id', $v))))
                ->visible(fn () => auth()->user()->role !== 'staff'),
        ])->recordActions([
            Action::make('approve')->label('Duyệt')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                ->visible(fn (PaymentRequest $r) => Gate::allows('decide', $r))
                ->action(fn (PaymentRequest $r, Action $action) => ReportsActionErrors::run($action, fn () => app(DecidePaymentRequest::class)->handle($r, true))),
            Action::make('reject')->label('Từ chối')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (PaymentRequest $r) => Gate::allows('decide', $r))
                ->schema([Textarea::make('decision_note')->label('Lý do')->required()])
                ->action(fn (PaymentRequest $r, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(DecidePaymentRequest::class)->handle($r, false, $data['decision_note']))),
            Action::make('markPaid')->label('Đã chuyển')->icon('heroicon-o-banknotes')->color('primary')
                ->visible(fn (PaymentRequest $r) => Gate::allows('pay', $r))
                ->modalDescription(fn (PaymentRequest $r) => number_format($r->amount, 0, ',', '.').'đ → '.($r->payee ?: 'chưa có thông tin nhận tiền'))
                ->schema([
                    DatePicker::make('paid_at')->label('Ngày chuyển')->default(today())->maxDate(today())->required(),
                    TextInput::make('reference')->label('Mã giao dịch')->required()->maxLength(255),
                ])
                ->action(fn (PaymentRequest $r, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(RecordPayment::class)->handle(['payment_request_id' => $r->id, 'amount' => $r->amount, ...$data]))),
        ])->toolbarActions([
            BulkAction::make('approveMany')->label('Duyệt các khoản đã chọn')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                ->visible(fn () => auth()->user()->role === 'manager')
                ->action(function (Collection $records): void {
                    $approved = 0;
                    $skipped = [];
                    foreach ($records as $record) {
                        try {
                            if (Gate::allows('decide', $record)) {
                                app(DecidePaymentRequest::class)->handle($record, true);
                                $approved++;
                            }
                        } catch (ValidationException $e) {
                            $skipped[] = $record->booking->code.': '.collect($e->errors())->flatten()->first();
                        }
                    }
                    Notification::make()->title('Đã duyệt '.$approved.' khoản')->body($skipped ? implode("\n", $skipped) : null)->{$skipped ? 'warning' : 'success'}()->send();
                })->deselectRecordsAfterCompletion(),
        ])->defaultSort('id', 'desc')->striped()->poll('30s');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())->with(['booking.creator', 'booking.owner', 'booking.videos', 'decider', 'requester']);
    }

    public static function getPages(): array
    {
        return ['index' => PaymentRequestResource\Pages\ManagePaymentRequests::route('/')];
    }
}
