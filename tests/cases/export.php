<?php
PHP_SAPI === 'cli' || exit;

// Exports are downloads only: nothing is written under the application's files.

function files_below(string $dir): int
{
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    return iterator_count($items);
}

test('export: downloads, and writes no file on the server', function (TestApp $app) {
    $admin = $app->login('admin1');
    $admin->api('POST', 'records/rubrica', array('nominativo' => 'Exported Person'));
    $files = "{$app->dir}/var/files";
    $before = files_below($files);

    $csv = $admin->get('cf_worktable1.php?camila_csv=Esporta&camila_export_filename=out&camila_pagnum=-1');
    check(str_contains($csv->headers, 'out.csv'), 'the CSV is not a download');
    check(str_contains($csv->body, 'Exported Person'), 'the record is not in the CSV');

    foreach (array('xls' => 'xlsx', 'ods' => 'ods', 'rtf' => 'rtf') as $format => $extension) {
        $response = $admin->get("cf_worktable1.php?camila_$format=Esporta&camila_export_filename=out&camila_pagnum=-1");
        check(str_contains($response->headers, "out.$extension") && strlen($response->body) > 0,
            "$format is not a download");
    }

    // the removed "save to documents" options, sent by hand
    foreach (array('camila_export_action=%2F&camila_export_filename=saved',
        'camila_export_action=..%2F..&camila_export_filename=..%2Fsaved') as $forged) {
        $admin->get("cf_worktable1.php?camila_csv=Esporta&camila_export_overwrite=y&camila_pagnum=-1&$forged");
    }
    same($before, files_below($files), 'an export left a file on the server');
    check(!glob("{$app->dir}/*saved*"), 'a file was written in the application folder');
});

test('export: a print template is applied, also after the data folder was renamed', function (TestApp $app) {
    // templates name the data folder "var/", whatever it is called on disk
    is_dir("{$app->dir}/var/templates/it") || mkdir("{$app->dir}/var/templates/it", 0700, true);
    file_put_contents("{$app->dir}/var/templates/it/test_title.txt", 'INCLUDED');
    file_put_contents("{$app->dir}/var/templates/it/RUBRICA_Test.xml",
        "<?xml version='1.0' encoding='iso-8859-1'?>\n<pdf>\n<body format='A4' unit='mm'>\n<page font='helvetica'>\n"
        . "<paragraph><!-- \$Include var/templates/it/test_title.txt --></paragraph>\n</page>\n</body>\n</pdf>\n");
    $apply = function () use ($app) {
        $response = $app->login('admin1')->get('cf_worktable1.php?camila_xml2pdf=RUBRICA_Test.xml');
        same(200, $response->status, 'status');
        check(str_starts_with($response->body, '%PDF'), 'not a PDF: ' . substr(strip_tags($response->body), 0, 300));
    };
    $apply();

    // as after tools/rotate_vardir.php of the worktable plugin: the data is in var-<name>,
    // var/ only says where (copied, not renamed: the test servers keep their logs open)
    $var = "{$app->dir}/var";
    copy_tree($var, "$var-test");
    copy("$var/config.php", "$var-test/config.saved");
    try {
        rename("$var/templates", "$var/templates.away");
        file_put_contents("$var/config.php", "<?php\nrequire(__DIR__ . '/../var-test/config.php');\n");
        $apply();
    } finally {
        copy("$var-test/config.saved", "$var/config.php");
        @rename("$var/templates.away", "$var/templates");
        remove_tree("$var-test", true);
    }
});

test('export: every PDF font names its file with the right capitals', function (TestApp $app) {
    // Windows finds "gothici.z" when the file is GOTHICI.z, Linux does not
    $fonts = dirname(__DIR__, 2) . '/lib/fpdf/font';
    $files = scandir($fonts);
    $wrong = array();
    foreach (glob("$fonts/*.php") as $definition) {
        if (preg_match('/\$file\s*=\s*\'([^\']+)\'/', file_get_contents($definition), $m) && !in_array($m[1], $files, true)) {
            $wrong[] = basename($definition) . ": {$m[1]}";
        }
    }
    same(array(), $wrong, 'font files not found');
});

test('export: a PDF with the built-in fonts carries no font file', function (TestApp $app) {
    is_dir("{$app->dir}/var/templates/it") || mkdir("{$app->dir}/var/templates/it", 0700, true);
    file_put_contents("{$app->dir}/var/templates/it/RUBRICA_Font.xml",
        "<?xml version='1.0' encoding='iso-8859-1'?>\n<pdf>\n<body format='A4' unit='mm'>\n<page font='helvetica'>\n"
        . "<paragraph>Text</paragraph>\n</page>\n</body>\n</pdf>\n");
    $pdf = $app->login('admin1')->get('cf_worktable1.php?camila_xml2pdf=RUBRICA_Font.xml')->body;
    check(str_starts_with($pdf, '%PDF'), 'not a PDF: ' . substr(strip_tags($pdf), 0, 300));
    // a font registered for every PDF would be embedded even if nothing is written with it
    check(!str_contains($pdf, '/FontFile'), 'a font nobody asked for is inside the PDF');
});
