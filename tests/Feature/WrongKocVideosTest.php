<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use App\Modules\Reporting\Infrastructure\Persistence\AuditLog;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * One KOC's clips added to another KOC's booking (41 clips of @ulatrou55 counted as 43/2 for @__huyentrangpham):
 * the forms now refuse a link of another channel, and staff can delete the wrong videos or a wrong booking.
 */
class WrongKocVideosTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Booking $booking;

    private Booking $otherBooking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($this->staff);
        $bookings = Booking::where('owner_id', $this->staff->id)->where('status', 'active')->orderBy('id')->get();
        $this->booking = $bookings->firstOrFail();
        $this->otherBooking = $bookings->firstOrFail(fn (Booking $b): bool => $b->creator_id !== $this->booking->creator_id);
    }

    private function link(Booking $booking, string $videoId): string
    {
        return 'https://www.tiktok.com/@'.$booking->creator->tiktok_id.'/video/'.$videoId;
    }

    public function test_the_add_video_form_refuses_a_link_of_another_kocs_channel_and_saves_nothing(): void
    {
        Repeater::fake();
        $before = Video::count();

        $page = Livewire::test(ManageVideos::class)->callAction('create', [
            'booking_id' => $this->booking->id, 'product_id' => $this->productId('Xịt'), 'published_at' => '2026-11-30',
            'videos' => [
                ['url' => $this->link($this->booking, '7900000000000000001'), 'ads_code' => ''],
                ['url' => $this->link($this->otherBooking, '7900000000000000002'), 'ads_code' => ''],
            ],
        ]);

        $error = $page->errors()->first('mountedActions.0.data.videos.1.url');
        $this->assertStringContainsString('kênh @'.$this->otherBooking->creator->tiktok_id, $error);
        $this->assertStringContainsString('(@'.$this->booking->creator->tiktok_id.')', $error);
        $this->assertSame($before, Video::count());
    }

    public function test_the_booking_row_add_video_button_saves_nothing_when_a_link_is_from_another_channel(): void
    {
        $before = Video::count();
        $page = Livewire::test(ManageBookings::class)
            ->callTableAction('addVideos', $this->booking, [
                'videos' => [
                    ['url' => $this->link($this->booking, '7900000000000000003')],
                    ['url' => $this->link($this->otherBooking, '7900000000000000004')],
                ],
                'published_at' => today()->toDateString(),
            ]);

        $this->assertStringContainsString('kênh @'.$this->otherBooking->creator->tiktok_id, $page->errors()->first('mountedActions.0.data.videos.1.url'));
        $this->assertSame($before, Video::count());
    }

    public function test_an_old_video_on_another_channel_can_still_be_edited_without_changing_its_link(): void
    {
        $legacy = Video::create(['booking_id' => $this->booking->id, 'video_key' => '7900000000000000005', 'url' => $this->link($this->otherBooking, '7900000000000000005'), 'product_id' => $this->productId('Xịt')]);

        app(SaveVideo::class)->handle(['booking_id' => $this->booking->id, 'url' => $legacy->url, 'product_id' => $this->productId('Xịt'), 'published_at' => '2026-11-30', 'ads_code' => '#LEGACYCODE1234567890123='], $legacy);

        $this->assertSame('#LEGACYCODE1234567890123=', $legacy->fresh()->ads_code);
    }

    public function test_switching_the_booking_in_the_add_video_form_replaces_the_previous_kocs_payment_details(): void
    {
        Video::create(['booking_id' => $this->booking->id, 'video_key' => '7900000000000000006', 'url' => $this->link($this->booking, '7900000000000000006'), 'payee' => 'KOC một · 111 · MB']);
        Video::create(['booking_id' => $this->otherBooking->id, 'video_key' => '7900000000000000007', 'url' => $this->link($this->otherBooking, '7900000000000000007'), 'payee' => 'KOC hai · 222 · VCB']);

        $page = Livewire::test(ManageVideos::class)->mountAction('create')->fillForm(['booking_id' => $this->booking->id]);
        $this->assertSame('KOC một · 111 · MB', $page->get('mountedActions.0.data.payee'));

        $page->fillForm(['booking_id' => $this->otherBooking->id]);
        $this->assertSame('KOC hai · 222 · VCB', $page->get('mountedActions.0.data.payee'));

        $page->fillForm(['payee' => 'Gõ tay · 333 · ACB'])->fillForm(['booking_id' => $this->booking->id]);
        $this->assertSame('Gõ tay · 333 · ACB', $page->get('mountedActions.0.data.payee'));
    }

    public function test_staff_deletes_wrong_videos_one_or_many_but_a_paid_video_stays(): void
    {
        $wrong = collect(['7900000000000000011', '7900000000000000012', '7900000000000000013'])
            ->map(fn (string $id) => Video::create(['booking_id' => $this->booking->id, 'video_key' => $id, 'url' => $this->link($this->otherBooking, $id), 'product_id' => $this->productId('Xịt')]));
        $paid = Video::create(['booking_id' => $this->booking->id, 'video_key' => '7900000000000000014', 'url' => $this->link($this->booking, '7900000000000000014'), 'product_id' => $this->productId('Xịt')]);
        Payment::create(['booking_id' => $this->booking->id, 'video_id' => $paid->id, 'recorded_by' => $this->staff->id, 'amount' => 1000, 'kind' => 'payment', 'paid_at' => today()]);

        $page = Livewire::test(ManageVideos::class)->assertTableActionHidden('delete', $paid)->assertTableActionVisible('delete', $wrong[0])
            ->filterTable('other_channel')->assertCanSeeTableRecords($wrong)->assertCanNotSeeTableRecords([$paid])
            ->callTableAction('delete', $wrong[0])->assertHasNoTableActionErrors()->assertNotified('Đã xoá video');
        $this->assertModelMissing($wrong[0]);
        $this->assertTrue(AuditLog::where('entity_type', Video::class)->where('entity_id', $wrong[0]->id)->where('event', 'deleted')->exists());

        $page->resetTableFilters()->callTableBulkAction('delete', [$wrong[1], $wrong[2], $paid]);
        $this->assertModelMissing($wrong[1]);
        $this->assertModelMissing($wrong[2]);
        $this->assertModelExists($paid);
    }

    public function test_finance_and_other_staff_cannot_delete_videos(): void
    {
        $video = Video::create(['booking_id' => $this->booking->id, 'video_key' => '7900000000000000021', 'url' => $this->link($this->booking, '7900000000000000021'), 'product_id' => $this->productId('Xịt'), 'ads_code' => '#FINANCECANSEE12345678901=']);

        $this->actingAs(User::where('role', 'finance')->firstOrFail());
        Livewire::test(ManageVideos::class)->assertCanSeeTableRecords([$video])
            ->assertTableActionHidden('delete', $video)->assertTableBulkActionHidden('delete');

        $this->actingAs(User::where('role', 'staff')->whereKeyNot($this->staff->id)->firstOrFail());
        $this->assertFalse(auth()->user()->can('delete', $video));
    }

    public function test_staff_deletes_a_booking_with_its_videos_unless_money_moved_for_it(): void
    {
        $this->staff = User::where('email', 'ngan@forest.test')->firstOrFail();
        $this->actingAs($this->staff);
        $booking = Booking::where('owner_id', $this->staff->id)->doesntHave('payments')->doesntHave('paymentRequests')->firstOrFail();
        $video = Video::create(['booking_id' => $booking->id, 'video_key' => '7900000000000000031', 'url' => $this->link($booking, '7900000000000000031'), 'product_id' => $this->productId('Xịt')]);

        Livewire::test(ManageBookings::class)->callTableAction('delete', $booking)
            ->assertHasNoTableActionErrors()->assertNotified('Đã xoá đợt hợp tác');
        $this->assertModelMissing($booking);
        $this->assertModelMissing($video);
        $this->assertTrue(AuditLog::where('entity_type', Booking::class)->where('entity_id', $booking->id)->where('event', 'deleted')->exists());

        [$requested, $paid] = Booking::where('owner_id', $this->staff->id)->doesntHave('payments')->doesntHave('paymentRequests')->take(2)->get()->all();
        PaymentRequest::create(['booking_id' => $requested->id, 'requested_by' => $this->staff->id, 'amount' => 1000, 'status' => 'pending']);
        Payment::create(['booking_id' => $paid->id, 'recorded_by' => $this->staff->id, 'amount' => 1000, 'kind' => 'payment', 'paid_at' => today()]);

        Livewire::test(ManageBookings::class)->assertTableActionHidden('delete', $paid)
            ->callTableAction('delete', $requested)->assertNotified('Chưa lưu được');
        $this->assertModelExists($requested);
    }
}
