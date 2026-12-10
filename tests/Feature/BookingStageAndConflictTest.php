<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Payments\Application\RecordPayment;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class BookingStageAndConflictTest extends TestCase
{
    use RefreshDatabase;

    private User $thao;

    private User $ngan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->thao = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->ngan = User::where('email', 'ngan@forest.test')->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /**
     * @return array<string, mixed>
     */
    private function input(Creator $creator, User $owner, array $overrides = []): array
    {
        return ['creator_id' => $creator->id, 'owner_id' => $owner->id, 'cooperation_month' => '2026-12-01', 'fee' => 300000, 'fee_type' => 'batch',
            'promised_clips' => 2, 'sample_products' => [$this->productId('Dầu ủ')], 'sample_status' => 'pending', 'status' => 'active', ...$overrides];
    }

    public function test_stage_moves_from_sample_to_done_on_its_own_and_a_sent_sample_needs_an_air_deadline(): void
    {
        $this->actingAs($this->thao);
        $creator = Creator::create(['name' => 'Mới', 'tiktok_id' => 'stage.koc', 'created_by' => $this->thao->id]);
        $booking = app(SaveBooking::class)->handle($this->input($creator, $this->thao));
        $this->assertSame(BookingStage::New, $booking->fresh()->stage);

        try {
            app(SaveBooking::class)->handle($this->input($creator, $this->thao, ['sample_status' => 'sent', 'sent_at' => '2026-12-02']), $booking);
            $this->fail('A sent sample without an air deadline must be refused.');
        } catch (ValidationException $e) {
            $this->assertSame(['data.air_deadline' => ['Nhập hạn air clip khi đã gửi mẫu.']], $e->errors());
        }
        $this->assertNull($booking->fresh()->air_deadline, 'Nothing is set to a default deadline');

        $booking = app(SaveBooking::class)->handle($this->input($creator, $this->thao, ['sample_status' => 'sent', 'sent_at' => '2026-12-02', 'air_deadline' => '2026-12-15']), $booking);
        $this->assertSame(BookingStage::SampleSent, $booking->fresh()->stage);
        $this->assertSame('2026-12-15', $booking->fresh()->air_deadline->toDateString());

        foreach (['7900000000000000001', '7900000000000000002'] as $i => $id) {
            app(SaveVideo::class)->handle(['booking_id' => $booking->id, 'url' => 'https://www.tiktok.com/@stage.koc/video/'.$id, 'product_id' => $this->productId('Xịt'), 'published_at' => '2026-12-05']);
            $this->assertSame($i === 0 ? BookingStage::Airing : BookingStage::Aired, $booking->fresh()->stage);
        }

        $this->flushSession();
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        app(RecordPayment::class)->handle(['booking_id' => $booking->id, 'amount' => 300000, 'paid_at' => today()->toDateString(), 'reference' => 'CK-STAGE']);
        $this->assertSame(BookingStage::Done, $booking->fresh()->stage);
    }

    public function test_manager_who_books_a_staff_members_koc_owns_the_booking_and_takes_over_the_koc(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $creator = Creator::create(['name' => 'KOC của Thảo', 'tiktok_id' => 'thao.old.koc', 'created_by' => $this->thao->id, 'owner_id' => $this->thao->id]);
        $this->actingAs($manager);

        $booking = app(SaveBooking::class)->handle($this->input($creator, $manager));

        $this->assertSame($manager->id, $booking->fresh()->owner_id);
        $this->assertSame($manager->id, $creator->fresh()->owner_id);
    }

    public function test_manager_who_assigns_a_booking_to_staff_leaves_the_koc_owner_alone(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $creator = Creator::create(['name' => 'KOC của Thảo', 'tiktok_id' => 'thao.kept.koc', 'created_by' => $this->thao->id, 'owner_id' => $this->thao->id]);
        $this->actingAs($manager);

        $booking = app(SaveBooking::class)->handle($this->input($creator, $this->ngan, ['acknowledge_conflict' => true]));

        $this->assertSame($this->ngan->id, $booking->fresh()->owner_id);
        $this->assertSame($this->thao->id, $creator->fresh()->owner_id);
    }

    public function test_overdue_when_deadline_passed_without_enough_clips(): void
    {
        $booking = Booking::where('status', 'active')->firstOrFail();
        $booking->videos()->delete();
        $booking->update(['sample_status' => 'sent', 'sent_at' => today()->subDays(10), 'air_deadline' => today()->subDay()]);
        $this->assertSame(BookingStage::SampleSent, $booking->fresh()->stage);
        $this->assertTrue($booking->fresh()->is_overdue);
        $this->assertTrue(Booking::overdue()->whereKey($booking->id)->exists());
    }

    public function test_staff_must_confirm_before_booking_a_koc_another_staff_is_working_with(): void
    {
        $theirs = Booking::where('owner_id', $this->thao->id)->where('status', 'active')->firstOrFail();
        $this->actingAs($this->ngan);
        $input = $this->input($theirs->creator, $this->ngan, ['cooperation_month' => $theirs->cooperation_month->toDateString()]);
        try {
            app(SaveBooking::class)->handle($input);
            $this->fail('Clash must be confirmed');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($this->thao->name.' đang book KOC này', $e->errors()['data.creator_id'][0]);
        }
        $booking = app(SaveBooking::class)->handle([...$input, 'acknowledge_conflict' => true]);
        $this->assertSame($this->ngan->id, $booking->owner_id);
        $this->assertStringContainsString('xác nhận vẫn book', $booking->notes);
    }

    public function test_same_owner_or_far_away_month_is_not_a_clash_but_blacklist_is(): void
    {
        $theirs = Booking::where('owner_id', $this->thao->id)->where('status', 'active')->firstOrFail();
        $this->actingAs($this->ngan);
        app(SaveBooking::class)->handle($this->input($theirs->creator, $this->ngan, ['cooperation_month' => $theirs->cooperation_month->addMonths(6)->toDateString()]));
        $theirs->creator->update(['rating' => 'blacklist', 'rating_note' => 'Nhận mẫu không air']);
        $this->expectExceptionMessage('KHÔNG BOOK');
        app(SaveBooking::class)->handle($this->input($theirs->creator, $this->ngan, ['cooperation_month' => '2027-08-01']));
    }

    public function test_form_shows_the_clash_and_saves_after_confirmation(): void
    {
        $theirs = Booking::where('owner_id', $this->thao->id)->where('status', 'active')->firstOrFail();
        $this->actingAs($this->ngan);
        $input = $this->input($theirs->creator, $this->ngan, ['cooperation_month' => $theirs->cooperation_month->toDateString()]);
        Livewire::test(ManageBookings::class)->callAction('create', $input)->assertNotified('Chưa lưu được');
        $this->assertSame(1, Booking::where('creator_id', $theirs->creator_id)->whereDate('cooperation_month', $theirs->cooperation_month)->count());
        Livewire::test(ManageBookings::class)->callAction('create', [...$input, 'acknowledge_conflict' => true])->assertHasNoActionErrors();
        $this->assertSame(2, Booking::where('creator_id', $theirs->creator_id)->whereDate('cooperation_month', $theirs->cooperation_month)->count());
    }
}
