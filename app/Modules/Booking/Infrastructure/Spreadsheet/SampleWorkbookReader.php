<?php

namespace App\Modules\Booking\Infrastructure\Spreadsheet;

use Carbon\CarbonImmutable;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Pure-PHP reader for Thu Thảo's sample-seeding Google Sheets (.xlsx export).
 *
 * Reads approved rows ("Duyệt hàng mẫu") from month tabs (Tháng 1..12) and pairs
 * them with video links and Spark Ads codes from the Tracking / Tracking video tab.
 */
final class SampleWorkbookReader
{
    private const EXCEL_ERRORS = ['#REF!', '#N/A', '#VALUE!', '#NAME?', '#DIV/0!', '#NUM!', '#NULL!', '#ERROR!'];

    /**
     * @return array{
     *     entries: list<array{
     *         month: string,
     *         tiktok_id: string,
     *         display_name: string,
     *         product_code: ?string,
     *         product_name: ?string,
     *         requested_item: ?string,
     *         order_status: ?string,
     *         followers: ?string,
     *         revenue_30d: ?string,
     *         approved_date: ?string,
     *         tracking_status: ?string,
     *         live_count: int,
     *         videos: list<array{url: string, ads_code: ?string}>
     *     }>,
     *     stats: array{
     *         month_tabs: list<string>,
     *         tracking_tab: ?string,
     *         approved_rows: int,
     *         skipped_unapproved: int,
     *         tracking_rows: int,
     *         video_links: int
     *     }
     * }
     */
    public function read(string $path, ?int $defaultYear = null): array
    {
        $sheets = $this->loadWorkbookSheets($path);
        $year = $defaultYear ?? now()->year;

        $approved = [];
        $monthTabs = [];
        $skippedUnapproved = 0;
        $latestMonthKey = null;

        foreach ($sheets as $name => $rows) {
            $monthNumber = $this->parseMonthTabNumber($name);
            if ($monthNumber !== null) {
                $monthTabs[] = $name;
                $tabYear = $this->resolveYearForMonth($monthNumber, $year);
                $monthKey = sprintf('%04d-%02d-01', $tabYear, $monthNumber);
                if ($latestMonthKey === null || $monthKey > $latestMonthKey) {
                    $latestMonthKey = $monthKey;
                }
                $parsed = $this->parseApprovalTab($rows, $monthKey, $tabYear);
                $skippedUnapproved += $parsed['skipped'];

                foreach ($parsed['rows'] as $row) {
                    $approved[] = $row;
                }
            }
        }

        $fallbackMonthKey = $latestMonthKey ?? sprintf('%04d-%02d-01', $year, now()->month);

        foreach ($sheets as $name => $rows) {
            if (! $this->isExtraApprovalTab($name)) {
                continue;
            }

            $monthTabs[] = $name;
            $parsed = $this->parseApprovalTab($rows, $fallbackMonthKey, $year);
            $skippedUnapproved += $parsed['skipped'];

            foreach ($parsed['rows'] as $row) {
                $approved[] = $row;
            }
        }

        $trackingTab = null;
        $trackingRows = [];
        foreach ($sheets as $name => $rows) {
            if (str_contains(mb_strtolower($name), 'tracking')) {
                $trackingTab = $name;
                $trackingRows = $this->parseTrackingTab($rows);
                break;
            }
        }

        return $this->mergeTracking($approved, $trackingRows, $fallbackMonthKey, [
            'month_tabs' => $monthTabs,
            'tracking_tab' => $trackingTab,
            'approved_rows' => count($approved),
            'skipped_unapproved' => $skippedUnapproved,
            'tracking_rows' => count($trackingRows),
            'video_links' => 0,
        ]);
    }

