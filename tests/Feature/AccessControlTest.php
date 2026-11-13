<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentResource\Pages\ManagePayments;
use App\Modules\Reporting\Application\BookingOverview;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/admin/overview')->assertRedirect('/admin/login');
    }

    public function test_manager_can_open_all_workspace_pages(): void
    {
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        foreach (['overview', 'bookings', 'videos', 'payments', 'creators'] as $page) {
            $this->get('/admin/'.$page)->assertOk();
        }
    }

    public function test_staff_can_only_list_their_own_bookings_even_when_owner_filter_is_manipulated(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        $own = Booking::where('owner_id', $staff->id)->get();
        $other = Booking::where('owner_id', '!=', $staff->id)->get();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ManageBookings::class)->assertCanSeeTableRecords($own)->assertCanNotSeeTableRecords($other);
        $report = app(BookingOverview::class)->get($staff, '2026-11', $other->first()->owner_id);
        $this->assertSame(0, $report['batchCount']);
        $this->assertSame(0, $report['clipCount']);
    }

    public function test_staff_cannot_change_another_employees_booking(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        $other = Booking::where('owner_id', '!=', $staff->id)->firstOrFail();
        $this->expectException(AuthorizationException::class);
        app(SaveBooking::class)->handle([], $other);
    }

    public function test_staff_cannot_record_payments_even_if_action_is_called_directly(): void
    {
        $this->actingAs(User::where('role', 'staff')->firstOrFail());
        $this->expectException(AuthorizationException::class);
        app(RecordPayment::class)->handle([]);
    }

    public function test_manager_can_create_a_booking_through_filament_modal(): void
    {
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $sample = Booking::firstOrFail();
        Livewire::test(ManageBookings::class)->callAction('create', [
            'creator_id' => $sample->creator_id, 'owner_id' => $sample->owner_id, 'cooperation_month' => '2026-12-01',
            'fee' => 0, 'fee_type' => 'batch', 'promised_clips' => 2, 'sample_products' => ['Dầu ủ'], 'sample_status' => 'pending', 'status' => 'active',
        ])->assertHasNoActionErrors();
        $this->assertTrue(Booking::where('creator_id', $sample->creator_id)->whereDate('cooperation_month', '2026-12-01')->where('fee', 0)->exists());
    }

    public function test_finance_can_record_payment_through_filament_modal(): void
    {
        $this->actingAs(User::where('role', 'finance')->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $sample = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        Livewire::test(ManagePayments::class)->callAction('create', ['booking_id' => $sample->id, 'amount' => 50000, 'paid_at' => '2026-11-13', 'reference' => 'TEST-PAYMENT'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('payments', ['reference' => 'TEST-PAYMENT', 'recorded_by' => auth()->id(), 'amount' => 50000]);
    }
}
