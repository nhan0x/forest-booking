<?php

namespace App\Modules\Creators\Presentation\Filament\Resources\CreatorResource\Pages;

use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Creators\Presentation\Filament\Resources\CreatorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCreators extends ManageRecords
{
    protected static string $resource = CreatorResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm KOC')->modalHeading('Thêm KOC vào danh bạ')->using(fn (array $data) => Creator::create([...$data, 'created_by' => auth()->id(), 'owner_id' => auth()->user()->role === 'staff' ? auth()->id() : ($data['owner_id'] ?? null)]))];
    }
}
