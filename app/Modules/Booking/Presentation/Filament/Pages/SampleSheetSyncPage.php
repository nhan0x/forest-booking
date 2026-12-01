<?php

namespace App\Modules\Booking\Presentation\Filament\Pages;

use App\Models\User;
use App\Modules\Booking\Application\SyncSampleSheets;
use App\Modules\Booking\Infrastructure\Persistence\SampleSheetSyncRun;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use RuntimeException;

/**
 * Allows Admin (manager) and the configured sample-sheets staff owner (Thu Thảo)
 * to monitor nightly sync runs and trigger an on-demand sync.
 */
class SampleSheetSyncPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cloud-arrow-down';

    protected static ?string $navigationLabel = 'Đồng bộ Sheet mẫu';

    protected static ?int $navigationSort = 6;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    protected static ?string $slug = 'sample-sheet-sync';

    protected string $view = 'filament.pages.sample-sheet-sync';

    /** @var list<array<string, mixed>>|null */
    #[Locked]
    public ?array $lastResults = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }
        if ($user->role === 'manager') {
            return true;
        }
        if ($user->role !== 'staff') {
            return false;
        }

        $ownerEmail = trim((string) config('sample_sheets.owner_email', ''));
        if ($ownerEmail !== '') {
            return mb_strtolower($user->email) === mb_strtolower($ownerEmail);
        }

        $ownerName = trim((string) config('sample_sheets.owner_name', 'Bé Dâu'));

        return mb_strtolower(trim($user->name)) === mb_strtolower($ownerName);
    }

    public function getTitle(): string
    {
        return 'Đồng bộ Sheet hàng mẫu';
    }

    public function getSubheading(): ?string
    {
        $time = (string) config('sample_sheets.schedule_time', '22:00');
        $owner = (string) config('sample_sheets.owner_name', 'Bé Dâu');

        return "Tự động đồng bộ lúc {$time} hằng ngày (giờ VN) vào tài khoản {$owner}. Chỉ lấy các dòng đã \"Duyệt hàng mẫu\" và tab Tracking.";
    }

    protected function getHeaderActions(): array
    {
        $owner = (string) config('sample_sheets.owner_name', 'Bé Dâu');

        return [
            Action::make('syncNow')
                ->label('Đồng bộ ngay')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Đồng bộ 2 Google Sheets ngay bây giờ?')
                ->modalDescription("Hệ thống sẽ tải bản mới nhất từ 2 Google Sheets, tự bỏ qua nếu không có thay đổi và chỉ cập nhật dữ liệu cho tài khoản {$owner}.")
                ->modalSubmitActionLabel('Đồng bộ')
                ->action(fn () => $this->runSync(force: false)),

            Action::make('forceSync')
                ->label('Ép đọc lại toàn bộ')
                ->icon('heroicon-o-bolt')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Ép đồng bộ lại toàn bộ 2 Sheet?')
                ->modalDescription('Dùng khi bạn muốn đối chiếu lại toàn bộ ngay cả khi hash file không đổi. Không tạo trùng dữ liệu đã có.')
                ->modalSubmitActionLabel('Ép đồng bộ')
                ->action(fn () => $this->runSync(force: true)),
        ];
    }

    private function runSync(bool $force): void
    {
        set_time_limit(180);
        try {
            $this->lastResults = app(SyncSampleSheets::class)->syncAll(
                force: $force,
                dryRun: false,
                triggeredBy: auth()->user(),
            );
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title('Chưa đồng bộ được')->body($e->getMessage())->persistent()->send();

            return;
        }

        $failed = collect($this->lastResults)->where('status', 'failed')->count();
        $bookingsNew = collect($this->lastResults)->sum(fn (array $r) => $r['stats']['bookings_created'] ?? 0);
        $videosNew = collect($this->lastResults)->sum(fn (array $r) => $r['stats']['videos_created'] ?? 0);

        if ($failed > 0) {
            Notification::make()->warning()->title('Đồng bộ hoàn tất nhưng có lỗi')
                ->body("Có {$failed} sheet bị lỗi. Xem chi tiết bên dưới.")->persistent()->send();

            return;
        }

        Notification::make()->success()->title('Đã đồng bộ xong')
            ->body("{$bookingsNew} đợt mới · {$videosNew} video mới.")->send();
    }

    protected function getViewData(): array
    {
        return [
            'sources' => config('sample_sheets.sources', []),
            'scheduleTime' => (string) config('sample_sheets.schedule_time', '22:00'),
            'ownerName' => (string) config('sample_sheets.owner_name', 'Bé Dâu'),
            'history' => SampleSheetSyncRun::with(['owner', 'triggeredBy'])->latest('id')->limit(20)->get(),
        ];
    }
}
