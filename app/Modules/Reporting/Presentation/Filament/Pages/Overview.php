<?php

namespace App\Modules\Reporting\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Reporting\Application\AdminDashboard;
use App\Modules\Reporting\Application\OverviewExport;
use App\Shared\Export\XlsxWriter;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Xuất Excel')->icon('heroicon-o-arrow-down-tray')->color('gray')->action(function () {
                $this->validateFilters();
                $export = app(OverviewExport::class);
                $owner = $this->owner ? (int) $this->owner : null;

                return XlsxWriter::downloadSheets($export->fileName($this->month, $owner), $export->sheets(auth()->user(), $this->month, $owner));
            }),
        ];
    }

    /** With no heading on this page, Filament's own header would leave the button on the left. */
    public function getHeader(): ?View
    {
        return view('filament.pages.partials.overview-actions', ['actions' => $this->getCachedHeaderActions()]);
    }

    private function validateFilters(): void
    {
        $this->validate(['month' => ['required', 'date_format:Y-m'], 'day' => ['required', 'date_format:Y-m-d'], 'owner' => ['nullable', 'integer']]);
    }

    protected function getViewData(): array
    {
        $this->validateFilters();
        $owner = $this->owner ? (int) $this->owner : null;

        return [
            'd' => app(AdminDashboard::class)->build(auth()->user(), $this->month, $owner, $this->day),
            'employees' => User::where('role', 'staff')->orderBy('name')->get(),
            'focused' => $owner ? User::find($owner) : null,
        ];
    }
}