    /**
     * @return array<string, list<array<int, string>>>
     */
    private function loadWorkbookSheets(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Không tìm thấy file workbook để đọc.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Không mở được file .xlsx từ Google Sheets.');
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $rels = $this->readRelationships($zip);
            $workbookXml = $zip->getFromName('xl/workbook.xml');
            if ($workbookXml === false) {
                throw new RuntimeException('File .xlsx thiếu cấu trúc workbook.xml.');
            }

            $workbook = $this->parseXml($workbookXml);
            $workbook->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheets = [];

            foreach ($workbook->xpath('//s:sheets/s:sheet') ?: [] as $sheetNode) {
                $attrs = $sheetNode->attributes();
                $relAttrs = $sheetNode->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $name = (string) ($attrs['name'] ?? '');
                $relId = (string) ($relAttrs['id'] ?? '');
                $target = $rels[$relId] ?? null;
                if ($name === '' || ! $target) {
                    continue;
                }

                $entryPath = 'xl/'.ltrim($target, '/');
                if (str_starts_with($entryPath, 'xl/xl/')) {
                    $entryPath = substr($entryPath, 3);
                }

                $sheetXml = $zip->getFromName($entryPath);
                if ($sheetXml === false) {
                    continue;
                }

                $sheets[$name] = $this->readSheetRows($sheetXml, $sharedStrings);
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $root = $this->parseXml($xml);
        $root->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $strings = [];

        foreach ($root->xpath('//s:si') ?: [] as $si) {
            $si->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $parts = [];
            foreach ($si->xpath('.//s:t') ?: [] as $t) {
                $parts[] = (string) $t;
            }
            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    private function readRelationships(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($xml === false) {
            return [];
        }

        $root = $this->parseXml($xml);
        $rels = [];
        foreach ($root->children() as $rel) {
            $attrs = $rel->attributes();
            $id = (string) ($attrs['Id'] ?? '');
            $target = (string) ($attrs['Target'] ?? '');
            if ($id !== '' && $target !== '') {
                $rels[$id] = $target;
            }
        }

        return $rels;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<array<int, string>>
     */
    private function readSheetRows(string $sheetXml, array $sharedStrings): array
    {
        $ws = $this->parseXml($sheetXml);
        $ws->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = [];

        foreach ($ws->xpath('//s:sheetData/s:row') ?: [] as $rowNode) {
            $rowNode->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $cells = [];
            foreach ($rowNode->xpath('s:c') ?: [] as $cell) {
                $attrs = $cell->attributes();
                $ref = (string) ($attrs['r'] ?? '');
                $type = (string) ($attrs['t'] ?? '');
                $col = $this->columnIndex($ref);
                if ($col <= 0) {
                    continue;
                }

                $value = '';
                if ($type === 's') {
                    $idx = (int) ($cell->v ?? -1);
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $cell->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                    $parts = [];
                    foreach ($cell->xpath('.//s:t') ?: [] as $t) {
                        $parts[] = (string) $t;
                    }
                    $value = implode('', $parts);
                } elseif ($type === 'e') {
                    $value = '';
                } elseif (isset($cell->v)) {
                    $value = (string) $cell->v;
                }

                $value = $this->sanitizeCell($value);
                if ($value !== '') {
                    $cells[$col] = $value;
                }
            }

            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    private function parseXml(string $xml): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $element = simplexml_load_string($xml);
            if (! $element instanceof SimpleXMLElement) {
                throw new RuntimeException('Nội dung XML trong file .xlsx không hợp lệ.');
            }

            return $element;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function columnIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return $index;
    }

    private function sanitizeCell(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || in_array(strtoupper($trimmed), self::EXCEL_ERRORS, true)) {
            return '';
        }

        return $trimmed;
    }

    private function parseMonthTabNumber(string $tabName): ?int
    {
        $normalized = mb_strtolower(trim($tabName));
        if (preg_match('/^(?:tháng|thang|t)\s*(\d{1,2})\b/u', $normalized, $m)) {
            $month = (int) $m[1];

            return $month >= 1 && $month <= 12 ? $month : null;
        }

        return null;
    }

    private function isExtraApprovalTab(string $tabName): bool
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $tabName)));

        return str_contains($normalized, 'đi ngoài') || str_contains($normalized, 'di ngoai');
    }

