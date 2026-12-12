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
