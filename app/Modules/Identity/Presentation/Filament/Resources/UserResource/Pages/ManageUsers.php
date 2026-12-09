<?php

namespace App\Modules\Identity\Presentation\Filament\Resources\UserResource\Pages;

use App\Modules\Identity\Presentation\Filament\Resources\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected ?string $subheading = null;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm tài khoản')->modalHeading('Thêm tài khoản')->slideOver()];
    }
}
