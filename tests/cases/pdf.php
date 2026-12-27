<?php
PHP_SAPI === 'cli' || exit;

// The PDF of the reports (CamilaPdf).

/* The text of a PDF written with DejaVu: glyph numbers, which for ASCII are the code - 29. */
function report_pdf_text(string $pdf): string
{
    $text = '';
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
    foreach ($streams[1] as $stream) {
        $content = @gzuncompress($stream);
        if ($content === false) {
            continue;
        }
        preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)\s*Tj/s', $content, $strings);
        foreach ($strings[1] as $string) {
            $bytes = preg_replace_callback('/\\\\(.)/s', function ($m) {
                return array('n' => "\n", 'r' => "\r", 't' => "\t")[$m[1]] ?? $m[1];
            }, $string);
            foreach (str_split($bytes, 2) as $glyph) {
                $code = unpack('n', str_pad($glyph, 2, "\0"))[1] + 29;
                $text .= $code < 127 ? chr($code) : '?';
            }
            $text .= "\n";
        }
    }
    return $text;
}

test('pdf: a report has every row, its header and footer, and its images', function (TestApp $app) {
    if (!is_dir("{$app->dir}/var/templates/it")) {
        mkdir("{$app->dir}/var/templates/it", 0700, true);
    }
    // many rows out of nothing, in groups: GrugletDB unites at most 64 SELECTs at once
    $union = function (int $rows, string $select) {
        $groups = array_chunk(array_map(fn($i) => str_replace('%', (string) $i, $select), range(1, $rows)), 50);
        return implode(' UNION ALL ', array_map(
            fn($i) => 'SELECT * FROM (' . implode(' UNION ALL ', $groups[$i]) . ") AS g$i", array_keys($groups)));
    };
    $long = $union(200, "SELECT 'ROW%X' AS 'Name', 1 AS 'Total'");
    $codes = $union(3, "SELECT 'CODE%' AS 'Barcode', 'CODE%' AS 'QR'");
    file_put_contents("{$app->dir}/var/templates/it/pdf.xml", "<reports>"
        . "<report><id>1</id><query>$long</query><graphs>"
        . "<graph><id>1</id><type>bar</type><title>Bars</title></graph>"
        . "<graph><id>2</id><type>table</type><title>Long list</title><sum>1</sum></graph></graphs></report>"
        . "<report><pageBreakBefore>true</pageBreakBefore><id>2</id><query>$codes</query><graphs>"
        . "<graph><id>1</id><type>table</type><title>Codes</title><barcodeColumn>0</barcodeColumn>"
        . "<barcodeType>code39extend</barcodeType><barcodeSize>0.5</barcodeSize><barcodeHeight>2</barcodeHeight>"
        . "<qrcodeColumn>1</qrcodeColumn></graph></graphs></report></reports>");
    $r = run_in_app($app, <<<'CODE'
$wt = new CamilaWorkTable();
$wt->db = $_CAMILA['db'];
$report = new CamilaReport('it', $wt, __DIR__ . '/var/templates', 'pdf');
$report->shouldGenerateToc = $report->shouldGenerateHeader = $report->shouldGenerateFooter = true;
$report->headerHtml = '<table><tr><td>HEADERTEXT</td></tr></table>';
file_put_contents(__DIR__ . '/report.pdf', $report->renderPdf());
$xml = simplexml_load_file(__DIR__ . '/var/templates/it/pdf.xml');
preg_match('~<th width="(\d+)%">Barcode</th>~', $report->generateHtmlContent($xml->report[1], 1, 'Codes'), $m);
$images = glob(CAMILA_TMP_DIR . '/bc_*.png');
echo "\nRESULT ", json_encode(array(count($images), getimagesize($images[0])[0], $m[1] ?? null)), "\n";
CODE);
    $pdf = file_get_contents("{$app->dir}/report.pdf");
    $text = report_pdf_text($pdf);
    $pages = preg_match_all('~/Type /Page\b~', $pdf);
    check(str_starts_with($pdf, '%PDF-'), 'not a PDF');
    check($pages > 3, "only $pages pages");
    preg_match_all('/ROW(\d+)X/', $text, $rows);
    same(200, count(array_unique($rows[1])), 'rows of the long table');
    same($pages, substr_count($text, 'HEADERTEXT'), 'pages with the header');
    same($pages, substr_count($text, 'Report del'), 'pages with the footer');
    check(str_contains($text, 'Indice') && str_contains($text, 'CODE3'), 'table of contents or codes missing');
    same(3, $r[0], 'barcode images');
    // CODE1 in Code 39: 7 characters of 14.5 narrow bars, less the last gap, plus 2 of white on each side
    same(418, $r[1], 'width of a barcode image, 4 pixels for a narrow bar');
    same('13', $r[2], 'width of the column of the barcodes, in percent');
    // chart, three barcodes and three QR codes
    check(preg_match_all('~/Subtype /Image~', $pdf) >= 7, 'images missing');
});

