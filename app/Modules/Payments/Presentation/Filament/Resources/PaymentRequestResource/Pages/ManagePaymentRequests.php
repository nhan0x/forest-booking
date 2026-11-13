<?php

namespace App\Modules\Payments\Presentation\Filament\Resources\PaymentRequestResource\Pages;

use App\Modules\Payments\Application\RequestPayment;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentRequestResource;
use App\Shared\Concerns\ReportsActionErrors;
use App\Shared\Export\XlsxWriter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePaymentRequests extends ManageRecords
{
    protected static string $resource = PaymentRequestResource::class;

    protected ?string $subheading = 'Nhân viên đề xuất → quản lý duyệt → kế toán chuyển khoản và ghi mã giao dịch. Mỗi khoản chỉ được trả một lần, không vượt số còn nợ.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportTransfers')->label('Xuất danh sách chuyển khoản')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => in_array(auth()->user()->role, ['manager', 'finance'], true))
                ->action(fn () => XlsxWriter::download('chuyen-khoan-'.now()->format('Ymd-Hi').'.xlsx', 'Chuyển khoản', ['STT', 'Mã đợt', 'KOC', 'Phụ trách', 'Số tiền (đ)', 'Thông tin nhận tiền', 'Nội dung chuyển khoản', 'Người duyệt', 'Ngày duyệt'],
                    PaymentRequest::visibleTo(auth()->user())->where('status', 'approved')->with(['booking.creator', 'booking.owner', 'decider'])->orderBy('decided_at')->get()->values()
                        ->map(fn (PaymentRequest $r, int $i) => [$i + 1, $r->booking->code, '@'.$r->booking->creator->tiktok_id, $r->booking->owner->name, $r->amount, $r->payee, 'FOREST '.$r->booking->code, $r->decider?->name, $r->decided_at?->format('d/m/Y')]))),
            CreateAction::make()->label('Đề xuất chi')->modalHeading('Đề xuất chi cho một đợt')->using(fn (array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(RequestPayment::class)->handle($data))),
        ];
    }
}
