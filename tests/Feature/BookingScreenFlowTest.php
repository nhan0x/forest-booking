<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookingScreenFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($this->staff);
    }

    public function test_staff_creates_a_new_koc_inside_the_booking_form_with_month_and_money_inputs(): void
    {
        $page = Livewire::test(ManageBookings::class)->mountAction('create');
        $page->mountFormComponentAction('creator_id', 'createOption')
            ->setFormComponentActionData(['tiktok_id' => '@New.Koc_01', 'name' => 'KOC mới', 'contact' => 'Hà Nội'])
            ->callMountedFormComponentAction()->assertHasNoFormComponentActionErrors();
        $creator = Creator::where('tiktok_id', 'new.koc_01')->firstOrFail();
        $this->assertSame($this->staff->id, $creator->created_by);

        $page->fillForm(['creator_id' => $creator->id, 'cooperation_month' => '2026-12', 'fee' => '300.000', 'fee_type' => 'batch', 'promised_clips' => 2, 'sample_products' => [$this->productId('Xịt')], 'sample_status' => 'pending'])
            ->callMountedAction()->assertHasNoActionErrors();
        $booking = Booking::where('creator_id', $creator->id)->firstOrFail();
        $this->assertSame('2026-12-01', $booking->cooperation_month->toDateString());
        $this->assertSame(300000, $booking->fee);
        $this->assertSame($this->staff->id, $booking->owner_id);
        $this->assertSame('active', $booking->status);
    }

    public function test_a_booking_whose_sample_was_sent_cannot_be_created_without_an_air_deadline(): void
    {
        $creator = Creator::create(['name' => 'KOC gửi mẫu', 'tiktok_id' => 'sent.koc', 'created_by' => $this->staff->id, 'owner_id' => $this->staff->id]);
        $form = ['creator_id' => $creator->id, 'cooperation_month' => '2026-12', 'fee' => '0', 'fee_type' => 'batch', 'promised_clips' => 1, 'sample_products' => [$this->productId('Xịt')], 'sample_status' => 'sent', 'sent_at' => '2026-12-10'];

        Livewire::test(ManageBookings::class)->callAction('create', $form)
            ->assertHasActionErrors(['air_deadline' => 'Nhập hạn air clip khi đã gửi mẫu.']);
        $this->assertFalse(Booking::where('creator_id', $creator->id)->exists());

        Livewire::test(ManageBookings::class)->callAction('create', [...$form, 'air_deadline' => '2026-12-20'])->assertHasNoActionErrors();
        $this->assertSame('2026-12-20', Booking::where('creator_id', $creator->id)->firstOrFail()->air_deadline->toDateString());
    }

    public function test_add_videos_from_the_booking_row_and_quick_tabs(): void
    {
        $booking = Booking::where('owner_id', $this->staff->id)->where('status', 'active')->firstOrFail();
        $before = $booking->videos()->count();
        Livewire::test(ManageBookings::class)
            ->callTableAction('addVideos', $booking, ['product_id' => $this->productId('Xịt'), 'published_at' => today()->toDateString(), 'videos' => [
                ['url' => "https://www.tiktok.com/@{$booking->creator->tiktok_id}/video/7811111111111111111"],
                ['url' => "https://www.tiktok.com/@{$booking->creator->tiktok_id}/video/7811111111111111112"],
            ]])
            ->assertHasNoTableActionErrors()->assertNotified();
        $this->assertSame($before + 2, $booking->videos()->count());

        $booking->videos()->delete();
        $booking->update(['sample_status' => 'sent', 'sent_at' => today()->subDays(9), 'air_deadline' => today()->subDay()]);
        Livewire::test(ManageBookings::class)->set('activeTab', 'overdue')->assertCanSeeTableRecords([$booking])
            ->set('activeTab', 'done')->assertCanNotSeeTableRecords([$booking]);
    }
}
