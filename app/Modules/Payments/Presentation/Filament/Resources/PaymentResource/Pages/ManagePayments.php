<?php

namespace App\Modules\Payments\Presentation\Filament\Resources\PaymentResource\Pages;

use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayments extends ManageRecords
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ghi nhận thanh toán')->using(fn (array $data) => app(RecordPayment::class)->handle($data))];
    }
}
