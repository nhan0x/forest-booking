<?php

namespace App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages;

use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageVideos extends ManageRecords
{
    protected static string $resource = VideoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm video')->using(fn (array $data) => app(SaveVideo::class)->handle($data))];
    }
}