    private function resolveYearForMonth(int $month, int $defaultYear): int
    {
        if (now()->month <= 2 && $month >= 11) {
            return $defaultYear - 1;
        }

        return $defaultYear;
    }

    /**
     * @param  list<array<int, string>>  $rows
     * @return array{rows: list<array<string, mixed>>, skipped: int}
     */
    private function parseApprovalTab(array $rows, string $monthKey, int $year): array
    {
        $headerIdx = null;
        $cols = [];

        foreach ($rows as $idx => $row) {
            if ($idx > 10) {
                break;
            }
            $mapped = $this->mapApprovalHeaders($row);
            if (isset($mapped['handle'])) {
                $headerIdx = $idx;
                $cols = $mapped;
                break;
            }
        }

        if ($headerIdx === null) {
            return ['rows' => [], 'skipped' => 0];
        }

        $result = [];
        $skipped = 0;

        foreach (array_slice($rows, $headerIdx + 1) as $row) {
            $rawHandle = $row[$cols['handle']] ?? '';
            $handle = $this->normalizeHandle($rawHandle);
            if ($handle === null) {
                continue;
            }

            $status = $cols['status'] ? ($row[$cols['status']] ?? '') : '';
            if (! $this->isApprovedStatus($status)) {
                $skipped++;

                continue;
            }

            $productCode = $this->extractProductCode($row, $cols['product_code']);
            $productName = $cols['product_name'] ? ($row[$cols['product_name']] ?? null) : null;
            $requestedItem = $cols['requested_item'] ? ($row[$cols['requested_item']] ?? null) : null;
            $orderStatus = $cols['order_status'] ? ($row[$cols['order_status']] ?? null) : null;
            $followers = $cols['followers'] ? ($row[$cols['followers']] ?? null) : null;
            $revenue = $cols['revenue'] ? ($row[$cols['revenue']] ?? null) : null;
            $approvedDate = $cols['date'] ? $this->parseShortDate($row[$cols['date']] ?? '', $year) : null;

            $result[] = [
                'month' => $monthKey,
                'tiktok_id' => $handle,
                'display_name' => $this->extractDisplayName($rawHandle, $handle),
                'product_code' => $productCode,
                'product_name' => $productName ? trim(preg_replace('/\s+/u', ' ', $productName)) : null,
                'requested_item' => $requestedItem ? trim(preg_replace('/\s+/u', ' ', $requestedItem)) : null,
                'order_status' => $orderStatus ? trim(preg_replace('/\s+/u', ' ', $orderStatus)) : null,
                'followers' => $followers ? trim(preg_replace('/\s+/u', ' ', $followers)) : null,
                'revenue_30d' => $revenue ? trim(preg_replace('/\s+/u', ' ', $revenue)) : null,
                'approved_date' => $approvedDate,
                'tracking_status' => null,
                'live_count' => 0,
                'videos' => [],
            ];
        }

        return ['rows' => $result, 'skipped' => $skipped];
    }

