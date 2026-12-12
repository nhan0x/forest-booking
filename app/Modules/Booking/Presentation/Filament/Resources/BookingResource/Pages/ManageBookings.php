<?php

namespace App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages;

use App\Modules\Booking\Application\RebookBooking;
use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Application\SyncSampleSheets;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Shared\Concerns\ReportsActionErrors;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class ManageBookings extends ManageRecords
{
    protected static string $resource = BookingResource::class;

    public function getSubheading(): ?string
    {
        if (SampleBrandWorkspace::isOwner(auth()->user())) {
            $time = (string) config('sample_sheets.schedule_time', '22:00');

            return "Forest Hair & Yoneya · Tự đồng bộ lúc {$time} mỗi tối.";
        }

        return 'Mỗi dòng là một đợt hợp tác với một KOC. Bấm vào dòng để xem chi tiết, KOC đăng clip thì thêm link ở trang Video.';
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        if (SampleBrandWorkspace::isOwner(auth()->user())) {
            $actions[] = Action::make('syncSampleSheets')
                ->label('Đồng bộ Sheet')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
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
                    $updatedBookings = collect($results)->sum(fn (array $r) => $r['stats']['bookings_updated'] ?? 0);
                    $newVideos = collect($results)->sum(fn (array $r) => $r['stats']['videos_created'] ?? 0);
                    $unchanged = collect($results)->every(fn (array $r) => $r['status'] === 'unchanged');

                    if ($unchanged) {
                        Notification::make()->info()->title('Sheet chưa có thay đổi mới')->send();

                        return;
                    }

                    $parts = array_filter([
                        "{$newBookings} đợt mới",
                        $updatedBookings > 0 ? "{$updatedBookings} đợt cập nhật" : null,
                        "{$newVideos} video mới",
                    ]);

                    Notification::make()->success()->title('Đã đồng bộ xong')
                        ->body(implode(' · ', $parts))->send();
                });
        }

        $actions[] = CreateAction::make()
            ->label(fn () => SampleBrandWorkspace::isOwner(auth()->user()) ? 'Thêm hàng mẫu' : 'Thêm hợp tác')
            ->modalHeading(function (array $arguments): string {
                if (filled($arguments['from'] ?? $arguments['creator'] ?? null)) {
                    return 'Book lại KOC · kiểm tra rồi lưu';
                }

                return SampleBrandWorkspace::isOwner(auth()->user()) ? 'Thêm KOC hàng mẫu mới' : 'Thêm hợp tác mới';
            })
            ->fillForm(fn (array $arguments) => app(RebookBooking::class)->prefill(auth()->user(), $arguments['from'] ?? null, $arguments['creator'] ?? null))
            ->using(fn (array $data, Action $action) => ReportsActionErrors::run($action, fn () => app(SaveBooking::class)->handle($data)));

        return $actions;
    }

    /**
     * Quick views a new staff member needs every day, so the filter panel is rarely required.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $user = auth()->user();
        $waiting = array_map(fn (BookingStage $s) => $s->value, BookingStage::waitingForClips());
        $count = fn (callable $scope): int => $scope(Booking::visibleTo($user)->where('status', 'active'))->count();

        if (SampleBrandWorkspace::isOwner($user)) {
            $forestIds = SampleBrandWorkspace::bookingIdsForBrand($user, SampleBrandWorkspace::BRAND_FOREST);
            $yoneyaIds = SampleBrandWorkspace::bookingIdsForBrand($user, SampleBrandWorkspace::BRAND_YONEYA);
            $dualCreatorIds = SampleBrandWorkspace::dualBrandCreatorIds($user);

            $tabs = [
                'all' => [Tab::make('Tất cả'), null],
                'forest' => [Tab::make('Forest Hair')->badgeColor('success'), fn (Builder $query) => $query->whereIn('bookings.id', $forestIds ?: [0])],
                'yoneya' => [Tab::make('Yoneya')->badgeColor('info'), fn (Builder $query) => $query->whereIn('bookings.id', $yoneyaIds ?: [0])],
                'dual' => [Tab::make('KOC nhận 2 Brand')->badgeColor('warning'), fn (Builder $query) => $query->whereIn('bookings.creator_id', $dualCreatorIds ?: [0])],
                'waiting' => [Tab::make('Chờ clip'), fn (Builder $query) => $query->where('status', 'active')->whereIn('stage', $waiting)],
                'missing_spark' => [Tab::make('Thiếu mã Spark')->badgeColor('warning'), fn (Builder $query) => $query->where('status', 'active')->whereHas('videos')->whereDoesntHave('videos', fn (Builder $v) => $v->whereNotNull('ads_code')->where('ads_code', '!=', ''))],
                'done' => [Tab::make('Hoàn tất'), fn (Builder $query) => $query->where('stage', BookingStage::Done->value)],
            ];

            return collect($tabs)->map(function (array $entry) use ($count) {
                [$tab, $scope] = $entry;
                if (! $scope) {
                    return $tab;
                }

                return $tab->modifyQueryUsing($scope)->badge(fn () => $count($scope) ?: null);
            })->all();
        }

        $tabs = [
            'all' => [Tab::make('Tất cả'), null],
            'waiting' => [Tab::make('Chờ clip'), fn (Builder $query) => $query->where('status', 'active')->whereIn('stage', $waiting)],
            'overdue' => [Tab::make('Quá hạn')->badgeColor('danger'), fn (Builder $query) => $query->where('status', 'active')->whereDate('air_deadline', '<', today())->whereIn('stage', $waiting)],
            'to_pay' => [Tab::make('Chờ thanh toán'), fn (Builder $query) => $query->where('status', 'active')->where('stage', BookingStage::Aired->value)],
            'unknown_fee' => [Tab::make('Chưa rõ phí')->badgeColor('gray'), fn (Builder $query) => $query->where('status', 'active')->whereNull('fee')],
            'done' => [Tab::make('Hoàn tất'), fn (Builder $query) => $query->where('stage', BookingStage::Done->value)],
        ];

        return collect($tabs)->map(function (array $entry) use ($count) {
            [$tab, $scope] = $entry;
            if (! $scope) {
                return $tab;
            }

            return $tab->modifyQueryUsing($scope)->badge(fn () => $count($scope) ?: null);
        })->all();
    }
}
