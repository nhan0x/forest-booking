<?php

namespace App\Modules\Reporting\Presentation\Filament\Resources\VideoMetricResource\Pages;

use App\Modules\Reporting\Application\ImportVideoMetrics;
use App\Modules\Reporting\Presentation\Filament\Resources\VideoMetricResource;
use App\Shared\Concerns\ReportsActionErrors;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListVideoMetrics extends ListRecords
{
    protected static string $resource = VideoMetricResource::class;

    protected ?string $subheading = 'GMV và số món theo từng video, khớp với clip đã book theo ID video. Mỗi kỳ dữ liệu chỉ nhập một lần; nhập lại đúng kỳ đó sẽ thay dữ liệu cũ.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Tải file GMV')->icon('heroicon-o-arrow-up-tray')
                ->visible(fn () => in_array(auth()->user()->role, ['manager', 'finance'], true))
                ->modalDescription('File .xlsx hoặc .csv xuất từ Seller Center (hoặc file Booking có tab "VIDEO ĐANG RA ĐƠN"). Cần cột link video và cột GMV.')
                ->schema([
                    FileUpload::make('file')->label('File')->disk('local')->directory('imports/gmv')->visibility('private')->storeFileNamesIn('file_name')->required()
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(20480),
                    DatePicker::make('period_start')->label('Dữ liệu từ ngày')->required(),
                    DatePicker::make('period_end')->label('Đến ngày')->required()->maxDate(today()),
                    TextInput::make('sheet')->label('Tên tab (nếu file có nhiều tab)')->placeholder(ImportVideoMetrics::DEFAULT_SHEET),
                ])
                ->action(function (array $data, Action $action): void {
                    $stats = ReportsActionErrors::run($action, fn () => app(ImportVideoMetrics::class)->handle(Storage::disk('local')->path($data['file']), $data['file_name'] ?? basename($data['file']), $data['period_start'], $data['period_end'], $data['sheet'] ?? null));
                    Notification::make()->success()->title(($stats['replaced'] ? 'Đã thay' : 'Đã nhập').' '.$stats['rows'].' video · GMV '.number_format($stats['gmv'], 0, ',', '.').' đ')
                        ->body('Khớp booking: '.$stats['matched'].' · chưa có trong booking: '.$stats['unmatched'].($stats['skipped'] ? ' · bỏ qua '.$stats['skipped'].' dòng không có link video' : '').($stats['duplicates'] ? ' · trùng '.$stats['duplicates'] : ''))
                        ->persistent()->send();
                }),
        ];
    }
}
