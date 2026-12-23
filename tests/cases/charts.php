<?php
PHP_SAPI === 'cli' || exit;

// CamilaChart, and how reports embed its images.

function make_chart(string $type, array $data, array $options = array()): CamilaChart
{
    require_once dirname(__DIR__, 2) . '/camila/chart/CamilaChart.php';
    return new CamilaChart($type, $data, $options + array('width' => 500, 'height' => 400));
}

/* The texts of the SVG, after checking that it is well formed. */
function chart_texts(CamilaChart $chart): array
{
    $xml = simplexml_load_string($chart->svg());
    check($xml !== false, 'the SVG is not well formed');
    return array_map('strval', iterator_to_array($xml->text, false));
}

function numbered_rows(int $count): array
{
    $data = array();
    for ($i = 1; $i <= $count; $i++) {
        $data["Voce $i"] = $i;
    }
    return $data;
}

test('charts: the PNG has the declared size, also for one value, zeros and no data', function () {
    foreach (array(
        array('pie', array('A' => 3, 'B' => 1)), array('pie', array('A' => 3)), array('pie', array()),
        array('bar', array('A' => -2.5, 'B' => 4)), array('bar', array('A' => 0, 'B' => 0)), array('bar', array()),
    ) as list($type, $data)) {
        $chart = make_chart($type, $data);
        $file = tempnam(sys_get_temp_dir(), 'chart');
        $chart->png($file);
        $size = getimagesize($file);
        unlink($file);
        same(array($chart->getWidth(), $chart->getHeight()), array($size[0], $size[1]), "size of $type " . json_encode($data));
        chart_texts($chart);
    }
}, array('app' => false, 'quick' => true));

test('charts: the PNG replaces the old file at once and leaves nothing behind', function () {
    $dir = sys_get_temp_dir() . '/camila-chart-' . bin2hex(random_bytes(4));
    mkdir($dir, 0700);
    file_put_contents("$dir/chart.png", 'old');
    make_chart('pie', array('A' => 1, 'B' => 2))->png("$dir/chart.png");
    check(getimagesize("$dir/chart.png") !== false, 'the old file was not replaced');
    same(array('chart.png'), array_values(array_diff(scandir($dir), array('.', '..'))), 'files left in the folder');
    try {
        make_chart('pie', array('A' => 1))->png("$dir/missing/chart.png");
        $error = 'no error';
    } catch (RuntimeException $e) {
        $error = 'error';
    }
    same('error', $error, 'a folder that does not exist');
    remove_tree($dir, true);
}, array('app' => false, 'quick' => true));

test('charts: many bars become 30, the smallest summed into Altri', function () {
    $chart = make_chart('bar', numbered_rows(1000));
    $texts = chart_texts($chart);
    check(in_array('Voce 1000', $texts, true) && in_array('Voce 972', $texts, true), 'the largest values are missing');
    check(!in_array('Voce 971', $texts, true), 'more than 29 rows are listed');
    check(in_array('Altri', $texts, true), 'no Altri bar');
    check(in_array('471.906', $texts, true), 'Altri is not the sum of the other rows (1 + ... + 971)');
    check($chart->getHeight() < 1000, 'the image is ' . $chart->getHeight() . ' pixels high');
}, array('app' => false, 'quick' => true));

test('charts: a pie has at most 24 slices and only one Altri', function () {
    $texts = chart_texts(make_chart('pie', array('Altri' => 500) + numbered_rows(100)));
    $legend = preg_grep('/\(\d+,\d%\)$/', $texts);
    same(24, count($legend), 'legend entries');
    same(1, count(preg_grep('/^Altri \(/', $legend)), 'Altri entries');
}, array('app' => false, 'quick' => true));

test('charts: names are escaped and cut, never lost', function () {
    $chart = make_chart('bar', array('A & <B> "C"' => 1, str_repeat('x', 300) => 2));
    $texts = chart_texts($chart);
    check(in_array('A & <B> "C"', $texts, true), 'a name with XML characters');
    check(count(preg_grep('/^x+…$/u', $texts)) === 1, 'a name too long ends with an ellipsis');
}, array('app' => false, 'quick' => true));

test('charts: a tall chart stays within one page in HTML for PDF and in Word', function (TestApp $app) {
    if (!is_dir("{$app->dir}/var/templates/it")) {
        mkdir("{$app->dir}/var/templates/it", 0700, true);
    }
    $rows = array();
    for ($i = 1; $i <= 40; $i++) {
        $rows[] = "SELECT '$i " . str_repeat('organizzazione di volontariato ', 4) . "' AS 'Name', $i AS 'N'";
    }
    file_put_contents("{$app->dir}/var/templates/it/charts.xml", '<reports><report><id>1</id><query>'
        . implode(' UNION ALL ', $rows) . '</query><graphs><graph><id>1</id><type>bar</type>'
        . '<width>500</width><height>400</height></graph></graphs></report></reports>');
    $r = run_in_app($app, <<<'CODE'
$wt = new CamilaWorkTable();
$wt->db = $_CAMILA['db'];
$report = new CamilaReport('it', $wt, __DIR__ . '/var/templates', 'charts');
$report->shouldGenerateToc = $report->shouldGenerateHeader = $report->shouldGenerateFooter = false;
$xml = simplexml_load_file(__DIR__ . '/var/templates/it/charts.xml');
$html = $report->generateHtmlContent($xml->report[0], 0, 'Charts', true);
preg_match('/<img src="([^"]+)" width="(\d+)"/', $html, $img);
$size = getimagesize(htmlspecialchars_decode($img[1]));
\PhpOffice\PhpWord\IOFactory::createWriter($report->getPhpWordDocument(), 'Word2007')->save(__DIR__ . '/charts.docx');
$zip = new ZipArchive();
$zip->open(__DIR__ . '/charts.docx');
preg_match('/height:([\d.]+)pt/', $zip->getFromName('word/document.xml'), $word);
echo "\nRESULT ", json_encode(array('file' => basename($img[1]), 'png' => $size[1],
    'html' => $size[1] * $img[2] / $size[0], 'word' => (float) ($word[1] ?? 0))), "\n";
CODE);
    check(str_starts_with($r['file'], 'cc_chart_'), "not drawn by CamilaChart: {$r['file']}");
    check($r['png'] > 820, "the case is not tall enough: {$r['png']}");
    check($r['html'] <= 821, "height in the PDF page: {$r['html']}");
    check($r['word'] > 0 && $r['word'] <= 615.5, "height in Word, in points: {$r['word']}");
});
