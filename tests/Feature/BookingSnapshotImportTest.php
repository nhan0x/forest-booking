<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\ImportBookingSnapshot;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource\Pages\ListSourceRows;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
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

    public function test_dry_run_rolls_back_and_sheet_edits_go_to_review_without_touching_the_booking(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $import = app(ImportBookingSnapshot::class);
        $import->handle($this->snapshot(), 2026, ['Ngân' => $staff->id], true);
        $this->assertDatabaseCount('booking_source_rows', 0);
        $this->assertDatabaseCount('bookings', 0);
        $import->handle($this->snapshot(), 2026, ['Ngân' => $staff->id]);
        $row = BookingSourceRow::where('source_row', 3)->firstOrFail();
        $row->update(['resolved_at' => now()]);

        $changed = $this->snapshot();
        $changed['rows'][0]['raw']['F'] = 'KOC hẹn air thứ 6';
        $changed['rows'][2]['raw']['L'] = 'https://www.tiktok.com/@other/video/999';
        $stats = $import->handle($changed, 2026, ['Ngân' => $staff->id]);

        $this->assertSame(2, $stats['changed']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertDatabaseCount('bookings', 2);
        $edited = BookingSourceRow::where('sheet', 'KOC T10 CỦA NGÂN')->where('source_row', 2)->firstOrFail();
        $this->assertSame('KOC hẹn air thứ 6', $edited->payload['raw']['F']);
        $this->assertArrayHasKey('previous_raw', $edited->payload);
        $this->assertStringContainsString('Sheet đã sửa sau lần nhập trước', last($edited->issues));
        $this->assertNull($row->fresh()->resolved_at, 'An edited row returns to the review queue');
        $this->assertDatabaseCount('videos', 1);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_rows_can_carry_their_own_year_for_tabs_from_last_year(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $snapshot = $this->snapshot();
        $snapshot['rows'] = [[...$snapshot['rows'][0], 'sheet' => 'BOOKING KOC T12', 'month' => 12, 'year' => 2025]];
        app(ImportBookingSnapshot::class)->handle($snapshot, 2026, ['Ngân' => $staff->id]);
        $this->assertDatabaseHas('bookings', ['owner_id' => $staff->id, 'cooperation_month' => '2025-12-01']);
    }

    public function test_masked_demo_export_is_refused_before_anything_is_written(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $masked = $this->snapshot();
        $masked['rows'][0]['raw']['K'] = 'ADS-MAU-00001';
        $masked['rows'][1]['raw']['E'] = '[Đã ẩn phí]';
        try {
            app(ImportBookingSnapshot::class)->handle($masked, 2026, ['Ngân' => $staff->id]);
            $this->fail('Masked export must be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('File đã bị ẩn', $e->getMessage());
        }
        $this->assertDatabaseCount('booking_source_rows', 0);
    }

    public function test_staff_only_sees_and_resolves_their_own_source_rows(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $other = User::factory()->create(['role' => 'staff']);
        $snapshot = $this->snapshot();
        $snapshot['rows'][1]['owner'] = 'Khác';
        app(ImportBookingSnapshot::class)->handle($snapshot, 2026, ['Ngân' => $staff->id, 'Khác' => $other->id]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($staff);
        $mine = BookingSourceRow::where('owner_id', $staff->id)->get();
        $theirs = BookingSourceRow::where('owner_id', $other->id)->get();
        Livewire::test(ListSourceRows::class)->assertCanSeeTableRecords($mine)->assertCanNotSeeTableRecords($theirs)
            ->callTableAction('resolve', $mine->first(), ['resolution_note' => 'Đã nhập phí'])->assertHasNoTableActionErrors();
        $this->assertSame($staff->id, $mine->first()->fresh()->resolved_by);
        $this->assertSame('Đã nhập phí', $mine->first()->fresh()->resolution_note);
        $this->assertFalse(Gate::forUser($staff)->allows('update', $theirs->first()));
    }

    public function test_manager_can_view_all_source_rows_including_modal(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        app(ImportBookingSnapshot::class)->handle($this->snapshot(), 2026, ['Ngân' => $staff->id]);
        $this->actingAs(User::factory()->create(['role' => 'finance']))->get('/admin/source-rows')->assertForbidden();
        $this->flushSession();
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager)->get('/admin/source-rows')->assertOk();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListSourceRows::class)->mountTableAction('view', BookingSourceRow::first())->assertSuccessful();
    }
}
