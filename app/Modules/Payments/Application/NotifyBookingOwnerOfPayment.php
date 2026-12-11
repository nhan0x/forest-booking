<?php

namespace App\Modules\Payments\Application;

use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Shared\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Tells the staff member in charge of the booking (bell icon) that accounting sent the money, with a link to the
 * transfer screenshot so they can forward it to the KOC. Sent at once, not through the queue.
 */
final class NotifyBookingOwnerOfPayment
{
    public function paid(Payment $payment): void
    {
        $this->send($payment, 'Đã chuyển '.Money::format($payment->amount).' cho @'.$payment->booking->creator->tiktok_id);
    }

    public function proofAdded(Payment $payment, int $added): void
    {
        $this->send($payment, 'Đã thêm '.$added.' ảnh chuyển khoản cho @'.$payment->booking->creator->tiktok_id);
    }

    private function send(Payment $payment, string $title): void
    {
        $payment->loadMissing(['booking.owner', 'booking.creator', 'recorder']);
        $owner = $payment->booking->owner;
        if ($payment->kind !== 'payment' || $owner === null || ! $owner->is_active || $owner->id === auth()->id()) {
            return;
        }

        $images = count($payment->proofImages());
        $body = collect([
            'Ngày chuyển '.$payment->paid_at->format('d/m/Y'),
            $payment->reference ? 'Mã GD: '.$payment->reference : null,
            $images > 0 ? $images.' ảnh chuyển khoản (lưu '.Payment::PROOF_RETENTION_DAYS.' ngày)' : 'Chưa có ảnh chuyển khoản',
            $payment->recorder ? 'Người ghi: '.$payment->recorder->name : null,
        ])->filter()->implode(' · ');

        $notification = Notification::make()
            ->title($title)
            ->body($body)
            ->icon('heroicon-o-banknotes')
            ->iconColor('success')
            ->actions($this->actions($payment));

        $owner->notifyNow($notification->toDatabase());
    }

    /**
     * A payment for a video opens that video's screenshot window; any other payment links each screenshot directly.
     *
     * @return list<Action>
     */
    private function actions(Payment $payment): array
    {
        if (! $payment->hasProof()) {
            return [];
        }
        if ($payment->video_id !== null) {
            return [
                Action::make('viewProof')->label('Xem ảnh chuyển khoản')->button()->markAsRead()
                    ->url(VideoResource::getUrl(parameters: ['tableAction' => 'viewProof', 'tableActionRecord' => $payment->video_id])),
            ];
        }

        return collect($payment->proofImages())->keys()->map(fn (int $index) => Action::make('proof'.$index)
            ->label('Ảnh '.($index + 1))->button()->markAsRead()
            ->url(route('payment-proofs.show', ['payment' => $payment, 'index' => $index]), shouldOpenInNewTab: true))->all();
    }
}
