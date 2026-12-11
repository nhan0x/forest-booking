<?php

namespace App\Modules\Payments\Presentation\Filament;

use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Payments\Application\AttachPaymentProof;
use App\Modules\Payments\Application\PaymentProofs;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Shared\Concerns\ReportsActionErrors;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The transfer screenshot pieces shared by the Video screen and the payment ledger: the upload field, the window that
 * shows the screenshots (with download links for forwarding to the KOC) and the action that adds more.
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
            ->helperText('Ảnh chụp màn hình giao dịch thành công (JPG, PNG), tối đa '.Payment::MAX_PROOF_IMAGES.' ảnh. Nhân viên phụ trách nhận được ảnh này để gửi KOC.');
    }

    /**
     * @param  Closure(Model): Collection<int, Payment>  $payments  the payments whose screenshots this row shows
     */
    public static function viewAction(Closure $payments): Action
    {
        return Action::make('viewProof')->label('Ảnh CK')->icon('heroicon-o-photo')->color('success')
            ->visible(fn (Model $record): bool => $payments($record)->isNotEmpty())
            ->modalHeading('Ảnh chuyển khoản')
            ->modalDescription('Bấm "Tải về" để lưu ảnh rồi gửi cho KOC.')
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
