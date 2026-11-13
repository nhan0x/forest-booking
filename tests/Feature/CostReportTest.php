<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Reporting\Application\CostReport;
use App\Modules\Reporting\Infrastructure\Persistence\MetricImport;
use App\Modules\Reporting\Infrastructure\Persistence\VideoMetric;
use App\Modules\Reporting\Presentation\Filament\Pages\CostReportPage;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CostReportTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->booking = Booking::where('code', 'FH-2611-0001')->with('videos')->firstOrFail();
        $import = MetricImport::create(['period_start' => '2026-11-01', 'period_end' => '2026-11-13', 'file_name' => 'x.xlsx', 'file_sha256' => 'x']);
        foreach ($this->booking->videos as $video) {
            VideoMetric::create(['metric_import_id' => $import->id, 'video_key' => $video->video_key, 'video_id' => $video->id, 'url' => $video->url, 'gmv' => 600000, 'items_sold' => 4]);
        }
    }

    public function test_koc_row_adds_up_cost_gmv_and_roas(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $report = app(CostReport::class)->build($manager, '2026-11', '2026-11', null, 'koc');
        $row = $report['rows']->firstWhere('label', '@'.$this->booking->creator->tiktok_id.' · '.$this->booking->creator->name);
        $clips = $this->booking->videos->count();
        $this->assertSame($this->booking->due, $row['cost']);
        $this->assertSame(600000 * $clips, $row['gmv']);
        $this->assertSame(round(600000 * $clips / $this->booking->due, 2), $row['roas']);
        $this->assertSame((int) round($this->booking->due / (4 * $clips)), $row['cost_per_item']);
        $this->assertSame($report['rows']->sum('gmv'), $report['total']['gmv']);
    }

    public function test_product_view_splits_fee_and_staff_only_see_their_own(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $byProduct = app(CostReport::class)->build($manager, '2026-11', '2026-11', null, 'product');
        $byKoc = app(CostReport::class)->build($manager, '2026-11', '2026-11', null, 'koc');
        $this->assertEqualsWithDelta($byKoc['total']['cost'], $byProduct['total']['cost'], 10);

        $other = User::where('role', 'staff')->whereKeyNot($this->booking->owner_id)->firstOrFail();
        $this->assertSame(0, app(CostReport::class)->build($other, '2026-11', '2026-11', null, 'koc')['rows']->where('gmv', '>', 0)->count());
    }

    public function test_page_renders_and_exports(): void
    {
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        $this->get('/admin/cost-report')->assertOk()->assertSee('ROAS');
        Livewire::test(CostReportPage::class)->set('groupBy', 'owner')->callAction('export')->assertFileDownloaded();
    }
}
