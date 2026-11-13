<?php

namespace App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages;

use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Shared\Concerns\ReportsActionErrors;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBookings extends ManageRecords
{
    protected static string $resource = BookingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm hợp tác')->using(fn (array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveBooking::class)->handle($data)))];
    }
}
