<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Reporting\Application\ImportVideoMetrics;
use App\Modules\Reporting\Infrastructure\Persistence\VideoMetric;
use App\Modules\Reporting\Presentation\Filament\Resources\VideoMetricResource\Pages\ListVideoMetrics;
use App\Shared\Export\XlsxWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class VideoMetricImportTest extends TestCase
{
    use RefreshDatabase;

    private Video $booked;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->booked = Video::where('video_key', 'not like', 'DEMO-%')->first() ?? Video::firstOrFail();
        $this->booked->update(['video_key' => '7600000000000000001', 'url' => 'https://www.tiktok.com/@booked/video/7600000000000000001']);
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
    }

    private function file(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gmv').'.xlsx';
        XlsxWriter::write($path, 'VIDEO ĐANG RA ĐƠN', ['Tiêu đề video', 'Link video', 'Tên nhà sáng tạo', 'GMV đến từ video liên kết', 'Số món bán ra qua liên kết'], [
            [null, null, null, 'GMV đến từ khách hàng đã nhấp vào link', '99.0'],
            ['Clip đã book', 'https://www.tiktok.com/@booked/video/7600000000000000001?lang=vi', 'booked', '2.710.068₫', '122.0'],
            ['Clip tự phát', 'https://www.tiktok.com/@stranger/video/7600000000000000002', 'stranger', '827.579₫', '91'],
            ['Trùng', 'https://www.tiktok.com/@stranger/video/7600000000000000002', 'stranger', '1₫', '1'],
        ]);

        return $path;
    }

    public function test_import_matches_booked_clips_parses_money_and_keeps_unbooked_sellers(): void
    {
        $stats = app(ImportVideoMetrics::class)->handle($this->file(), 'gmv.xlsx', '2026-11-01', '2026-11-13');
        $this->assertSame(['rows' => 2, 'matched' => 1, 'unmatched' => 1, 'skipped' => 1, 'duplicates' => 1, 'gmv' => 3537647, 'replaced' => false], $stats);
        $this->assertDatabaseHas('video_metrics', ['video_key' => '7600000000000000001', 'video_id' => $this->booked->id, 'gmv' => 2710068, 'items_sold' => 122]);
        $this->assertDatabaseHas('video_metrics', ['video_key' => '7600000000000000002', 'video_id' => null, 'creator_handle' => 'stranger']);
    }

    public function test_overlapping_period_is_refused_and_same_period_replaces(): void
    {
        app(ImportVideoMetrics::class)->handle($this->file(), 'gmv.xlsx', '2026-11-01', '2026-11-13');
        try {
            app(ImportVideoMetrics::class)->handle($this->file(), 'gmv.xlsx', '2026-11-10', '2026-11-13');
            $this->fail('Overlap must be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('chồng lên', $e->errors()['data.period_start'][0]);
        }
        $this->assertTrue(app(ImportVideoMetrics::class)->handle($this->file(), 'gmv.xlsx', '2026-11-01', '2026-11-13')['replaced']);
        $this->assertSame(2, VideoMetric::count());
    }

    public function test_money_parsing(): void
    {
        $this->assertSame(2710068, ImportVideoMetrics::money('2.710.068₫'));
        $this->assertSame(1500, ImportVideoMetrics::money('1.500'));
        $this->assertSame(2710068, ImportVideoMetrics::money('2,710,068'));
        $this->assertSame(2710068, ImportVideoMetrics::money('2710068.0'));
        $this->assertSame(0, ImportVideoMetrics::money(''));
    }

    public function test_staff_only_see_sales_of_their_own_clips(): void
    {
        app(ImportVideoMetrics::class)->handle($this->file(), 'gmv.xlsx', '2026-11-01', '2026-11-13');
        $owner = $this->booked->booking->owner;
        $other = User::where('role', 'staff')->whereKeyNot($owner->id)->firstOrFail();
        foreach ([[$owner, 1], [$other, 0]] as [$user, $count]) {
            $this->flushSession();
            $this->actingAs($user);
            Livewire::test(ListVideoMetrics::class)->assertCountTableRecords($count);
        }
    }
}
