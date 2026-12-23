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

test('export: format and orientation of a template set the size of the pages', function (TestApp $app) {
    is_dir("{$app->dir}/var/templates/it") || mkdir("{$app->dir}/var/templates/it", 0700, true);
    $admin = $app->login('admin1');
    // in points, as written in the PDF
    $cases = array(
        "format='A5'" => '420.94 595.28',
        "format='A5' orientation='L'" => '595.28 420.94',
        "orientation='landscape'" => '841.89 595.28',
        "format='letter' orientation='P'" => '612.00 792.00',
    );
    $number = 0;
    foreach ($cases as $attributes => $size) {
        $name = 'RUBRICA_Page' . $number++ . '.xml';
        file_put_contents("{$app->dir}/var/templates/it/$name",
            "<?xml version='1.0' encoding='iso-8859-1'?>\n<pdf>\n<body $attributes unit='mm'>\n<page font='helvetica'>\n"
            . "<paragraph>Text</paragraph>\n</page>\n</body>\n</pdf>\n");
        $response = $admin->get("cf_worktable1.php?camila_xml2pdf=$name");
        check(str_starts_with($response->body, '%PDF'), "$attributes: not a PDF: "
            . substr(strip_tags($response->body), 0, 300));
        preg_match_all('#/MediaBox \[0 0 ([\d. ]+)\]#', $response->body, $boxes);
        same(array($size), array_values(array_unique($boxes[1])), "$attributes: page size");
    }
});

test('export: every barcode type of the XML templates draws its bars', function (TestApp $app) {
    is_dir("{$app->dir}/var/templates/it") || mkdir("{$app->dir}/var/templates/it", 0700, true);
    $admin = $app->login('admin1');
    // norm => code, and the text printed under the bars (null: none). Without norm it is EAN13.
    $cases = array(
        '' => array('400638133393', '4006381333931'),
        'EAN13' => array('4006381333931', '4006381333931'),
        'UPC_A' => array('03600029145', '036000291452'),
        'CODE39' => array('ABC123', null),
        'CODE39EXTEND' => array('abc123', null),
        'INTERLEAVED25' => array('1234567890', null),
        'POSTNET' => array('12345-6789', '12345-6789'),
    );
    $number = 0;
    foreach ($cases as $norm => [$code, $text]) {
        $name = 'RUBRICA_Barcode' . $number++ . '.xml';
        $attribute = $norm === '' ? '' : "norm='$norm'";
        file_put_contents("{$app->dir}/var/templates/it/$name",
            "<?xml version='1.0' encoding='iso-8859-1'?>\n<pdf>\n<body format='A4' unit='mm'>\n<page font='helvetica'>\n"
            . "<barcode $attribute x='20' y='40' width='.5' height='15' position='absolute' barcode='$code' />\n"
            . "</page>\n</body>\n</pdf>\n");
        $response = $admin->get("cf_worktable1.php?camila_xml2pdf=$name");
        check(str_starts_with($response->body, '%PDF'), "$norm: not a PDF: " . substr(strip_tags($response->body), 0, 300));
        preg_match_all('/stream\n(.*?)\nendstream/s', $response->body, $streams);
        $drawn = implode("\n", array_map(function ($stream) {
            return (string) @gzuncompress($stream);
        }, $streams[1]));
        // bars are rectangles, or thick lines for POSTNET
        check(preg_match_all('/ re f$| l S$/m', $drawn) > 10, "$norm: no bars drawn");
        if ($text !== null) {
            check(str_contains($drawn, "($text) Tj"), "$norm: \"$text\" is not printed under the bars");
        }
    }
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

test('export: a transparent PNG in an XML template keeps its transparency', function (TestApp $app) {
    is_dir("{$app->dir}/var/templates/it") || mkdir("{$app->dir}/var/templates/it", 0700, true);
    $image = imagecreatetruecolor(20, 20);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 200, 0, 0, 64));
    imagepng($image, "{$app->dir}/var/templates/it/alpha.png");
    file_put_contents("{$app->dir}/var/templates/it/RUBRICA_Image.xml",
        "<?xml version='1.0' encoding='iso-8859-1'?>\n<pdf>\n<body format='A4' unit='mm'>\n<page orientation='P' font='helvetica'>\n"
        . "<image file='var/templates/it/alpha.png' position='absolute' top='20' left='20' width='30' height='30'/>\n"
        . "</page>\n</body>\n</pdf>\n");
    $pdf = $app->login('admin1')->get('cf_worktable1.php?camila_xml2pdf=RUBRICA_Image.xml')->body;
    check(str_starts_with($pdf, '%PDF'), 'not a PDF: ' . substr(strip_tags($pdf), 0, 300));
    check(str_contains($pdf, '/Subtype /Image'), 'the image is not in the PDF');
    check(str_contains($pdf, '/SMask'), 'the transparency of the image was lost');
    check(str_contains($pdf, '/DecodeParms'), 'the image data cannot be decoded without its parameters');
});
