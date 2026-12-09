<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_navigation_renders_consolidated_hubs_and_sub_tabs(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));

        $this->get('/admin/overview')->assertOk()
            ->assertSee('Trang chủ')
            ->assertSee('Booking')
            ->assertSee('Tài chính')
            ->assertSee('Cài đặt')
            ->assertSee('v-hub-nav', false)
            ->assertSee('/css/forest.css', false);
    }
}
