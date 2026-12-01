<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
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
        $this->assertStringEndsWith('/admin/tasks', filament()->getHomeUrl() ?? '');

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

        // ManageBookings shows 2-brand tabs + sync action + filters accurately for Bé Dâu.
        $beDauTabs = array_keys((new ManageBookings)->getTabs());
        $this->assertContains('forest', $beDauTabs);
        $this->assertContains('yoneya', $beDauTabs);
        $this->assertContains('dual', $beDauTabs);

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
        Livewire::test(ManageBookings::class)->assertActionDoesNotExist('syncSampleSheets');
    }
}
