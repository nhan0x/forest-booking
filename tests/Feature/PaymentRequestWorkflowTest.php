<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Application\DecidePaymentRequest;
use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Application\RequestPayment;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $this->staff = $this->booking->owner;
    }

    private function as(string $role): User
    {
        $this->flushSession();
        $user = $role === 'staff' ? $this->staff : User::where('role', $role)->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    public function test_request_approve_pay_cycle_and_no_double_requests(): void
    {
        $this->as('staff');
        $balance = $this->booking->balance;
        $request = app(RequestPayment::class)->handle(['booking_id' => $this->booking->id, 'amount' => $balance, 'payee' => 'Nguyễn A · 0123 · MB']);
        $this->assertSame('pending', $request->status);
        try {
            app(RequestPayment::class)->handle(['booking_id' => $this->booking->id, 'amount' => 1]);
            $this->fail('Second request over the balance must be blocked');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Chỉ còn có thể đề xuất 0', $e->errors()['data.amount'][0]);
        }

        $this->as('finance');
        try {
            app(RecordPayment::class)->handle(['payment_request_id' => $request->id, 'amount' => $balance, 'paid_at' => today()->toDateString()]);
            $this->fail('Unapproved request must not be paid');
        } catch (AuthorizationException) {
        }

        $this->as('manager');
        app(DecidePaymentRequest::class)->handle($request, true);
        $this->assertSame('approved', $request->fresh()->status);

        $this->as('finance');
        $this->expectExceptionMessage('Số tiền phải đúng số đã duyệt');
        try {
            app(RecordPayment::class)->handle(['payment_request_id' => $request->id, 'amount' => $balance - 1, 'paid_at' => today()->toDateString()]);
        } finally {
            app(RecordPayment::class)->handle(['payment_request_id' => $request->id, 'amount' => $balance, 'paid_at' => today()->toDateString(), 'reference' => 'CK-1']);
            $this->assertSame('paid', $request->fresh()->status);
            $this->assertSame(0, $this->booking->fresh()->balance);
            $this->assertNotSame(BookingStage::Airing, $this->booking->fresh()->stage);
        }
    }

    public function test_staff_cannot_approve_and_rejection_needs_a_reason(): void
    {
        $this->as('staff');
        $request = app(RequestPayment::class)->handle(['booking_id' => $this->booking->id, 'amount' => 1000]);
        try {
            app(DecidePaymentRequest::class)->handle($request, true);
            $this->fail('Staff must not approve');
        } catch (AuthorizationException) {
        }
        $this->as('manager');
        try {
            app(DecidePaymentRequest::class)->handle($request, false);
            $this->fail('Reason required');
        } catch (ValidationException) {
        }
        app(DecidePaymentRequest::class)->handle($request, false, 'Sai số tài khoản');
        $this->assertSame('rejected', $request->fresh()->status);
        $this->as('staff');
        $this->assertSame(1000, app(RequestPayment::class)->handle(['booking_id' => $this->booking->id, 'amount' => 1000])->amount, 'Rejected amount is free to request again');
    }
}
