<?php

namespace App\Modules\Reporting\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Reporting\Application\BookingOverview;
use Filament\Pages\Page;

class Overview extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationLabel = 'Tổng quan';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'overview';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === 'manager';
    }

    protected string $view = 'filament.pages.overview';

    public string $month = '';

    public function mount(): void
    {
        $this->month = substr((string) (Booking::visibleTo(auth()->user())->max('cooperation_month') ?? today()->toDateString()), 0, 7);
    }

    public string $owner = '';

    public function getTitle(): string
    {
        return 'Tổng quan booking';
    }

    public function getSubheading(): ?string
    {
        return 'Theo dõi hợp tác, sản lượng và thanh toán tại một nơi.';
    }

    protected function getViewData(): array
    {
        $this->validate(['month' => ['required', 'date_format:Y-m'], 'owner' => ['nullable', 'integer']]);

        return ['report' => app(BookingOverview::class)->get(auth()->user(), $this->month, $this->owner ? (int) $this->owner : null), 'employees' => User::where('role', 'staff')->get()];
    }
}
