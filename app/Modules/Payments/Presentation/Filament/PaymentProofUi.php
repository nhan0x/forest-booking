<?php

namespace App\Modules\Payments\Presentation\Filament;

use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Payments\Application\AttachPaymentProof;
use App\Modules\Payments\Application\PaymentProofs;
use App\Modules\Payments\Application\UpdatePayment;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Shared\Concerns\ReportsActionErrors;
use App\Shared\Forms\MoneyInput;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * The transfer screenshot pieces shared by the Video screen and the payment ledger: the upload field, the window that
 * shows the screenshots (with download links for forwarding to the KOC), the action that adds more and the ledger's
 * edit action.
 */
final class PaymentProofUi
{
    public static function upload(string $name = 'proof_images'): FileUpload
    {
        return FileUpload::make($name)->label('Ảnh chuyển khoản')
            ->disk('local')->visibility('private')
            ->directory(fn () => Payment::PROOF_DIRECTORY.'/'.now()->format('Y-m'))
            ->image()->acceptedFileTypes(PaymentProofs::ACCEPTED_TYPES)->maxSize(PaymentProofs::MAX_SIZE_KB)
            ->multiple()->maxFiles(Payment::MAX_PROOF_IMAGES)->appendFiles()
            ->panelLayout('grid')
            ->getUploadedFileUsing(fn (string $file, ?Model $record): ?array => self::storedFile($file, $record))
            ->helperText('Ảnh chụp màn hình giao dịch thành công (JPG, PNG), tối đa '.Payment::MAX_PROOF_IMAGES.' ảnh. Nhân viên phụ trách nhận được ảnh này để gửi KOC. Ảnh tự xoá sau '.Payment::PROOF_RETENTION_DAYS.' ngày.');
    }

    /**
     * Screenshots already on a payment are previewed through the permission-checked route, not a public link.
     *
     * @return array{name: string, size: int, type: ?string, url: string}|null
     */
    private static function storedFile(string $file, ?Model $record): ?array
    {
        $disk = Storage::disk('local');
        $index = $record instanceof Payment ? array_search($file, $record->proofImages(), true) : false;
        if ($index === false || ! $disk->exists($file)) {
            return null;
        }

        return [
            'name' => basename($file),
            'size' => $disk->size($file),
            'type' => $disk->mimeType($file) ?: null,
            'url' => route('payment-proofs.show', ['payment' => $record, 'index' => $index]),
        ];
    }

    /**
     * "Sửa" on the payment ledger: correct the amount, date, code and note, and add or take out screenshots.
     */
    public static function editAction(): EditAction
    {
        return EditAction::make()->label('Sửa')
            ->modalHeading(fn (Payment $record): string => 'Sửa khoản '.($record->kind === 'refund' ? 'KOC hoàn tiền' : 'đã chuyển').' · @'.$record->booking->creator->tiktok_id)
            ->modalDescription(fn (Payment $record): string => 'Đợt '.$record->booking->code.($record->video_id ? ' · theo video #'.$record->video_id : '').'. Mọi thay đổi được ghi vào Nhật ký thay đổi.')
            ->schema([
                MoneyInput::make('amount')->label('Số tiền')->minValue(1)->required()
                    ->disabled(fn (Payment $record): bool => $record->payment_request_id !== null)->dehydrated()
                    ->helperText(fn (Payment $record): ?string => $record->payment_request_id ? 'Theo đề xuất đã duyệt nên không đổi số tiền.' : null),
                DatePicker::make('paid_at')->label('Ngày chuyển')->maxDate(today())->required(),
                TextInput::make('reference')->label('Mã giao dịch')->maxLength(255),
                Textarea::make('notes')->label('Ghi chú')->rows(2)->maxLength(2000),
                self::upload()->helperText('Thêm hoặc bỏ ảnh chụp màn hình giao dịch, tối đa '.Payment::MAX_PROOF_IMAGES.' ảnh. Ảnh mới được báo cho nhân viên phụ trách; ảnh tự xoá sau '.Payment::PROOF_RETENTION_DAYS.' ngày.'),
            ])
            ->modalSubmitActionLabel('Lưu thay đổi')
            ->successNotificationTitle('Đã lưu thay đổi')
            ->using(fn (Payment $record, array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(UpdatePayment::class)->handle($record, $data)));
    }

    /**
     * @param  Closure(Model): Collection<int, Payment>  $payments  the payments whose screenshots this row shows
     */
    public static function viewAction(Closure $payments): Action
    {
        return Action::make('viewProof')->label('Ảnh CK')->icon('heroicon-o-photo')->color('success')
            ->visible(fn (Model $record): bool => $payments($record)->isNotEmpty())
            ->modalHeading('Ảnh chuyển khoản')
            ->modalDescription('Bấm "Tải về" để lưu ảnh rồi gửi cho KOC. Ảnh tự xoá sau '.Payment::PROOF_RETENTION_DAYS.' ngày kể từ lúc tải lên.')
            ->modalContent(fn (Model $record) => view('filament.payments.proofs', ['payments' => $payments($record)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Đóng')
            ->modalWidth('3xl');
    }

    /**
     * @param  Closure(Model): ?Payment  $payment  the payment that receives the screenshots
     */
    public static function attachAction(Closure $payment): Action
    {
        return Action::make('attachProof')->label('Thêm ảnh CK')->icon('heroicon-o-arrow-up-tray')->color('gray')
            ->visible(fn (Model $record): bool => ($target = $payment($record)) !== null && Gate::allows('attachProof', $target))
            ->modalHeading('Thêm ảnh chuyển khoản')
            ->modalDescription(fn (Model $record): string => ($count = count($payment($record)?->proofImages() ?? [])) > 0
                ? 'Khoản này đã có '.$count.' ảnh. Ảnh mới được thêm vào, ảnh cũ giữ nguyên.'
                : 'Khoản này chưa có ảnh chuyển khoản.')
            ->schema([self::upload()->required()])
            ->modalSubmitActionLabel('Lưu ảnh')
            ->action(function (Model $record, array $data, Action $action) use ($payment): void {
                ReportsActionErrors::run($action, fn () => app(AttachPaymentProof::class)->handle($payment($record), $data['proof_images'] ?? []));
                Notification::make()->success()->title('Đã lưu ảnh chuyển khoản')->send();
            });
    }

    /**
     * Screenshots for a video row: its own payment, or, when the whole booking fee was paid in one transfer recorded
     * on another clip, the booking's payouts. Only those the current user may see.
     *
     * @return Collection<int, Payment>
     */
    public static function paymentsForVideo(Video $video): Collection
    {
        $payments = match (true) {
            $video->payment !== null => collect([$video->payment]),
            $video->is_paid => $video->booking->payments->where('kind', 'payment'),
            default => collect(),
        };

        return $payments
            ->each(fn (Payment $payment) => $payment->setRelation('booking', $video->booking))
            ->filter(fn (Payment $payment): bool => $payment->hasProof() && Gate::allows('viewProof', $payment))
            ->values();
    }
}
