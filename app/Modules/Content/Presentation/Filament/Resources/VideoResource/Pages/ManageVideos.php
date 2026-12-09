<?php

namespace App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\BulkAddVideos;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Shared\Concerns\ReportsActionErrors;
use App\Shared\Export\XlsxWriter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Gate;

class ManageVideos extends ManageRecords
{
    protected static string $resource = VideoResource::class;

    public function getSubheading(): ?string
    {
        if (auth()->user()?->role === 'finance') {
            return 'Video có mã ads, chờ chuyển khoản (hạn '.Video::PAYMENT_DUE_DAYS.' ngày).';
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());

        return [
            Action::make('exportTransfers')->label('Xuất CK')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => ! $isSampleOwner && in_array(auth()->user()->role, ['manager', 'finance'], true))
                ->action(fn () => XlsxWriter::download(
                    'chuyen-khoan-'.now()->format('Ymd-Hi').'.xlsx',
                    'Chuyển khoản',
                    ['STT', 'Mã đợt', 'KOC', 'Phụ trách', 'Số tiền (đ)', 'Thông tin thanh toán', 'Nội dung chuyển khoản', 'Hạn thanh toán', 'Mã ads'],
                    Video::whereHas('booking', fn ($q) => $q->visibleTo(auth()->user()))
                        ->awaitingPayment()
                        ->with(['booking.creator', 'booking.owner', 'booking.videos', 'booking.payments', 'payment'])
                        ->orderBy('payment_due_at')
                        ->orderBy('id')
                        ->get()
                        ->values()
                        ->map(fn (Video $v, int $i) => [
                            $i + 1,
                            $v->booking->code,
                            '@'.$v->booking->creator->tiktok_id,
                            $v->booking->owner->name,
                            $v->payable_amount ?? 0,
                            $v->payee,
                            'FOREST '.$v->booking->code,
                            $v->payment_due_at?->format('d/m/Y'),
                            $v->ads_code,
                        ])
                )),
            Action::make('bulkAdd')->label('Dán nhiều link')->icon('heroicon-o-clipboard-document-list')->color('gray')->slideOver()
                ->visible(fn () => Gate::allows('create', Video::class))
                ->modalHeading('Thêm nhiều video')
                ->modalDescription('Mỗi link một dòng. Link trùng sẽ tự bỏ qua.')
                ->schema([
                    Select::make('booking_id')->label('Đợt hợp tác')
                        ->options(fn () => Booking::visibleTo(auth()->user())->where('status', 'active')->with('creator')->latest('id')->get()->mapWithKeys(fn ($b) => [$b->id => $b->code.' · @'.$b->creator->tiktok_id.' · '.$b->cooperation_month->format('m/Y')]))
                        ->searchable()->required()->live()
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get) use ($isSampleOwner): void {
                            if ($isSampleOwner || ! $state || filled($get('payee'))) {
                                return;
                            }
                            $booking = Booking::find($state);
                            if ($booking) {
                                $set('payee', SaveVideo::suggestedPayee($booking));
                            }
                        }),
                    Select::make('product_id')->label('Sản phẩm')->options(fn () => Product::options())->required(),
                    DatePicker::make('published_at')->label('Ngày đăng')->default(today())->required(),
                    DatePicker::make('payment_due_at')->label('Hạn thanh toán')->visible(! $isSampleOwner)->placeholder('Mặc định +'.Video::PAYMENT_DUE_DAYS.' ngày'),
                    Textarea::make('ads_code')->label('Mã ads')->rows(2),
                    Textarea::make('payee')->label('Thông tin thanh toán')->rows(2)->maxLength(2000)->visible(! $isSampleOwner),
                    Textarea::make('links')->label('Link video')->rows(6)->required()->placeholder("https://vt.tiktok.com/...\nhttps://www.tiktok.com/@koc/video/..."),
                ])
                ->action(function (array $data): void {
                    $result = app(BulkAddVideos::class)->handle($data);
                    $failed = collect($result['failed'])->map(fn ($f) => '• '.$f['link'].' — '.$f['reason'])->implode("\n");
                    Notification::make()
                        ->title('Đã thêm '.count($result['added']).' video'.($result['failed'] ? ', '.count($result['failed']).' link không thêm được' : ''))
                        ->body($failed ?: null)
                        ->{$result['failed'] ? 'warning' : 'success'}()
                        ->persistent((bool) $result['failed'])
                        ->send();
                }),
            CreateAction::make()->label('Thêm video')->modalHeading('Thêm video')->slideOver()->using(fn (array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveVideo::class)->handle($data))),
        ];
    }
}
