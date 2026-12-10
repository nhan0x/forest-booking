<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Application\CreatorHistory;
use App\Modules\Creators\Presentation\Filament\Resources\CreatorResource\Pages\ManageCreators;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CreatorProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_profile_summarises_history_and_flags_koc_who_took_samples_without_airing(): void
    {
        $booking = Booking::where('status', 'active')->firstOrFail();
        $booking->videos()->delete();
        $booking->update(['sample_status' => 'sent', 'sent_at' => today()->subDays(40), 'air_deadline' => today()->subDays(33)]);
        $summary = app(CreatorHistory::class)->summary($booking->creator);
        $this->assertSame(1, $summary['ghosted']);
        $this->assertStringContainsString($booking->owner->name, $summary['owners']);

        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        Livewire::test(ManageCreators::class)->mountTableAction('view', $booking->creator)->assertSuccessful();
    }

    public function test_staff_can_rate_the_koc_they_look_after(): void
    {
        $staff = User::where('email', 'thao@forest.test')->firstOrFail();
        $creator = Booking::where('owner_id', $staff->id)->firstOrFail()->creator;
        $creator->update(['created_by' => $staff->id, 'owner_id' => $staff->id]);
        $this->actingAs($staff);
        Livewire::test(ManageCreators::class)
            ->callTableAction('edit', $creator, ['rating' => 'blacklist', 'rating_note' => 'Nhận mẫu không air', 'name' => $creator->name, 'tiktok_id' => $creator->tiktok_id])
            ->assertHasNoTableActionErrors();
        $this->assertSame('blacklist', $creator->fresh()->rating);
        $this->assertSame('Nhận mẫu không air', $creator->fresh()->rating_note);
    }
}
