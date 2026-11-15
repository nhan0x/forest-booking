<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Spreadsheet\BookingWorkbookReader;

/**
 * Re-imports the latest Google Sheets export while staff still work in both places:
 * unchanged rows are skipped, new rows are added, edited rows go back to the review queue.
 */
final class SyncBookingSheet
{
    /** Other names the Sheet uses for an existing staff account. */
    public const OWNER_ALIASES = ['Ngân' => 'Minh Ngân', 'Minh Ngân Khoa' => 'Minh Ngân'];

    public const UNASSIGNED = '(chưa ghi phụ trách)';

    public function __construct(private BookingWorkbookReader $reader, private ImportBookingSnapshot $importer) {}

    /**
     * Sheet owner name → staff account id, matched by account name plus the known aliases.
     *
     * @return array<string, int>
     */
    public function staffOwners(): array
    {
        $staff = User::where('role', 'staff')->pluck('id', 'name')->map(fn ($id) => (int) $id)->all();
        foreach (self::OWNER_ALIASES as $alias => $name) {
            if (isset($staff[$name]) && ! isset($staff[$alias])) {
                $staff[$alias] = $staff[$name];
            }
        }

        return $staff;
    }

    /**
     * @param  array<string, int>|null  $owners  defaults to {@see staffOwners()}
     * @return array{total: int, imported: int, skipped_owners: array<string, int>, stats: array<string, int>}
     */
    public function handle(string $path, int $year, ?array $owners = null, bool $dryRun = false, ?string $tabs = null, ?string $yearOf = null): array
    {
        $owners ??= $this->staffOwners();
        $snapshot = $this->reader->read($path, $tabs, $yearOf);
        $rows = collect($snapshot['rows']);
        $mapped = $rows->filter(fn (array $row) => isset($owners[$row['owner']]));
        $snapshot['rows'] = $mapped->values()->all();

        return [
            'total' => $rows->count(),
            'imported' => $mapped->count(),
            'skipped_owners' => $rows->reject(fn (array $row) => isset($owners[$row['owner']]))->countBy(fn (array $row) => $row['owner'] ?: self::UNASSIGNED)->all(),
            'stats' => $this->importer->handle($snapshot, $year, $owners, $dryRun),
        ];
    }
}
