<?php

namespace App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages;

use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Content\Application\AddVideos;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Shared\Export\XlsxWriter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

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
            CreateAction::make()->label('Thêm video')->modalHeading('Thêm video')
                ->modalDescription('Mỗi dòng là một video. Dán cả danh sách link (mỗi link một dòng) vào ô Link là tự tách thành từng dòng; dán danh sách mã ads vào ô Mã ads thì mã thứ nhất vào video thứ nhất, lần lượt theo thứ tự. Copy 2 cột link + mã ads từ Sheet dán vào ô Link cũng được.')
                ->successNotificationTitle(fn (array $data) => 'Đã thêm '.count($data['videos'] ?? []).' video')
                ->using(function (array $data, Action $action): ?Video {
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

                    return $videos === [] ? null : end($videos);
                }),
        ];
    }
}
