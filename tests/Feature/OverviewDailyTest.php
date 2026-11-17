<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Reporting\Application\BookingOverview;
use App\Modules\Reporting\Presentation\Filament\Pages\Overview;
use App\Shared\Money;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class OverviewDailyTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $an;

    private User $binh;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $this->an = User::factory()->create(['role' => 'staff', 'name' => 'An']);
        $this->binh = User::factory()->create(['role' => 'staff', 'name' => 'Bình']);
    }

    private function booking(User $owner, string $handle, array $overrides = []): Booking
    {
        $creator = Creator::create(['name' => $handle, 'tiktok_id' => $handle]);

        return Booking::create([...['code' => 'FH-'.$handle, 'creator_id' => $creator->id, 'owner_id' => $owner->id, 'cooperation_month' => today()->startOfMonth(),
            'fee' => 300000, 'fee_type' => 'batch', 'promised_clips' => 2, 'sample_products' => [], 'sample_status' => 'sent', 'status' => 'active'], ...$overrides]);
    }

    private function video(Booking $booking, string $id, $publishedAt): void
    {
        DB::table('videos')->insert(['booking_id' => $booking->id, 'video_key' => $id, 'url' => 'https://www.tiktok.com/@x/video/'.$id, 'published_at' => $publishedAt, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_today_counts_new_koc_posted_koc_and_money_owed_per_staff(): void
    {
        $todayA = $this->booking($this->an, 'an.today');
        $this->video($todayA, '1001', today());
        $this->video($todayA, '1002', today());
        $old = $this->booking($this->an, 'an.old');
        $old->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $this->video($old, '1003', today()->subDay());
        $this->booking($this->an, 'an.unknown', ['fee' => null]);
        $this->booking($this->binh, 'binh.today', ['fee' => 0]);

        $rows = collect(app(BookingOverview::class)->day($this->manager, today()->toDateString())['rows'])->keyBy('name');
        $this->assertSame(['booked' => 2, 'posted' => 1, 'clips' => 2, 'owed' => 600000, 'unknown_fee' => 1], collect($rows['An'])->only(['booked', 'posted', 'clips', 'owed', 'unknown_fee'])->all());
        $this->assertSame(['booked' => 1, 'posted' => 0, 'clips' => 0, 'owed' => 0], collect($rows['Bình'])->only(['booked', 'posted', 'clips', 'owed'])->all());

        $yesterday = collect(app(BookingOverview::class)->day($this->manager, today()->subDay()->toDateString())['rows'])->keyBy('name');
        $this->assertSame(1, $yesterday['An']['posted']);
        $this->assertSame(0, $yesterday['An']['booked']);
    }

    public function test_overview_shows_today_table_and_clicking_a_name_focuses_that_staff(): void
    {
        $this->booking($this->an, 'an.koc');
        $this->booking($this->binh, 'binh.koc', ['fee' => 450000]);
        $this->actingAs($this->manager);

        Livewire::test(Overview::class)
            ->assertSee('Hôm nay theo nhân viên')
            ->assertSee('Video KOC đăng mỗi ngày')
            ->assertSee('Ngày không có clip')
            ->assertSee('450.000đ')
            ->call('$set', 'owner', (string) $this->binh->id)
            ->assertSee('Đang xem trang riêng của')->assertSee('Bình')
            ->assertDontSee('300.000đ');

        $this->get('/admin/overview?nhan-vien='.$this->an->id)->assertOk()->assertSee('Đang xem trang riêng của');
    }

    public function test_money_is_shown_as_dots_and_d_suffix(): void
    {
        $this->assertSame('300.000đ', Money::format(300000));
        $this->assertSame('1.250.000đ', Money::format('1250000'));
        $this->assertNull(Money::format(null));

        $this->booking($this->an, 'fee.koc', ['fee' => 300000]);
        $this->actingAs($this->manager);
        Livewire::test(ManageBookings::class)->assertSee('300.000đ')->assertDontSee('300.000 đ');
    }
}
