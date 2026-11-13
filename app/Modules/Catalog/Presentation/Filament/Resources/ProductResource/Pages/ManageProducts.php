<?php

namespace App\Modules\Catalog\Presentation\Filament\Resources\ProductResource\Pages;

use App\Modules\Catalog\Presentation\Filament\Resources\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProducts extends ManageRecords
{
    protected static string $resource = ProductResource::class;

    protected ?string $subheading = 'Danh mục sản phẩm dùng cho mọi ô chọn trên web. Sản phẩm mới thêm ở đây là nhân viên chọn được ngay; sản phẩm ngừng book thì tắt "Đang book", không xóa.';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm sản phẩm')->modalHeading('Thêm sản phẩm')];
    }
}
