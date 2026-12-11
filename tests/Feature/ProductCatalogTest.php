<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\ImportBookingSnapshot;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Catalog\Presentation\Filament\Resources\ProductResource\Pages\ManageProducts;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Reporting\Application\CostReport;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Product::forget();
    }

    public function test_names_typed_in_the_sheet_land_on_the_right_product_and_brand(): void
    {
        $label = fn (string $raw) => ($id = Product::resolve($raw)) ? Product::find($id)->label : null;
        $this->assertSame('Forest Hair · Dầu ủ', $label('Dầu Ủ'));
        $this->assertSame('Forest Hair · Dầu ủ', $label('  dầu   ủ '));
        $this->assertSame('Forest Hair · Xịt mọc tóc', $label('Xịt Mọc Tóc'));
        $this->assertSame('Forest Hair · Combo ủ + xịt', $label('Dầu Ủ + XỊt Mọc Tóc'));
        $this->assertSame('Forest Hair · Cặp gội xả', $label('Cặp gội xả'));
        $this->assertSame('Yoneya · Cặp gội xả', $label('Gội xả yoneya'));
        $this->assertSame('Yoneya · Chưa rõ sản phẩm', $label('Yoneya'));
        $this->assertNull($label('Chưa rõ'));
        $this->assertNull($label('Serum mới'));
    }

    public function test_manager_adds_a_product_and_staff_can_use_it_right_away_hidden_ones_stay_on_old_clips(): void
    {
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        Livewire::test(ManageProducts::class)->callAction('create', ['brand' => 'Forest Hair', 'name' => 'Serum dưỡng ngọn', 'aliases' => ['Serum'], 'is_active' => true])
            ->assertHasNoActionErrors();
        $serum = Product::where('name', 'Serum dưỡng ngọn')->firstOrFail();
        $this->assertArrayHasKey($serum->id, Product::options()['Forest Hair']);
        Product::forget();
        $this->assertSame($serum->id, Product::resolve('serum'));

        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->flushSession();
        $this->actingAs($staff);
        $booking = Booking::where('owner_id', $staff->id)->where('status', 'active')->firstOrFail();
        $video = app(SaveVideo::class)->handle(['booking_id' => $booking->id, 'url' => 'https://www.tiktok.com/@'.$booking->creator->tiktok_id.'/video/7822222222222222222', 'product_id' => $serum->id, 'published_at' => today()->toDateString()]);
        $this->assertSame('Forest Hair · Serum dưỡng ngọn', $video->product->label);

        $serum->update(['is_active' => false]);
        $this->assertArrayNotHasKey($serum->id, Product::options()['Forest Hair'] ?? []);
        $this->assertArrayHasKey($serum->id, Product::options([$serum->id])['Forest Hair']);
        $this->assertSame($serum->id, $video->fresh()->product_id);
    }

    public function test_only_manager_opens_the_catalog_and_duplicate_names_per_brand_are_refused(): void
    {
        foreach (['manager' => 200, 'finance' => 403, 'staff' => 403] as $role => $status) {
            $this->flushSession();
            $this->actingAs(User::where('role', $role)->firstOrFail())->get('/admin/products')->assertStatus($status);
        }
        $this->flushSession();
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        Livewire::test(ManageProducts::class)->callAction('create', ['brand' => 'Forest Hair', 'name' => 'Dầu ủ', 'is_active' => true])->assertHasActionErrors(['name']);
        Livewire::test(ManageProducts::class)->callAction('create', ['brand' => 'Yoneya', 'name' => 'Dầu ủ', 'is_active' => true])->assertHasNoActionErrors();
    }

    public function test_import_flags_unknown_products_and_report_groups_by_brand(): void
    {
        $staff = User::where('role', 'staff')->firstOrFail();
        $row = ['sheet' => 'KOC T12 CỦA NGÂN', 'row' => 2, 'anchor' => 2, 'owner' => 'Ngân', 'month' => 12, 'handle' => 'new.product.koc', 'name' => 'KOC', 'contact' => '',
            'fee' => 0, 'fee_type' => 'batch', 'source_fee' => '0', 'source_payment' => '', 'status' => 'AIR VIDEO', 'product' => 'Serum mới',
            'url' => 'https://www.tiktok.com/@new.product.koc/video/7833333333333333333', 'published_at' => '2026-12-03', 'ads_code' => '',
            'raw' => ['C' => 'new.product.koc'], 'resolved' => ['C' => 'new.product.koc'], 'headers' => ['C' => ' ID'], 'issues' => []];
        app(ImportBookingSnapshot::class)->handle(['spreadsheet_id' => 't', 'sha256' => str_repeat('b', 64), 'rows' => [$row]], 2026, ['Ngân' => $staff->id]);
        $this->assertStringContainsString('chưa có trong danh mục', implode(' ', BookingSourceRow::firstOrFail()->issues));
        $this->assertDatabaseHas('videos', ['video_key' => '7833333333333333333', 'product_id' => null, 'source_product' => 'Serum mới']);

        $brands = app(CostReport::class)->build(User::where('role', 'manager')->firstOrFail(), '2026-11', '2026-12', null, 'brand')['rows']->pluck('label')->all();
        $this->assertContains('Forest Hair', $brands);
        $this->assertContains('Chưa rõ thương hiệu', $brands);
    }
}
