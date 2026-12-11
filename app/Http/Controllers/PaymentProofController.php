<?php

namespace App\Http\Controllers;

use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a transfer screenshot from the private disk to someone allowed to see that payment: the manager, accounting
 * and the staff member in charge of the booking. ?download=1 saves it under a name that says which KOC and day.
 */
class PaymentProofController extends Controller
{
    public function __invoke(Request $request, Payment $payment, int $index): StreamedResponse
    {
        Gate::authorize('viewProof', $payment);
        $path = $payment->proofImages()[$index] ?? null;
        $disk = Storage::disk('local');
        abort_if($path === null || ! $disk->exists($path), 404);

        $payment->loadMissing('booking.creator');
        $koc = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $payment->booking->creator->tiktok_id) ?: 'koc';
        $name = 'CK-'.$koc.'-'.$payment->paid_at->format('d-m-Y').'-'.($index + 1).'.'.pathinfo($path, PATHINFO_EXTENSION);
        $headers = ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff'];

        return $request->boolean('download')
            ? $disk->download($path, $name, $headers)
            : $disk->response($path, $name, $headers);
    }
}
