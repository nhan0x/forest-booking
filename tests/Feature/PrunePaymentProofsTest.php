<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentResource\Pages\ManagePayments;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PrunePaymentProofsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    private function proofUploaded(string $name, int $daysAgo): string
    {
        $path = Payment::PROOF_DIRECTORY.'/2026-11/'.$name;
        Storage::disk('local')->put($path, UploadedFile::fake()->image($name)->getContent());
        touch(Storage::disk('local')->path($path), now()->subDays($daysAgo)->getTimestamp());

        return $path;
    }

    private function paymentWith(array $images): Payment
    {
        return Payment::create([
            'booking_id' => Booking::where('code', 'FH-2611-0001')->value('id'),
            'recorded_by' => User::where('role', 'finance')->value('id'),
            'amount' => 1000,
            'paid_at' => today()->subDays(40),
            'reference' => 'CK-PRUNE-'.count($images),
            'proof_images' => $images,
        ]);
    }

    public function test_screenshots_older_than_30_days_are_deleted_and_dropped_from_their_payment(): void
    {
        $old = $this->proofUploaded('cu.png', 31);
        $recent = $this->proofUploaded('moi.png', 5);
        $orphan = $this->proofUploaded('bo-do.png', 45);
        $mixed = $this->paymentWith([$old, $recent]);
        $allOld = $this->paymentWith([$this->proofUploaded('cu-2.png', 60)]);

        $this->artisan('payments:prune-proofs', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('local')->assertExists([$old, $orphan]);
        $this->assertSame([$old, $recent], $mixed->fresh()->proofImages());

        $this->artisan('payments:prune-proofs')->expectsOutputToContain('Đã xoá 3 ảnh, cập nhật 2 khoản')->assertSuccessful();

        Storage::disk('local')->assertMissing([$old, $orphan]);
        Storage::disk('local')->assertExists($recent);
        $this->assertSame([$recent], $mixed->fresh()->proofImages());
        $this->assertSame([], $allOld->fresh()->proof_images);
        $this->assertFalse($allOld->fresh()->hasProof());
    }

    public function test_ledger_says_screenshots_were_cleaned_up(): void
    {
        $cleaned = $this->paymentWith([]);
        $this->actingAs(User::where('role', 'finance')->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManagePayments::class)
            ->assertTableColumnFormattedStateSet('proof_count', 'Đã tự xoá', $cleaned)
            ->assertTableActionHidden('viewProof', $cleaned);
    }

    public function test_pruning_runs_every_night(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'payments:prune-proofs'));

        $this->assertNotNull($event);
        $this->assertSame('0 3 * * *', $event->expression);
    }
}
