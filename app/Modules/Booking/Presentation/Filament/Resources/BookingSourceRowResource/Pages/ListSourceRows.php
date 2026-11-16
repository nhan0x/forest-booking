<?php

namespace App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource\Pages;

use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource;
use Filament\Resources\Pages\ListRecords;

class ListSourceRows extends ListRecords
{
    protected static string $resource = BookingSourceRowResource::class;

    protected ?string $subheading = 'Từng dòng gốc từ Google Sheets, dùng để tra cứu và kiểm tra dòng chưa ghép được vào đợt. Đối chiếu theo đợt ở mục "Dòng cần xử lý". Mỗi dòng giữ nguyên ô gốc từ Google Sheets. Sửa dữ liệu ở Hợp tác/Video rồi bấm "Đã xử lý". Nếu sheet sửa lại dòng đã xử lý, dòng sẽ tự quay về danh sách cần xử lý.';
}
