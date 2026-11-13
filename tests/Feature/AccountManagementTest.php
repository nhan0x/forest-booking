<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Presentation\Filament\Resources\UserResource\Pages\ManageUsers;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_and_disable_employee_and_reset_password(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get('/admin/users')->assertOk();
        Livewire::test(ManageUsers::class)->callAction('create', ['name' => 'Nhân viên mới', 'email' => 'new@example.com', 'role' => 'staff', 'is_active' => true, 'password' => 'NewPassword123!'])->assertHasNoActionErrors();
        $staff = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('NewPassword123!', $staff->password));
        Livewire::test(ManageUsers::class)->callTableAction('edit', $staff, ['name' => $staff->name, 'email' => $staff->email, 'role' => 'staff', 'is_active' => false, 'password' => 'ChangedPassword123!'])->assertHasNoActionErrors();
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertTrue(Hash::check('ChangedPassword123!', $staff->fresh()->password));
        $this->actingAs($staff->fresh())->get('/admin/overview')->assertForbidden();
    }

    public function test_only_manager_can_manage_accounts_and_cannot_disable_themselves(): void
    {
        foreach (['staff', 'finance'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/admin/users')->assertForbidden();
            $this->assertFalse($user->can('create', User::class));
        }
        $manager = User::factory()->create(['role' => 'manager']);
        $this->assertFalse($manager->can('update', $manager));
    }

    public function test_blank_password_preserves_existing_password(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $staff = User::factory()->create(['role' => 'staff']);
        $password = $staff->password;
        Livewire::test(ManageUsers::class)->callTableAction('edit', $staff, ['name' => 'Tên mới', 'email' => $staff->email, 'role' => 'staff', 'is_active' => true, 'password' => ''])->assertHasNoActionErrors();
        $this->assertSame($password, $staff->fresh()->password);
    }
}
