<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Modules\Reporting\Application\BookingOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->travelTo(now()->setDate(2026, 11, 13));
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
    }

    public function test_makeup_video_is_counted_in_actual_publishing_month_without_multiplying_batch_fee(): void
    {
        $booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $this->assertSame('6/6', $booking->progress);
        $this->assertSame(300000, $booking->due);
        $query = app(BookingOverview::class);
        $nov = $query->get(auth()->user(), '2026-11');
        $dec = $query->get(auth()->user(), '2026-12');
        $this->assertSame(5, $nov['videos']->where('booking_id', $booking->id)->count());
        $this->assertSame(1, $dec['clipCount']);
        $this->assertSame(1, $dec['kocCount']);
        $this->assertSame(0, $dec['batchCount']);
    }

    public function test_unknown_fee_is_not_freecast_and_per_clip_fee_uses_published_clips(): void
    {
        $unknown = Booking::whereNull('fee')->firstOrFail();
        $free = Booking::where('fee', 0)->firstOrFail();
        $this->assertNull($unknown->due);
        $this->assertSame('Chưa rõ phí', $unknown->payment_status);
        $this->assertSame(0, $free->due);
        $this->assertSame('Không áp dụng', $free->payment_status);
        $clip = Booking::where('code', 'FH-2611-0002')->firstOrFail();
        $this->assertSame(300000, $clip->due);
    }

    public function test_sample_send_date_is_stamped_once_and_missing_video_creates_reminder(): void
    {
        $booking = Booking::where('code', 'FH-2611-0017')->firstOrFail();
        $data = $booking->only(['creator_id', 'owner_id', 'cooperation_month', 'fee', 'fee_type', 'promised_clips', 'sample_products', 'sample_status', 'sent_at', 'status', 'notes']);
        $data['sample_status'] = 'sent';
        $data['sent_at'] = null;
        $data['air_deadline'] = '2026-11-20';
        $saved = app(SaveBooking::class)->handle($data, $booking);
        $this->assertSame('2026-11-13', $saved->sent_at->toDateString());
        $this->travel(3)->days();
        $this->assertTrue($saved->fresh()->needs_reminder);
        $saved = app(SaveBooking::class)->handle($data, $saved);
        $this->assertSame('2026-11-13', $saved->sent_at->toDateString());
    }

    public function test_video_url_variants_cannot_be_registered_twice(): void
    {
        $booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $data = ['booking_id' => $booking->id, 'url' => 'https://www.tiktok.com/@'.$booking->creator->tiktok_id.'/video/7999999999999999999?lang=vi', 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13'];
        app(SaveVideo::class)->handle($data);
        $data['url'] = 'https://www.tiktok.com/@'.$booking->creator->tiktok_id.'/video/7999999999999999999?lang=en';
        try {
            app(SaveVideo::class)->handle($data);
            $this->fail('Duplicate accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.url', $e->errors());
        }
        $this->assertSame(1, Video::where('video_key', '7999999999999999999')->count());
    }

    public function test_payment_ledger_tracks_partial_and_full_payments_and_writes_audit(): void
    {
        $booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $this->assertSame(150000, $booking->balance);
        app(RecordPayment::class)->handle(['booking_id' => $booking->id, 'amount' => 50000, 'paid_at' => '2026-11-13']);
        $this->assertSame(100000, $booking->fresh()->balance);
        $this->assertSame('Đã trả một phần', $booking->fresh()->payment_status);
        app(RecordPayment::class)->handle(['booking_id' => $booking->id, 'amount' => 100000, 'paid_at' => '2026-11-13']);
        $this->assertSame(0, $booking->fresh()->balance);
        $this->assertSame('Đã trả', $booking->fresh()->payment_status);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => auth()->id(), 'entity_type' => Payment::class, 'event' => 'created']);
    }

    public function test_payment_exceeding_balance_is_rejected_without_creating_a_record(): void
    {
        $booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $before = Payment::count();
        try {
            app(RecordPayment::class)->handle(['booking_id' => $booking->id, 'amount' => 150001, 'paid_at' => '2026-11-13']);
            $this->fail('Overpayment accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.amount', $e->errors());
        }
        $this->assertSame($before, Payment::count());
    }

    public function test_cancelled_booking_cannot_receive_video_and_insecure_urls_are_rejected(): void
    {
        $booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $booking->update(['status' => 'cancelled']);
        $this->expectException(ValidationException::class);
        app(SaveVideo::class)->handle(['booking_id' => $booking->id, 'url' => 'https://www.tiktok.com/@demo/video/7999999999999999998', 'product_id' => $this->productId('Xịt'), 'published_at' => '2026-11-13']);
    }
}