    /**
     * @param  array<int, string>  $row
     * @return array{
     *     date: ?int,
     *     handle: ?int,
     *     followers: ?int,
     *     revenue: ?int,
     *     status: ?int,
     *     order_status: ?int,
     *     product_code: list<int>,
     *     product_name: ?int,
     *     requested_item: ?int
     * }
     */
    private function mapApprovalHeaders(array $row): array
    {
        $map = [
            'date' => null,
            'handle' => null,
            'followers' => null,
            'revenue' => null,
            'status' => null,
            'order_status' => null,
            'product_code' => [],
            'product_name' => null,
            'requested_item' => null,
        ];

        foreach ($row as $col => $text) {
            $label = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
            if (str_contains($label, 'doanh thu')) {
                $map['revenue'] = $col;
            } elseif ($label === 'stt' || str_contains($label, 'ngày')) {
                $map['date'] ??= $col;
            } elseif ($label === 'tài khoản' || $label === 'tai khoan') {
                $map['handle'] = $col;
            } elseif (str_contains($label, 'người theo dõi') || str_contains($label, 'follower')) {
                $map['followers'] = $col;
            } elseif ($label === 'trạng thái' || $label === 'trang thai') {
                $map['status'] = $col;
            } elseif (str_contains($label, 'trạng thái đơn') || str_contains($label, 'trang thai don')) {
                $map['order_status'] = $col;
            } elseif (str_contains($label, 'id sản phẩm') || str_contains($label, 'mã sản phẩm')) {
                $map['product_code'][] = $col;
            } elseif ($label === 'ghi chú') {
                $map['product_code'][] = $col;
            } elseif (str_contains($label, 'tên sản phẩm') || $label === 'column 1') {
                $map['product_name'] ??= $col;
            } elseif (str_contains($label, 'yêu cầu')) {
                $map['requested_item'] = $col;
            }
        }

        return $map;
    }

