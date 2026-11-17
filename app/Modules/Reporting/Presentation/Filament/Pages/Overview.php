<?php

namespace App\Modules\Reporting\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Reporting\Application\AdminDashboard;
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
        $this->month = $this->month ?: today()->format('Y-m');
        $this->day = $this->day ?: today()->toDateString();
        $this->variant = in_array($this->variant, ['a', 'b'], true) && static::canCompareLayouts() ? $this->variant : (static::canCompareLayouts() ? 'b' : 'a');
    }

    #[Url(as: 'nhan-vien')]
    public string $owner = '';

    /** Layout of the month block while two designs are compared on staging: "a" = cards, "b" = one comparison table. */
    #[Url(as: 'kieu')]
    public string $variant = '';

    public static function canCompareLayouts(): bool
    {
        return ! app()->environment('production');
    }

    public function getTitle(): string
    {
        return 'Tổng quan';
    }

    /** The page greets the manager itself; the browser tab still says "Tổng quan". */
    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    protected function getViewData(): array
    {
        $this->validate(['month' => ['required', 'date_format:Y-m'], 'day' => ['required', 'date_format:Y-m-d'], 'owner' => ['nullable', 'integer']]);
        $owner = $this->owner ? (int) $this->owner : null;

        return [
            'd' => app(AdminDashboard::class)->build(auth()->user(), $this->month, $owner, $this->day),
            'employees' => User::where('role', 'staff')->orderBy('name')->get(),
            'focused' => $owner ? User::find($owner) : null,
        ];
    }
}
