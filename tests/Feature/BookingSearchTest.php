<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookingSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
    }

    public function test_bookings_are_found_by_koc_id_with_or_without_at_sign_name_or_code(): void
    {
        $booking = Booking::with('creator')->firstOrFail();
        $others = Booking::with('creator')->where('creator_id', '!=', $booking->creator_id)->get();
        $id = $booking->creator->tiktok_id;

        foreach ([$id, '@'.$id, strtoupper($id)] as $search) {
            Livewire::test(ManageBookings::class)->searchTable($search)
                ->assertCanSeeTableRecords([$booking])
                ->assertCanNotSeeTableRecords($others->reject(fn (Booking $b) => str_contains($b->creator->tiktok_id, $id)));
        }
        foreach ([$booking->creator->name, $booking->code] as $search) {
            Livewire::test(ManageBookings::class)->searchTable($search)->assertCanSeeTableRecords([$booking]);
        }
    }

    public function test_videos_are_found_by_koc_id(): void
    {
        $video = Video::with('booking.creator')->firstOrFail();
        Livewire::test(ManageVideos::class)->searchTable('@'.$video->booking->creator->tiktok_id)
            ->assertCanSeeTableRecords([$video])
            ->assertCanNotSeeTableRecords(Video::whereHas('booking', fn ($b) => $b->where('creator_id', '!=', $video->booking->creator_id))->get());
    }

    public function test_video_list_has_no_booking_code_column_or_date_sorting_but_still_finds_by_code_newest_first(): void
    {
        $video = Video::with('booking')->firstOrFail();
        $page = Livewire::test(ManageVideos::class)
            ->assertTableColumnDoesNotExist('booking.code')
            ->assertTableColumnExists('published_at', fn ($column) => ! $column->isSortable())
            ->assertTableColumnExists('payment_due_at', fn ($column) => ! $column->isSortable());
        $dates = collect($page->instance()->getTableRecords()->items())->map(fn (Video $v) => $v->published_at?->toDateString())->all();
        $this->assertGreaterThan(1, count($dates));
        $this->assertSame(collect($dates)->sortDesc()->values()->all(), $dates, 'Newest videos come first');

        Livewire::test(ManageVideos::class)->searchTable($video->booking->code)
            ->assertCanSeeTableRecords([$video])
            ->assertCanNotSeeTableRecords(Video::where('booking_id', '!=', $video->booking_id)->get());
    }
}