    /**
     * @param  list<array<int, string>>  $rows
     * @return list<array{
     *     tiktok_id: string,
     *     product_code: ?string,
     *     status: ?string,
     *     videos: list<array{url: string, ads_code: ?string}>
     * }>
     */
    private function parseTrackingTab(array $rows): array
    {
        $headerIdx = null;
        $cols = [];

        foreach ($rows as $idx => $row) {
            if ($idx > 10) {
                break;
            }
            $mapped = $this->mapTrackingHeaders($row);
            if (isset($mapped['handle'], $mapped['links'])) {
                $headerIdx = $idx;
                $cols = $mapped;
                break;
            }
        }

        if ($headerIdx === null) {
            return [];
        }

        $result = [];
        foreach (array_slice($rows, $headerIdx + 1) as $row) {
            $handle = $this->normalizeHandle($row[$cols['handle']] ?? '');
            if ($handle === null) {
                continue;
            }

            $linksRaw = $row[$cols['links']] ?? '';
            $sparkRaw = $cols['spark_ads'] ? ($row[$cols['spark_ads']] ?? '') : '';
            $urls = $this->extractVideoUrls($linksRaw);
            $codes = $this->extractSparkAdsCodes($sparkRaw);

            $videos = [];
            foreach ($urls as $i => $url) {
                $videos[] = [
                    'url' => $url,
                    'ads_code' => $codes[$i] ?? null,
                ];
            }

            $productCode = $this->extractProductCode($row, $cols['product_code'] ? [$cols['product_code']] : []);
            $status = $cols['status'] ? ($row[$cols['status']] ?? null) : null;
            $liveRaw = $cols['live_count'] ? ($row[$cols['live_count']] ?? '') : '';
            $liveCount = is_numeric($liveRaw) ? max(0, (int) round((float) $liveRaw)) : 0;

            $result[] = [
                'tiktok_id' => $handle,
                'product_code' => $productCode,
                'status' => $status,
                'live_count' => $liveCount,
                'videos' => $videos,
            ];
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $row
     * @return array{handle: ?int, status: ?int, links: ?int, product_code: ?int, spark_ads: ?int, live_count: ?int}
     */
    private function mapTrackingHeaders(array $row): array
    {
        $map = [
            'handle' => null,
            'status' => null,
            'links' => null,
            'product_code' => null,
            'spark_ads' => null,
            'live_count' => null,
        ];

        foreach ($row as $col => $text) {
            $label = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
            if ($label === 'tài khoản' || $label === 'tai khoan') {
                $map['handle'] = $col;
            } elseif ($label === 'trạng thái' || $label === 'trang thai') {
                $map['status'] = $col;
            } elseif ($label === 'link' || str_contains($label, 'link video')) {
                $map['links'] = $col;
            } elseif (str_contains($label, 'mã sản phẩm') || str_contains($label, 'id sản phẩm')) {
                $map['product_code'] = $col;
            } elseif (str_contains($label, 'spark')) {
                $map['spark_ads'] = $col;
            } elseif (str_contains($label, 'live')) {
                $map['live_count'] = $col;
            }
        }

        return $map;
    }

    /**
     * Builds the final entries list using Tracking / Tracking video as the authoritative
     * source of truth when present, enriching each row with approval metadata from month
     * tabs (Tháng 11, Tháng 12, ĐI NGOÀI).
     *
     * @param  list<array<string, mixed>>  $approved
     * @param  list<array{tiktok_id: string, product_code: ?string, status: ?string, live_count: int, videos: list<array{url: string, ads_code: ?string}>}>  $trackingRows
     * @param  array{month_tabs: list<string>, tracking_tab: ?string, approved_rows: int, skipped_unapproved: int, tracking_rows: int, video_links: int}  $stats
     * @return array{entries: list<array<string, mixed>>, stats: array{month_tabs: list<string>, tracking_tab: ?string, approved_rows: int, skipped_unapproved: int, tracking_rows: int, video_links: int}}
     */
    private function mergeTracking(array $approved, array $trackingRows, string $fallbackMonthKey, array $stats): array
    {
        if ($trackingRows === []) {
            $indexed = [];
            foreach ($approved as $entry) {
                $key = $this->entryKey($entry['month'], $entry['tiktok_id'], $entry['product_code']);
                if (! isset($indexed[$key])) {
                    $indexed[$key] = $entry;
                }
            }

            $entries = array_values($indexed);
            $stats['approved_rows'] = count($entries);
            $stats['video_links'] = 0;

            return ['entries' => $entries, 'stats' => $stats];
        }

        // Index approval rows as queues so each Tracking row consumes its matching approval metadata.
        $byHandleAndProduct = [];
        $byHandle = [];
        foreach ($approved as $idx => $entry) {
            $byHandle[$entry['tiktok_id']][] = $idx;
            if ($entry['product_code']) {
                $byHandleAndProduct[$entry['tiktok_id'].'|'.$entry['product_code']][] = $idx;
            }
        }
        $consumed = [];

        $pickApproval = function (string $handle, ?string $productCode) use ($approved, &$byHandleAndProduct, &$byHandle, &$consumed): ?array {
            if ($productCode) {
                foreach ($byHandleAndProduct[$handle.'|'.$productCode] ?? [] as $idx) {
                    if (! isset($consumed[$idx])) {
                        $consumed[$idx] = true;

                        return $approved[$idx];
                    }
                }
                // Fallback to already-consumed exact match for metadata enrichment if duplicated in Tracking.
                $exact = $byHandleAndProduct[$handle.'|'.$productCode] ?? [];
                if ($exact !== []) {
                    return $approved[$exact[array_key_last($exact)]];
                }
            } else {
                foreach ($byHandle[$handle] ?? [] as $idx) {
                    if (! isset($consumed[$idx])) {
                        $consumed[$idx] = true;

                        return $approved[$idx];
                    }
                }
                $any = $byHandle[$handle] ?? [];
                if ($any !== []) {
                    return $approved[$any[array_key_last($any)]];
                }
            }

            return null;
        };

        $indexed = [];
        foreach ($trackingRows as $track) {
            $meta = $pickApproval($track['tiktok_id'], $track['product_code']);
            $month = $meta['month'] ?? $fallbackMonthKey;
            $productCode = $track['product_code'] ?: ($meta['product_code'] ?? null);
            $key = $this->entryKey($month, $track['tiktok_id'], $productCode);

            if (! isset($indexed[$key])) {
                $indexed[$key] = [
                    'month' => $month,
                    'tiktok_id' => $track['tiktok_id'],
                    'display_name' => $meta['display_name'] ?? $track['tiktok_id'],
                    'product_code' => $productCode,
                    'product_name' => $meta['product_name'] ?? null,
                    'requested_item' => $meta['requested_item'] ?? null,
                    'order_status' => $meta['order_status'] ?? null,
                    'followers' => $meta['followers'] ?? null,
                    'revenue_30d' => $meta['revenue_30d'] ?? null,
                    'approved_date' => $meta['approved_date'] ?? null,
                    'tracking_status' => $track['status'],
                    'live_count' => (int) ($track['live_count'] ?? 0),
                    'videos' => [],
                ];
            } else {
                if ($track['status']) {
                    $indexed[$key]['tracking_status'] = $track['status'];
                }
                if ($track['live_count'] > 0) {
                    $indexed[$key]['live_count'] = max((int) $indexed[$key]['live_count'], $track['live_count']);
                }
            }

            if ($track['videos'] !== []) {
                $existingUrls = array_column($indexed[$key]['videos'], 'url');
                foreach ($track['videos'] as $video) {
                    if (! in_array($video['url'], $existingUrls, true)) {
                        $indexed[$key]['videos'][] = $video;
                        $existingUrls[] = $video['url'];
                    }
                }
            }
        }

        $entries = array_values($indexed);
        $totalVideos = 0;
        foreach ($entries as $entry) {
            $totalVideos += count($entry['videos']);
        }
        $stats['approved_rows'] = count($entries);
        $stats['video_links'] = $totalVideos;

        return ['entries' => $entries, 'stats' => $stats];
    }

    private function entryKey(string $month, string $tiktokId, ?string $productCode): string
    {
        return $month.'|'.$tiktokId.'|'.($productCode ?: 'default');
    }

    private function isApprovedStatus(string $status): bool
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $status)));
        if ($normalized === '' || str_contains($normalized, 'không duyệt') || str_contains($normalized, 'khong duyet')) {
            return false;
        }

        return str_contains($normalized, 'duyệt hàng mẫu') || str_contains($normalized, 'duyet hang mau');
    }

    private function normalizeHandle(string $raw): ?string
    {
        $lines = preg_split('/\R/u', trim($raw)) ?: [];
        $first = '';
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '') {
                $first = $line;
                break;
            }
        }

        $handle = mb_strtolower(ltrim(trim($first), '@'));
        if ($handle === '' || in_array($handle, ['tài khoản', 'tai khoan', 'stt'], true)) {
            return null;
        }
        if (str_contains($handle, ' ')) {
            $parts = preg_split('/\s+/u', $handle) ?: [];
            $handle = $parts[0] ?? '';
        }

        return $handle !== '' ? $handle : null;
    }

    private function extractDisplayName(string $raw, string $fallbackHandle): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', trim($raw)) ?: [])));
        if (count($lines) >= 2 && $lines[1] !== '') {
            return mb_strimwidth($lines[1], 0, 120, '…');
        }

        return $fallbackHandle;
    }

    /**
     * @param  array<int, string>  $row
     * @param  list<int>  $candidateCols
     */
    private function extractProductCode(array $row, array $candidateCols): ?string
    {
        foreach ($candidateCols as $col) {
            $raw = trim((string) ($row[$col] ?? ''));
            if (preg_match('/\b(\d{15,22})\b/', $raw, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    private function parseShortDate(string $raw, int $year): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?$/', $raw, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $y = isset($m[3]) ? ((int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3]) : $year;
            if (checkdate($month, $day, $y)) {
                return CarbonImmutable::create($y, $month, $day)->toDateString();
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function extractVideoUrls(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        preg_match_all('~https?://[^\s<>"\']+~i', $raw, $matches);
        $urls = [];
        foreach ($matches[0] ?? [] as $url) {
            $clean = rtrim(trim($url), ',;.)]');
            if ($clean !== '' && ! in_array($clean, $urls, true)) {
                $urls[] = $clean;
            }
        }

        return $urls;
    }

    /**
     * Extracts TikTok Spark Ads authorization codes (e.g. "#abc...=") while discarding
     * trailing garbage such as "2,471 mẫu".
     *
     * @return list<string>
     */
    private function extractSparkAdsCodes(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        preg_match_all('/#[A-Za-z0-9+\/_-]{20,}=*/', $raw, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }
}
