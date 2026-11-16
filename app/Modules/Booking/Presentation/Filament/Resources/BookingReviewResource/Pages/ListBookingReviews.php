<?php

namespace App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource\Pages;

use App\Modules\Booking\Application\SheetReview;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListBookingReviews extends ListRecords
{
    protected static string $resource = BookingReviewResource::class;

    public function getTitle(): string
    {
        return 'Dọn dữ liệu từ Sheet';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    /**
     * First month of the "recent" group: last month and this month are the bookings still running.
     */
    public static function recentFrom(): string
    {
        return today()->subMonthNoOverflow()->startOfMonth()->toDateString();
    }

    /**
     * Same month window as the list tabs, reused by the one-booking-at-a-time page for "next".
     */
    public static function applyScope(Builder $query, string $scope): Builder
    {
        return match ($scope) {
            'recent' => $query->whereDate('cooperation_month', '>=', self::recentFrom()),
            'older' => $query->whereDate('cooperation_month', '<', self::recentFrom()),
            default => $query,
        };
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $review = app(SheetReview::class);
        $base = fn () => $review->bookings(auth()->user(), includeSettled: true);
        $from = today()->subMonthNoOverflow()->format('m');
        $to = today()->format('m/Y');
        $tabs = [
            'recent' => Tab::make("Cần làm trước · tháng {$from}–{$to}")
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('bookings.id', self::applyScope($review->whereStaffWork(Booking::query()), 'recent')->select('bookings.id')))
                ->badge(fn () => self::applyScope($review->whereStaffWork($base()), 'recent')->count() ?: null)->badgeColor('warning'),
            'older' => Tab::make('Tháng cũ hơn')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('bookings.id', self::applyScope($review->whereStaffWork(Booking::query()), 'older')->select('bookings.id')))
                ->badge(fn () => self::applyScope($review->whereStaffWork($base()), 'older')->count() ?: null)->badgeColor('gray'),
        ];
        if (auth()->user()->role !== 'staff') {
            $tabs['payment'] = Tab::make('Kế toán: đối chiếu thanh toán')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('bookings.id', $review->wherePaymentWork(Booking::query())->select('bookings.id')))
                ->badge(fn () => $review->wherePaymentWork($base())->count() ?: null)->badgeColor('gray');
        }
        $tabs['all'] = Tab::make('Tất cả đợt từ Sheet');

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'recent';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.review.guide')->viewData(['isStaff' => auth()->user()->role === 'staff']),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $unlinked = BookingSourceRow::visibleTo(auth()->user())->whereNull('booking_id')->needsReview()->count();

        return [
            Action::make('unlinked')->label('Dòng chưa ghép đợt ('.number_format($unlinked, 0, ',', '.').')')->icon('heroicon-o-link-slash')->color('gray')
                ->url(BookingSourceRowResource::getUrl(parameters: ['filters' => ['linked' => ['value' => '0']]])),
            Action::make('allRows')->label('Xem theo dòng nguồn')->icon('heroicon-o-table-cells')->color('gray')
                ->url(BookingSourceRowResource::getUrl()),
        ];
    }
}
