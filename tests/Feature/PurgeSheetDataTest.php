<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\ImportBookingSnapshot;
use App\Modules\Booking\Presentation\Filament\Pages\SheetImportPage;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurgeSheetDataTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private int $webBooking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = User::factory()->create(['role' => 'staff', 'name' => 'Thảo']);
        $row = fn (int $n, array $o = []) => [...['sheet' => 'KOC T8 CỦA THẢO', 'row' => $n, 'anchor' => $n, 'owner' => 'Thảo', 'month' => 8, 'handle' => 'koc'.$n, 'name' => 'KOC '.$n, 'contact' => '0900 000 00'.$n, 'fee' => 300000, 'fee_type' => 'batch',
            'source_fee' => '300k', 'source_payment' => '', 'status' => '', 'product' => '', 'url' => 'https://www.tiktok.com/@koc'.$n.'/video/7'.$n, 'published_at' => '2026-08-10', 'ads_code' => '',
            'raw' => ['A' => 'KOC '.$n], 'resolved' => ['A' => 'KOC '.$n], 'headers' => ['A' => 'Tên'], 'issues' => []], ...$o];
        app(ImportBookingSnapshot::class)->handle(['spreadsheet_id' => 'test', 'sha256' => str_repeat('e', 64), 'rows' => [$row(2), $row(3), $row(4, ['handle' => '', 'url' => ''])]], 2026, ['Thảo' => $this->staff->id]);
        $this->webBooking = DB::table('bookings')->insertGetId([
            'code' => 'FH-2612-WEB', 'creator_id' => DB::table('creators')->value('id'), 'owner_id' => $this->staff->id, 'cooperation_month' => '2026-12-01',
            'fee' => 500000, 'fee_type' => 'batch', 'promised_clips' => 2, 'sample_products' => '[]', 'sample_status' => 'pending', 'status' => 'active', 'stage' => 'new',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_dry_run_deletes_nothing_and_force_removes_only_sheet_data(): void
    {
        $creators = DB::table('creators')->count();
        $this->artisan('booking:purge-sheet-data')->expectsOutputToContain('Chạy thử')->assertSuccessful();
        $this->assertSame(3, DB::table('bookings')->count());
        $this->assertSame(3, DB::table('booking_source_rows')->count());

        $this->artisan('booking:purge-sheet-data', ['--force' => true])->assertSuccessful();
        $this->assertSame([$this->webBooking], DB::table('bookings')->pluck('id')->all(), 'Bookings created on the web stay');
        $this->assertSame(0, DB::table('videos')->count());
        $this->assertSame(0, DB::table('booking_source_rows')->count());
        $this->assertSame($creators, DB::table('creators')->count(), 'KOC directory is kept');
        $this->assertDatabaseHas('creators', ['tiktok_id' => 'koc2', 'contact' => '0900 000 002']);
        $this->assertSame(0, DB::table('audit_logs')->where('entity_type', 'import')->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'review', 'event' => 'purged']);

        $this->artisan('booking:purge-sheet-data', ['--force' => true])->expectsOutputToContain('Không còn dữ liệu Sheet')->assertSuccessful();
        $this->assertSame(1, DB::table('bookings')->count());
    }

    public function test_refuses_when_money_was_recorded_against_a_sheet_booking(): void
    {
        $sheetBooking = DB::table('booking_source_rows')->whereNotNull('booking_id')->value('booking_id');
        DB::table('payments')->insert(['booking_id' => $sheetBooking, 'recorded_by' => $this->staff->id, 'amount' => 300000, 'kind' => 'payment', 'paid_at' => '2026-08-20', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('booking:purge-sheet-data', ['--force' => true])->expectsOutputToContain('Dừng lại')->assertFailed();
        $this->assertSame(3, DB::table('bookings')->count());
        $this->assertSame(3, DB::table('booking_source_rows')->count());
    }

    public function test_sheet_tools_are_no_longer_in_the_menu(): void
    {
        $this->assertFalse(SheetImportPage::shouldRegisterNavigation());
        $this->assertFalse(BookingReviewResource::shouldRegisterNavigation());
    }
}
