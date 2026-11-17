<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_desktop_sidebar_is_kept_collapsed_to_icons_and_cannot_be_expanded(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));

        $this->get('/admin/overview')->assertOk()
            ->assertSee('filament:sidebar:desktop_open', false)
            ->assertSee('/css/forest.css', false);
        $this->assertStringContainsString('.fi-topbar-open-collapse-sidebar-btn', file_get_contents(public_path('css/forest.css')));
    }
}
