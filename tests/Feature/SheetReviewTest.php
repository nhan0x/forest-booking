<?php

namespace Tests\Feature;

use App\Console\Commands\DropMonthMismatchWarning;
use App\Models\User;
use App\Modules\Booking\Application\ImportBookingSnapshot;
use App\Modules\Booking\Application\SheetReview;
use App\Modules\Booking\Application\SyncBookingSheet;
use App\Modules\Booking\Domain\SheetFeeHint;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Booking\Infrastructure\Spreadsheet\BookingWorkbookReader;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource\Pages\ListBookingReviews;
use App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource\Pages\WorkOnBooking;
use App\Shared\Export\XlsxWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SheetReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $thao;

    private User $nhung;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $this->thao = User::factory()->create(['role' => 'staff', 'name' => 'Thảo']);
        $this->nhung = User::factory()->create(['role' => 'staff', 'name' => 'Gia Nhung']);
    }

    /**
     * @param  list<array<int, string>>  $rows
     */
    private function workbook(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet').'.xlsx';
        XlsxWriter::write($path, 'KOC T8 CỦA THẢO', ['ID', 'Tên', 'CAST', 'Ngày air', 'Link air', 'Sản phẩm'], $rows);

        return $path;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function row(int $n, array $overrides = []): array
    {
        return [...['sheet' => 'KOC T8 CỦA THẢO', 'row' => $n, 'anchor' => $n, 'owner' => 'Thảo', 'month' => 8, 'handle' => 'koc'.$n, 'name' => 'KOC '.$n, 'contact' => '', 'fee' => null, 'fee_type' => 'unknown',
            'source_fee' => '300/3vid', 'source_payment' => '', 'status' => '', 'product' => '', 'url' => '', 'published_at' => null, 'ads_code' => '',
            'raw' => ['A' => 'KOC '.$n], 'resolved' => ['A' => 'KOC '.$n], 'headers' => ['A' => 'Tên'], 'issues' => []], ...$overrides];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function import(array $rows, ?User $owner = null): void
    {
        app(ImportBookingSnapshot::class)->handle(['spreadsheet_id' => 'test', 'sha256' => str_repeat('c', 64), 'rows' => $rows], 2026, ['Thảo' => $this->thao->id, 'Gia Nhung' => $this->nhung->id]);
    }

    private function bookingOf(int $sourceRow): Booking
    {
        return Booking::findOrFail(BookingSourceRow::where('source_row', $sourceRow)->value('booking_id'));
    }

    public function test_august_booking_with_september_post_imports_cleanly_and_keeps_both_dates(): void
    {
        $file = $this->workbook([
            ['ok.koc', 'KOC', '300k/video', '15/09/2026', 'https://www.tiktok.com/@ok.koc/video/7600000000000000001', ''],
            ['bad.date', 'KOC', '300k/video', '32/13/2026', 'https://www.tiktok.com/@bad.date/video/7600000000000000002', ''],
            ['no.date', 'KOC', '300k/video', '', 'https://www.tiktok.com/@no.date/video/7600000000000000003', ''],
        ]);
        $snapshot = app(BookingWorkbookReader::class)->read($file);
        $byHandle = collect($snapshot['rows'])->keyBy('handle');
        $this->assertSame(8, $byHandle['ok.koc']['month']);
        $this->assertSame('2026-09-15', $byHandle['ok.koc']['published_at']);
        $this->assertSame([], $byHandle['ok.koc']['issues']);
        $this->assertSame(['Thiếu ngày đăng đầy đủ'], $byHandle['bad.date']['issues']);
        $this->assertSame(['Thiếu ngày đăng đầy đủ'], $byHandle['no.date']['issues']);

        $result = app(SyncBookingSheet::class)->handle($file, 2026);
        $this->assertSame(3, $result['stats']['source_rows']);
        $this->assertDatabaseHas('bookings', ['cooperation_month' => '2026-08-01', 'fee' => 300000, 'fee_type' => 'clip']);
        $this->assertDatabaseHas('videos', ['video_key' => '7600000000000000001', 'published_at' => '2026-09-15']);
        $this->assertSame(0, BookingSourceRow::where('issues', 'like', '%'.DropMonthMismatchWarning::WARNING.'%')->count());
        $this->assertSame(3, app(SyncBookingSheet::class)->handle($file, 2026)['stats']['skipped']);
        $this->assertSame(3, BookingSourceRow::count());
    }

    public function test_cleanup_removes_only_the_month_reason_and_is_repeatable_and_restorable(): void
    {
        $warning = DropMonthMismatchWarning::WARNING;
        $this->import([
            $this->row(2, ['issues' => [$warning, 'Phí chưa đủ rõ để tính']]),
            $this->row(3, ['issues' => [$warning], 'fee' => 0, 'fee_type' => 'batch', 'source_fee' => '0']),
            $this->row(4, ['issues' => ['Thiếu ngày đăng đầy đủ']]),
        ]);
        $moneyBefore = DB::table('bookings')->orderBy('id')->get(['id', 'fee', 'fee_type', 'promised_clips', 'owner_id', 'source_payment'])->toJson();

        $this->artisan('booking:drop-month-warning', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(2, BookingSourceRow::where('issues', 'like', '%'.$warning.'%')->count());

        $this->artisan('booking:drop-month-warning')->assertSuccessful();
        $this->assertSame(['Phí chưa đủ rõ để tính'], BookingSourceRow::where('source_row', 2)->first()->issues);
        $onlyMonth = BookingSourceRow::where('source_row', 3)->first();
        $this->assertSame([], $onlyMonth->issues);
        $this->assertNull($onlyMonth->resolved_at, 'Not marked as confirmed by staff');
        $this->assertFalse(BookingSourceRow::needsReview()->whereKey($onlyMonth->id)->exists());
        $this->assertSame(['Thiếu ngày đăng đầy đủ'], BookingSourceRow::where('source_row', 4)->first()->issues);
        $this->assertSame(3, BookingSourceRow::count());
        $this->assertSame($moneyBefore, DB::table('bookings')->orderBy('id')->get(['id', 'fee', 'fee_type', 'promised_clips', 'owner_id', 'source_payment'])->toJson());

        $this->artisan('booking:drop-month-warning')->expectsOutputToContain('Không còn dòng nào')->assertSuccessful();
        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'review')->where('event', 'cleaned')->count());

        $backup = Storage::disk('local')->files('maintenance')[0];
        $this->artisan('booking:drop-month-warning', ['--restore' => $backup])->assertSuccessful();
        $this->assertSame([$warning, 'Phí chưa đủ rõ để tính'], BookingSourceRow::where('source_row', 2)->first()->issues);
        $this->artisan('booking:drop-month-warning', ['--restore' => $backup])->assertSuccessful();
        $this->assertSame([$warning, 'Phí chưa đủ rõ để tính'], BookingSourceRow::where('source_row', 2)->first()->issues);
    }

    public function test_review_groups_rows_per_booking_with_plain_reasons_and_hides_only_proven_finished_bookings(): void
    {
        $this->import([
            $this->row(2, ['handle' => 'same', 'anchor' => 2, 'url' => 'https://www.tiktok.com/@same/video/1', 'issues' => ['Phí chưa đủ rõ để tính']]),
            $this->row(3, ['handle' => 'same', 'anchor' => 2, 'url' => 'https://www.tiktok.com/@same/video/2', 'issues' => ['Phí chưa đủ rõ để tính']]),
            $this->row(5, ['handle' => 'settled', 'fee' => 100000, 'fee_type' => 'batch', 'source_fee' => '100k', 'url' => 'https://www.tiktok.com/@settled/video/3', 'issues' => ['Thiếu ngày đăng đầy đủ']]),
            $this->row(6, ['handle' => 'nhung.koc', 'owner' => 'Gia Nhung', 'sheet' => 'KOC T8 CỦA GIA NHUNG', 'issues' => ['Thiếu ngày đăng đầy đủ']]),
            $this->row(7, ['handle' => '', 'issues' => ['Thiếu hoặc sai ID KOC']]),
        ]);
        $grouped = $this->bookingOf(2);
        $settled = $this->bookingOf(5);
        $settled->update(['promised_clips' => 1]);
        DB::table('payments')->insert(['booking_id' => $settled->id, 'recorded_by' => $this->manager->id, 'amount' => 100000, 'kind' => 'payment', 'paid_at' => '2026-09-20', 'created_at' => now(), 'updated_at' => now()]);
        $settled->load(['videos', 'payments'])->refreshStage();
        $this->assertSame('done', $settled->fresh()->stage->value);

        $problems = collect(app(SheetReview::class)->problems($grouped->load(['videos', 'payments']), $grouped->sourceRows))->pluck('text');
        $this->assertContains('Chưa có phí. Sheet ghi: “300/3vid”.', $problems->all());
        $this->assertContains('Chưa có số clip cam kết (đang có 2 link).', $problems->all());

        $this->actingAs($this->manager);
        Livewire::test(ListBookingReviews::class)
            ->assertSee('Cách dọn dữ liệu')
            ->assertSee('Dòng chưa ghép đợt (1)')
            ->set('activeTab', 'older')
            ->assertCanSeeTableRecords([$grouped, $this->bookingOf(6)])
            ->assertCanNotSeeTableRecords([$settled])
            ->assertSee('Nhập phí')->assertSee('Nhập số clip cam kết')
            ->set('activeTab', 'recent')->assertCanNotSeeTableRecords([$grouped])
            ->set('activeTab', 'all')->assertCanSeeTableRecords([$grouped, $settled]);

        $this->actingAs($this->thao);
        Livewire::test(ListBookingReviews::class)->set('activeTab', 'older')
            ->assertCanSeeTableRecords([$grouped])->assertCanNotSeeTableRecords([$this->bookingOf(6)]);

        $work = Livewire::test(WorkOnBooking::class, ['record' => $grouped->getKey()])
            ->assertSee('Sheet ghi gì')->assertSee('300/3vid')
            ->assertFormFieldExists('fee')->assertFormFieldExists('promised_clips');
        $this->assertNull($grouped->fresh()->fee, 'The Sheet suggestion is never saved on its own');
        $work->callAction('saveNext')->assertNotified('Chưa có gì để lưu');
        $this->assertNull($grouped->fresh()->fee);

        $work->fillForm(['fee' => 300000, 'fee_type' => 'batch', 'promised_clips' => 3, 'rows_checked' => true, 'note' => 'Đã hỏi KOC'])
            ->callAction('saveNext')->assertRedirect();
        $grouped->refresh();
        $this->assertSame(300000, $grouped->fee);
        $this->assertSame('batch', $grouped->fee_type);
        $this->assertSame(3, $grouped->promised_clips);
        $this->assertSame('active', $grouped->status);
        $this->assertSame(0, BookingSourceRow::where('booking_id', $grouped->id)->needsReview()->count());
        $this->assertSame(2, BookingSourceRow::where('booking_id', $grouped->id)->where('resolved_by', $this->thao->id)->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'review', 'event' => 'reviewed', 'entity_id' => $grouped->id, 'actor_id' => $this->thao->id]);
        $this->assertDatabaseCount('payments', 1);
        $this->assertFalse(app(SheetReview::class)->whereStaffWork(Booking::query())->whereKey($grouped->id)->exists(), 'Nothing left for the owner');

        $this->actingAs($this->nhung)->get(WorkOnBooking::getUrl(['record' => $grouped]))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'finance']))->get('/admin/sheet-review')->assertForbidden();
    }

    public function test_cancelled_booking_needs_no_fee_or_commitment(): void
    {
        $this->import([$this->row(2, ['handle' => 'gone.koc'])]);
        $booking = $this->bookingOf(2);
        $this->actingAs($this->thao);
        Livewire::test(WorkOnBooking::class, ['record' => $booking->getKey()])->fillForm(['cancelled' => true])->callAction('save');
        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertNull($booking->fee);
        $this->assertFalse(app(SheetReview::class)->whereStaffWork(Booking::query())->whereKey($booking->id)->exists());
    }

    public function test_sheet_fee_hints(): void
    {
        $this->assertSame(['fee' => 300000, 'fee_type' => 'batch', 'clips' => 3], array_intersect_key(SheetFeeHint::parse('300/3vid'), array_flip(['fee', 'fee_type', 'clips'])));
        $this->assertSame(['fee' => 250000, 'fee_type' => 'clip', 'clips' => null], array_intersect_key(SheetFeeHint::parse('250k/vid'), array_flip(['fee', 'fee_type', 'clips'])));
        $this->assertSame(['fee' => 1000000, 'fee_type' => null, 'clips' => null], array_intersect_key(SheetFeeHint::parse('1tr'), array_flip(['fee', 'fee_type', 'clips'])));
        $this->assertSame(0, SheetFeeHint::parse('FREECAST')['fee']);
        $this->assertNull(SheetFeeHint::parse('hỏi lại KOC'));
        $this->assertNull(SheetFeeHint::parse(''));
    }
}
