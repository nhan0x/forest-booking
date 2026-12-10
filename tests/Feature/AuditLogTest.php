<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use App\Modules\Reporting\Infrastructure\Persistence\AuditLog;
use App\Modules\Reporting\Presentation\Filament\Resources\AuditLogResource\Pages\ListAuditLogs;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_booking_edit_shows_readable_before_and_after_in_audit_log(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $this->actingAs($manager);
        $booking = Booking::where('fee_type', 'batch')->whereNotNull('promised_clips')->firstOrFail();
        $oldFee = $booking->fee;
        app(SaveBooking::class)->handle([...$booking->only(['creator_id', 'owner_id', 'fee_type', 'promised_clips', 'sample_products', 'sample_status', 'status', 'notes']), 'cooperation_month' => $booking->cooperation_month->toDateString(), 'sent_at' => $booking->sent_at?->toDateString(), 'air_deadline' => $booking->air_deadline?->toDateString() ?? '2026-12-31', 'fee' => $oldFee + 50000], $booking);

        $log = AuditLog::where('entity_id', $booking->id)->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame($manager->id, $log->actor_id);
        $this->assertContains('Phí: '.number_format($oldFee, 0, ',', '.').'đ → '.number_format($oldFee + 50000, 0, ',', '.').'đ', $log->change_lines);
        Livewire::test(ListAuditLogs::class)->assertCanSeeTableRecords([$log]);

        $request = PaymentRequest::create(['booking_id' => $booking->id, 'requested_by' => $booking->owner_id, 'amount' => 1000, 'status' => 'pending']);
        $request->update(['status' => 'approved', 'decided_by' => $manager->id, 'decided_at' => now()]);
        $lines = AuditLog::where('entity_id', $request->id)->where('event', 'updated')->latest('id')->firstOrFail()->change_lines;
        $this->assertSame(['Trạng thái: Chờ duyệt → Đã duyệt'], $lines);
    }

    public function test_only_manager_can_open_audit_log(): void
    {
        foreach (['manager' => 200, 'finance' => 403, 'staff' => 403] as $role => $status) {
            $this->flushSession();
            $this->actingAs(User::where('role', $role)->firstOrFail());
            $this->get('/admin/audit-logs')->assertStatus($status);
        }
    }
}
