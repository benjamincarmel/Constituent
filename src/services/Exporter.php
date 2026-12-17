<?php
/**
 * Exporter — feedback data out in common formats.
 *
 *   csv   UTF-8 with BOM (opens cleanly in Excel, Numbers, Google Sheets)
 *   tsv   tab-separated
 *   json  structured objects (same shape as the webhook payload)
 *   xlsx  native Excel workbook (header styled, frozen, auto-filter) — needs ZipArchive
 *   xml   SpreadsheetML-free plain XML for integrations
 *
 * table() builds a flat header + rows array that every flat format shares.
 * EXTEND: add a format by adding a case in send() and a write*() method.
 */
namespace App;

class Exporter
{
    public const FORMATS = [
        'csv'  => ['label' => 'CSV',            'ext' => 'csv',  'mime' => 'text/csv; charset=utf-8', 'hint' => 'Excel, Google Sheets, any tool'],
        'xlsx' => ['label' => 'Excel workbook', 'ext' => 'xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'hint' => 'Formatted, filterable'],
        'json' => ['label' => 'JSON',           'ext' => 'json', 'mime' => 'application/json', 'hint' => 'Developers & integrations'],
        'tsv'  => ['label' => 'TSV',            'ext' => 'tsv',  'mime' => 'text/tab-separated-values; charset=utf-8', 'hint' => 'Tab-separated text'],
        'xml'  => ['label' => 'XML',            'ext' => 'xml',  'mime' => 'application/xml', 'hint' => 'Legacy systems'],
    ];

    /** Fetch responses for export. */
    public static function responses(int $businessId, ?int $surveyId, string $from, string $to, ?string $sentiment = null): array
    {
        $sql = 'SELECT r.*, s.title AS survey_title FROM {responses} r JOIN {surveys} s ON s.id = r.survey_id
                WHERE r.business_id = ? AND r.created_at >= ? AND r.created_at <= ?';
        $p = [$businessId, $from, $to];
        if ($surveyId) { $sql .= ' AND r.survey_id = ?'; $p[] = $surveyId; }
        if ($sentiment) { $sql .= ' AND r.sentiment_label = ?'; $p[] = $sentiment; }
        return DB::all($sql . ' ORDER BY r.created_at DESC', $p);
    }

    /** Flatten to [header[], rows[][]] — one column per question. */
    public static function table(array $responses, string $tz): array
    {
        $ids = array_map(fn($r) => (int)$r['id'], $responses);
        $answers = FeedbackService::answersFor($ids);
        $surveyIds = array_values(array_unique(array_map(fn($r) => (int)$r['survey_id'], $responses)));
        $questions = $surveyIds ? DB::all('SELECT q.*, s.title AS survey_title FROM {questions} q JOIN {surveys} s ON s.id = q.survey_id
            WHERE q.survey_id IN (' . DB::in($surveyIds) . ") AND q.type <> 'statement' ORDER BY q.survey_id, q.position, q.id", $surveyIds) : [];
        $multi = count($surveyIds) > 1;

        $tags = [];
        if ($ids) {
            foreach (DB::all('SELECT rt.response_id, t.name FROM {response_tags} rt JOIN {tags} t ON t.id = rt.tag_id WHERE rt.response_id IN (' . DB::in($ids) . ')', $ids) as $t) {
                $tags[(int)$t['response_id']][] = $t['name'];
            }
        }
        $metaKeys = [];
        foreach ($responses as $r) foreach (array_keys(json_decode((string)$r['meta'], true) ?: []) as $k) $metaKeys[$k] = true;
        $metaKeys = array_keys($metaKeys);

        $header = ['Response ID', 'Submitted', 'Survey', 'Source', 'Channel', 'Customer ref', 'Name', 'Email', 'Phone',
            'Wants follow-up', 'Testimonial OK', 'NPS', 'Rating (1-5)', 'Sentiment', 'Sentiment score', 'Status', 'Tags'];
        foreach ($metaKeys as $k) $header[] = 'Meta: ' . $k;
        foreach ($questions as $q) $header[] = ($multi ? $q['survey_title'] . ' — ' : '') . $q['label'];

        $rows = [];
        foreach ($responses as $r) {
            $meta = json_decode((string)$r['meta'], true) ?: [];
            $row = [
                (int)$r['id'], fmt_date($r['created_at'], 'Y-m-d H:i', $tz), $r['survey_title'], $r['source'], $r['channel'], $r['customer_ref'],
                $r['name'], $r['email'], $r['phone'], $r['consent_contact'] ? 'Yes' : 'No', $r['consent_testimonial'] ? 'Yes' : 'No',
                $r['nps'] !== null ? (int)$r['nps'] : null, $r['rating'] !== null ? (float)$r['rating'] : null,
                $r['sentiment_label'], $r['sentiment'] !== null ? (float)$r['sentiment'] : null, $r['status'], implode(', ', $tags[(int)$r['id']] ?? []),
            ];
            foreach ($metaKeys as $k) $row[] = $meta[$k] ?? null;
            foreach ($questions as $q) {
                $v = $answers[(int)$r['id']][(int)$q['id']] ?? null;
                $row[] = is_array($v) ? implode('; ', $v) : $v;
            }
            $rows[] = $row;
        }
        return [$header, $rows];
    }

    /** Stream a download and exit. */
    public static function send(string $format, string $filename, array $responses, string $tz): void
    {
        $f = self::FORMATS[$format] ?? self::FORMATS['csv'];
        if ($format === 'xlsx' && !class_exists('ZipArchive')) {
            $format = 'csv';
            $f = self::FORMATS['csv'];
        }
        $body = match ($format) {
            'json' => self::json($responses),
            'xlsx' => self::xlsx(...self::table($responses, $tz)),
            'tsv'  => self::delimited(self::table($responses, $tz), "\t"),
            'xml'  => self::xml(...self::table($responses, $tz)),
            default => "\xEF\xBB\xBF" . self::delimited(self::table($responses, $tz), ','),
        };
        header('Content-Type: ' . $f['mime']);
        header('Content-Disposition: attachment; filename="' . $filename . '.' . $f['ext'] . '"');
        header('Content-Length: ' . strlen($body));
        header('Cache-Control: no-store');
        echo $body;
        exit;
    }

    public static function delimited(array $table, string $sep): string
    {
        [$header, $rows] = $table;
        $fh = fopen('php://temp', 'w+');
        foreach (array_merge([$header], $rows) as $row) {
            // Neutralise spreadsheet formula injection (=, +, -, @ at start).
            $row = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $row);
            fputcsv($fh, $row, $sep, '"', '');
        }
        rewind($fh);
        return stream_get_contents($fh);
    }

    public static function json(array $responses): string
    {
        $ids = array_map(fn($r) => (int)$r['id'], $responses);
        $answers = FeedbackService::answersFor($ids);
        $qCache = [];
        $out = [];
        foreach ($responses as $r) {
            $sid = (int)$r['survey_id'];
            $qCache[$sid] ??= DB::all('SELECT * FROM {questions} WHERE survey_id = ? ORDER BY position, id', [$sid]);
            $out[] = FeedbackService::payload($r, ['id' => $sid, 'title' => $r['survey_title']], $qCache[$sid], $answers[(int)$r['id']] ?? []) + ['status' => $r['status']];
        }
        return json_encode(['exported_at' => gmdate('c'), 'count' => count($out), 'responses' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function xml(array $header, array $rows): string
    {
        $keys = array_map(fn($h) => preg_replace('/[^a-z0-9_]/', '_', strtolower(trim(preg_replace('/\s+/', '_', $h)))) ?: 'field', $header);
        $x = new \XMLWriter();
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'UTF-8');
        $x->startElement('responses');
        foreach ($rows as $row) {
            $x->startElement('response');
            foreach ($row as $i => $v) {
                $x->startElement(preg_match('/^[a-z_]/', $keys[$i]) ? $keys[$i] : 'f_' . $keys[$i]);
                $x->writeAttribute('label', $header[$i]);
                $x->text((string)$v);
                $x->endElement();
            }
            $x->endElement();
        }
        $x->endElement();
        return $x->outputMemory();
    }

    /** Minimal but proper XLSX: one sheet, inline strings, bold frozen header, auto-filter. */
    public static function xlsx(array $header, array $rows): string
    {
        $esc = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $col = function (int $i): string {
            $s = '';
            for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
            return $s;
        };
        $sheet = '';
        foreach (array_merge([$header], $rows) as $r => $row) {
            $sheet .= '<row r="' . ($r + 1) . '">';
            foreach ($row as $c => $v) {
                $ref = $col($c) . ($r + 1);
                $style = $r === 0 ? ' s="1"' : '';
                if ($v === null || $v === '') {
                    $sheet .= '<c r="' . $ref . '"' . $style . '/>';
                } elseif (is_int($v) || is_float($v)) {
                    $sheet .= '<c r="' . $ref . '"' . $style . '><v>' . $v . '</v></c>';
                } else {
                    $sheet .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
                }
            }
            $sheet .= '</row>';
        }
        $last = $col(max(0, count($header) - 1)) . (count($rows) + 1);
        $cols = '';
        foreach ($header as $i => $h) {
            $w = min(60, max(10, mb_strlen((string)$h) + 2));
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        }

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Feedback" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">Feedback!$A$1:$' . preg_replace('/(\d+)$/', '\$$1', $last) . '</definedName></definedNames></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF111111"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>' . $cols . '</cols><sheetData>' . $sheet . '</sheetData><autoFilter ref="A1:' . $last . '"/></worksheet>',
        ];
        $tmp = tempnam(sys_get_temp_dir(), 'cnx');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) $zip->addFromString($name, $content);
        $zip->close();
        $data = file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }
}
