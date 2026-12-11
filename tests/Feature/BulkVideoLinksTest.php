<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Content\Application\AddVideos;
use App\Modules\Content\Application\BulkAddVideos;
use App\Modules\Content\Application\ResolveTikTokLink;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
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
        $koc = $booking->creator->tiktok_id;
        $existing = Video::firstOrFail();

        $result = app(BulkAddVideos::class)->handle([
            'booking_id' => $booking->id, 'product_id' => $this->productId('Xịt'), 'published_at' => '2026-11-13',
            'links' => "Clip 1: https://vt.tiktok.com/ZSgood1/\nhttps://www.tiktok.com/@{$koc}/video/7222222222222222222?lang=vi\nhttps://www.tiktok.com/@{$koc}/video/7222222222222222222\n{$existing->url}\nhttps://vt.tiktok.com/ZSdead/",
        ]);

        $this->assertCount(2, $result['added']);
        $this->assertCount(3, $result['failed']);
        $this->assertStringContainsString('Video đã có trong đợt', $result['failed'][0]['reason']);
        $this->assertStringContainsString('Không mở được link rút gọn', $result['failed'][2]['reason']);
        $this->assertDatabaseHas('videos', ['video_key' => '7111111111111111111', 'url' => 'https://www.tiktok.com/@'.$booking->creator->tiktok_id.'/video/7111111111111111111', 'booking_id' => $booking->id]);
        $this->assertDatabaseHas('videos', ['video_key' => '7222222222222222222', 'url' => 'https://www.tiktok.com/@'.$koc.'/video/7222222222222222222']);
    }

    public function test_add_video_form_saves_each_link_with_its_own_ads_code(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Repeater::fake();
        $booking = $this->booking($staff);
        $koc = $booking->creator->tiktok_id;

        Livewire::test(ManageVideos::class)
            ->assertActionDoesNotExist('bulkAdd')
            ->callAction('create', [
                'booking_id' => $booking->id, 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13',
                'videos' => [
                    ['url' => 'https://www.tiktok.com/@'.$koc.'/video/7333333333333333333', 'ads_code' => '#AAAAAAAAAAAAAAAAAAAAAAAA='],
                    ['url' => 'https://vt.tiktok.com/ZSgood1/', 'ads_code' => ''],
                ],
            ])->assertHasNoActionErrors()->assertNotified('Đã thêm 2 video');

        $withCode = Video::where('video_key', '7333333333333333333')->firstOrFail();
        $this->assertSame($booking->id, $withCode->booking_id);
        $this->assertSame('#AAAAAAAAAAAAAAAAAAAAAAAA=', $withCode->ads_code);
        $this->assertSame(today()->addDays(Video::PAYMENT_DUE_DAYS)->toDateString(), $withCode->payment_due_at?->toDateString());
        $waiting = Video::where('video_key', '7111111111111111111')->firstOrFail();
        $this->assertNull($waiting->ads_code);
        $this->assertNull($waiting->payment_due_at);
    }

    public function test_add_video_form_saves_nothing_and_points_at_the_bad_row(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Repeater::fake();
        $booking = $this->booking($staff);
        $koc = $booking->creator->tiktok_id;
        $existing = Video::create(['booking_id' => $booking->id, 'video_key' => '7555555555555555555', 'url' => 'https://www.tiktok.com/@a/video/7555555555555555555', 'product_id' => $this->productId('Xịt')]);
        $before = Video::count();
        $form = ['booking_id' => $booking->id, 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13'];

        $page = Livewire::test(ManageVideos::class)->callAction('create', [...$form, 'videos' => [
            ['url' => 'https://www.tiktok.com/@'.$koc.'/video/7444444444444444444', 'ads_code' => ''],
            ['url' => $existing->url, 'ads_code' => ''],
        ]]);
        $this->assertStringContainsString('Video đã có trong đợt', $page->errors()->first('mountedActions.0.data.videos.1.url'));
        $this->assertSame($before, Video::count());

        $page = Livewire::test(ManageVideos::class)->callAction('create', [...$form, 'videos' => [
            ['url' => 'https://www.tiktok.com/@'.$koc.'/video/7444444444444444444', 'ads_code' => ''],
            ['url' => 'https://www.tiktok.com/@'.$koc.'/video/7444444444444444444', 'ads_code' => ''],
        ]]);
        $this->assertSame('Link này đã nhập ở một dòng phía trên.', $page->errors()->first('mountedActions.0.data.videos.1.url'));
        $this->assertSame($before, Video::count());
    }

    public function test_pasting_a_list_of_links_then_a_list_of_ads_codes_fills_one_row_per_video(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Repeater::fake();
        $booking = $this->booking($staff);
        $koc = $booking->creator->tiktok_id;

        $page = Livewire::test(ManageVideos::class)->mountAction('create')
            ->fillForm(['booking_id' => $booking->id, 'product_id' => $this->productId('Dầu ủ'), 'published_at' => '2026-11-13'])
            ->set('mountedActions.0.data.videos.0.url', "https://www.tiktok.com/@{$koc}/video/7611111111111111111\r\nhttps://www.tiktok.com/@{$koc}/video/7622222222222222222\n\nClip 3: https://vt.tiktok.com/ZSgood1/\n")
            ->set('mountedActions.0.data.videos.0.ads_code', "#CODEONE111111111111111111=\n\n#CODETHREE3333333333333333=");

        $rows = array_values($page->get('mountedActions.0.data.videos'));
        $this->assertSame([
            ['url' => 'https://www.tiktok.com/@'.$koc.'/video/7611111111111111111', 'ads_code' => '#CODEONE111111111111111111='],
            ['url' => 'https://www.tiktok.com/@'.$koc.'/video/7622222222222222222', 'ads_code' => null],
            ['url' => 'https://vt.tiktok.com/ZSgood1/', 'ads_code' => '#CODETHREE3333333333333333='],
        ], $rows);
        $this->assertSame(today()->addDays(Video::PAYMENT_DUE_DAYS)->toDateString(), $page->get('mountedActions.0.data.payment_due_at'));

        $page->callMountedAction()->assertHasNoActionErrors()->assertNotified('Đã thêm 3 video');
        $this->assertSame('#CODEONE111111111111111111=', Video::where('video_key', '7611111111111111111')->value('ads_code'));
        $this->assertNull(Video::where('video_key', '7622222222222222222')->value('ads_code'));
        $this->assertSame('#CODETHREE3333333333333333=', Video::where('video_key', '7111111111111111111')->value('ads_code'));
    }

    public function test_two_sheet_columns_fill_link_and_ads_code_and_a_list_starts_at_the_row_it_was_pasted_into(): void
    {
        $rows = AddVideos::spreadPastedList(
            ['a' => ['url' => 'https://www.tiktok.com/@a/video/1', 'ads_code' => null], 'b' => ['url' => '', 'ads_code' => null]],
            'b',
            'url',
            "https://www.tiktok.com/@a/video/2\t#CODE2=\nhttps://www.tiktok.com/@a/video/3\t\n",
        );

        $this->assertSame(['a', 'b'], array_slice(array_keys($rows), 0, 2));
        $this->assertSame([
            ['url' => 'https://www.tiktok.com/@a/video/1', 'ads_code' => null],
            ['url' => 'https://www.tiktok.com/@a/video/2', 'ads_code' => '#CODE2='],
            ['url' => 'https://www.tiktok.com/@a/video/3', 'ads_code' => null],
        ], array_values($rows));
    }

    public function test_booking_choices_show_the_koc_and_month_without_the_booking_code(): void
    {
        $booking = Booking::with('creator')->where('status', 'active')->firstOrFail();
        $again = $booking->replicate(['stage']);
        $again->code = 'FH-TEST-AGAIN';
        $again->save();

        $options = VideoResource::bookingOptions(Booking::query());
        $label = $booking->creator->name.' (@'.$booking->creator->tiktok_id.') · tháng '.$booking->cooperation_month->format('m/Y');

        $this->assertSame($label.' · đợt 1', $options[$booking->id]);
        $this->assertSame($label.' · đợt 2', $options[$again->id]);
        foreach (Booking::all() as $any) {
            $this->assertStringNotContainsString($any->code, $options[$any->id]);
        }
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
