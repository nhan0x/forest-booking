<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\ImportBookingSnapshot;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource\Pages\ListSourceRows;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookingSnapshotImportTest extends TestCase
{
    use RefreshDatabase;

    private function snapshot(): array
    {
        $base = ['sheet' => 'KOC T10 CỦA NGÂN', 'row' => 2, 'anchor' => 2, 'owner' => 'Ngân', 'month' => 10, 'handle' => 'example.koc', 'name' => 'KOC', 'contact' => 'Nguồn gốc', 'fee' => null, 'fee_type' => 'unknown', 'source_fee' => '300/3vid', 'source_payment' => 'ĐÃ THANH TOÁN', 'status' => 'AIR VIDEO', 'product' => 'Dầu Ủ', 'url' => 'https://www.tiktok.com/@example.koc/video/12345', 'published_at' => null, 'ads_code' => 'code', 'raw' => ['C' => 'example.koc', 'L' => 'https://www.tiktok.com/@example.koc/video/12345'], 'resolved' => ['C' => 'example.koc', 'H' => '3.0'], 'headers' => ['C' => ' ID', 'H' => 'Ngày air'], 'issues' => ['Thiếu ngày đăng đầy đủ']];

        return ['spreadsheet_id' => 'test-id', 'sha256' => str_repeat('a', 64), 'rows' => [$base, [...$base, 'sheet' => 'KOC T11 CỦA NGÂN', 'month' => 11], [...$base, 'row' => 3, 'anchor' => 3, 'handle' => '', 'url' => '', 'raw' => ['R' => 'Ghi chú ngoài bảng']]]];
    }

    public function test_preserves_raw_rows_and_does_not_invent_dates_payments_or_duplicate_videos(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $import = app(ImportBookingSnapshot::class);
        $result = $import->handle($this->snapshot(), 2026, ['Ngân' => $staff->id]);
        $this->assertSame(3, $result['source_rows']);
        $this->assertSame(2, $result['bookings_created']);
        $this->assertSame(1, $result['videos_created']);
        $this->assertSame(1, $result['duplicates']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('videos', ['published_at' => null]);
        $this->assertDatabaseHas('bookings', ['owner_id' => $staff->id, 'cooperation_month' => '2026-10-01', 'fee' => null, 'source_payment' => 'ĐÃ THANH TOÁN']);
        $this->assertSame(['R' => 'Ghi chú ngoài bảng'], BookingSourceRow::whereNull('booking_id')->firstOrFail()->payload['raw']);
        $this->assertSame(3, $import->handle($this->snapshot(), 2026, ['Ngân' => $staff->id])['skipped']);
        $this->assertDatabaseCount('videos', 1);
    }

    public function test_dry_run_rolls_back_and_changed_source_is_rejected_atomically(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $import = app(ImportBookingSnapshot::class);
        $import->handle($this->snapshot(), 2026, ['Ngân' => $staff->id], true);
        $this->assertDatabaseCount('booking_source_rows', 0);
        $this->assertDatabaseCount('bookings', 0);
        $import->handle($this->snapshot(), 2026, ['Ngân' => $staff->id]);
        $changed = $this->snapshot();
        $changed['rows'][0]['raw']['C'] = 'edited';
        try {
            $import->handle($changed, 2026, ['Ngân' => $staff->id]);
            $this->fail('Changed source must be rejected');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Dòng nguồn đã đổi', $e->getMessage());
        }
        $this->assertSame('example.koc', BookingSourceRow::first()->payload['raw']['C']);
    }

    public function test_only_manager_can_view_source_including_modal(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        app(ImportBookingSnapshot::class)->handle($this->snapshot(), 2026, ['Ngân' => $staff->id]);
        $this->actingAs($staff)->get('/admin/source-rows')->assertForbidden();
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager)->get('/admin/source-rows')->assertOk();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListSourceRows::class)->mountTableAction('view',BookingSourceRow::first())->assertSuccessful();
    }
}
