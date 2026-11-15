<?php

namespace App\Modules\Booking\Infrastructure\Spreadsheet;

use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Turns the .xlsx export of "BOOKING FOREST HAIR" into the snapshot array ImportBookingSnapshot expects,
 * using scripts/read_booking_workbook.py (keeps merged KOC ID ranges and raw cells).
 */
class BookingWorkbookReader
{
    /** Tab markers in the workbook, longest first. "BOOKING KOC=" reads the owner column per row. */
    public const DEFAULT_TABS = 'MINH NGÂN=Minh Ngân,KHÁNH NHƯ=Khánh Như,CỦA NHƯ=Khánh Như,GIA NHUNG=Gia Nhung,BOOKING KOC=,THẢO=Thảo,NGÂN=Ngân';

    /** Tabs that belong to a different year than the one chosen for the import. */
    public const DEFAULT_YEAR_OF = 'BOOKING KOC T12=2025';

    /**
     * @return array{spreadsheet_id: string, sha256: string, rows: list<array<string, mixed>>}
     */
    public function read(string $path, ?string $tabs = null, ?string $yearOf = null): array
    {
        $reader = new Process(['python3', '-I', base_path('scripts/read_booking_workbook.py'), $path, '--owners', $tabs ?: self::DEFAULT_TABS, '--year-of', $yearOf ?: self::DEFAULT_YEAR_OF]);
        try {
            $reader->setTimeout(300)->mustRun();
        } catch (ProcessFailedException) {
            $reason = trim((string) collect(explode("\n", trim($reader->getErrorOutput())))->last());
            throw new RuntimeException('Không đọc được file. Hãy tải lại từ Google Sheets: Tệp → Tải xuống → Microsoft Excel (.xlsx).'.($reason !== '' ? ' Chi tiết: '.mb_strimwidth($reason, 0, 200, '…') : ''));
        }

        return json_decode($reader->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