// anything PHP prints before a PDF spoils the file: a test fails on every warning and deprecation
test('pdf: the table of the linked rows of a report raises no PHP warning', function (TestApp $app) {
    run_in_app($app, <<<'CODE'
$_CAMILA['user_visibility_type'] = '';
$table = new dbtable('SELECT id FROM ' . CAMILA_TABLE_WORKP . '1', '', 'id', 'asc', '', 'Linked rows', '1');
$table->process();
echo "\nRESULT []\n";
CODE);
});

// a plugin builds a report on a query of its own, with no key and no mapping of values
test('pdf: a report without keys draws its rows with no PHP warning', function (TestApp $app) {
    run_in_app($app, <<<'CODE'
$_CAMILA['user_visibility_type'] = '';
$table = CAMILA_TABLE_WORKP . '1';
$_CAMILA['db']->Execute("INSERT INTO $table (id) VALUES (1)");
$_CAMILA['page'] = new CHAW_deck('Rows');
$_REQUEST['dashboard'] = 'home';
$_CAMILA['page_url'] = 'index.php?dashboard=home';
$report = new report("select id from $table", 'Rows', 'id');
$report->drawfilterbox = false;
$report->drawapplytemplate = false;
$report->process();
$report->draw();
echo "\nRESULT []\n";
CODE);
});

// the "PDF" link under a list (CamilaPdfList)
test('pdf: the export of a list has every row, as written, with the titles on every page', function (TestApp $app) {
    $admin = $app->login('admin1');
    $admin->api('POST', 'records/rubrica', array('nominativo' => 'Rossi <Figli> & C', 'note' => "first\nsecond"), 'token-admin1');
    for ($i = 0; $i < 60; $i++) {
        $admin->api('POST', 'records/rubrica', array('nominativo' => "ROW{$i}X"), 'token-admin1');
    }
    $url = 'cf_worktable1.php?camila_pdf=Esporta&camila_export_filename=out&camila_pagnum=-1&camila_visible_cols_only=y';

    foreach (array('v' => '[0 0 595', 'o' => '[0 0 841') as $orientation => $box) {
        $r = $admin->get("$url&camila_page_dim=a4&camila_page_orient=$orientation");
        check(str_starts_with($r->body, '%PDF-'), 'not a PDF');
        check(str_contains($r->headers, 'filename="out.pdf"'), 'the name asked for is not used');
        check(preg_match('~/MediaBox\s*\[\s*0(\.0+)? 0(\.0+)? (\d+)~', $r->body, $m) === 1, 'no page size');
        same($orientation === 'v' ? '595' : '841', $m[3], "width of the page, orientation $orientation");

        $text = report_pdf_text($r->body);
        $pages = preg_match_all('~/Type /Page\b~', $r->body);
        check($pages > 1, 'a single page');
        preg_match_all('/ROW(\d+)X/', $text, $rows);
        same(60, count(array_unique($rows[1])), 'rows of the list');
        check(str_contains($text, '<Figli>'), 'what looks like a tag is not written');
        check(str_contains($text, "first\nsecond"), 'the two lines of a cell');
        same($pages, substr_count($text, 'Nominativo'), 'pages with the titles');
    }
});
