<?php

namespace App\Modules\Identity\Presentation\Filament\Resources\UserResource\Pages;

use App\Modules\Identity\Presentation\Filament\Resources\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected ?string $subheading = 'Tạo tài khoản, phân quyền và khóa truy cập. Tài khoản đang đăng nhập không thể tự sửa tại đây.';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm tài khoản')->modalHeading('Thêm tài khoản')];
    }
}
