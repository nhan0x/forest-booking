<?php

namespace App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\BulkAddVideos;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Shared\Concerns\ReportsActionErrors;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Gate;

class ManageVideos extends ManageRecords
{
    protected static string $resource = VideoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkAdd')->label('Dán nhiều link')->icon('heroicon-o-clipboard-document-list')->color('gray')
                ->visible(fn () => Gate::allows('create', Video::class))
                ->modalHeading('Thêm nhiều video vào một đợt')
                ->modalDescription('Dán mỗi link một dòng. Link rút gọn vt.tiktok.com sẽ tự mở để lấy ID video; link trùng sẽ bị bỏ qua và báo lại.')
                ->schema([
                    Select::make('booking_id')->label('Đợt hợp tác')->options(fn () => Booking::visibleTo(auth()->user())->where('status', 'active')->with('creator')->latest('id')->get()->mapWithKeys(fn ($b) => [$b->id => $b->code.' · @'.$b->creator->tiktok_id.' · '.$b->cooperation_month->format('m/Y')]))->searchable()->required(),
                    Select::make('product_id')->label('Sản phẩm gắn link')->options(fn () => Product::options())->required(),
                    DatePicker::make('published_at')->label('Ngày đăng')->default(today())->required(),
                    Textarea::make('ads_code')->label('Mã ads (dùng chung cho các link)')->rows(2)->required(),
                    Textarea::make('links')->label('Các link video')->rows(8)->required()->placeholder("https://vt.tiktok.com/...\nhttps://www.tiktok.com/@koc/video/..."),
                ])
                ->action(function (array $data): void {
                    $result = app(BulkAddVideos::class)->handle($data);
                    $failed = collect($result['failed'])->map(fn ($f) => '• '.$f['link'].' — '.$f['reason'])->implode("\n");
                    Notification::make()
                        ->title('Đã thêm '.count($result['added']).' video'.($result['failed'] ? ', '.count($result['failed']).' link không thêm được' : ''))
                        ->body($failed ?: null)
                        ->{$result['failed'] ? 'warning' : 'success'}()
                        ->persistent((bool) $result['failed'])
                        ->send();
                }),
            CreateAction::make()->label('Thêm video')->modalHeading('Thêm một video')->using(fn (array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveVideo::class)->handle($data))),
        ];
    }
}
