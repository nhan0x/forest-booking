<?php

namespace App\Modules\Payments\Presentation\Filament\Resources\PaymentResource\Pages;

use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentResource;
use App\Shared\Concerns\ReportsActionErrors;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayments extends ManageRecords
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ghi hoàn tiền / chi trực tiếp')->modalHeading('Ghi hoàn tiền / chi trực tiếp')->using(fn (array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(RecordPayment::class)->handle($data)))];
    }
}
