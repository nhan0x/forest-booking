<?php

namespace App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource\Pages;

use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource;
use Filament\Resources\Pages\ListRecords;

class ListSourceRows extends ListRecords
{
    protected static string $resource = BookingSourceRowResource::class;

    protected ?string $subheading = 'Giữ nguyên từng ô nguồn. Dữ liệu chưa rõ ngày, phí hoặc ID cần đối chiếu trước khi chốt báo cáo.';
}
