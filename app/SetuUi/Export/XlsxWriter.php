<?php

namespace App\SetuUi\Export;

use ZipArchive;

/**
 * Minimal, dependency-free .xlsx writer for list exports.
 * One sheet; bold header with a frozen first row and filters; column widths
 * sized to the content; cells typed as text, number, money (₹) or date.
 */
class XlsxWriter
{
    public const TEXT = 'text';
    public const NUMBER = 'number';
    public const MONEY = 'money';
    public const DATE = 'date';

    /**
     * @param  array  $columns  [['title' => 'Lead', 'type' => self::TEXT], ...]
     * @param  iterable  $rows  each row: list of values in column order (DATE values: Carbon/DateTime/null)
     * @return string path of the written temp file
     */
    public static function write(string $sheetName, array $columns, iterable $rows): string
    {
        $widths = array_map(fn ($c) => mb_strlen($c['title']) + 2, $columns);
        $xmlRows = [self::row(1, array_map(fn ($c) => ['v' => $c['title'], 't' => self::TEXT, 's' => 1], $columns))];
        $r = 1;
        foreach ($rows as $row) {
            $r++;
            $cells = [];
            foreach ($columns as $i => $col) {
                $v = $row[$i] ?? null;
                $type = $col['type'] ?? self::TEXT;
                $style = ['text' => 0, 'number' => 0, 'money' => 3, 'date' => 2][$type] ?? 0;
                $cells[] = ['v' => $v, 't' => $type, 's' => $style];
                $len = $type === self::DATE ? 17 : mb_strlen((string) $v);
                $widths[$i] = min(60, max($widths[$i], $len + 2));
            }
            $xmlRows[] = self::row($r, $cells);
        }
        $lastCol = self::col(count($columns) - 1);
        $cols = '';
        foreach ($widths as $i => $w) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
        }
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<dimension ref="A1:'.$lastCol.$r.'"/>'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="16"/>'
            .'<cols>'.$cols.'</cols>'
            .'<sheetData>'.implode('', $xmlRows).'</sheetData>'
            .'<autoFilter ref="A1:'.$lastCol.max(1, $r).'"/>'
            .'</worksheet>';

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>SetuCRM</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.self::esc(mb_substr($sheetName, 0, 31)).'" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\''.str_replace("'", "''", mb_substr($sheetName, 0, 31)).'\'!$A$1:$'.$lastCol.'$'.max(1, $r).'</definedName></definedNames></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2"><numFmt numFmtId="164" formatCode="dd-mmm-yyyy hh:mm"/><numFmt numFmtId="165" formatCode="&quot;₹&quot;#,##0"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F2A43"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        return $path;
    }

    protected static function row(int $r, array $cells): string
    {
        $out = '<row r="'.$r.'">';
        foreach ($cells as $i => $c) {
            $ref = self::col($i).$r;
            $v = $c['v'];
            $s = $c['s'] ? ' s="'.$c['s'].'"' : '';
            if ($v === null || $v === '') {
                $out .= $s ? '<c r="'.$ref.'"'.$s.'/>' : '';
                continue;
            }
            if (in_array($c['t'], [self::NUMBER, self::MONEY], true) && is_numeric($v)) {
                $out .= '<c r="'.$ref.'"'.$s.'><v>'.(0 + $v).'</v></c>';
            } elseif ($c['t'] === self::DATE && $v instanceof \DateTimeInterface) {
                $serial = 25569 + ($v->getTimestamp() + $v->getOffset()) / 86400;
                $out .= '<c r="'.$ref.'"'.$s.'><v>'.round($serial, 6).'</v></c>';
            } else {
                $out .= '<c r="'.$ref.'" t="inlineStr"'.$s.'><is><t xml:space="preserve">'.self::esc((string) $v).'</t></is></c>';
            }
        }

        return $out.'</row>';
    }

    protected static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    protected static function esc(string $v): string
    {
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v);
        // stop spreadsheet formula injection when the file is re-imported elsewhere
        if (preg_match('/^[=+\-@]/', $v) && ! is_numeric($v)) {
            $v = "'".$v;
        }

        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
