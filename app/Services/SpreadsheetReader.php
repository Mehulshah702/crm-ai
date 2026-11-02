<?php

namespace App\Services;

use RuntimeException;

/**
 * Minimal spreadsheet reader for uploaded contact lists.
 *
 * The project intentionally ships without a spreadsheet package, so this reads
 * the two formats users actually upload:
 *   - .csv / .txt  — delimiter sniffed from the header line (comma/semicolon/tab)
 *   - .xlsx        — unzipped and parsed with SimpleXML (shared strings + first sheet)
 *
 * Every cell comes back as a trimmed string; blank trailing rows are dropped.
 */
class SpreadsheetReader
{
    /** Hard cap so a stray 500k-row file cannot exhaust memory. */
    public const MAX_ROWS = 20000;

    /**
     * @return array<int, array<int, string>> rows of cell values, header row included
     */
    public function read(string $path, string $extension): array
    {
        $extension = strtolower($extension);

        return match ($extension) {
            'xlsx' => $this->readXlsx($path),
            'csv', 'txt' => $this->readCsv($path),
            default => throw new RuntimeException('Unsupported file type ".'.$extension.'". Upload a .csv or .xlsx file.'),
        };
    }

    /**
     * Read a delimited text file. Strips the UTF-8 BOM Excel writes so the first
     * header does not come back as "\xEF\xBB\xBFFull Name".
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Could not open the uploaded file.');
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return [];
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $delimiter = $this->sniffDelimiter($firstLine);

        rewind($handle);
        // Re-read the first line minus the BOM by seeking past it when present.
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($row === [null]) {
                continue; // blank line
            }
            $rows[] = array_map(fn ($v) => $this->clean((string) $v), $row);
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }
        }
        fclose($handle);

        return $this->dropTrailingBlankRows($rows);
    }

    private function sniffDelimiter(string $line): string
    {
        $counts = [
            ',' => substr_count($line, ','),
            ';' => substr_count($line, ';'),
            "\t" => substr_count($line, "\t"),
            '|' => substr_count($line, '|'),
        ];
        arsort($counts);
        $best = array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    /**
     * Read the first worksheet of an .xlsx file. Only string/number/inline cells
     * are needed here — formulas resolve to their cached <v> value, which is what
     * an exported contact list contains.
     */
    private function readXlsx(string $path): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new RuntimeException('This server cannot read .xlsx files. Please upload the file as CSV instead.');
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The .xlsx file could not be opened. It may be corrupt — try re-saving it.');
        }

        try {
            $shared = $this->xlsxSharedStrings($zip);
            $sheetPath = $this->xlsxFirstSheetPath($zip);
            $sheetXml = $zip->getFromName($sheetPath);
            if ($sheetXml === false) {
                throw new RuntimeException('No worksheet found in the .xlsx file.');
            }

            $sheet = $this->loadXml($sheetXml);
            $rows = [];

            foreach ($sheet->sheetData->row ?? [] as $row) {
                $cells = [];
                $max = -1;
                foreach ($row->c ?? [] as $c) {
                    $ref = (string) ($c['r'] ?? '');
                    $index = $ref !== '' ? $this->columnIndex($ref) : $max + 1;
                    $type = (string) ($c['t'] ?? '');

                    if ($type === 'inlineStr') {
                        $value = $this->clean($this->xlsxTextOf($c->is));
                    } elseif ($type === 's') {
                        $value = $shared[(int) $c->v] ?? '';
                    } else {
                        $value = $this->clean((string) $c->v);
                    }

                    $cells[$index] = $value;
                    $max = max($max, $index);
                }

                if ($max < 0) {
                    $rows[] = [];

                    continue;
                }
                // Fill gaps so column positions line up with the header row.
                $rows[] = array_map(fn ($i) => $cells[$i] ?? '', range(0, $max));

                if (count($rows) >= self::MAX_ROWS) {
                    break;
                }
            }

            return $this->dropTrailingBlankRows($rows);
        } finally {
            $zip->close();
        }
    }

    /** @return array<int, string> */
    private function xlsxSharedStrings(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $strings = [];
        foreach ($this->loadXml($xml)->si ?? [] as $si) {
            $strings[] = $this->clean($this->xlsxTextOf($si));
        }

        return $strings;
    }

    /**
     * A shared string is either a single <t> or a run of <r><t> fragments when
     * parts of the cell are formatted differently.
     */
    private function xlsxTextOf($node): string
    {
        if ($node === null) {
            return '';
        }
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $text = '';
        foreach ($node->r ?? [] as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /**
     * Resolve the first sheet's part name through workbook.xml + its rels, since
     * it is not always "xl/worksheets/sheet1.xml".
     */
    private function xlsxFirstSheetPath(\ZipArchive $zip): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml !== false && $relsXml !== false) {
            $workbook = $this->loadXml($workbookXml);
            $sheet = $workbook->sheets->sheet[0] ?? null;
            $rid = $sheet ? (string) $sheet->attributes('r', true)->id : '';

            if ($rid !== '') {
                foreach ($this->loadXml($relsXml)->Relationship ?? [] as $rel) {
                    if ((string) $rel['Id'] === $rid) {
                        $target = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function loadXml(string $xml): \SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        // XLSX parts are namespaced; strip the default namespace so ->row etc. work.
        $element = simplexml_load_string(str_replace(' xmlns=', ' ns=', $xml));
        libxml_use_internal_errors($previous);

        if ($element === false) {
            throw new RuntimeException('The .xlsx file could not be read. Try re-saving it, or upload it as CSV.');
        }

        return $element;
    }

    /** "BC12" → 54 (zero-based column index). */
    private function columnIndex(string $ref): int
    {
        preg_match('/^[A-Z]+/i', $ref, $m);
        $letters = strtoupper($m[0] ?? 'A');

        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function clean(string $value): string
    {
        // Non-breaking spaces are common in copy-pasted sheets.
        return trim(str_replace(["\xC2\xA0", "\r"], [' ', ''], $value));
    }

    private function dropTrailingBlankRows(array $rows): array
    {
        while ($rows !== []) {
            $last = end($rows);
            if (implode('', $last) !== '') {
                break;
            }
            array_pop($rows);
        }

        return array_values($rows);
    }
}
