<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Reporting\Application\AdminDashboard;
use App\Modules\Reporting\Application\DashboardCache;
use App\Modules\Reporting\Presentation\Filament\Pages\Overview;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $this->staff = User::factory()->create(['role' => 'staff', 'name' => 'Thu An']);
    }

    private function booking(string $handle, string $month, array $overrides = []): Booking
    {
        $creator = Creator::firstOrCreate(['tiktok_id' => $handle], ['name' => 'KOC '.$handle]);

        return Booking::create([...['code' => 'FH-'.$handle.'-'.$month, 'creator_id' => $creator->id, 'owner_id' => $this->staff->id, 'cooperation_month' => $month.'-01',
            'fee' => 300000, 'fee_type' => 'batch', 'promised_clips' => 2, 'sample_products' => [], 'sample_status' => 'pending', 'status' => 'active'], ...$overrides]);
    }

    private function clips(Booking $booking, int $count, string $date): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('videos')->insert(['booking_id' => $booking->id, 'video_key' => $booking->id.'-'.$i.'-'.$date, 'url' => 'https://www.tiktok.com/@x/video/'.$booking->id.$i.str_replace('-', '', $date), 'published_at' => $date, 'created_at' => now(), 'updated_at' => now()]);
        }
        $booking->load('videos', 'payments')->refreshStage();
    }

    public function test_actions_month_comparison_pipeline_and_top_koc(): void
    {
        $month = today()->format('Y-m');
        $last = today()->subMonthNoOverflow()->format('Y-m');
        $this->booking('old.one', $last);
        $busy = $this->booking('busy.koc', $month);
        $this->clips($busy, 2, today()->toDateString());
        $quiet = $this->booking('quiet.koc', $month, ['sample_status' => 'sent', 'sent_at' => today()->subDays(9), 'air_deadline' => today()->subDay()]);
        $this->booking('nofee.koc', $month, ['fee' => null]);
        DB::table('videos')->where('booking_id', $busy->id)->limit(1)->update([
            'ads_code' => '#OVERDUECODE123456789012345=',
            'ads_code_added_at' => now()->subDays(8),
            'payment_due_at' => today()->subDay()->toDateString(),
        ]);

        $d = app(AdminDashboard::class)->build($this->manager, $month);
        $actions = collect($d['actions'])->keyBy('key');
        $this->assertSame(1, $actions['payment_overdue']['count']);
        $this->assertSame(300000, $actions['payment_overdue']['amount']);
        $this->assertSame(1, $actions['overdue']['count']);
        $this->assertSame(1, $actions['unknown_fee']['count']);
        $this->assertSame(['now' => 3, 'before' => 1], $d['kpis']['bookings']);
        $this->assertSame(['now' => 2, 'before' => 0], $d['kpis']['clips']);
        $this->assertSame(3, collect($d['pipeline'])->sum('count'));
        $this->assertSame('busy.koc', $d['topKoc'][0]['handle']);
        $this->assertSame(600000, $d['money']['balance']);
        $this->assertSame(1, $d['money']['unknown']);
    }

    public function test_dashboard_page_shows_sections_and_links_to_act(): void
    {
        $month = today()->format('Y-m');
        $b = $this->booking('page.koc', $month);
        $this->clips($b, 1, today()->toDateString());
        $this->actingAs($this->manager);

        Livewire::test(Overview::class)
            ->assertSee('Chào Quản lý')
            ->assertSee('Cần xử lý')->assertSee('Quá hạn thanh toán')->assertSee('Quá hạn air')
            ->assertSee('Đợt hợp tác mới')->assertSee('▲ 1 so với tháng trước (0)')
            ->assertSee('Các đợt tháng '.today()->format('m/Y').' đang ở đâu')
            ->assertSee('KOC đăng nhiều nhất tháng')->assertSee('@page.koc')
            ->assertSee('Hiệu quả từng nhân viên')
            ->assertSee('/admin/bookings?tab=overdue', false);
    }

    public function test_viewing_one_person_shows_a_clear_way_back_to_the_whole_team(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(Overview::class)->assertDontSee('Quay lại xem cả đội')
            ->call('$set', 'owner', (string) $this->staff->id)
            ->assertSee('Đang xem trang riêng của')->assertSee('Thu An')->assertSee('Quay lại xem cả đội')
            ->call('$set', 'owner', '')->assertDontSee('Quay lại xem cả đội');
    }

    public function test_dashboard_payload_is_lightweight_and_redis_serializable(): void
    {
        $month = today()->format('Y-m');
        $day = today()->toDateString();
        $b = $this->booking('redis.koc', $month);
        $this->clips($b, 1, $day);

        $payload = app(AdminDashboard::class)->build($this->manager, $month, null, $day);

        $this->assertArrayNotHasKey('bookings', $payload['report']);
        $this->assertArrayNotHasKey('videos', $payload['report']);
        $this->assertArrayNotHasKey('reminders', $payload['report']);

        // Simulate Laravel 13 Redis cache unserialization (allowed_classes => false).
        $cacheKey = 'forest:dashboard:v3:'.DashboardCache::version().':'.implode(':', [
            'admin', $this->manager->id, $this->manager->role, $month, 'all', $day, $day,
        ]);
        $rawCached = Cache::get($cacheKey);
        $this->assertIsArray($rawCached);
        $roundTripped = unserialize(serialize($rawCached), ['allowed_classes' => false]);
        Cache::put($cacheKey, $roundTripped, 300);

        $this->actingAs($this->manager);
        Livewire::test(Overview::class)
            ->assertSee('Chào Quản lý')
            ->callAction('export')
            ->assertFileDownloaded('forest-video-booking-'.$month.'.xlsx');
    }
}
