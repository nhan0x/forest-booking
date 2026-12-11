<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Application\SaveVideo;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource\Pages\ManageVideos;
use App\Modules\Payments\Application\AttachPaymentProof;
use App\Modules\Payments\Application\RecordPayment;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentResource\Pages\ManagePayments;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->booking = Booking::where('code', 'FH-2611-0001')->firstOrFail();
        $this->staff = $this->booking->owner;
    }

    private function as(User|string $user): User
    {
        $this->flushSession();
        $user = $user instanceof User ? $user : User::where('role', $user)->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    private function videoAwaitingPayment(): Video
    {
        $this->as($this->staff);

        return app(SaveVideo::class)->handle([
            'booking_id' => $this->booking->id,
            'url' => 'https://www.tiktok.com/@'.$this->booking->creator->tiktok_id.'/video/7999999999999999911',
            'product_id' => $this->productId('Xịt'),
            'published_at' => today()->toDateString(),
            'ads_code' => '#ADS_CODE_PROOF_123456789012345=',
            'payee' => 'Nguyễn Văn A · 0123456789 · MB Bank',
        ]);
    }

    private function storedProof(string $name = 'ck.png'): string
    {
        $path = Payment::PROOF_DIRECTORY.'/'.now()->format('Y-m').'/'.$name;
        Storage::disk('local')->put($path, UploadedFile::fake()->image($name, 600, 1200)->getContent());

        return $path;
    }

    private function otherStaff(): User
    {
        return User::where('role', 'staff')->whereKeyNot($this->staff->id)->firstOrFail();
    }

    public function test_finance_marks_video_paid_with_screenshot_and_owner_is_notified(): void
    {
        $video = $this->videoAwaitingPayment();
        $this->as('finance');

        Livewire::test(ManageVideos::class)
            ->callTableAction('markPaid', $video, [
                'amount' => $video->payable_amount,
                'paid_at' => today()->toDateString(),
                'reference' => 'CK-PROOF-01',
                'proof_images' => [UploadedFile::fake()->image('chuyen-khoan.png', 600, 1200)],
            ])
            ->assertHasNoTableActionErrors();

        $payment = Payment::where('video_id', $video->id)->firstOrFail();
        $this->assertCount(1, $payment->proofImages());
        $this->assertStringStartsWith(Payment::PROOF_DIRECTORY.'/', $payment->proofImages()[0]);
        Storage::disk('local')->assertExists($payment->proofImages()[0]);

        $notification = $this->staff->notifications()->sole();
        $this->assertStringContainsString('@'.$this->booking->creator->tiktok_id, $notification->data['title']);
        $this->assertStringContainsString('1 ảnh chuyển khoản', $notification->data['body']);
    }

    public function test_video_payout_without_screenshot_is_refused(): void
    {
        $video = $this->videoAwaitingPayment();
        $this->as('finance');

        Livewire::test(ManageVideos::class)
            ->callTableAction('markPaid', $video, [
                'amount' => $video->payable_amount,
                'paid_at' => today()->toDateString(),
                'reference' => 'CK-NO-PROOF',
            ])
            ->assertHasTableActionErrors(['proof_images' => 'required']);

        $this->expectException(ValidationException::class);
        app(RecordPayment::class)->handle(['video_id' => $video->id, 'amount' => $video->payable_amount, 'paid_at' => today()->toDateString()]);
    }

    public function test_a_path_outside_the_proof_folder_is_refused(): void
    {
        $video = $this->videoAwaitingPayment();
        $this->as('finance');
        Storage::disk('local')->put('imports/gmv/secret.png', UploadedFile::fake()->image('secret.png')->getContent());

        $this->expectException(ValidationException::class);
        app(RecordPayment::class)->handle([
            'video_id' => $video->id,
            'amount' => $video->payable_amount,
            'paid_at' => today()->toDateString(),
            'proof_images' => ['imports/gmv/secret.png'],
        ]);
    }

    public function test_only_people_allowed_on_the_payment_can_open_the_screenshot(): void
    {
        $video = $this->videoAwaitingPayment();
        $this->as('finance');
        $payment = app(RecordPayment::class)->handle([
            'video_id' => $video->id,
            'amount' => $video->payable_amount,
            'paid_at' => today()->toDateString(),
            'reference' => 'CK-ACCESS',
            'proof_images' => [$this->storedProof()],
        ]);
        $url = route('payment-proofs.show', ['payment' => $payment, 'index' => 0]);

        $this->as('finance');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->as('manager');
        $this->get($url)->assertOk();
        $this->as($this->staff);
        $this->get($url)->assertOk();
        $this->get($url.'?download=1')->assertOk()->assertDownload('CK-'.$this->booking->creator->tiktok_id.'-'.today()->format('d-m-Y').'-1.png');
        $this->get(route('payment-proofs.show', ['payment' => $payment, 'index' => 1]))->assertNotFound();

        $this->as($this->otherStaff());
        $this->get($url)->assertForbidden();

        $this->flushSession();
        auth()->logout();
        $this->get($url)->assertRedirect('/admin/login');
    }

    public function test_staff_in_charge_sees_the_screenshot_on_the_video_row(): void
    {
        $video = $this->videoAwaitingPayment();
        $this->as('finance');
        app(RecordPayment::class)->handle([
            'video_id' => $video->id,
            'amount' => $video->payable_amount,
            'paid_at' => today()->toDateString(),
            'reference' => 'CK-ROW',
            'proof_images' => [$this->storedProof()],
        ]);

        $this->as($this->staff);
        Livewire::test(ManageVideos::class)
            ->assertTableActionVisible('viewProof', $video)
            ->assertTableActionHidden('attachProof', $video)
            ->mountTableAction('viewProof', $video)
            ->assertMountedActionModalSee(['Tải về', 'Mã GD: CK-ROW'])
            ->assertMountedActionModalSeeHtml(route('payment-proofs.show', ['payment' => $video->fresh()->payment, 'index' => 0]));
    }

    public function test_finance_adds_screenshots_to_an_older_payment_and_staff_cannot(): void
    {
        $this->as('manager');
        $payment = app(RecordPayment::class)->handle(['booking_id' => $this->booking->id, 'amount' => 1000, 'paid_at' => today()->toDateString(), 'reference' => 'CK-OLD']);
        $this->assertFalse($payment->hasProof());
        $this->staff->notifications()->delete();

        $this->as('finance');
        Livewire::test(ManagePayments::class)
            ->assertTableActionHidden('viewProof', $payment)
            ->callTableAction('attachProof', $payment, ['proof_images' => [UploadedFile::fake()->image('bo-sung.jpg')]])
            ->assertHasNoTableActionErrors()
            ->assertTableActionVisible('viewProof', $payment->fresh());

        $this->assertCount(1, $payment->fresh()->proofImages());
        $this->assertStringContainsString('Đã thêm 1 ảnh chuyển khoản', $this->staff->notifications()->sole()->data['title']);

        $this->as($this->staff);
        $this->expectException(AuthorizationException::class);
        app(AttachPaymentProof::class)->handle($payment->fresh(), [$this->storedProof('khac.png')]);
    }
}
