<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class VideoPaymentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $this->staff = $this->booking->owner;
    }

    private function as(string $role): User
    {
        $this->flushSession();
        $user = $role === 'staff' ? $this->staff : User::where('role', $role)->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    public function test_adding_video_with_ads_code_and_payee_sets_7_day_deadline_and_shows_to_finance(): void
    {
        $this->as('staff');

        $video = app(SaveVideo::class)->handle([
            'booking_id' => $this->booking->id,
            'url' => 'https://www.tiktok.com/@'.$this->booking->creator->tiktok_id.'/video/7999999999999999901',
            'product_id' => $this->productId('Xịt'),
            'published_at' => today()->toDateString(),
            'ads_code' => '#ADS_CODE_TEST_123456789012345=',
            'payee' => 'Nguyễn Văn A · 0123456789 · MB Bank',
        ]);

        $this->assertNotNull($video->ads_code_added_at);
        $this->assertSame(today()->addDays(7)->toDateString(), $video->payment_due_at?->toDateString());
        $this->assertSame('Nguyễn Văn A · 0123456789 · MB Bank', $video->payee);

        Storage::fake('local');
        $finance = $this->as('finance');
        $this->assertTrue($finance->can('view', $video));
        $this->assertTrue($finance->can('pay', $video));

        Livewire::test(ManageVideos::class)
            ->assertCanSeeTableRecords([$video])
            ->callAction('exportTransfers')
            ->assertFileDownloaded()
            ->callTableAction('markPaid', $video, [
                'amount' => $video->payable_amount,
                'paid_at' => today()->toDateString(),
                'reference' => 'CK-VID-01',
                'proof_images' => [UploadedFile::fake()->image('ck.png')],
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('payments', [
            'video_id' => $video->id,
            'booking_id' => $this->booking->id,
            'reference' => 'CK-VID-01',
        ]);
        $this->assertTrue($video->fresh()->is_paid);
        $this->assertFalse($finance->can('pay', $video->fresh()));
    }

    public function test_video_without_ads_code_is_hidden_from_finance_until_code_is_added(): void
    {
        $this->as('staff');

        $video = app(SaveVideo::class)->handle([
            'booking_id' => $this->booking->id,
            'url' => 'https://www.tiktok.com/@'.$this->booking->creator->tiktok_id.'/video/7999999999999999902',
            'product_id' => $this->productId('Xịt'),
            'published_at' => today()->toDateString(),
            'ads_code' => null,
            'payee' => 'Trần Thị B · 987654321 · Vietcombank',
        ]);

        $this->assertNull($video->payment_due_at);

        $finance = $this->as('finance');
        $this->assertFalse($finance->can('view', $video));
        $this->assertFalse($finance->can('pay', $video));

        $this->as('staff');
        $video = app(SaveVideo::class)->handle([
            'booking_id' => $this->booking->id,
            'url' => $video->url,
            'product_id' => $video->product_id,
            'published_at' => $video->published_at->toDateString(),
            'ads_code' => '#ADS_CODE_ADDED_LATER_123456789=',
            'payee' => $video->payee,
        ], $video);

        $this->assertSame(today()->addDays(7)->toDateString(), $video->payment_due_at?->toDateString());
        $this->assertTrue($finance->can('view', $video->fresh()));
    }

    public function test_custom_payment_due_date_is_respected_on_create_and_edit(): void
    {
        $this->as('staff');

        $customDue = today()->addDays(14)->toDateString();
        $video = app(SaveVideo::class)->handle([
            'booking_id' => $this->booking->id,
            'url' => 'https://www.tiktok.com/@'.$this->booking->creator->tiktok_id.'/video/7999999999999999903',
            'product_id' => $this->productId('Xịt'),
            'published_at' => today()->toDateString(),
            'ads_code' => '#ADS_CODE_CUSTOM_DUE_123456789=',
            'payee' => 'Lê Văn C · 111222333 · ACB',
            'payment_due_at' => $customDue,
        ]);

        $this->assertSame($customDue, $video->payment_due_at?->toDateString());

        $updatedDue = today()->addDays(3)->toDateString();
        $video = app(SaveVideo::class)->handle([
            'booking_id' => $this->booking->id,
            'url' => $video->url,
            'product_id' => $video->product_id,
            'published_at' => $video->published_at->toDateString(),
            'ads_code' => $video->ads_code,
            'payee' => $video->payee,
            'payment_due_at' => $updatedDue,
        ], $video);

        $this->assertSame($updatedDue, $video->payment_due_at?->toDateString());
    }

    public function test_payment_requests_screen_is_removed(): void
    {
        $this->as('manager');
        $this->get('/admin/payment-requests')->assertNotFound();
    }
}
