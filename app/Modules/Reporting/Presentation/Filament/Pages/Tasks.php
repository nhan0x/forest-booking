<?php

namespace App\Modules\Reporting\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Reporting\Application\TaskList;
use Filament\Pages\Page;

class Tasks extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-check-circle';

    protected static ?string $navigationLabel = 'Việc cần làm';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'tasks';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return in_array($user?->role, ['manager', 'staff'], true);
    }

    protected string $view = 'filament.pages.tasks';

    public string $owner = '';

    public static function getNavigationBadge(): ?string
    {
        $count = Booking::visibleTo(auth()->user())->where('status', 'active')->overdue()->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Đợt quá hạn air';
    }

    public function getTitle(): string
    {
        return 'Việc cần làm hôm nay';
    }

    public function getSubheading(): ?string
    {
        return 'Tự tính từ dữ liệu: hạn air, ngày gửi mẫu, video và thanh toán. Xử lý xong, việc tự biến mất.';
    }

    protected function getViewData(): array
    {
        $this->validate(['owner' => ['nullable', 'integer']]);

        return ['tasks' => app(TaskList::class)->for(auth()->user(), $this->owner ? (int) $this->owner : null), 'employees' => User::where('role', 'staff')->get()];
    }
}
