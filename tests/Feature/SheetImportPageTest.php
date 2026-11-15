<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SyncBookingSheet;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Booking\Infrastructure\Spreadsheet\BookingWorkbookReader;
use App\Modules\Booking\Presentation\Filament\Pages\SheetImportPage;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class SheetImportPageTest extends TestCase
{
    use RefreshDatabase;

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private User $manager;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $this->staff = User::factory()->create(['role' => 'staff', 'name' => 'Minh Ngân']);
        $this->app->instance(BookingWorkbookReader::class, new class extends BookingWorkbookReader
        {
            public function read(string $path, ?string $tabs = null, ?string $yearOf = null): array
            {
                if (! is_file($path)) {
                    throw new RuntimeException('missing file');
                }
                $row = ['sheet' => 'KOC T10 CỦA NGÂN', 'row' => 2, 'anchor' => 2, 'owner' => 'Ngân', 'month' => 10, 'handle' => 'example.koc', 'name' => 'KOC', 'contact' => 'Nguồn', 'fee' => 300000, 'fee_type' => 'batch', 'source_fee' => '300', 'source_payment' => '', 'status' => 'AIR VIDEO', 'product' => '', 'url' => 'https://www.tiktok.com/@example.koc/video/12345', 'published_at' => null, 'ads_code' => '', 'raw' => ['C' => 'example.koc'], 'resolved' => ['C' => 'example.koc'], 'headers' => ['C' => 'ID'], 'issues' => []];

                return ['spreadsheet_id' => 'test-id', 'sha256' => str_repeat('b', 64), 'rows' => [$row, [...$row, 'row' => 3, 'anchor' => 3, 'owner' => '', 'raw' => ['C' => 'other']]]];
            }
        });
    }

    private function upload(): UploadedFile
    {
        return UploadedFile::fake()->create('BOOKING FOREST HAIR.xlsx', 50, self::XLSX);
    }

    public function test_only_managers_can_open_the_page(): void
    {
        $this->actingAs($this->manager)->get('/admin/sheet-import')->assertOk()->assertSee('Nhập từ Google Sheet');
        $this->actingAs($this->staff)->get('/admin/sheet-import')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'finance']))->get('/admin/sheet-import')->assertForbidden();
    }

    public function test_sheet_aliases_map_to_the_staff_account(): void
    {
        $this->assertSame($this->staff->id, app(SyncBookingSheet::class)->staffOwners()['Ngân']);
    }

    public function test_preview_saves_nothing_then_import_saves_and_deletes_the_file(): void
    {
        $this->actingAs($this->manager);
        $page = Livewire::test(SheetImportPage::class)
            ->callAction('upload', ['file' => $this->upload(), 'year' => 2026])
            ->assertHasNoActionErrors()
            ->assertSee('Kết quả kiểm tra')
            ->assertSee('Bỏ qua 1 dòng của "(chưa ghi phụ trách)"', false);
        $this->assertSame(1, $page->get('preview')['stats']['source_rows']);
        $this->assertDatabaseCount('booking_source_rows', 0);
        $file = $page->get('pendingFile');
        Storage::disk('local')->assertExists($file);

        $page->callAction('import')->assertSee('Đã nhập xong');
        $this->assertDatabaseHas('booking_source_rows', ['owner_id' => $this->staff->id, 'cooperation_month' => '2026-10-01']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'import', 'actor_id' => $this->manager->id]);
        Storage::disk('local')->assertMissing($file);
        $this->assertNull($page->get('pendingFile'));

        $again = Livewire::test(SheetImportPage::class)->callAction('upload', ['file' => $this->upload(), 'year' => 2026]);
        $this->assertSame(1, $again->get('preview')['stats']['skipped']);
        $this->assertSame(1, BookingSourceRow::count());
    }

    public function test_cancel_deletes_the_uploaded_file(): void
    {
        $this->actingAs($this->manager);
        $page = Livewire::test(SheetImportPage::class)->callAction('upload', ['file' => $this->upload(), 'year' => 2026]);
        $file = $page->get('pendingFile');
        $page->callAction('cancel');
        Storage::disk('local')->assertMissing($file);
        $this->assertNull($page->get('preview'));
    }

    public function test_pending_file_cannot_be_pointed_elsewhere_from_the_browser(): void
    {
        $this->actingAs($this->manager);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(SheetImportPage::class)->set('pendingFile', '../.env');
    }
}
