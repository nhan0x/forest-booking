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
        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $nhung = Creator::create(['name' => 'Hồng Nhung', 'tiktok_id' => 'meoriview0812', 'contact' => 'C317P tổ 15 kp bình đức, tp hcm 0364615917']);
        $other = Creator::create(['name' => 'Ánh Nga', 'tiktok_id' => 'chamda380', 'contact' => 'Địa chỉ : 573/D21 Đường Trịnh Quang Nghị']);

        Livewire::test(ManageCreators::class)
            ->assertTableColumnStateSet('phone', ['0364615917'], $nhung)
            ->assertTableColumnStateSet('address', 'C317P tổ 15 kp bình đức, tp hcm', $nhung)
            ->assertTableColumnStateSet('address', '573/D21 Đường Trịnh Quang Nghị', $other)
            ->assertSee('Chép cả 3')
            ->searchTable('0364 615 917')->assertCanSeeTableRecords([$nhung])->assertCanNotSeeTableRecords([$other]);
        $this->assertSame('C317P tổ 15 kp bình đức, tp hcm 0364615917', $nhung->fresh()->contact, 'Stored text is untouched');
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
            ->assertTableColumnStateSet('owner.name', 'Gia Trang', $koc)
            ->filterTable('owner_id', $staff->id)->assertCanSeeTableRecords([$koc])
            ->callTableAction('edit', $koc, ['owner_id' => $other->id])->assertHasNoTableActionErrors();
        $this->assertSame($other->id, $koc->fresh()->owner_id);
        $this->assertTrue($other->can('update', $koc->fresh()), 'The owner can edit their KOC');
    }
}
