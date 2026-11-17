<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Reporting\Application\AdminDashboard;
use App\Modules\Reporting\Presentation\Filament\Pages\Overview;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            DB::table('videos')->insert(['booking_id' => $booking->id, 'video_key' => $booking->id.'-'.$i.'-'.$date, 'url' => 'https://www.tiktok.com/@x/video/'.$booking->id.$i.str_replace('-', '', $date), 'published_at' => $date, 'clip_fee' => $booking->fee_type === 'clip' ? $booking->fee : null, 'created_at' => now(), 'updated_at' => now()]);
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
        DB::table('payment_requests')->insert(['booking_id' => $busy->id, 'requested_by' => $this->staff->id, 'amount' => 300000, 'payee' => 'KOC', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $d = app(AdminDashboard::class)->build($this->manager, $month);
        $actions = collect($d['actions'])->keyBy('key');
        $this->assertSame(1, $actions['approve']['count']);
        $this->assertSame(300000, $actions['approve']['amount']);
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
            ->assertSee('Cần xử lý')->assertSee('Đề xuất chi chờ duyệt')->assertSee('Quá hạn air')
            ->assertSee('so với cùng kỳ tháng trước')->assertSee('Đợt chốt mới')->assertSee('Tăng 1')->assertSee('Kiểu B · bảng so sánh')
            ->assertSee('Các đợt tháng '.today()->format('m/Y').' đang ở đâu')
            ->assertSee('KOC đăng nhiều nhất tháng')->assertSee('@page.koc')
            ->assertSee('Hiệu quả từng nhân viên')
            ->assertSee('/admin/bookings?tab=overdue', false)
            ->call('$set', 'variant', 'a')->assertSee('Đợt hợp tác mới')->assertSee('▲ 1 so với tháng trước (0)');
    }

    public function test_same_period_compares_equal_days_of_last_month(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(10, 0));
        $now = $this->booking('now.koc', '2026-11');
        $this->clips($now, 3, '2026-11-10');
        $early = $this->booking('early.koc', '2026-10');
        $early->forceFill(['created_at' => '2026-10-05 09:00:00'])->saveQuietly();
        $this->clips($early, 2, '2026-10-12');
        $late = $this->booking('late.koc', '2026-10');
        $late->forceFill(['created_at' => '2026-10-25 09:00:00'])->saveQuietly();
        $this->clips($late, 4, '2026-10-28');

        $c = app(AdminDashboard::class)->build($this->manager, '2026-11')['compare'];
        $this->assertSame(['2026-11-01', '2026-11-17'], [$c['now']['from']->toDateString(), $c['now']['to']->toDateString()]);
        $this->assertSame(['2026-10-01', '2026-10-17'], [$c['before']['from']->toDateString(), $c['before']['to']->toDateString()]);
        $rows = collect($c['rows'])->keyBy('key');
        $this->assertSame([1, 1], [$rows['bookings']['now'], $rows['bookings']['before']], 'Only bookings created by the 17th count');
        $this->assertSame([3, 2], [$rows['clips']['now'], $rows['clips']['before']], 'Clips after 17/10 are left out');
        $this->assertSame([1, 1], [$rows['koc']['now'], $rows['koc']['before']]);

        $past = app(AdminDashboard::class)->build($this->manager, '2026-10')['compare'];
        $this->assertSame(['2026-10-31', '2026-09-30'], [$past['now']['to']->toDateString(), $past['before']['to']->toDateString()], 'A finished month compares whole months');
    }

    public function test_debt_counts_every_running_booking_and_what_per_clip_bookings_will_add(): void
    {
        $this->booking('sept.batch', today()->subMonthsNoOverflow(2)->format('Y-m'), ['fee' => 150000]);
        $perClip = $this->booking('clip.koc', today()->format('Y-m'), ['fee' => 100000, 'fee_type' => 'clip', 'promised_clips' => 3]);
        $this->clips($perClip, 1, today()->toDateString());
        $this->booking('free.koc', today()->format('Y-m'), ['fee' => 0]);
        $this->booking('nofee.koc', today()->format('Y-m'), ['fee' => null]);

        $d = app(AdminDashboard::class)->build($this->manager, today()->format('Y-m'));
        $this->assertSame(['owed' => 250000, 'upcoming' => 200000, 'unknown' => 1, 'bookings' => 4], $d['debt'], 'Batch 150k + 1 clip of 100k now; 2 more clips later');
        $this->assertSame(100000, $d['money']['balance'], 'This month alone');
        $row = collect($d['today']['rows'])->firstWhere('name', 'Thu An');
        $this->assertSame([250000, 200000], [$row['owed'], $row['upcoming']]);

        $this->actingAs($this->manager);
        Livewire::test(Overview::class)->assertSee('Công nợ KOC')->assertSee('Đang nợ KOC')->assertSee('250.000đ')->assertSee('+200.000đ')->assertSee('450.000đ')
            ->assertSee('Riêng các đợt tháng '.today()->format('m/Y'))
            ->call('$set', 'variant', 'a')->assertSee('Công nợ KOC')->assertSee('450.000đ');
    }

    public function test_layout_switch_is_never_shown_in_production(): void
    {
        $this->assertTrue(Overview::canCompareLayouts());
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(Overview::canCompareLayouts());
    }

    public function test_viewing_one_person_shows_a_clear_way_back_to_the_whole_team(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(Overview::class)->assertDontSee('Quay lại xem cả đội')
            ->call('$set', 'owner', (string) $this->staff->id)
            ->assertSee('Đang xem trang riêng của')->assertSee('Thu An')->assertSee('Quay lại xem cả đội')
            ->call('$set', 'owner', '')->assertDontSee('Quay lại xem cả đội');
    }
}
