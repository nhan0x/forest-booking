<?php

namespace App\Modules\Reporting\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Reporting\Application\BookingOverview;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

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

    #[Url(as: 'thang')]
    public string $month = '';

    #[Url(as: 'ngay')]
    public string $day = '';

    public function mount(): void
    {
        $this->month = $this->month ?: substr((string) (Booking::visibleTo(auth()->user())->max('cooperation_month') ?? today()->toDateString()), 0, 7);
        $this->day = $this->day ?: today()->toDateString();
    }

    #[Url(as: 'nhan-vien')]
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
        $this->validate(['month' => ['required', 'date_format:Y-m'], 'day' => ['required', 'date_format:Y-m-d'], 'owner' => ['nullable', 'integer']]);
        $owner = $this->owner ? (int) $this->owner : null;
        $overview = app(BookingOverview::class);

        return [
            'report' => $overview->get(auth()->user(), $this->month, $owner),
            'today' => $overview->day(auth()->user(), $this->day, $owner),
            'employees' => User::where('role', 'staff')->orderBy('name')->get(),
            'focused' => $owner ? User::find($owner) : null,
        ];
    }
}
