<?php

namespace App\Modules\Payments\Application;

use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Transfer screenshots live on the private disk under payment-proofs/; the upload field has already checked type and
 * size. Here only paths that the upload produced are accepted, so a crafted path can never point at another file.
 */
final class PaymentProofs
{
    /** @var list<string> */
    public const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Largest screenshot accepted, in kilobytes. */
    public const MAX_SIZE_KB = 8192;

    /**
     * @param  mixed  $paths  the upload field's state: a list of stored paths, or nothing
     * @return list<string>
     *
     * @throws ValidationException when a path is not a stored screenshot
     */
    public static function clean(mixed $paths, string $field = 'data.proof_images'): array
    {
        $paths = array_values(array_filter((array) $paths, fn ($path) => is_string($path) && $path !== ''));
        $disk = Storage::disk('local');
        foreach ($paths as $path) {
            $isProofPath = str_starts_with($path, Payment::PROOF_DIRECTORY.'/') && ! str_contains($path, '..');
            if (! $isProofPath || ! $disk->exists($path) || ! in_array($disk->mimeType($path), self::ACCEPTED_TYPES, true)) {
                throw ValidationException::withMessages([$field => 'Ảnh chuyển khoản chưa tải lên xong hoặc không phải ảnh JPG/PNG/WEBP. Chọn lại ảnh.']);
            }
        }
        if (count($paths) > Payment::MAX_PROOF_IMAGES) {
            throw ValidationException::withMessages([$field => 'Tối đa '.Payment::MAX_PROOF_IMAGES.' ảnh cho một lần chuyển.']);
        }

        return $paths;
    }
}
