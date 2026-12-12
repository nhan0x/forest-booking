<?php

namespace App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Shared\Export\XlsxWriter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageVideos extends ManageRecords
{
    protected static string $resource = VideoResource::class;

    public function getSubheading(): ?string
    {
        if (auth()->user()?->role === 'finance') {
            return 'Danh sách video đã có mã ads chờ thanh toán (hạn '.Video::PAYMENT_DUE_DAYS.' ngày từ khi có mã ads). Bấm "Đã chuyển" sau khi chuyển khoản để ghi vào Sổ đã chuyển.';
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        $isSampleOwner = SampleBrandWorkspace::isOwner(auth()->user());

        return [
            Action::make('exportTransfers')->label('Xuất danh sách chuyển khoản')->icon('heroicon-o-arrow-down-tray')->color('gray')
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
            VideoResource::configureAddVideos(CreateAction::make())
                ->using(function (array $data, Action $action): ?Video {
                    $videos = VideoResource::addVideos($data, $action);

                    return $videos === [] ? null : end($videos);
                }),
        ];
    }
}
