<?php
declare(strict_types=1);
/**
 * Dependency-free spreadsheet helpers (needs only PHP's zip extension, bundled with XAMPP):
 *  - xlsx_download():   write a real .xlsx file and send it to the browser
 *  - csv_download():    send CSV (UTF-8 with BOM so Excel shows Somali/Arabic text correctly)
 *  - read_tabular():    read the first sheet of an .xlsx or a .csv file into rows
 */

function xlsx_col(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) { $s = chr(65 + ($i - 1) % 26) . $s; }
    return $s;
}

/** Excel formula-injection guard: cells beginning with = + - @ are prefixed so they stay text. */
function xl_safe($v)
{
    if (is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v)) { return "'" . $v; }
    return $v;
}

/**
 * @param array $sheets  ['Sheet name' => ['title' => ?string, 'headers' => [...], 'rows' => [[...]]]]
 */
function xlsx_build(array $sheets, string $path): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { throw new RuntimeException('Cannot create xlsx'); }
    $n = count($sheets);
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $i = 0;
    foreach ($sheets as $name => $sh) {
        $i++;
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $safe = preg_replace('/[\\\\\/?*\[\]:]/', ' ', (string)$name);
        $wb .= '<sheet name="' . htmlspecialchars(mb_substr($safe, 0, 31), ENT_XML1) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        $zip->addFromString('xl/worksheets/sheet' . $i . '.xml', xlsx_sheet_xml($sh));
    }
    $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $zip->addFromString('[Content_Types].xml', $ct . '</Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', $wb . '</sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', $rels);
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><color rgb="FF0A2A5E"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0A2A5E"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $zip->close();
}

