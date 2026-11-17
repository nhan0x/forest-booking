<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Content\Application\BulkAddVideos;
use App\Modules\Content\Application\ResolveTikTokLink;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class BulkVideoLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
        Http::fake([
            'vt.tiktok.com/ZSgood1*' => Http::response('', 302, ['Location' => 'https://www.tiktok.com/@/video/7111111111111111111?_r=1&utm_source=x']),
            'vt.tiktok.com/ZSdead*' => Http::response('', 404),
        ]);
    }

    private function booking(User $staff): Booking
    {
        return Booking::where('owner_id', $staff->id)->where('status', 'active')->firstOrFail();
    }

    public function test_paste_mixes_full_and_short_links_skipping_duplicates_and_dead_links(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        $booking = $this->booking($staff);
        $existing = Video::firstOrFail();

        $result = app(BulkAddVideos::class)->handle([
            'booking_id' => $booking->id, 'product_id' => $this->productId('Xịt'), 'published_at' => '2026-11-13', 'ads_code' => 'ADS-1',
            'links' => "Clip 1: https://vt.tiktok.com/ZSgood1/\nhttps://www.tiktok.com/@abc/video/7222222222222222222?lang=vi\nhttps://www.tiktok.com/@abc/video/7222222222222222222\n{$existing->url}\nhttps://vt.tiktok.com/ZSdead/",
        ]);

        $this->assertCount(2, $result['added']);
        $this->assertCount(3, $result['failed']);
        $this->assertStringContainsString('Video đã có trong đợt', $result['failed'][0]['reason']);
        $this->assertStringContainsString('Không mở được link rút gọn', $result['failed'][2]['reason']);
        $this->assertDatabaseHas('videos', ['video_key' => '7111111111111111111', 'url' => 'https://www.tiktok.com/@'.$booking->creator->tiktok_id.'/video/7111111111111111111', 'booking_id' => $booking->id]);
        $this->assertDatabaseHas('videos', ['video_key' => '7222222222222222222', 'url' => 'https://www.tiktok.com/@abc/video/7222222222222222222']);
    }

    public function test_bulk_action_runs_from_the_video_page(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $booking = $this->booking($staff);
        Livewire::test(ManageVideos::class)->callAction('bulkAdd', [
            'booking_id' => $booking->id, 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13', 'ads_code' => 'ADS-1',
            'links' => 'https://www.tiktok.com/@abc/video/7333333333333333333',
        ])->assertHasNoActionErrors()->assertNotified();
        $this->assertDatabaseHas('videos', ['video_key' => '7333333333333333333', 'booking_id' => $booking->id]);
    }

    public function test_ads_code_is_required_everywhere_a_video_is_added(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $booking = $this->booking($staff);
        $before = Video::count();
        $link = 'https://www.tiktok.com/@abc/video/7444444444444444444';

        Livewire::test(ManageVideos::class)->callAction('bulkAdd', ['booking_id' => $booking->id, 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13', 'ads_code' => '', 'links' => $link])
            ->assertHasActionErrors(['ads_code' => 'required']);
        Livewire::test(ManageVideos::class)->callAction('create', ['booking_id' => $booking->id, 'url' => $link, 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13', 'ads_code' => ''])
            ->assertHasActionErrors(['ads_code' => 'required']);
        $result = app(BulkAddVideos::class)->handle(['booking_id' => $booking->id, 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13', 'links' => $link]);
        $this->assertSame([], $result['added']);
        $this->assertStringContainsString('ads', strtolower($result['failed'][0]['reason']));
        $this->assertSame($before, Video::count(), 'Nothing is saved without an ads code');
    }

    public function test_command_resolves_imported_short_links_and_flags_hidden_duplicates(): void
    {
        $booking = Booking::firstOrFail();
        $original = Video::create(['booking_id' => $booking->id, 'video_key' => '7111111111111111111', 'url' => 'https://www.tiktok.com/@a/video/7111111111111111111', 'product_id' => $this->productId('Xịt')]);
        $short = Video::create(['booking_id' => $booking->id, 'video_key' => 'SHORT-abc', 'url' => 'https://vt.tiktok.com/ZSgood1/', 'product_id' => $this->productId('Xịt')]);
        Http::fake(['vt.tiktok.com/ZSnew*' => Http::response('', 302, ['Location' => 'https://www.tiktok.com/@koc/video/7444444444444444444'])]);
        $fresh = Video::create(['booking_id' => $booking->id, 'video_key' => 'SHORT-def', 'url' => 'https://vt.tiktok.com/ZSnew/', 'product_id' => $this->productId('Xịt')]);
        $row = BookingSourceRow::create(['source_key' => 'k1', 'sheet' => 'KOC T11 CỦA NGÂN', 'source_row' => 5, 'cooperation_month' => '2026-11-01', 'owner_id' => $booking->owner_id, 'booking_id' => $booking->id, 'video_id' => $short->id, 'payload' => [], 'issues' => [], 'snapshot_hash' => 'x', 'resolved_at' => now()]);

        $this->artisan('videos:resolve-short-links')->assertSuccessful();

        $this->assertSame('7444444444444444444', $fresh->fresh()->video_key);
        $this->assertSame('https://www.tiktok.com/@koc/video/7444444444444444444', $fresh->fresh()->url);
        $this->assertSame('SHORT-abc', $short->fresh()->video_key);
        $this->assertNull($row->fresh()->resolved_at);
        $this->assertStringContainsString('video #'.$original->id, $row->fresh()->issues[0]);
        $this->assertSame(1, BookingSourceRow::where('issues', 'like', '%đếm 2 lần%')->count());
    }

    public function test_resolver_never_requests_hosts_outside_tiktok(): void
    {
        $this->assertNull(app(ResolveTikTokLink::class)->resolve('https://evil.example.com/redirect'));
        $this->assertNull(app(ResolveTikTokLink::class)->resolve('https://tiktok.com.evil.example/x'));
        Http::assertNothingSent();
    }
}
