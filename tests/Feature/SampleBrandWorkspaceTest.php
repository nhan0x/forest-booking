<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Creators\Presentation\Filament\Resources\CreatorResource\Pages\ManageCreators;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SampleBrandWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Config::set('sample_sheets.owner_email', null);
        Config::set('sample_sheets.owner_name', 'Bé Dâu');
        SampleBrandWorkspace::forgetCache();
    }

    public function test_be_dau_lands_directly_on_unified_bookings_page(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $otherStaff = User::factory()->create(['role' => 'staff', 'name' => 'Thu Thảo', 'email' => 'thuthao@forest.local']);

        $this->actingAs($beDau);
        $this->assertStringEndsWith('/admin/bookings', filament()->getHomeUrl() ?? '');

        $this->actingAs($otherStaff);
        $this->assertStringEndsWith('/admin/bookings', filament()->getHomeUrl() ?? '');

        $this->actingAs($manager);
        $this->assertStringEndsWith('/admin/overview', filament()->getHomeUrl() ?? '');
    }

    public function test_unified_bookings_page_separates_two_brands_and_dual_brand_kocs_for_be_dau_only(): void
    {
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $otherStaff = User::factory()->create(['role' => 'staff', 'name' => 'Thu An']);

        $forestProduct = Product::where('brand', 'Forest Hair')->firstOrFail();
        $yoneyaProduct = Product::where('brand', 'Yoneya')->firstOrFail();

        $dualKoc = Creator::create(['name' => 'Mai Má Lúm', 'tiktok_id' => 'maimalum28', 'owner_id' => $beDau->id]);
        $forestOnly = Creator::create(['name' => 'KOC Forest', 'tiktok_id' => 'forest.only', 'owner_id' => $beDau->id]);
        $yoneyaOnly = Creator::create(['name' => 'KOC Yoneya', 'tiktok_id' => 'yoneya.only', 'owner_id' => $beDau->id]);

        $bDualForest = Booking::create([
            'code' => 'SM-202611-0001',
            'external_key' => 'sample:forest:2026-11:maimalum28:1',
            'creator_id' => $dualKoc->id,
            'owner_id' => $beDau->id,
            'cooperation_month' => '2026-11-01',
            'fee' => 0,
            'fee_type' => 'batch',
            'promised_clips' => 1,
            'sample_products' => [$forestProduct->id],
            'sample_status' => 'sent',
            'status' => 'active',
        ]);
        Video::create([
            'booking_id' => $bDualForest->id,
            'product_id' => $forestProduct->id,
            'video_key' => '7710000000000000001',
            'url' => 'https://www.tiktok.com/@maimalum28/video/7710000000000000001',
            'ads_code' => '#TESTCODE1234567890123456=',
        ]);

        $bDualYoneya = Booking::create([
            'code' => 'SM-202611-0002',
            'external_key' => 'sample:yoneya:2026-11:maimalum28:2',
            'creator_id' => $dualKoc->id,
            'owner_id' => $beDau->id,
            'cooperation_month' => '2026-11-01',
            'fee' => 0,
            'fee_type' => 'batch',
            'promised_clips' => 1,
            'sample_products' => [$yoneyaProduct->id],
            'sample_status' => 'sent',
            'status' => 'active',
        ]);

        $bForest = Booking::create([
            'code' => 'SM-202611-0003',
            'creator_id' => $forestOnly->id,
            'owner_id' => $beDau->id,
            'cooperation_month' => '2026-11-01',
            'fee' => 0,
            'fee_type' => 'batch',
            'promised_clips' => 1,
            'sample_products' => [$forestProduct->id],
            'sample_status' => 'sent',
            'status' => 'active',
        ]);

        $bYoneya = Booking::create([
            'code' => 'SM-202611-0004',
            'creator_id' => $yoneyaOnly->id,
            'owner_id' => $beDau->id,
            'cooperation_month' => '2026-11-01',
            'fee' => 0,
            'fee_type' => 'batch',
            'promised_clips' => 1,
            'sample_products' => [$yoneyaProduct->id],
            'sample_status' => 'sent',
            'status' => 'active',
        ]);

        $this->actingAs($beDau);

        // ManageBookings shows 2-brand tabs + missing_spark tab + sync action + filters accurately for Bé Dâu.
        $beDauTabs = array_keys((new ManageBookings)->getTabs());
        $this->assertContains('forest', $beDauTabs);
        $this->assertContains('yoneya', $beDauTabs);
        $this->assertContains('dual', $beDauTabs);
        $this->assertContains('missing_spark', $beDauTabs);

        Livewire::test(ManageBookings::class)
            ->assertActionVisible('syncSampleSheets')
            ->assertSee('Nhận cả 2 Brand')
            ->set('activeTab', 'forest')
            ->assertCanSeeTableRecords([$bDualForest, $bForest])
            ->assertCanNotSeeTableRecords([$bDualYoneya, $bYoneya])
            ->set('activeTab', 'dual')
            ->assertCanSeeTableRecords([$bDualForest, $bDualYoneya])
            ->assertCanNotSeeTableRecords([$bForest, $bYoneya]);

        // Other staff keep standard Bookings UI with zero 2-brand clutter.
        $this->actingAs($otherStaff);
        $otherTabs = array_keys((new ManageBookings)->getTabs());
        $this->assertNotContains('forest', $otherTabs);
        $this->assertNotContains('yoneya', $otherTabs);
        $this->assertNotContains('dual', $otherTabs);
        $this->assertNotContains('missing_spark', $otherTabs);
        Livewire::test(ManageBookings::class)->assertActionDoesNotExist('syncSampleSheets');
    }

    public function test_be_dau_can_create_sample_booking_and_video_with_sheet_fields_while_other_staff_keep_strict_rules(): void
    {
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $otherStaff = User::factory()->create(['role' => 'staff', 'name' => 'Thu An', 'email' => 'thuan@forest.local']);
        $forestProduct = Product::where('brand', 'Forest Hair')->firstOrFail();
        $koc = Creator::create(['name' => 't.trang.94', 'tiktok_id' => 't.trang.94', 'owner_id' => $beDau->id]);

        // Bé Dâu can create a sample booking without fee/fee_type/promised_clips, and sheet fields are saved cleanly.
        $this->actingAs($beDau);
        $booking = app(SaveBooking::class)->handle([
            'creator_id' => $koc->id,
            'cooperation_month' => '2026-12',
            'sample_products' => [$forestProduct->id],
            'sample_status' => 'sent',
            'sample_followers' => '9,2K',
            'sample_revenue_30d' => '110,23tr',
            'sample_requested_item' => 'COMBO GỘI XẢ 100ML',
            'sample_order_status' => 'Đã giao',
            'sample_tracking_status' => 'Đã hoàn thành',
            'sample_live_count' => 1,
        ]);

        $this->assertSame(0, $booking->fee);
        $this->assertSame('batch', $booking->fee_type);
        $this->assertSame(1, $booking->promised_clips);
        $this->assertNull($booking->air_deadline);
        $this->assertSame('9,2K', $booking->sample_followers);
        $this->assertSame('110,23tr', $booking->sample_revenue_30d);
        $this->assertSame('COMBO GỘI XẢ 100ML', $booking->sample_requested_item);
        $this->assertSame('Đã giao', $booking->sample_order_status);
        $this->assertSame('Đã hoàn thành', $booking->sample_tracking_status);
        $this->assertSame(1, $booking->sample_live_count);
        $this->assertSame($forestProduct->sku, $booking->sample_product_code);

        // Bé Dâu can save a video without published_at (matching Tracking sheet).
        $video = app(SaveVideo::class)->handle([
            'booking_id' => $booking->id,
            'url' => 'https://www.tiktok.com/@t.trang.94/video/7710790413631753492',
            'product_id' => $forestProduct->id,
            'published_at' => null,
            'ads_code' => '#TESTSPARKCODE12345678901234=',
        ]);
        $this->assertNull($video->published_at);

        // Other staff still MUST provide fee, fee_type, and promised_clips.
        $this->actingAs($otherStaff);
        $otherKoc = Creator::create(['name' => 'KOC Khác', 'tiktok_id' => 'koc.khac', 'owner_id' => $otherStaff->id]);

        $this->expectException(ValidationException::class);
        app(SaveBooking::class)->handle([
            'creator_id' => $otherKoc->id,
            'cooperation_month' => '2026-12',
            'sample_products' => [$forestProduct->id],
            'sample_status' => 'pending',
        ]);
    }

    public function test_be_dau_filament_pages_and_missing_spark_tab_render_cleanly(): void
    {
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $forestProduct = Product::where('brand', 'Forest Hair')->firstOrFail();
        $kocWithSpark = Creator::create(['name' => 'KOC Có Spark', 'tiktok_id' => 'koc.spark', 'owner_id' => $beDau->id]);
        $kocMissingSpark = Creator::create(['name' => 'KOC Thiếu Spark', 'tiktok_id' => 'koc.nospark', 'owner_id' => $beDau->id]);

        $bWithSpark = Booking::create([
            'code' => 'SM-202612-0001',
            'creator_id' => $kocWithSpark->id,
            'owner_id' => $beDau->id,
            'cooperation_month' => '2026-12-01',
            'fee' => 0,
            'fee_type' => 'batch',
            'promised_clips' => 1,
            'sample_products' => [$forestProduct->id],
            'sample_status' => 'sent',
            'status' => 'active',
            'sample_followers' => '50K',
            'sample_revenue_30d' => '200tr',
            'sample_requested_item' => 'COMBO GỘI XẢ 100ML',
            'sample_tracking_status' => 'Đã hoàn thành',
            'sample_live_count' => 1,
        ]);
        $vWithSpark = Video::create([
            'booking_id' => $bWithSpark->id,
            'product_id' => $forestProduct->id,
            'video_key' => '7710000000000000101',
            'url' => 'https://www.tiktok.com/@koc.spark/video/7710000000000000101',
            'ads_code' => '#SPARKCODE123456789012345678=',
        ]);

        $bMissingSpark = Booking::create([
            'code' => 'SM-202612-0002',
            'creator_id' => $kocMissingSpark->id,
            'owner_id' => $beDau->id,
            'cooperation_month' => '2026-12-01',
            'fee' => 0,
            'fee_type' => 'batch',
            'promised_clips' => 1,
            'sample_products' => [$forestProduct->id],
            'sample_status' => 'sent',
            'status' => 'active',
            'sample_followers' => '12K',
            'sample_revenue_30d' => '45tr',
            'sample_requested_item' => 'Ủ 30ml',
        ]);
        $vMissingSpark = Video::create([
            'booking_id' => $bMissingSpark->id,
            'product_id' => $forestProduct->id,
            'video_key' => '7710000000000000102',
            'url' => 'https://www.tiktok.com/@koc.nospark/video/7710000000000000102',
            'ads_code' => null,
        ]);

        $this->actingAs($beDau);

        // Bookings page: structured columns + missing_spark tab filtering.
        Livewire::test(ManageBookings::class)
            ->assertSee('50K')
            ->assertSee('200tr')
            ->assertSee('COMBO GỘI XẢ 100ML')
            ->assertSee('1 live')
            ->assertSee('Đã có mã (1)')
            ->assertSee('Thiếu mã Spark')
            ->set('activeTab', 'missing_spark')
            ->assertCanSeeTableRecords([$bMissingSpark])
            ->assertCanNotSeeTableRecords([$bWithSpark]);

        // Videos & Creators pages render cleanly for Bé Dâu.
        Livewire::test(ManageVideos::class)
            ->assertCanSeeTableRecords([$vWithSpark, $vMissingSpark])
            ->assertSee('Thiếu mã Spark');

        Livewire::test(ManageCreators::class)
            ->assertCanSeeTableRecords([$kocWithSpark, $kocMissingSpark]);
    }
}
