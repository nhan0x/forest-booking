<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\SampleBrandWorkspace;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Pages\SampleBrandWorkspacePage;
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

    public function test_workspace_access_and_home_url_are_exclusive_to_be_dau_and_manager(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'name' => 'Quản lý']);
        $beDau = User::factory()->create(['role' => 'staff', 'name' => 'Bé Dâu', 'email' => 'dau@forest.local']);
        $otherStaff = User::factory()->create(['role' => 'staff', 'name' => 'Thu Thảo', 'email' => 'thuthao@forest.local']);

        $this->actingAs($beDau);
        $this->assertStringEndsWith('/admin/sample-workspace', filament()->getHomeUrl() ?? '');
        $this->get('/admin/sample-workspace')->assertOk();

        $this->actingAs($otherStaff);
        $this->assertStringEndsWith('/admin/tasks', filament()->getHomeUrl() ?? '');
        $this->get('/admin/sample-workspace')->assertForbidden();

        $this->actingAs($manager);
        $this->assertStringEndsWith('/admin/overview', filament()->getHomeUrl() ?? '');
        $this->get('/admin/sample-workspace')->assertOk();
    }

    public function test_separates_two_brands_and_highlights_dual_brand_kocs(): void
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

        Booking::create([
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

        Booking::create([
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

        Booking::create([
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

        $workspace = app(SampleBrandWorkspace::class)->build($beDau);
        $this->assertSame(4, $workspace['summary']['all']['bookings']);
        $this->assertSame(2, $workspace['summary']['forest']['bookings']);
        $this->assertSame(2, $workspace['summary']['yoneya']['bookings']);
        $this->assertSame(1, $workspace['summary']['dual']['kocs']);
        $this->assertSame('missing_yoneya', $workspace['dualKocs'][0]['status']['key']);

        // Livewire workspace page switches between Brand list & Dual-brand matrix.
        $this->actingAs($beDau);
        Livewire::test(SampleBrandWorkspacePage::class)
            ->assertSee('Không gian làm việc 2 Brand · Bé Dâu')
            ->assertSee('@maimalum28')
            ->assertSee('@forest.only')
            ->assertSee('@yoneya.only')
            ->call('selectBrand', 'forest')
            ->assertSee('@forest.only')
            ->assertDontSee('@yoneya.only')
            ->call('selectBrand', 'dual')
            ->assertSee('Đối chiếu KOC nhận cả 2 Brand')
            ->assertSee('Thiếu clip Yoneya')
            ->assertSee('@maimalum28')
            ->assertDontSee('@forest.only');

        // ManageBookings shows 2-brand tabs ONLY for Bé Dâu, not other staff.
        $beDauTabs = array_keys((new ManageBookings)->getTabs());
        $this->assertContains('forest', $beDauTabs);
        $this->assertContains('yoneya', $beDauTabs);
        $this->assertContains('dual', $beDauTabs);

        $this->actingAs($otherStaff);
        $otherTabs = array_keys((new ManageBookings)->getTabs());
        $this->assertNotContains('forest', $otherTabs);
        $this->assertNotContains('yoneya', $otherTabs);
        $this->assertNotContains('dual', $otherTabs);
    }
}
