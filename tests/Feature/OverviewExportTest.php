<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Reporting\Application\OverviewExport;
use App\Modules\Reporting\Presentation\Filament\Pages\Overview;
use App\Shared\Export\XlsxWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class OverviewExportTest extends TestCase
{
    use RefreshDatabase;

    private const ADS_CODE = '#zu5rArbBOb8ISogHIAXf0p3x+jUp/LUAiiySPZ9sXVApPSZ+r2ceoZAIRpJeRpk=';

    private User $manager;

    private User $ngan;

    private User $an;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $this->ngan = User::factory()->create(['role' => 'staff', 'name' => 'Phan Thu Ngân']);
        $this->an = User::factory()->create(['role' => 'staff', 'name' => 'An']);
    }

    private function booking(User $owner, string $handle, string $month, array $overrides = []): Booking
    {
        $creator = Creator::create(['name' => 'KOC '.$handle, 'tiktok_id' => $handle]);

        return Booking::create([...['code' => 'FH-'.$handle, 'creator_id' => $creator->id, 'owner_id' => $owner->id, 'cooperation_month' => $month.'-01',
            'fee' => 300000, 'fee_type' => 'clip', 'promised_clips' => 2, 'sample_products' => [], 'sample_status' => 'pending', 'status' => 'active'], ...$overrides]);
    }

    private function video(Booking $booking, string $id, ?string $publishedAt, ?string $adsCode): void
    {
        DB::table('videos')->insert(['booking_id' => $booking->id, 'video_key' => $id, 'url' => 'https://www.tiktok.com/@x/video/'.$id, 'published_at' => $publishedAt, 'ads_code' => $adsCode, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_video_sheet_lists_every_video_with_its_full_ads_code(): void
    {
        $this->video($this->booking($this->an, 'old', '2026-10'), '111', '2026-10-05', self::ADS_CODE);
        $this->video($this->booking($this->ngan, 'new', '2026-12'), '222', '2026-12-03', null);

        [$videos] = app(OverviewExport::class)->sheets($this->manager, '2026-12', $this->ngan->id);

        $this->assertSame('Video + mã ads', $videos['name']);
        $this->assertSame(['STT', 'Tên KOC', 'ID TikTok', 'Mã ads', 'Link video'], array_slice($videos['headers'], 0, 5));
        // Newest first, not narrowed by the month or staff member picked on the page.
        $this->assertSame([[1, 'KOC new', '@new', '', 'https://www.tiktok.com/@x/video/222'], [2, 'KOC old', '@old', self::ADS_CODE, 'https://www.tiktok.com/@x/video/111']],
            array_map(fn (array $row) => array_slice($row, 0, 5), $videos['rows']));
    }

    public function test_booking_sheet_follows_the_month_and_staff_member(): void
    {
        $product = Product::create(['brand' => 'Forest', 'name' => 'Dầu ủ thử nghiệm']);
        $this->booking($this->ngan, 'dec.first', '2026-12', ['sample_products' => [$product->id], 'sample_status' => 'sent', 'sent_at' => '2026-11-20', 'notes' => 'Ghi chú thử']);
        $this->booking($this->ngan, 'dec.unknown', '2026-12', ['fee' => null, 'fee_type' => 'unknown']);
        $this->booking($this->ngan, 'nov', '2026-11');
        $this->booking($this->ngan, 'jan', '2027-01');
        $this->booking($this->an, 'dec.an', '2026-12');
        $export = app(OverviewExport::class);

        $sheet = $export->sheets($this->manager, '2026-12', $this->ngan->id)[1];

        $this->assertSame('Booking T12-2026', $sheet['name']);
        $this->assertSame(['FH-dec.first', 'FH-dec.unknown'], array_column($sheet['rows'], 1));
        $first = array_combine($sheet['headers'], $sheet['rows'][0]);
        $this->assertSame('Phan Thu Ngân', $first['Phụ trách']);
        $this->assertSame('Dầu ủ thử nghiệm', $first['Sản phẩm gửi mẫu']);
        $this->assertSame(300000, $first['Phí thỏa thuận (đ)']);
        $this->assertSame('Mỗi clip', $first['Phí tính theo']);
        $this->assertSame(2, $first['Số clip hẹn']);
        $this->assertSame(0, $first['Số clip đã đăng']);
        $this->assertSame('20/11/2026', $first['Ngày gửi mẫu']);
        $this->assertSame('Ghi chú thử', $first['Ghi chú']);
        $unknown = array_combine($sheet['headers'], $sheet['rows'][1]);
        $this->assertNull($unknown['Phí thỏa thuận (đ)']);
        $this->assertNull($unknown['Còn thiếu (đ)']);

        // "Whole team" keeps every staff member, grouped by name.
        $this->assertSame(['FH-dec.an', 'FH-dec.first', 'FH-dec.unknown'], array_column($export->sheets($this->manager, '2026-12')[1]['rows'], 1));
    }

    public function test_written_file_has_both_sheets_and_keeps_the_ads_code_whole(): void
    {
        $this->video($this->booking($this->ngan, 'file', '2026-12'), '333', '2026-12-01', self::ADS_CODE);
        $path = tempnam(sys_get_temp_dir(), 'test');

        XlsxWriter::writeSheets($path, app(OverviewExport::class)->sheets($this->manager, '2026-12', $this->ngan->id));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
        $parts = [];
        foreach (['[Content_Types].xml', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'] as $part) {
            $parts[$part] = $zip->getFromName($part);
            $this->assertNotFalse(simplexml_load_string((string) $parts[$part]), $part.' is not valid XML');
        }
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('name="Video + mã ads"', $parts['xl/workbook.xml']);
        $this->assertStringContainsString('name="Booking T12-2026"', $parts['xl/workbook.xml']);
        $this->assertStringContainsString('>'.self::ADS_CODE.'<', $parts['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('>FH-file<', $parts['xl/worksheets/sheet2.xml']);
    }

    public function test_manager_downloads_the_file_from_the_overview_button(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(Overview::class)->assertActionVisible('export')
            ->set('month', '2026-12')->set('owner', (string) $this->ngan->id)
            ->callAction('export')
            ->assertFileDownloaded('forest-video-booking-2026-12-phan-thu-ngan.xlsx');
    }

    public function test_only_managers_can_open_the_page_that_exports(): void
    {
        foreach (['staff', 'finance'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            Livewire::test(Overview::class)->assertForbidden();
        }
    }
}
