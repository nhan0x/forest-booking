<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\TestCase;

class VideoAdsCodeCopyTest extends TestCase
{
    use RefreshDatabase;

    public function test_copying_a_shortened_ads_code_gives_the_full_code(): void
    {
        $this->seed();
        $this->actingAs(User::where('role', 'manager')->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $adsCode = '#zu5rArbBOb8ISogHIAXf0p3x+jUp/LUAiiySPZ9sXVApPSZ+r2ceoZAIRpJeRpk=';
        $video = Video::firstOrFail();
        $video->update(['ads_code' => $adsCode, 'published_at' => today()->addYear()]);

        Livewire::test(ManageVideos::class)
            ->assertCanSeeTableRecords([$video])
            ->assertSee('#zu5rArbBOb8ISogHIAXf0...')
            ->assertSeeHtml('writeText('.Js::from($adsCode)->toHtml().')')
            ->assertDontSeeHtml("writeText('#zu5rArbBOb8ISogHIAXf0...')");
    }
}
