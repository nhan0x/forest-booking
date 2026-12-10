<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Creators\Domain\ContactCard;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Creators\Presentation\Filament\Resources\CreatorResource\Pages\ManageCreators;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KocDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_text_is_split_into_phone_and_address_without_changing_it(): void
    {
        $this->assertSame(['phones' => ['0335323697'], 'address' => '84b tổ 8 khu 3 thị trấn cái bè huyện cái bè'], ContactCard::parse('0335323697 84b tổ 8 khu 3 thị trấn cái bè huyện cái bè'));
        $this->assertSame(['phones' => ['0364615917'], 'address' => 'C317P tổ 15 kp bình đức, tp hcm'], ContactCard::parse('C317P tổ 15 kp bình đức, tp hcm 0364615917'));
        $this->assertSame(['phones' => ['0912345678'], 'address' => '12 Lê Lợi'], ContactCard::parse('SĐT: 0912.345.678 - đc: 12 Lê Lợi'));
        $this->assertSame(['phones' => ['0912345678'], 'address' => '48/19 đường 475'], ContactCard::parse('+84 912 345 678, 48/19 đường 475'));
        $this->assertSame(['phones' => [], 'address' => '573/D21 Đường Trịnh Quang Nghị'], ContactCard::parse('Địa chỉ : 573/D21 Đường Trịnh Quang Nghị'));
        $this->assertSame(['phones' => ['0901234567'], 'address' => 'Thôn 3, DT 741, KDC Bình An'], ContactCard::parse('Thôn 3, DT 741, KDC Bình An 0901234567'));
        $this->assertSame(['phones' => [], 'address' => null], ContactCard::parse(null));
        $this->assertSame("Hồng Nhung\n0364615917\nC317P tổ 15, tp hcm", ContactCard::shippingText('Hồng Nhung', 'C317P tổ 15, tp hcm 0364615917'));
    }

    public function test_directory_shows_phone_and_address_apart_and_finds_koc_by_phone(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff);
        $nhung = Creator::create(['name' => 'Hồng Nhung', 'tiktok_id' => 'meoriview0812', 'contact' => 'C317P tổ 15 kp bình đức, tp hcm 0364615917', 'owner_id' => $staff->id]);
        $other = Creator::create(['name' => 'Ánh Nga', 'tiktok_id' => 'chamda380', 'contact' => 'Địa chỉ : 573/D21 Đường Trịnh Quang Nghị', 'owner_id' => $staff->id]);

        Livewire::test(ManageCreators::class)
            ->assertTableColumnStateSet('phone', ['0364615917'], $nhung)
            ->assertTableColumnStateSet('address', 'C317P tổ 15 kp bình đức, tp hcm', $nhung)
            ->assertTableColumnStateSet('address', '573/D21 Đường Trịnh Quang Nghị', $other)
            ->assertSee('Chép cả 3')
            ->searchTable('0364 615 917')->assertCanSeeTableRecords([$nhung])->assertCanNotSeeTableRecords([$other]);
        $this->assertSame('C317P tổ 15 kp bình đức, tp hcm 0364615917', $nhung->fresh()->contact, 'Stored text is untouched');
    }

    public function test_searching_a_tiktok_id_with_digits_does_not_match_phones_or_addresses_by_those_digits(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $koc = Creator::create(['name' => 'Thanh Tuyền', 'tiktok_id' => 'ulatrou55', 'contact' => '0912345678 - 1 Lê Lợi']);
        $other = Creator::create(['name' => 'Liên', 'tiktok_id' => 'min.riviu23', 'contact' => '0384136857 630 Quốc Lộ 55, Lagi']);

        Livewire::test(ManageCreators::class)
            ->searchTable('ulatrou55')->assertCanSeeTableRecords([$koc])->assertCanNotSeeTableRecords([$other])
            ->searchTable('@ulatrou55')->assertCanSeeTableRecords([$koc])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_profile_shows_phone_and_address(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $koc = Creator::create(['name' => 'Mai Thanh Thảo', 'tiktok_id' => 'maithanhthao698', 'contact' => '0987654321 - 12 Lê Lợi, Q.1']);

        Livewire::test(ManageCreators::class)->mountTableAction('view', $koc)
            ->assertSee('0987654321')->assertSee('12 Lê Lợi, Q.1')->assertSee('Địa chỉ nhận mẫu');
    }

    public function test_each_koc_shows_its_owner_and_staff_who_add_a_koc_own_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Gia Trang']);
        $this->actingAs($staff);
        Livewire::test(ManageCreators::class)->callAction('create', ['name' => 'KOC mới', 'tiktok_id' => 'koc.moi', 'contact' => '0912345678 - 1 Lê Lợi'])->assertHasNoActionErrors();
        $koc = Creator::where('tiktok_id', 'koc.moi')->firstOrFail();
        $this->assertSame($staff->id, $koc->owner_id);

        $manager = User::factory()->create(['role' => 'manager']);
        $other = User::factory()->create(['role' => 'staff', 'name' => 'Thu An']);
        $this->actingAs($manager);
        Livewire::test(ManageCreators::class)
            ->assertTableColumnStateSet('owner.display_name', 'Gia Trang', $koc)
            ->filterTable('owner_id', $staff->id)->assertCanSeeTableRecords([$koc])
            ->callTableAction('edit', $koc, ['owner_id' => $other->id])->assertHasNoTableActionErrors();
        $this->assertSame($other->id, $koc->fresh()->owner_id);
        $this->assertTrue($other->can('update', $koc->fresh()), 'The owner can edit their KOC');
    }

    public function test_a_koc_added_by_a_manager_is_owned_by_that_manager(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager);

        Livewire::test(ManageCreators::class)->callAction('create', ['name' => 'KOC của quản lý', 'tiktok_id' => 'koc.quanly'])->assertHasNoActionErrors();

        $this->assertSame($manager->id, Creator::where('tiktok_id', 'koc.quanly')->value('owner_id'));
    }

    public function test_adding_a_koc_someone_else_looks_after_names_that_person(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $thao = User::factory()->create(['role' => 'staff', 'name' => 'Thu Thảo', 'zalo_name' => 'Khánh Như']);
        $an = User::factory()->create(['role' => 'staff', 'name' => 'Thu An']);
        Creator::create(['name' => 'Linh An', 'tiktok_id' => 'linhan.review', 'owner_id' => $thao->id]);
        $this->actingAs($an);

        $page = Livewire::test(ManageCreators::class)->callAction('create', ['name' => 'Linh An', 'tiktok_id' => '@LinhAn.Review'])->assertHasActionErrors(['tiktok_id']);
        $this->assertSame(['KOC @linhan.review (Linh An) đã có trong danh bạ, do Thu Thảo (Zalo: Khánh Như) phụ trách.'], $page->errors()->get('mountedActions.0.data.tiktok_id'));
        $this->assertSame(1, Creator::count());

        $this->actingAs($thao);
        Livewire::test(ManageCreators::class)->callAction('create', ['name' => 'Linh An', 'tiktok_id' => 'linhan.review'])
            ->assertHasActionErrors(['tiktok_id' => 'KOC @linhan.review (Linh An) đã có trong danh bạ của bạn rồi.']);
    }

    public function test_form_errors_say_exactly_what_to_fix_and_an_id_pasted_with_at_sign_is_cleaned(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'staff']));

        Livewire::test(ManageCreators::class)->callAction('create', ['name' => '', 'tiktok_id' => ''])
            ->assertHasActionErrors(['name' => 'Nhập tên KOC.', 'tiktok_id' => 'Nhập ID TikTok của KOC.']);
        $page = Livewire::test(ManageCreators::class)->callAction('create', ['name' => 'Mai', 'tiktok_id' => 'https://www.tiktok.com/@mai.koc'])->assertHasActionErrors(['tiktok_id']);
        $this->assertSame(['ID TikTok chỉ gồm chữ không dấu, số, dấu chấm và gạch dưới, không dán đường dẫn. Ví dụ: linhan.review'], $page->errors()->get('mountedActions.0.data.tiktok_id'));

        Livewire::test(ManageCreators::class)->callAction('create', ['name' => 'Mai', 'tiktok_id' => '@Mai.Koc'])->assertHasNoActionErrors();
        $this->assertTrue(Creator::where('tiktok_id', 'mai.koc')->exists());
    }

    public function test_owner_is_shown_with_real_name_and_zalo_name(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $trang = User::factory()->create(['role' => 'staff', 'name' => 'Gia Trang ', 'zalo_name' => 'Minh Ngân']);
        $an = User::factory()->create(['role' => 'staff', 'name' => 'Thu An', 'zalo_name' => null]);
        $this->assertSame('Gia Trang (Zalo: Minh Ngân)', $trang->display_name);
        $this->assertSame('Thu An', $an->display_name);

        $koc = Creator::create(['name' => 'Mai', 'tiktok_id' => 'mai.koc', 'owner_id' => $trang->id]);
        $other = Creator::create(['name' => 'Lan', 'tiktok_id' => 'lan.koc', 'owner_id' => $an->id]);
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        Livewire::test(ManageCreators::class)
            ->assertTableColumnStateSet('owner.display_name', 'Gia Trang (Zalo: Minh Ngân)', $koc)
            ->searchTable('Minh Ngân')->assertCanSeeTableRecords([$koc])->assertCanNotSeeTableRecords([$other])
            ->mountTableAction('view', $koc)->assertSee('Gia Trang (Zalo: Minh Ngân)')->assertDontSee('Nhân viên từng làm');
    }
}
