<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingFeeRequiredTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
    }

    /**
     * @return array<string, mixed>
     */
    private function input(Booking $sample, array $overrides = []): array
    {
        return [
            'creator_id' => $sample->creator_id, 'owner_id' => $sample->owner_id, 'cooperation_month' => '2026-12-01',
            'promised_clips' => 2, 'sample_products' => [$this->productId('Dầu ủ')], 'sample_status' => 'pending', 'status' => 'active', ...$overrides,
        ];
    }

    public function test_new_booking_requires_fee_and_fee_type(): void
    {
        $sample = Booking::firstOrFail();
        try {
            app(SaveBooking::class)->handle($this->input($sample));
            $this->fail('Missing fee must be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fee', $e->errors());
            $this->assertArrayHasKey('fee_type', $e->errors());
        }
        $booking = app(SaveBooking::class)->handle($this->input($sample, ['fee' => 0, 'fee_type' => 'batch']));
        $this->assertSame(0, $booking->fee);
    }

    public function test_imported_booking_with_unknown_fee_can_still_be_edited_but_known_fee_cannot_be_cleared(): void
    {
        $sample = Booking::firstOrFail();
        $legacy = Booking::create([...$this->input($sample), 'code' => 'GS-legacy', 'fee' => null, 'fee_type' => 'unknown', 'promised_clips' => null]);
        app(SaveBooking::class)->handle($this->input($sample, ['fee' => null, 'fee_type' => 'batch', 'notes' => 'Đã gọi KOC']), $legacy);
        $this->assertSame('Đã gọi KOC', $legacy->fresh()->notes);

        $known = Booking::whereNotNull('fee')->firstOrFail();
        $this->expectException(ValidationException::class);
        app(SaveBooking::class)->handle($this->input($known, ['fee' => null, 'fee_type' => 'batch']), $known);
    }
}
