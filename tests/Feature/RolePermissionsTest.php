<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Creators\Presentation\Filament\Resources\CreatorResource\Pages\ManageCreators;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['overview', 'bookings', 'videos', 'creators', 'payments', 'cost-report', 'video-sales', 'products', 'users', 'audit-logs'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /**
     * @param  list<string>  $allowed
     */
    private function assertOnlyOpens(string $role, array $allowed, array $hiddenFromMenu = []): void
    {
        $this->actingAs(User::where('role', $role)->firstOrFail());
        foreach (self::PAGES as $page) {
            $response = $this->get('/admin/'.$page);
            in_array($page, $allowed, true)
                ? $response->assertOk()
                : $response->assertForbidden();
        }
        foreach (self::PAGES as $page) {
            // Read the menu from a list page: the hidden overview page still links to the cost report in its body.
            $menu = $this->get('/admin/'.(in_array('bookings', $allowed, true) ? 'bookings' : $allowed[0]))->getContent();
            $this->assertSame(in_array($page, $allowed, true) && ! in_array($page, $hiddenFromMenu, true), str_contains($menu, 'href="'.url('/admin/'.$page).'"'), "{$role} menu link for {$page}");
        }
    }

    public function test_staff_only_get_their_booking_work(): void
    {
        $this->assertOnlyOpens('staff', ['bookings', 'videos', 'creators']);
    }

    public function test_accounting_only_gets_payment_work(): void
    {
        $this->assertOnlyOpens('finance', ['videos', 'payments']);
    }

    public function test_manager_keeps_everything(): void
    {
        $this->assertOnlyOpens('manager', self::PAGES, ['overview', 'cost-report', 'video-sales', 'audit-logs']);
    }

    public function test_accounting_sees_only_approved_or_paid_requests(): void
    {
        $booking = Booking::firstOrFail();
        $requester = User::where('role', 'staff')->firstOrFail();
        foreach (['pending', 'approved', 'paid', 'rejected'] as $status) {
            DB::table('payment_requests')->insert(['booking_id' => $booking->id, 'requested_by' => $requester->id, 'amount' => 100000, 'payee' => 'KOC '.$status, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        $finance = User::where('role', 'finance')->firstOrFail();
        $this->assertEqualsCanonicalizing(['approved', 'paid'], PaymentRequest::visibleTo($finance)->where('payee', 'like', 'KOC %')->pluck('status')->all());
        $this->assertFalse($finance->can('view', PaymentRequest::where('status', 'pending')->where('payee', 'KOC pending')->firstOrFail()));
    }

    public function test_staff_see_only_their_own_koc_while_manager_sees_the_whole_directory(): void
    {
        $staff = User::where('role', 'staff')->firstOrFail();
        $manager = User::where('role', 'manager')->firstOrFail();
        $mine = Creator::create(['name' => 'Của tôi', 'tiktok_id' => 'mine.koc', 'created_by' => $staff->id, 'owner_id' => $staff->id]);
        $others = Creator::create(['name' => 'Người khác phụ trách', 'tiktok_id' => 'other.koc', 'contact' => '0900 111 222', 'created_by' => $manager->id, 'owner_id' => User::where('role', 'staff')->where('id', '!=', $staff->id)->value('id')]);
        $unowned = Creator::create(['name' => 'Chưa có người phụ trách', 'tiktok_id' => 'unowned.koc']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($staff);
        Livewire::test(ManageCreators::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$others, $unowned])
            ->assertCountTableRecords(Creator::where('owner_id', $staff->id)->count());
        $this->assertTrue($staff->can('view', $mine));
        $this->assertFalse($staff->can('view', $others));
        $this->assertFalse($staff->can('update', $others));
        $this->assertTrue($staff->can('update', $mine));

        $this->actingAs($manager);
        Livewire::test(ManageCreators::class)
            ->assertCanSeeTableRecords([$mine, $others, $unowned])
            ->assertCountTableRecords(Creator::count());
    }

    public function test_each_role_lands_on_its_own_start_page(): void
    {
        foreach (['manager' => '/admin/bookings', 'staff' => '/admin/bookings', 'finance' => '/admin/videos'] as $role => $home) {
            $this->actingAs(User::where('role', $role)->firstOrFail());
            $this->assertStringEndsWith($home, filament()->getHomeUrl() ?? '');
            $this->get('/admin/tasks')->assertNotFound();
        }
    }
}
