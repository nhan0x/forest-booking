<?php

namespace App\Modules\Booking\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Application\SyncSampleSheets;
use App\Modules\Booking\Infrastructure\Persistence\SampleSheetSyncRun;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use RuntimeException;

/**
 * Dedicated 2-brand workspace (Forest Hair & Yoneya) exclusively for Bé Dâu
 * and managers. Highlights KOCs who receive samples from both brands.
 */
class SampleBrandWorkspacePage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-plus';

    protected static ?string $navigationLabel = 'Không gian 2 Brand';

    protected static ?int $navigationSort = 0;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    protected static ?string $slug = 'sample-workspace';

    protected string $view = 'filament.pages.sample-brand-workspace';

    #[Url(as: 'thang')]
    public string $month = 'all';

    #[Url(as: 'brand')]
    public string $brand = 'all';

    #[Url(as: 'clip')]
    public string $clip = 'all';

    #[Url(as: 'che-do')]
    public string $mode = 'list';

    #[Url(as: 'tim')]
    public string $search = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->role === 'manager' || SampleBrandWorkspace::isOwner($user));
    }

    public function getTitle(): string
    {
        $owner = (string) config('sample_sheets.owner_name', 'Bé Dâu');

        return "Không gian 2 Brand · {$owner}";
    }

    public function getHeading(): string
    {
        return '';
    }

    public function selectBrand(string $brand): void
    {
        $this->brand = in_array($brand, ['all', 'forest', 'yoneya', 'dual'], true) ? $brand : 'all';
        $this->mode = $this->brand === 'dual' ? 'dual' : 'list';
    }

    public function selectMode(string $mode): void
    {
        $this->mode = in_array($mode, ['list', 'dual'], true) ? $mode : 'list';
    }

    public function selectClip(string $clip): void
    {
        $this->clip = in_array($clip, ['all', 'done', 'pending'], true) ? $clip : 'all';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncNow')
                ->label('Đồng bộ Sheet ngay')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->action(function (): void {
                    set_time_limit(180);
                    try {
                        $results = app(SyncSampleSheets::class)->syncAll(
                            force: false,
                            dryRun: false,
                            triggeredBy: auth()->user(),
                        );
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()->title('Chưa đồng bộ được')->body($e->getMessage())->persistent()->send();

                        return;
                    }

                    $newBookings = collect($results)->sum(fn (array $r) => $r['stats']['bookings_created'] ?? 0);
                    $newVideos = collect($results)->sum(fn (array $r) => $r['stats']['videos_created'] ?? 0);
                    $unchanged = collect($results)->every(fn (array $r) => $r['status'] === 'unchanged');

                    if ($unchanged) {
                        Notification::make()->info()->title('Sheet chưa có thay đổi mới')->send();

                        return;
                    }

                    Notification::make()->success()->title('Đã đồng bộ 2 Sheet xong')
                        ->body("{$newBookings} đợt mới · {$newVideos} video mới.")->send();
                }),

            Action::make('openBookings')
                ->label('Mở bảng Hợp tác')
                ->icon('heroicon-o-briefcase')
                ->color('gray')
                ->url(BookingResource::getUrl()),
        ];
    }

    protected function getViewData(): array
    {
        $owner = SampleBrandWorkspace::resolveOwnerUser();
        $data = $owner
            ? app(SampleBrandWorkspace::class)->build($owner, $this->month, $this->brand, $this->clip, $this->search)
            : ['months' => [], 'summary' => null, 'rows' => [], 'dualKocs' => []];

        $lastRun = SampleSheetSyncRun::query()->latest('id')->first();

        return [
            'owner' => $owner,
            'ownerName' => $owner?->name ?? (string) config('sample_sheets.owner_name', 'Bé Dâu'),
            'data' => $data,
            'lastRun' => $lastRun,
            'scheduleTime' => (string) config('sample_sheets.schedule_time', '22:00'),
            'syncUrl' => SampleSheetSyncPage::getUrl(),
            'bookingsUrl' => BookingResource::getUrl(),
        ];
    }
}
