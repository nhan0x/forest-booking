<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Infrastructure\Persistence\SampleSheetSyncRun;
use App\Modules\Booking\Infrastructure\Spreadsheet\SampleWorkbookReader;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Application\ResolveTikTokLink;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Reporting\Application\DashboardCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Synchronizes Thu Thảo's sample-seeding Google Sheets into Forest Booking.
 *
 * Guarantees:
 * - Only writes bookings/videos for the configured owner account (never guesses another staff).
 * - Preserves existing KOC ownership if a KOC already belongs to another staff member.
 * - Skips unchanged sheets via SHA-256 content hash unless forced.
 * - Idempotent via bookings.external_key and videos.video_key.
 */
final class SyncSampleSheets
{
    /** Bump when the sheet parser extracts new columns so the next sync refreshes existing rows once. */
    private const PARSER_VERSION = 'v4';

    public function __construct(
        private SampleWorkbookReader $reader,
        private ResolveTikTokLink $linkResolver,
    ) {}

    public function resolveOwner(): User
    {
        $email = trim((string) config('sample_sheets.owner_email', ''));
        if ($email !== '') {
            $byEmail = User::where('email', $email)->where('role', 'staff')->first();
            if ($byEmail) {
                return $byEmail;
            }
            throw new RuntimeException("Không tìm thấy tài khoản nhân viên với email '{$email}'.");
        }

        $name = trim((string) config('sample_sheets.owner_name', 'Bé Dâu'));
        $matches = User::where('role', 'staff')->get()->filter(
            fn (User $u) => mb_strtolower(trim($u->name)) === mb_strtolower($name)
        )->values();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        if ($matches->count() > 1) {
            throw new RuntimeException("Có nhiều hơn 1 tài khoản nhân viên tên '{$name}'. Hãy cấu hình SAMPLE_SHEETS_OWNER_EMAIL trong .env.");
        }

        throw new RuntimeException("Không tìm thấy tài khoản nhân viên '{$name}'. Hãy kiểm tra lại tên tài khoản hoặc SAMPLE_SHEETS_OWNER_EMAIL.");
    }

