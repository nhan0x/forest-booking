<?php

namespace App\Console\Commands;

use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Transfer screenshots are only kept long enough for staff to forward them to the KOC: each one is deleted once it is
 * older than the retention period (counted from its upload) and dropped from its payment. They are not backed up.
 * A payment whose screenshots were all removed keeps an empty list, so the ledger can say they were cleaned up.
 */
class PrunePaymentProofs extends Command
{
    protected $signature = 'payments:prune-proofs {--days='.Payment::PROOF_RETENTION_DAYS.' : Xoá ảnh tải lên quá số ngày này} {--dry-run : Chỉ báo cáo, không xoá}';

    protected $description = 'Xoá ảnh chuyển khoản đã quá hạn lưu (mặc định 30 ngày) và gỡ chúng khỏi khoản thanh toán';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subDays(max(1, (int) $this->option('days')))->getTimestamp();
        $dryRun = (bool) $this->option('dry-run');

        $expired = collect($disk->allFiles(Payment::PROOF_DIRECTORY))
            ->filter(fn (string $path): bool => $disk->lastModified($path) < $cutoff)
            ->values();
        if (! $dryRun) {
            $disk->delete($expired->all());
        }

        $expiredPaths = $expired->flip();
        $updated = 0;
        Payment::whereNotNull('proof_images')->select(['id', 'proof_images'])->chunkById(200, function ($payments) use ($disk, $expiredPaths, $dryRun, &$updated): void {
            foreach ($payments as $payment) {
                $kept = array_values(array_filter($payment->proofImages(), fn (string $path): bool => ! $expiredPaths->has($path) && ($dryRun || $disk->exists($path))));
                if ($kept === $payment->proofImages()) {
                    continue;
                }
                $updated++;
                if (! $dryRun) {
                    // A plain query: removing expired files is housekeeping, not a change to the payment itself.
                    Payment::whereKey($payment->id)->update(['proof_images' => json_encode($kept)]);
                }
            }
        });

        if (! $dryRun) {
            foreach ($disk->directories(Payment::PROOF_DIRECTORY) as $directory) {
                if ($disk->allFiles($directory) === []) {
                    $disk->deleteDirectory($directory);
                }
            }
        }

        $this->info(($dryRun ? 'Sẽ xoá ' : 'Đã xoá ').$expired->count().' ảnh, cập nhật '.$updated.' khoản thanh toán.');

        return self::SUCCESS;
    }
}
