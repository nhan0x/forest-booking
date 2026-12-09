<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SyncSampleSheets;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\SampleSheetSyncRun;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Reporting\Application\DashboardCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;
use ZipArchive;

class SampleSheetSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $tempXlsx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempXlsx = tempnam(sys_get_temp_dir(), 'sample_test_').'.xlsx';
        $this->buildTestWorkbook($this->tempXlsx);
        Config::set('sample_sheets.owner_email', null);
        Config::set('sample_sheets.owner_name', 'Bé Dâu');
        Config::set('sample_sheets.sources', [
            [
                'spreadsheet_id' => 'TEST_SHEET_FOREST',
                'label' => 'Forest Hair · Hàng mẫu',
                'brand' => 'Forest Hair',
                'default_product' => 'Cặp gội xả',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempXlsx)) {
            @unlink($this->tempXlsx);
        }
        parent::tearDown();
    }

    public function test_syncs_only_approved_rows_into_be_dau_and_isolates_from_other_staff(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý Forest']);
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $thuThao = User::factory()->create(['role' => 'staff', 'name' => 'Thu Thảo', 'email' => 'thuthao@forest.local']);

        // Shared KOC already owned by Thu Thảo must NOT be stolen.
        $sharedKoc = Creator::create([
            'name' => 'Mai Má Lúm',
            'tiktok_id' => 'maimalum28',
            'owner_id' => $thuThao->id,
            'created_by' => $thuThao->id,
        ]);

        $sync = app(SyncSampleSheets::class);
        $results = $sync->syncAll(localFiles: ['TEST_SHEET_FOREST' => $this->tempXlsx]);

        $this->assertCount(1, $results);
        $this->assertSame('synced', $results[0]['status']);
        // 3 approved entries: maimalum28 (2 different products) + nangoi3165 (1 product).
        // Unapproved ("Không duyệt hàng mẫu") and Tháng 12 pending row are skipped.
        $this->assertSame(3, $results[0]['stats']['approved_rows']);
        $this->assertSame(3, $results[0]['stats']['bookings_created']);
        $this->assertSame(3, $results[0]['stats']['videos_created']);

        // Ownership & strict isolation checks:
        $this->assertSame(3, Booking::visibleTo($beDau)->count());
        $this->assertSame(3, Booking::visibleTo($manager)->count());
        $this->assertSame(0, Booking::visibleTo($thuThao)->count());

        // Shared KOC retains original owner_id so other staff never lose their KOC,
        // while Bé Dâu still owns and sees all of her Bookings & Videos for it.
        $this->assertSame($thuThao->id, $sharedKoc->fresh()->owner_id);
        $this->assertTrue(Creator::visibleTo($thuThao)->where('tiktok_id', 'maimalum28')->exists());
        $this->assertSame(2, Booking::visibleTo($beDau)->where('creator_id', $sharedKoc->id)->count());

        // Exclusive KOC of Bé Dâu is NOT visible to Thu Thảo, but IS visible to Manager.
        $this->assertTrue(Creator::visibleTo($beDau)->where('tiktok_id', 'nangoi3165')->exists());
        $this->assertTrue(Creator::visibleTo($manager)->where('tiktok_id', 'nangoi3165')->exists());
        $this->assertFalse(Creator::visibleTo($thuThao)->where('tiktok_id', 'nangoi3165')->exists());

        // Dirty Spark Ads garbage ("2,471 mẫu") is stripped cleanly.
        $video = Video::where('video_key', '7710091556400762118')->firstOrFail();
        $this->assertSame('#A3ckcP3cI3eY6A56H7WRFvndPZ4s1VL4jLNfynXQZV+LMI0hlbJQmwa/INMb1hA=', $video->ads_code);
        $this->assertSame('https://www.tiktok.com/@nangoi3165/video/7710091556400762118', $video->url);

        // Structured sheet fields are persisted onto bookings for Bé Dâu's custom UI.
        $nangoiBooking = $video->booking->fresh();
        $this->assertSame('1,9K', $nangoiBooking->sample_followers);
        $this->assertSame('72tr', $nangoiBooking->sample_revenue_30d);
        $this->assertSame('1737318631265699030', $nangoiBooking->sample_product_code);
        $this->assertSame('DẦU GỘI 330ML', $nangoiBooking->sample_requested_item);
        $this->assertSame('Đã hoàn thành', $nangoiBooking->sample_tracking_status);
        $this->assertSame(2, $nangoiBooking->sample_live_count);

        // Second run with unchanged file is skipped via SHA-256 hash.
        $second = $sync->syncAll(localFiles: ['TEST_SHEET_FOREST' => $this->tempXlsx]);
        $this->assertSame('unchanged', $second[0]['status']);
        $this->assertSame(2, SampleSheetSyncRun::count());

        // Force run is idempotent: zero duplicates.
        $forced = $sync->syncAll(force: true, localFiles: ['TEST_SHEET_FOREST' => $this->tempXlsx]);
        $this->assertSame('synced', $forced[0]['status']);
        $this->assertSame(0, $forced[0]['stats']['bookings_created']);
        $this->assertSame(0, $forced[0]['stats']['videos_created']);
        $this->assertSame(3, Booking::count());
        $this->assertSame(3, Video::count());
    }

    public function test_only_be_dau_can_access_sync_page(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $otherStaff = User::factory()->create(['role' => 'staff', 'name' => 'Thu Thảo', 'email' => 'thuthao@forest.local']);

        $this->actingAs($beDau)->get('/admin/sample-sheet-sync')->assertOk();
        $this->actingAs($manager)->get('/admin/sample-sheet-sync')->assertForbidden();
        $this->actingAs($otherStaff)->get('/admin/sample-sheet-sync')->assertForbidden();
    }

    public function test_reassignment_migration_moves_only_sample_data_from_thu_thao_to_be_dau(): void
    {
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $thuThao = User::factory()->create(['role' => 'staff', 'name' => 'Thu Thảo', 'email' => 'thuthao@forest.local']);

        // Pre-existing non-sample KOC & booking owned by Thu Thảo.
        $thaoKoc = Creator::create(['name' => 'KOC Cũ', 'tiktok_id' => 'thao.old', 'owner_id' => $thuThao->id, 'created_by' => $thuThao->id]);
        $thaoBooking = Booking::create([
            'code' => 'FH-OLD-0001',
            'creator_id' => $thaoKoc->id,
            'owner_id' => $thuThao->id,
            'cooperation_month' => '2026-11-01',
            'fee' => 500000,
            'fee_type' => 'batch',
            'promised_clips' => 1,
            'sample_products' => [],
            'sample_status' => 'sent',
            'status' => 'active',
        ]);

        // Sample-sheet data previously synced under Thu Thảo by mistake.
        Config::set('sample_sheets.owner_name', 'Thu Thảo');
        app(SyncSampleSheets::class)->syncAll(localFiles: ['TEST_SHEET_FOREST' => $this->tempXlsx]);

        $this->assertSame(4, Booking::where('owner_id', $thuThao->id)->count());
        $this->assertSame(0, Booking::where('owner_id', $beDau->id)->count());

        // Run the data-repair migration.
        $migration = require database_path('migrations/2026_12_01_000002_reassign_sample_sheets_owner_to_be_dau.php');
        $migration->up();

        // Thu Thảo keeps ONLY her pre-existing booking & KOC; all 3 sample bookings & KOCs move to Bé Dâu.
        $this->assertSame(1, Booking::where('owner_id', $thuThao->id)->count());
        $this->assertSame($thuThao->id, $thaoBooking->fresh()->owner_id);
        $this->assertSame($thuThao->id, $thaoKoc->fresh()->owner_id);
        $this->assertSame(3, Booking::where('owner_id', $beDau->id)->count());
        $this->assertSame($beDau->id, Creator::where('tiktok_id', 'nangoi3165')->firstOrFail()->owner_id);
        $this->assertSame(0, SampleSheetSyncRun::where('owner_id', '!=', $beDau->id)->count());
    }

    public function test_dashboard_cache_remembers_and_flushes_on_mutation(): void
    {
        Config::set('sample_sheets.dashboard_cache_ttl', 300);
        $calls = 0;

        $first = DashboardCache::remember('test-scope', function () use (&$calls): int {
            $calls++;

            return 42;
        });
        $second = DashboardCache::remember('test-scope', function () use (&$calls): int {
            $calls++;

            return 99;
        });

        $this->assertSame(42, $first);
        $this->assertSame(42, $second);
        $this->assertSame(1, $calls);

        DashboardCache::flush();

        $third = DashboardCache::remember('test-scope', function () use (&$calls): int {
            $calls++;

            return 99;
        });
        $this->assertSame(99, $third);
        $this->assertSame(2, $calls);
    }

    public function test_syncs_di_ngoai_tab_and_tracking_only_rows(): void
    {
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $extraPath = tempnam(sys_get_temp_dir(), 'sample_extra_').'.xlsx';

        try {
            $zip = new ZipArchive;
            $zip->open($extraPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('xl/workbook.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="Tháng 12" sheetId="1" r:id="rId1"/>
    <sheet name="ĐI NGOÀI " sheetId="2" r:id="rId2"/>
    <sheet name="Tracking" sheetId="3" r:id="rId3"/>
  </sheets>
</workbook>
XML);
            $zip->addFromString('xl/_rels/workbook.xml.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/>
</Relationships>
XML);
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->makeSheetXml([
                ['STT', 'Tài khoản', 'Người theo dõi', 'Doanh thu 30 ngày gần nhất (đ)', 'Link tài khoản', 'TRẠNG THÁI', 'ID SẢN PHẨM', 'TÊN SẢN PHẨM', 'SỐ LƯỢNG KOC YÊU CẦU'],
                ['1', 'dec.koc', '10K', '50tr', 'https://www.tiktok.com/@dec.koc', 'Duyệt hàng mẫu', '1737318631265699030', 'Gội Xả Gừng Bưởi', 'COMBO GỘI XẢ 100ML'],
            ]));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->makeSheetXml([
                ['STT', 'Tài khoản', 'Người theo dõi', 'Doanh thu 30 ngày gần nhất (đ)', 'Link tài khoản', 'TRẠNG THÁI', 'ID SẢN PHẨM', 'TÊN SẢN PHẨM', 'SỐ LƯỢNG KOC YÊU CẦU'],
                ['1', 'thanhthuongnang', '5K', '20tr', 'https://www.tiktok.com/@thanhthuongnang', 'Duyệt hàng mẫu', '1729633393767450838', 'Dầu Ủ Rosemary Mint', 'Ủ 30ml'],
            ]));
            $zip->addFromString('xl/worksheets/sheet3.xml', $this->makeSheetXml([
                ['STT', 'Tài khoản', 'Trạng thái', 'LINK VIDEO', 'SỐ LƯỢNG VIDEO', 'SỐ LƯỢNG LIVE', 'MÃ SẢN PHẨM', 'MÃ SPARK ADS'],
                ['1', 'thanhthuongnang', '', '', '0', '0', '1729633393767450838', ''],
                ['2', 'tracking.only', 'Đã hoàn thành', 'https://www.tiktok.com/@tracking.only/video/7712440779829988699', '1', '0', '1737318631265699030', ''],
            ]));
            $zip->close();

            // Pre-existing stale synced booking not in Tracking should be pruned cleanly.
            $staleKoc = Creator::create(['name' => 'dec.koc', 'tiktok_id' => 'dec.koc', 'owner_id' => $beDau->id]);
            Booking::create([
                'code' => 'SM-202612-9999',
                'external_key' => 'sample:TEST_SHEET_FORES:2026-12:dec.koc:1737318631265699030',
                'creator_id' => $staleKoc->id,
                'owner_id' => $beDau->id,
                'cooperation_month' => '2026-12-01',
                'fee' => 0,
                'fee_type' => 'batch',
                'promised_clips' => 1,
                'sample_products' => [],
                'sample_status' => 'sent',
                'status' => 'active',
            ]);

            $results = app(SyncSampleSheets::class)->syncAll(localFiles: ['TEST_SHEET_FOREST' => $extraPath]);
            $this->assertSame('synced', $results[0]['status']);
            $this->assertSame(2, $results[0]['stats']['bookings_created']);
            $this->assertSame(1, $results[0]['stats']['bookings_pruned']);
            $this->assertFalse(Booking::where('code', 'SM-202612-9999')->exists());
            $this->assertTrue(Booking::visibleTo($beDau)->whereHas('creator', fn ($q) => $q->where('tiktok_id', 'thanhthuongnang'))->exists());
            $this->assertTrue(Booking::visibleTo($beDau)->whereHas('creator', fn ($q) => $q->where('tiktok_id', 'tracking.only'))->exists());
            $this->assertTrue(Video::where('video_key', '7712440779829988699')->exists());
        } finally {
            @unlink($extraPath);
        }
    }

    private function buildTestWorkbook(string $path): void
    {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString('xl/workbook.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="Tháng 11" sheetId="1" r:id="rId1"/>
    <sheet name="Tháng 12" sheetId="2" r:id="rId2"/>
    <sheet name="Tracking" sheetId="3" r:id="rId3"/>
  </sheets>
</workbook>
XML);

        $zip->addFromString('xl/_rels/workbook.xml.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/>
</Relationships>
XML);

        $zip->addFromString('xl/worksheets/sheet1.xml', $this->makeSheetXml([
            ['Số lượng KOC đã duyệt', '', '3'],
            ['STT', 'Tài khoản', 'Người theo dõi', 'Doanh thu 30 ngày gần nhất (đ)', 'Link tài khoản', 'TRẠNG THÁI', 'ID SẢN PHẨM', 'TÊN SẢN PHẨM', 'SỐ LƯỢNG KOC YÊU CẦU'],
            ['18/11', "maimalum28\n", '508K', '10 tỉ', 'https://www.tiktok.com/@maimalum28', 'Duyệt hàng mẫu', '1737318631265699030', 'Gội Xả Gừng Bưởi', 'COMBO 100ML'],
            ['18/11', 'maimalum28', '508K', '10 tỉ', 'https://www.tiktok.com/@maimalum28', 'Duyệt hàng mẫu', '1729633393767450838', 'Dầu Ủ Rosemary Mint', 'Ủ 30ml'],
            ['19/11', 'nangoi3165', '1,9K', '72tr', 'https://www.tiktok.com/@nangoi3165', 'Duyệt hàng mẫu', '1737318631265699030', 'Gội Xả Gừng Bưởi', 'DẦU GỘI 330ML'],
            ['19/11', 'rejected_koc', '1K', '1tr', 'https://www.tiktok.com/@rejected_koc', 'Không duyệt hàng mẫu', '1737318631265699030', 'Gội Xả Gừng Bưởi', 'COMBO 100ML'],
        ]));

        $zip->addFromString('xl/worksheets/sheet2.xml', $this->makeSheetXml([
            ['STT', 'Tài khoản', 'Người theo dõi', 'Doanh thu 30 ngày gần nhất (đ)', 'Link tài khoản', 'TRẠNG THÁI', 'ID SẢN PHẨM', 'TÊN SẢN PHẨM'],
            ['1', 'pending_dec_koc', '10K', '50tr', 'https://www.tiktok.com/@pending_dec_koc', '', '1737318631265699030', 'Gội Xả Gừng Bưởi'],
        ]));

        $zip->addFromString('xl/worksheets/sheet3.xml', $this->makeSheetXml([
            ['STT', 'Tài khoản', 'Trạng thái', 'LINK VIDEO', 'SỐ LƯỢNG VIDEO', 'SỐ LƯỢNG LIVE', 'MÃ SẢN PHẨM', 'MÃ SPARK ADS'],
            ['1', 'maimalum28', 'Đã hoàn thành', 'https://www.tiktok.com/@maimalum28/video/7712440779829988609?shop_region=VN  https://www.tiktok.com/@/video/7711706652805745927?shop_region=VN', '2', '#REF!', '1737318631265699030', ''],
            ['2', 'maimalum28', '', '', '0', '#REF!', '1729633393767450838', ''],
            ['3', 'nangoi3165', 'Đã hoàn thành', 'https://www.tiktok.com/@/video/7710091556400762118?shop_region=VN', '1', '2', '1737318631265699030', '#A3ckcP3cI3eY6A56H7WRFvndPZ4s1VL4jLNfynXQZV+LMI0hlbJQmwa/INMb1hA=2,471 mẫu'],
            ['', '', '', '', '147', '#REF!', '', ''],
        ]));

        $zip->close();
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function makeSheetXml(array $rows): string
    {
        $cols = range('A', 'Z');
        $body = '';
        foreach ($rows as $rIdx => $row) {
            $rNum = $rIdx + 1;
            $body .= "<row r=\"{$rNum}\">";
            foreach ($row as $cIdx => $val) {
                if ($val === '') {
                    continue;
                }
                $ref = $cols[$cIdx].$rNum;
                $escaped = htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $body .= "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
            $body .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .$body
            .'</sheetData></worksheet>';
    }
}
