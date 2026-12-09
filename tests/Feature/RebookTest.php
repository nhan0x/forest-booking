<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Application\FindBookingConflicts;
use App\Modules\Booking\Application\RebookBooking;
use App\Modules\Booking\Application\SaveBooking;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource\Pages\ManageBookings;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RebookTest extends TestCase
{
    use RefreshDatabase;

    private User $thao;

    private User $ngan;

    private Booking $last;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->thao = User::where('email', 'thao@forest.test')->firstOrFail();
        $this->ngan = User::where('email', 'ngan@forest.test')->firstOrFail();
        $this->last = Booking::where('owner_id', $this->thao->id)->where('status', 'active')->firstOrFail();
        $this->last->update(['cooperation_month' => today()->subMonthNoOverflow()->startOfMonth(), 'fee' => 300000, 'fee_type' => 'batch', 'promised_clips' => 3, 'sample_products' => [Product::value('id')]]);
    }

    public function test_choosing_a_koc_shows_the_last_booking(): void
    {
        $line = app(RebookBooking::class)->history($this->last->creator_id);
        $this->assertStringStartsWith('Book lại: đã hợp tác', $line);
        $this->assertStringContainsString($this->last->cooperation_month->format('m/Y').' ('.$this->thao->name.'): 300.000đ cả đợt', $line);
        $this->assertSame(1, substr_count($line, 'clip đã lên'), 'Clip progress is said once');
        $this->assertSame('KOC mới: chưa hợp tác lần nào.', app(RebookBooking::class)->history(Creator::create(['name' => 'Mới', 'tiktok_id' => 'brand.new'])->id));
    }

    public function test_book_again_opens_a_prefilled_form_for_this_month_and_saves_a_new_booking(): void
    {
        $this->actingAs($this->thao);
        $before = Booking::where('creator_id', $this->last->creator_id)->count();
        Livewire::test(ManageBookings::class)
            ->mountAction('create', ['from' => $this->last->id])
            ->assertSchemaStateSet(['creator_id' => $this->last->creator_id, 'cooperation_month' => today()->format('Y-m'), 'fee' => 300000, 'fee_type' => 'batch', 'promised_clips' => 3], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame($before + 1, Booking::where('creator_id', $this->last->creator_id)->count());
        $new = Booking::where('creator_id', $this->last->creator_id)->latest('id')->firstOrFail();
        $this->assertSame(today()->startOfMonth()->toDateString(), $new->cooperation_month->toDateString());
        $this->assertSame($this->thao->id, $new->owner_id);
        $this->assertNotSame($this->last->code, $new->code);
        $this->assertStringContainsString('Book lại từ đợt '.$this->last->code, $new->notes);
        $this->assertSame(3, $this->last->fresh()->promised_clips, 'The previous booking is untouched');
    }

    public function test_staff_cannot_prefill_from_a_booking_they_cannot_see(): void
    {
        $this->assertNull(app(RebookBooking::class)->prefill($this->ngan, $this->last->id));
        $fromKoc = app(RebookBooking::class)->prefill($this->ngan, null, $this->last->creator_id);
        $this->assertSame($this->ngan->id, $fromKoc['owner_id'], 'Staff always book under their own name');
    }

    public function test_manager_book_again_defaults_to_the_manager_as_owner(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $this->assertSame($manager->id, app(RebookBooking::class)->prefill($manager, $this->last->id)['owner_id']);
        $this->assertSame($manager->id, app(RebookBooking::class)->prefill($manager, null, $this->last->creator_id)['owner_id']);
    }

    public function test_same_person_booking_the_same_koc_twice_in_a_month_must_confirm(): void
    {
        $this->actingAs($this->thao);
        $input = ['creator_id' => $this->last->creator_id, 'owner_id' => $this->thao->id, 'cooperation_month' => $this->last->cooperation_month->format('Y-m'), 'fee' => 100000, 'fee_type' => 'batch',
            'promised_clips' => 1, 'sample_products' => [Product::value('id')], 'sample_status' => 'pending', 'status' => 'active'];
        $warnings = app(FindBookingConflicts::class)->warnings($this->last->creator_id, $input['cooperation_month'], $this->thao->id);
        $this->assertStringContainsString($this->thao->name.' đã có đợt '.$this->last->code, implode(' ', $warnings));
        try {
            app(SaveBooking::class)->handle($input);
            $this->fail('Duplicate month must be confirmed');
        } catch (ValidationException) {
        }
        $this->assertNotNull(app(SaveBooking::class)->handle([...$input, 'acknowledge_conflict' => true])->id);
        $this->assertSame([], app(FindBookingConflicts::class)->warnings($this->last->creator_id, today()->addMonths(5)->format('Y-m'), $this->thao->id));
    }
}