    /**
     * @param  array<string, string>  $localFiles  Optional map of spreadsheet_id => local .xlsx path (used by tests/CLI)
     * @return list<array{
     *     spreadsheet_id: string,
     *     label: string,
     *     status: string,
     *     content_hash: ?string,
     *     stats: array<string, int>,
     *     warnings: list<string>,
     *     error: ?string
     * }>
     */
    public function syncAll(
        bool $force = false,
        bool $dryRun = false,
        ?string $onlySpreadsheetId = null,
        ?User $triggeredBy = null,
        array $localFiles = [],
    ): array {
        $lock = Cache::lock('forest-sample-sheets-sync', 300);
        if (! $lock->get()) {
            throw new RuntimeException('Đang có tiến trình đồng bộ Sheet mẫu khác đang chạy. Đợi vài phút rồi thử lại.');
        }

        try {
            $owner = $this->resolveOwner();
            $sources = config('sample_sheets.sources', []);
            if ($onlySpreadsheetId !== null && $onlySpreadsheetId !== '') {
                $sources = array_values(array_filter(
                    $sources,
                    fn (array $s) => ($s['spreadsheet_id'] ?? '') === $onlySpreadsheetId
                ));
            }

            if ($sources === []) {
                throw new RuntimeException('Không có nguồn Google Sheet nào được cấu hình để đồng bộ.');
            }

            $results = [];
            $mutated = false;

            foreach ($sources as $source) {
                $result = $this->syncSource(
                    source: $source,
                    owner: $owner,
                    force: $force,
                    dryRun: $dryRun,
                    triggeredBy: $triggeredBy,
                    localFile: $localFiles[$source['spreadsheet_id']] ?? null,
                );
                if ($result['status'] === 'synced') {
                    $mutated = true;
                }
                $results[] = $result;
            }

            if ($mutated && ! $dryRun) {
                DashboardCache::flush();
            }

            return $results;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array{spreadsheet_id: string, label: string, brand: string, default_product: string}  $source
     * @return array{
     *     spreadsheet_id: string,
     *     label: string,
     *     status: string,
     *     content_hash: ?string,
     *     stats: array<string, int>,
     *     warnings: list<string>,
     *     error: ?string
     * }
     */
    private function syncSource(
        array $source,
        User $owner,
        bool $force,
        bool $dryRun,
        ?User $triggeredBy,
        ?string $localFile,
    ): array {
        $spreadsheetId = $source['spreadsheet_id'];
        $label = $source['label'];
        $tempFile = null;

        try {
            if ($localFile !== null) {
                $path = $localFile;
                $bytes = file_get_contents($path);
                if ($bytes === false) {
                    throw new RuntimeException("Không đọc được file cục bộ: {$path}");
                }
            } else {
                $bytes = $this->downloadWorkbook($spreadsheetId);
                $tempFile = tempnam(sys_get_temp_dir(), 'forest_sample_').'.xlsx';
                file_put_contents($tempFile, $bytes);
                $path = $tempFile;
            }

            $hash = hash('sha256', self::PARSER_VERSION.':'.$bytes);

            if (! $force && ! $dryRun) {
                $lastSynced = SampleSheetSyncRun::query()
                    ->where('spreadsheet_id', $spreadsheetId)
                    ->where('owner_id', $owner->id)
                    ->where('status', 'synced')
                    ->latest('id')
                    ->first();

                if ($lastSynced && $lastSynced->content_hash === $hash) {
                    $stats = [
                        'approved_rows' => 0,
                        'creators_created' => 0,
                        'bookings_created' => 0,
                        'bookings_updated' => 0,
                        'videos_created' => 0,
                        'videos_updated' => 0,
                        'videos_skipped_conflict' => 0,
                    ];

                    SampleSheetSyncRun::create([
                        'spreadsheet_id' => $spreadsheetId,
                        'label' => $label,
                        'owner_id' => $owner->id,
                        'triggered_by' => $triggeredBy?->id,
                        'content_hash' => $hash,
                        'status' => 'unchanged',
                        'stats' => $stats,
                        'warnings' => [],
                    ]);

                    return [
                        'spreadsheet_id' => $spreadsheetId,
                        'label' => $label,
                        'status' => 'unchanged',
                        'content_hash' => $hash,
                        'stats' => $stats,
                        'warnings' => [],
                        'error' => null,
                    ];
                }
            }

            $parsed = $this->reader->read($path);
            $warnings = [];
            $stats = [
                'approved_rows' => count($parsed['entries']),
                'skipped_unapproved' => $parsed['stats']['skipped_unapproved'],
                'creators_created' => 0,
                'bookings_created' => 0,
                'bookings_updated' => 0,
                'bookings_pruned' => 0,
                'videos_created' => 0,
                'videos_updated' => 0,
                'videos_skipped_conflict' => 0,
            ];

            $apply = function () use ($parsed, $source, $owner, &$stats, &$warnings, $dryRun): void {
                $syncedKeys = [];
                foreach ($parsed['entries'] as $entry) {
                    $syncedKeys[] = $this->syncEntry($entry, $source, $owner, $stats, $warnings, $dryRun);
                }

                if ($syncedKeys !== []) {
                    $prefix = 'sample:'.substr($source['spreadsheet_id'], 0, 16).':';
                    $staleQuery = Booking::query()
                        ->where('owner_id', $owner->id)
                        ->where('external_key', 'like', $prefix.'%')
                        ->whereNotIn('external_key', $syncedKeys)
                        ->doesntHave('videos')
                        ->doesntHave('payments');

                    $stats['bookings_pruned'] = (clone $staleQuery)->count();
                    if (! $dryRun && $stats['bookings_pruned'] > 0) {
                        $staleQuery->delete();
                    }
                }
            };

            if ($dryRun) {
                $apply();
            } else {
                DB::transaction($apply);

                SampleSheetSyncRun::create([
                    'spreadsheet_id' => $spreadsheetId,
                    'label' => $label,
                    'owner_id' => $owner->id,
                    'triggered_by' => $triggeredBy?->id,
                    'content_hash' => $hash,
                    'status' => 'synced',
                    'stats' => $stats,
                    'warnings' => array_slice($warnings, 0, 50),
                ]);
            }

            return [
                'spreadsheet_id' => $spreadsheetId,
                'label' => $label,
                'status' => $dryRun ? 'dry_run' : 'synced',
                'content_hash' => $hash,
                'stats' => $stats,
                'warnings' => $warnings,
                'error' => null,
            ];
        } catch (Throwable $e) {
            if (! $dryRun) {
                SampleSheetSyncRun::create([
                    'spreadsheet_id' => $spreadsheetId,
                    'label' => $label,
                    'owner_id' => $owner->id,
                    'triggered_by' => $triggeredBy?->id,
                    'content_hash' => null,
                    'status' => 'failed',
                    'stats' => [],
                    'warnings' => [],
                    'error' => mb_strimwidth($e->getMessage(), 0, 1000, '…'),
                ]);
            }

            return [
                'spreadsheet_id' => $spreadsheetId,
                'label' => $label,
                'status' => 'failed',
                'content_hash' => null,
                'stats' => [],
                'warnings' => [],
                'error' => $e->getMessage(),
            ];
        } finally {
            if ($tempFile !== null && is_file($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    private function downloadWorkbook(string $spreadsheetId): string
    {
        $url = "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/export?format=xlsx";
        $response = Http::timeout(45)
            ->retry(2, 500)
            ->withHeaders(['User-Agent' => 'ForestBookingSync/1.0'])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("Không tải được Google Sheet ({$spreadsheetId}), HTTP {$response->status()}.");
        }

        $body = $response->body();
        if (! str_starts_with($body, 'PK')) {
            throw new RuntimeException("Google Sheet ({$spreadsheetId}) không trả về file .xlsx hợp lệ (kiểm tra quyền chia sẻ sheet).");
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array{spreadsheet_id: string, label: string, brand: string, default_product: string}  $source
     * @param  array<string, int>  $stats
     * @param  list<string>  $warnings
     */
    private function syncEntry(
        array $entry,
        array $source,
        User $owner,
        array &$stats,
        array &$warnings,
        bool $dryRun,
    ): string {
        $tiktokId = $entry['tiktok_id'];
        $productId = $this->resolveProductId($entry, $source);
        $productKey = $entry['product_code'] ?: (string) ($productId ?? 'default');
        $externalKey = sprintf(
            'sample:%s:%s:%s:%s',
            substr($source['spreadsheet_id'], 0, 16),
            substr($entry['month'], 0, 7),
            $tiktokId,
            $productKey
        );

        $creator = Creator::where('tiktok_id', $tiktokId)->first();
        if (! $creator) {
            $stats['creators_created']++;
            if (! $dryRun) {
                $creator = Creator::create([
                    'name' => $entry['display_name'] ?: $tiktokId,
                    'tiktok_id' => $tiktokId,
                    'owner_id' => $owner->id,
                    'created_by' => $owner->id,
                ]);
            }
        } elseif ($creator->owner_id === null && ! $dryRun) {
            $creator->owner_id = $owner->id;
            $creator->save();
        }

        $existingBooking = Booking::where('external_key', $externalKey)->first();
        $videoCount = count($entry['videos']);
        $requestedItem = $entry['requested_item'] ?: $entry['product_name'];
        $sampleFields = [
            'sample_followers' => $entry['followers'] ? mb_substr($entry['followers'], 0, 40) : null,
            'sample_revenue_30d' => $entry['revenue_30d'] ? mb_substr($entry['revenue_30d'], 0, 60) : null,
            'sample_product_code' => $entry['product_code'] ? mb_substr($entry['product_code'], 0, 60) : null,
            'sample_requested_item' => $requestedItem ? mb_substr($requestedItem, 0, 160) : null,
            'sample_order_status' => $entry['order_status'] ? mb_substr($entry['order_status'], 0, 80) : null,
            'sample_tracking_status' => $entry['tracking_status'] ? mb_substr($entry['tracking_status'], 0, 80) : null,
            'sample_live_count' => (int) ($entry['live_count'] ?? 0),
        ];
        $notes = 'Nguồn: '.$source['label'];

        $booking = $existingBooking;
        if (! $existingBooking) {
            $stats['bookings_created']++;
            if (! $dryRun && $creator) {
                $booking = Booking::create([
                    'code' => $this->generateBookingCode($entry['month']),
                    'external_key' => $externalKey,
                    'creator_id' => $creator->id,
                    'owner_id' => $owner->id,
                    'cooperation_month' => $entry['month'],
                    'fee' => 0,
                    'fee_type' => 'batch',
                    'promised_clips' => max(1, $videoCount),
                    'sample_products' => $productId ? [$productId] : [],
                    'sample_status' => 'sent',
                    'sent_at' => $entry['approved_date'],
                    'status' => 'active',
                    'notes' => $notes,
                    ...$sampleFields,
                ]);
            }
        } else {
            $updates = [];
            if ($existingBooking->owner_id !== $owner->id) {
                $warnings[] = "Booking {$existingBooking->code} ({$tiktokId}) đang thuộc nhân viên khác, bỏ qua cập nhật.";

                return $externalKey;
            }
            if ($productId && $existingBooking->sample_products !== [$productId]) {
                $updates['sample_products'] = [$productId];
            }
            if ($entry['approved_date'] && $existingBooking->sent_at?->toDateString() !== $entry['approved_date']) {
                $updates['sent_at'] = $entry['approved_date'];
            }
            if ($videoCount > (int) $existingBooking->promised_clips) {
                $updates['promised_clips'] = $videoCount;
            }
            foreach ($sampleFields as $field => $value) {
                if ($value !== null && $value !== 0 && $existingBooking->{$field} !== $value) {
                    $updates[$field] = $value;
                }
            }
            if ($updates !== []) {
                $stats['bookings_updated']++;
                if (! $dryRun) {
                    $existingBooking->fill($updates)->save();
                }
            }
        }

        foreach ($entry['videos'] as $videoData) {
            $this->syncVideo($videoData, $tiktokId, $booking, $productId, $owner, $stats, $warnings, $dryRun);
        }

        if (! $dryRun && $booking) {
            $booking->refreshStage();
        }

        return $externalKey;
    }

    /**
     * @param  array{url: string, ads_code: ?string}  $videoData
     * @param  array<string, int>  $stats
     * @param  list<string>  $warnings
     */
    private function syncVideo(
        array $videoData,
        string $tiktokId,
        ?Booking $booking,
        ?int $productId,
        User $owner,
        array &$stats,
        array &$warnings,
        bool $dryRun,
    ): void {
        $parsed = ResolveTikTokLink::parseFull($videoData['url']);
        if (! $parsed && ResolveTikTokLink::isShort($videoData['url'])) {
            $parsed = $this->linkResolver->resolve($videoData['url']);
        }

        if (! $parsed) {
            $warnings[] = "Bỏ qua link không hợp lệ của @{$tiktokId}: {$videoData['url']}";

            return;
        }

        $videoKey = $parsed['video_id'];
        $canonicalUrl = ResolveTikTokLink::canonical($parsed['handle'] ?: $tiktokId, $videoKey);
        $existing = Video::with('booking')->where('video_key', $videoKey)->first();

        if ($existing) {
            if ($existing->booking && $existing->booking->owner_id !== $owner->id) {
                $stats['videos_skipped_conflict']++;
                $warnings[] = "Video {$videoKey} (@{$tiktokId}) đã thuộc đợt {$existing->booking->code} của nhân viên khác.";

                return;
            }

            if ($videoData['ads_code'] && blank($existing->ads_code)) {
                $stats['videos_updated']++;
                if (! $dryRun) {
                    $existing->ads_code = $videoData['ads_code'];
                    $existing->save();
                }
            }

            return;
        }

        $stats['videos_created']++;
        if (! $dryRun && $booking) {
            Video::create([
                'booking_id' => $booking->id,
                'product_id' => $productId,
                'video_key' => $videoKey,
                'url' => $canonicalUrl,
                'source_product' => null,
                'published_at' => null,
                'ads_code' => $videoData['ads_code'],
                'clip_fee' => null,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array{spreadsheet_id: string, label: string, brand: string, default_product: string}  $source
     */
    private function resolveProductId(array $entry, array $source): ?int
    {
        foreach ([$entry['product_code'], $entry['product_name']] as $candidate) {
            if ($candidate && ($id = Product::resolve($candidate))) {
                return $id;
            }
        }

        return Product::resolve($source['brand'].' '.$source['default_product'])
            ?? Product::resolve($source['default_product']);
    }

    private function generateBookingCode(string $month): string
    {
        $prefix = 'SM-'.substr(str_replace('-', '', $month), 0, 6).'-';
        $last = Booking::where('code', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('code');
        $seq = $last ? ((int) substr((string) $last, strlen($prefix)) + 1) : 1;

        while (Booking::where('code', $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT))->exists()) {
            $seq++;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
