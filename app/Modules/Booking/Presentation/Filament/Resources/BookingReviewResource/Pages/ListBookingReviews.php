<?php

namespace App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource\Pages;

use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource;
use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListBookingReviews extends ListRecords
{
    protected static string $resource = BookingReviewResource::class;

    protected ?string $subheading = 'Mỗi dòng là một đợt nhập từ Google Sheet, gom mọi vấn đề của đợt: tiền chưa rõ, số clip cam kết chưa rõ, video chưa khớp. Sửa trong "Sửa đợt", rồi bấm "Xác nhận đã đối chiếu" một lần cho cả đợt.';

    protected function getHeaderActions(): array
    {
        $unlinked = BookingSourceRow::visibleTo(auth()->user())->whereNull('booking_id')->needsReview()->count();

        return [
            Action::make('unlinked')->label('Dòng chưa ghép đợt ('.number_format($unlinked, 0, ',', '.').')')->icon('heroicon-o-link-slash')->color($unlinked ? 'warning' : 'gray')
                ->url(BookingSourceRowResource::getUrl(parameters: ['filters' => ['linked' => ['value' => '0']]])),
            Action::make('allRows')->label('Xem theo dòng nguồn')->icon('heroicon-o-table-cells')->color('gray')
                ->url(BookingSourceRowResource::getUrl()),
        ];
    }
}