function xlsx_sheet_xml(array $sh): string
{
    $rowsXml = ''; $r = 0; $widths = [];
    $cell = function (int $c, int $r, $v, int $style = 0) use (&$widths): string {
        $ref = xlsx_col($c) . $r; $s = $style ? ' s="' . $style . '"' : '';
        if ($v === null || $v === '') { return '<c r="' . $ref . '"' . $s . '/>'; }
        $len = mb_strlen((string)$v); $widths[$c] = max($widths[$c] ?? 8, min(50, $len + 2));
        if (is_int($v) || is_float($v)) { return '<c r="' . $ref . '"' . $s . '><v>' . $v . '</v></c>'; }
        $t = htmlspecialchars((string)xl_safe((string)$v), ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $t);
        return '<c r="' . $ref . '" t="inlineStr"' . $s . '><is><t xml:space="preserve">' . $t . '</t></is></c>';
    };
    if (!empty($sh['title'])) { $r++; $rowsXml .= '<row r="' . $r . '">' . $cell(0, $r, $sh['title'], 2) . '</row>'; $r++; }
    if (!empty($sh['headers'])) {
        $r++; $x = '';
        foreach (array_values($sh['headers']) as $c => $h) { $x .= $cell($c, $r, $h, 1); }
        $rowsXml .= '<row r="' . $r . '">' . $x . '</row>';
    }
    foreach ($sh['rows'] ?? [] as $row) {
        $r++; $x = '';
        foreach (array_values($row) as $c => $v) { $x .= $cell($c, $r, $v); }
        $rowsXml .= '<row r="' . $r . '">' . $x . '</row>';
    }
    $cols = '';
    foreach ($widths as $c => $w) { $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>'; }
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . ($cols ? '<cols>' . $cols . '</cols>' : '') . '<sheetData>' . $rowsXml . '</sheetData></worksheet>';
}

function xlsx_download(string $filename, array $sheets): never
{
    $tmp = APP_ROOT . '/storage/tmp/' . bin2hex(random_bytes(8)) . '.xlsx';
    xlsx_build($sheets, $tmp);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: private, no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

function csv_download(string $filename, array $headers, iterable $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    header('Cache-Control: private, no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $r) { fputcsv($out, array_map(fn($v) => xl_safe($v), $r)); }
    fclose($out);
    exit;
}

/**
 * Read an uploaded .csv or .xlsx. Returns [headers(lowercased, trimmed), rows[ [header => value] ]] or throws RuntimeException.
 */
function read_tabular(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { throw new RuntimeException('File upload failed. Choose a file and try again.'); }
    $maxMb = (int)cfg('import.max_file_mb');
    if ($file['size'] > $maxMb * 1024 * 1024) { throw new RuntimeException("File is larger than {$maxMb} MB."); }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext === 'xlsx') { $matrix = read_xlsx($file['tmp_name']); }
    elseif ($ext === 'csv' || $ext === 'txt') { $matrix = read_csv($file['tmp_name']); }
    else { throw new RuntimeException('Only .xlsx and .csv files are accepted.'); }
    if (count($matrix) < 2) { throw new RuntimeException('The file has no data rows.'); }
    $headers = array_map(fn($h) => strtolower(trim((string)$h)), array_shift($matrix));
    $rows = [];
    foreach ($matrix as $line) {
        $row = [];
        foreach ($headers as $i => $h) { if ($h !== '') { $row[$h] = trim((string)($line[$i] ?? '')); } }
        if (array_filter($row, fn($v) => $v !== '')) { $rows[] = $row; }
    }
    return [array_values(array_filter($headers)), $rows];
}

function read_csv(string $path): array
{
    $fh = fopen($path, 'r');
    $first = fgets($fh); rewind($fh);
    $first = preg_replace('/^\xEF\xBB\xBF/', '', (string)$first);
    $delim = (substr_count($first, ';') > substr_count($first, ',')) ? ';' : ((substr_count($first, "\t") > substr_count($first, ',')) ? "\t" : ',');
    $out = []; $i = 0;
    while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
        if ($i === 0 && isset($r[0])) { $r[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$r[0]); }
        $i++;
        if ($r === [null]) { continue; }
        $out[] = $r;
    }
    fclose($fh);
    return $out;
}

function read_xlsx(string $path): array
{
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) { throw new RuntimeException('Invalid Excel file.'); }
    $shared = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        foreach ($sx->si ?? [] as $si) {
            $t = '';
            if (isset($si->t)) { $t = (string)$si->t; } else { foreach ($si->r ?? [] as $run) { $t .= (string)$run->t; } }
            $shared[] = $t;
        }
    }
    $sheetPath = 'xl/worksheets/sheet1.xml';
    if (($wbx = $zip->getFromName('xl/workbook.xml')) !== false && ($relx = $zip->getFromName('xl/_rels/workbook.xml.rels')) !== false) {
        $wbs = simplexml_load_string($wbx, 'SimpleXMLElement', LIBXML_NONET);
        $rid = null;
        if ($wbs && isset($wbs->sheets->sheet[0])) {
            $attrs = $wbs->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = (string)($attrs['id'] ?? '');
        }
        $rels = simplexml_load_string($relx, 'SimpleXMLElement', LIBXML_NONET);
        foreach ($rels->Relationship ?? [] as $rel) {
            if ($rid && (string)$rel['Id'] === $rid) {
                $t = (string)$rel['Target'];
                $sheetPath = ltrim(str_starts_with($t, '/') ? $t : 'xl/' . $t, '/');
            }
        }
    }
    $sx = $zip->getFromName($sheetPath);
    $zip->close();
    if ($sx === false) { throw new RuntimeException('Could not read the first worksheet.'); }
    $sheet = simplexml_load_string($sx, 'SimpleXMLElement', LIBXML_NONET);
    $out = [];
    foreach ($sheet->sheetData->row ?? [] as $row) {
        $line = [];
        foreach ($row->c as $c) {
            preg_match('/^([A-Z]+)/', (string)$c['r'], $m);
            $idx = 0; foreach (str_split($m[1] ?? 'A') as $ch) { $idx = $idx * 26 + (ord($ch) - 64); } $idx--;
            $type = (string)$c['t'];
            if ($type === 's') { $val = $shared[(int)$c->v] ?? ''; }
            elseif ($type === 'inlineStr') { $val = (string)($c->is->t ?? ''); }
            else {
                $val = (string)$c->v;
                if ($val !== '' && is_numeric($val)) { $f = (float)$val; if (floor($f) == $f && abs($f) < 1e15) { $val = (string)(int)$f; } }
            }
            $line[$idx] = $val;
        }
        if ($line) { $max = max(array_keys($line)); $full = []; for ($i = 0; $i <= $max; $i++) { $full[$i] = $line[$i] ?? ''; } $out[] = $full; }
    }
    return $out;
}
