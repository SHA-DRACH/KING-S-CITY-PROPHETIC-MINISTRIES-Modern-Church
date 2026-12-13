<?php
/**
 * Minimal spreadsheet writer: one sheet, a bold frozen header row and filters.
 * Writes .xlsx without the ZIP extension, which many shared hosts leave off.
 *
 * $columns = [label => 'text'|'date'], $rows = lists of values in the same order
 * (dates as Y-m-d).
 */
final class Spreadsheet
{
    public static function xlsx(string $sheetName, array $columns, array $rows): string
    {
        $types = array_values($columns);
        $labels = array_keys($columns);
        $widths = array_map('mb_strlen', $labels);
        $body = self::row(1, $labels, array_fill(0, count($labels), 'header'));
        foreach (array_values($rows) as $i => $row) {
            $row = array_values($row);
            $body .= self::row($i + 2, $row, $types);
            foreach ($row as $c => $v) {
                $widths[$c] = max($widths[$c], mb_strlen((string) $v));
            }
        }
        $cols = '';
        foreach ($widths as $c => $w) {
            $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . min(45, $w + 3) . '" customWidth="1"/>';
        }
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $name = self::text(mb_substr(preg_replace('#[\[\]:*?/\\\\]#', ' ', $sheetName), 0, 31));

        return self::zip([
            '[Content_Types].xml' => $xml . "<Types xmlns=\"$pkg/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
                . "<Override PartName=\"/xl/workbook.xml\" ContentType=\"$type.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"$type.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"$type.styles+xml\"/></Types>",
            '_rels/.rels' => $xml . "<Relationships xmlns=\"$pkg/relationships\"><Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => $xml . "<workbook $main xmlns:r=\"$rel\"><sheets><sheet name=\"$name\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => $xml . "<Relationships xmlns=\"$pkg/relationships\"><Relationship Id=\"rId1\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>",
            // Cell styles: 0 = text, 1 = header, 2 = date
            'xl/styles.xml' => $xml . "<styleSheet $main><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"dd\\ mmm\\ yyyy\"/></numFmts><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><color rgb=\"FFFFFFFF\"/><name val=\"Calibri\"/></font></fonts>"
                . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF071B35"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => $xml . "<worksheet $main><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>"
                . "<cols>$cols</cols><sheetData>$body</sheetData><autoFilter ref=\"A1:" . self::column(count($labels) - 1) . (count($rows) + 1) . '"/></worksheet>',
        ]);
    }

    public static function csv(array $columns, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // lets Excel read accented letters
        fputcsv($out, array_keys($columns), ',', '"', '');
        foreach ($rows as $row) {
            // Text starting with = + - @ would run as a formula in Excel; phone numbers are safe
            fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && !preg_match('/^\+[\d\s()-]+$/', (string) $v) ? "'" . $v : $v, $row), ',', '"', '');
        }
        rewind($out);
        return stream_get_contents($out);
    }

    private static function row(int $n, array $values, array $types): string
    {
        $cells = '';
        foreach ($values as $c => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $ref = self::column($c) . $n;
            $cells .= $types[$c] === 'date'
                ? '<c r="' . $ref . '" s="2"><v>' . date_diff(new DateTime('1899-12-30'), new DateTime($v))->format('%r%a') . '</v></c>'
                : '<c r="' . $ref . '" s="' . ($types[$c] === 'header' ? 1 : 0) . '" t="inlineStr"><is><t xml:space="preserve">' . self::text((string) $v) . '</t></is></c>';
        }
        return "<row r=\"$n\">$cells</row>";
    }

    /** 0 → A, 26 → AA */
    private static function column(int $i): string
    {
        return ($i >= 26 ? self::column(intdiv($i, 26) - 1) : '') . chr(65 + $i % 26);
    }

    private static function text(string $s): string
    {
        $s = mb_scrub($s, 'UTF-8');
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Build a ZIP archive in memory. */
    private static function zip(array $files): string
    {
        $data = $index = '';
        $stamp = pack('vv', 0, 0x21); // fixed date: 1 Jan 1980
        foreach ($files as $name => $content) {
            $packed = gzdeflate($content);
            $info = pack('v', 20) . pack('vv', 0, 8) . $stamp . pack('VVV', crc32($content), strlen($packed), strlen($content)) . pack('vv', strlen($name), 0);
            $index .= "PK\x01\x02" . pack('v', 20) . $info . pack('vvvVV', 0, 0, 0, 0, strlen($data)) . $name;
            $data .= "PK\x03\x04" . $info . $name . $packed;
        }
        $n = count($files);
        return $data . $index . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($index), strlen($data), 0);
    }
}
