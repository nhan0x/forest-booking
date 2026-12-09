<?php

namespace App\Shared\Export;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Smallest possible .xlsx writer (bold header, numbers kept numeric) so finance can open exports
 * in Excel without adding a spreadsheet dependency.
 */
final class XlsxWriter
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, string|int|float|null>>  $rows
     */
    public static function download(string $fileName, string $sheetName, array $headers, iterable $rows): BinaryFileResponse
    {
        return self::downloadSheets($fileName, [['name' => $sheetName, 'headers' => $headers, 'rows' => $rows]]);
    }

    /**
     * @param  list<array{name: string, headers: list<string>, rows: iterable<array<int, string|int|float|null>>, widths?: list<int>}>  $sheets
     */
    public static function downloadSheets(string $fileName, array $sheets): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        self::writeSheets($path, $sheets);

        return response()->download($path, $fileName, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, string|int|float|null>>  $rows
     */
    public static function write(string $path, string $sheetName, array $headers, iterable $rows): void
    {
        self::writeSheets($path, [['name' => $sheetName, 'headers' => $headers, 'rows' => $rows]]);
    }

    /**
     * Sheet names must be unique and must not contain \ / ? * [ ] or :.
     *
     * @param  list<array{name: string, headers: list<string>, rows: iterable<array<int, string|int|float|null>>, widths?: list<int>}>  $sheets
     */
    public static function writeSheets(string $path, array $sheets): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được file Excel.');
        }
        $types = $entries = $definedNames = $relations = '';
        foreach (array_values($sheets) as $index => $sheet) {
            $id = $index + 1;
            $name = self::escape(mb_substr($sheet['name'], 0, 31));
            $xmlRows = [self::row(1, $sheet['headers'], true)];
            $n = 1;
            foreach ($sheet['rows'] as $row) {
                $xmlRows[] = self::row(++$n, array_values($row), false);
            }
            $columns = max(1, count($sheet['headers']));
            $lastColumn = self::column($columns);
            $cols = '';
            for ($column = 1; $column <= $columns; $column++) {
                $cols .= '<col min="'.$column.'" max="'.$column.'" width="'.($sheet['widths'][$column - 1] ?? 22).'" customWidth="1"/>';
            }
            $zip->addFromString('xl/worksheets/sheet'.$id.'.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                .'<cols>'.$cols.'</cols>'
                .'<sheetData>'.implode('', $xmlRows).'</sheetData><autoFilter ref="A1:'.$lastColumn.$n.'"/></worksheet>');
            $types .= '<Override PartName="/xl/worksheets/sheet'.$id.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $entries .= '<sheet name="'.$name.'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
            $definedNames .= '<definedName name="_xlnm._FilterDatabase" localSheetId="'.$index.'" hidden="1">\''.$name.'\'!$A$1:$'.$lastColumn.'$'.$n.'</definedName>';
            $relations .= '<Relationship Id="rId'.$id.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$id.'.xml"/>';
        }
        $relations .= '<Relationship Id="rId'.(count($sheets) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.$types.'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$entries.'</sheets><definedNames>'.$definedNames.'</definedNames></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relations.'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf/><xf fontId="1" applyFont="1"/><xf numFmtId="164" applyNumberFormat="1"/></cellXfs></styleSheet>');
        $zip->close();
    }

    /**
     * @param  array<int, string|int|float|null>  $values
     */
    private static function row(int $number, array $values, bool $header): string
    {
        $cells = '';
        foreach ($values as $i => $value) {
            $ref = self::column($i + 1).$number;
            if ($value === null || $value === '') {
                continue;
            }
            if (! $header && (is_int($value) || is_float($value))) {
                $cells .= '<c r="'.$ref.'" s="2"><v>'.$value.'</v></c>';
            } else {
                $cells .= '<c r="'.$ref.'" t="inlineStr"'.($header ? ' s="1"' : '').'><is><t xml:space="preserve">'.self::escape((string) $value).'</t></is></c>';
            }
        }

        return '<row r="'.$number.'">'.$cells.'</row>';
    }

    private static function column(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $name = chr(65 + $mod).$name;
            $index = intdiv($index - $mod, 26);
        }

        return $name;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
