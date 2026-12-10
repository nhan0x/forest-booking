<?php

namespace App\Modules\Reporting\Presentation\Filament\Resources\AuditLogResource\Pages;

use App\Modules\Reporting\Presentation\Filament\Resources\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    protected ?string $subheading = 'Ai đã sửa gì, lúc nào. Chỉ quản lý và kế toán xem được; nhật ký không sửa hay xóa được.';
}
