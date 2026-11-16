<?php

namespace App\Modules\Booking\Presentation\Filament\Pages;

use App\Modules\Booking\Application\SyncBookingSheet;
use App\Modules\Reporting\Infrastructure\Persistence\AuditLog;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use RuntimeException;

/**
 * Lets a manager pull the latest Google Sheets export into the app while staff still use both:
 * upload → dry-run preview → confirm. The uploaded file holds KOC personal data, so it is deleted after use.
 */
class SheetImportPage extends Page
{
    public const DIRECTORY = 'imports/sheet';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $navigationLabel = 'Nhập từ Sheet';

    protected static ?int $navigationSort = 5;

    protected static string|\UnitEnum|null $navigationGroup = 'Hợp tác KOC';

    protected static ?string $slug = 'sheet-import';

    /** The company works on the web from December 2026; the Sheet tools stay reachable by URL but leave the menu. */
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.sheet-import';

    #[Locked]
    public ?string $pendingFile = null;

    #[Locked]
    public ?string $pendingName = null;

    #[Locked]
    public ?int $pendingYear = null;

    /** @var array{total: int, imported: int, skipped_owners: array<string, int>, stats: array<string, int>}|null */
    #[Locked]
    public ?array $preview = null;

    /** @var array{total: int, imported: int, skipped_owners: array<string, int>, stats: array<string, int>}|null */
    #[Locked]
    public ?array $result = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'manager';
    }

    public function mount(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::DIRECTORY) as $file) {
            if ($disk->lastModified($file) < now()->subHour()->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }

    public function getTitle(): string
    {
        return 'Nhập từ Google Sheet';
    }

    public function getSubheading(): ?string
    {
        return 'Dùng trong thời gian nhân viên còn ghi song song trên Sheet. Dòng mới được thêm; dòng Sheet sửa lại không ghi đè dữ liệu trên web mà vào "Dòng cần xử lý".';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Chọn file Sheet')->icon('heroicon-o-arrow-up-tray')
                ->modalHeading('Kiểm tra file Sheet')
                ->modalDescription('Trên Google Sheets: Tệp → Tải xuống → Microsoft Excel (.xlsx). Bước này chỉ kiểm tra, chưa lưu gì.')
                ->modalSubmitActionLabel('Kiểm tra')
                ->schema([
                    FileUpload::make('file')->label('File .xlsx')->disk('local')->directory(self::DIRECTORY)->visibility('private')->storeFileNamesIn('file_name')->required()
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(20480),
                    Select::make('year')->label('Năm của các tab tháng')->options(fn () => collect(range(now()->year - 1, now()->year + 1))->mapWithKeys(fn (int $y) => [$y => $y])->all())
                        ->default(now()->year)->required()->selectablePlaceholder(false)
                        ->helperText('Tab "BOOKING KOC T12" luôn được tính là năm 2025.'),
                ])
                ->action(function (array $data): void {
                    $this->discardPending();
                    $this->result = null;
                    try {
                        $preview = $this->run($data['file'], (int) $data['year'], dryRun: true);
                    } catch (RuntimeException $e) {
                        Storage::disk('local')->delete($data['file']);
                        Notification::make()->danger()->title('Chưa kiểm tra được file')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    $this->pendingFile = $data['file'];
                    $this->pendingName = $data['file_name'] ?? basename($data['file']);
                    $this->pendingYear = (int) $data['year'];
                    $this->preview = $preview;
                }),
        ];
    }

    public function importAction(): Action
    {
        return Action::make('import')->label('Nhập vào web')->icon('heroicon-o-check')
            ->requiresConfirmation()
            ->modalHeading('Nhập dữ liệu Sheet vào web?')
            ->modalDescription('Dòng mới được thêm. Dòng Sheet đã sửa vào "Dòng cần xử lý" để nhân viên xác nhận, không ghi đè dữ liệu đã sửa trên web.')
            ->modalSubmitActionLabel('Nhập')
            ->visible(fn () => $this->pendingFile !== null)
            ->action(function (): void {
                $lock = Cache::lock('booking-sheet-import', 600);
                if (! $lock->get()) {
                    Notification::make()->warning()->title('Đang có người nhập Sheet')->body('Đợi vài phút rồi thử lại.')->send();

                    return;
                }
                try {
                    $this->result = $this->run($this->pendingFile, $this->pendingYear, dryRun: false);
                    $stats = $this->result['stats'];
                    Notification::make()->success()->title('Đã nhập dữ liệu Sheet')
                        ->body($stats['source_rows'].' dòng mới · '.$stats['videos_created'].' video mới · '.$stats['changed'].' dòng Sheet đã sửa chờ xử lý')->send();
                } catch (RuntimeException $e) {
                    Notification::make()->danger()->title('Chưa nhập được')->body($e->getMessage())->persistent()->send();
                } finally {
                    $lock->release();
                    $this->discardPending();
                }
            });
    }

    public function cancelAction(): Action
    {
        return Action::make('cancel')->label('Huỷ, xoá file')->color('gray')
            ->visible(fn () => $this->pendingFile !== null)
            ->action(fn () => $this->discardPending());
    }

    /**
     * @return array{total: int, imported: int, skipped_owners: array<string, int>, stats: array<string, int>}
     */
    private function run(string $file, int $year, bool $dryRun): array
    {
        if (! str_starts_with($file, self::DIRECTORY.'/') || str_contains($file, '..') || ! Storage::disk('local')->exists($file)) {
            throw new RuntimeException('File đã hết hạn hoặc không tồn tại. Hãy chọn lại file.');
        }
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        return app(SyncBookingSheet::class)->handle(Storage::disk('local')->path($file), $year, dryRun: $dryRun);
    }

    private function discardPending(): void
    {
        if ($this->pendingFile !== null && str_starts_with($this->pendingFile, self::DIRECTORY.'/')) {
            Storage::disk('local')->delete($this->pendingFile);
        }
        $this->pendingFile = $this->pendingName = $this->pendingYear = $this->preview = null;
    }

    protected function getViewData(): array
    {
        return [
            'history' => AuditLog::with('actor')->where('entity_type', 'import')->latest('id')->limit(5)->get(),
        ];
    }
}
