<?php

namespace App\Modules\Reporting\Presentation\Filament\Resources\AuditLogResource\Pages;

use App\Modules\Reporting\Presentation\Filament\Resources\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    protected ?string $subheading = null;
}
