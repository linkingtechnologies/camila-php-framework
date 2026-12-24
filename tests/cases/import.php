<?php
PHP_SAPI === 'cli' || exit;

// Excel files, in the old .xls format and in .xlsx: the reader and the two imports.

test('import: values and column types read the same from .xls and .xlsx', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'datagrid/php-excel-reader/excel_reader_wrapper.php';
$r = array();
foreach (array('Xls', 'Xlsx') as $format) {
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->fromArray(array('Nome', 'Intero', 'Decimale', 'Data', 'Cap', 'Doppio', 'Sito', 'Misto', 'Vuota'), null, 'A1');
    $sheet->fromArray(array('Niccolò Perché €', 24, 12.5, 46096, 123, '=B2*2', 'esempio', 5), null, 'A2');
    $sheet->setCellValue('H3', 'cinque');
    $sheet->getStyle('D2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $sheet->getStyle('E2')->getNumberFormat()->setFormatCode('00000');
    $sheet->getCell('G2')->getHyperlink()->setUrl('https://example.org/');
    // no extension: the content decides the format
    $file = __DIR__ . "/var/reader-$format";
    \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, $format)->save($file);
    $data = new Spreadsheet_Excel_Reader($file);
    for ($col = 1; $col <= 9; $col++) {
        $r[$format]['text'][] = (string) $data->text(2, $col);
        $r[$format]['type'][] = $data->columnType($col);
    }
    $r[$format]['other'] = array($data->hyperlink(2, 7), $data->rowcount(), count($data->sheets),
        $data->val(1, 1, 5), $data->val(99, 99));
}
echo "\nRESULT ", json_encode($r), "\n";
CODE);
    foreach (array('Xls', 'Xlsx') as $format) {
        same(array('Niccolò Perché €', '24', '12.5', '15/03/2026', '00123', '48', 'esempio', '5', ''),
            $r[$format]['text'], "$format: values");
        same(array('string', 'number', 'string', 'date', 'string', 'number', 'string', 'string', 'string'),
            $r[$format]['type'], "$format: column types");
        same(array('https://example.org/', 3, 1, '', ''), $r[$format]['other'], "$format: link, size, missing cells");
    }
});

test('import: a worktable and its rows from .xls files', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'app.class.inc.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

$db = $_CAMILA['db'];
$_CAMILA['worktable_configurator_force_lang'] = 'it';
$dir = __DIR__ . '/var/import-xls';
mkdir("$dir/xls/it", 0700, true);
$book = IOFactory::load(__DIR__ . '/../../tests/fixture/01_Rubrica.xlsx');
$book->getSheet(1)->setCellValue('L4', 'Data');   // "Note" becomes a date
IOFactory::createWriter($book, 'Xls')->save("$dir/xls/it/73_rubrica.xls");

$app = new CamilaApp();
$app->db = $db;
$app->lang = 'it';
$app->resetWorkTables($dir);

$db->SetFetchMode(ADODB_FETCH_ASSOC);
$table = $db->Execute('select * from ' . CAMILA_TABLE_WORKT . ' where filename=' . $db->qstr('73_rubrica.xls'))->fields;
$count = $db->Execute('select count(*) as n from ' . CAMILA_TABLE_WORKC . ' where wt_id=' . $db->qstr($table['id']))->fields;

$sheet = $book->getSheet(0);
$sheet->setCellValue('A2', 'Rossi Niccolò');
$sheet->setCellValue('E2', 123);
$sheet->getStyle('E2')->getNumberFormat()->setFormatCode('00000');
$sheet->setCellValue('K2', 46096);
$sheet->getStyle('K2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
IOFactory::createWriter($book, 'Xls')->save(__DIR__ . '/var/rows.xls');

$_CAMILA['user'] = 'admin1';
$_CAMILA['user_name'] = $_CAMILA['user_surname'] = '';
$configurator = new configurator();
$configurator->db = $db;
$result = $configurator->importXlsData((string) $table['id'], __DIR__ . '/var/rows.xls', 'rows.xls', 0);
$row = array_values((array) $db->Execute('select * from ' . $table['tablename'])->fields);
echo "\nRESULT ", json_encode(array('title' => $table['short_title'], 'columns' => (int) $count['n'],
    'result' => $result, 'row' => array_map('strval', $row))), "\n";
CODE);
    same('RUBRICA', $r['title'], 'the title of the configuration sheet');
    same(11, $r['columns'], 'columns');
    $row = json_encode($r['row'], JSON_UNESCAPED_UNICODE);
    check(in_array('ROSSI NICCOLÒ', $r['row'], true), "the name, in capitals: $row");
    check(in_array('00123', $r['row'], true), "leading zeros: $row");
    check(preg_grep('/^2026-03-15/', $r['row']) !== array(), "the date: $row " . json_encode($r['result']));
});

test('import: the rows of a .csv file, with quotes, empty and long lines', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'db/import.inc.php';
$long = str_repeat('x', 5000);   // fits only the free text column: MySQL enforces the lengths
$file = __DIR__ . '/var/rows.csv';
file_put_contents($file, "id,nominativo,note\r\n"
    . "1,\"Rossi, Anna\",\"say \"\"hi\"\"\"\r\n"
    . "\r\n"
    . "2,\"say \\\"hi\\\"\",\"two\nlines\"\r\n"
    . "3,Long,$long\r\n"
    . "\r\n");
$_CAMILA['db']->SetFetchMode(ADODB_FETCH_ASSOC);
$result = CSV_import($file, CAMILA_TABLE_WORKP . '1', $_CAMILA['db']);
echo "\nRESULT ", json_encode($result), "\n";
CODE);
    same(array('result' => 2, 'processed' => 3, 'failed' => 0, 'skipped' => 2), $r, 'the result');
    $rows = array_map(function ($row) {
        return array($row['nominativo'], $row['note']);
    }, $app->sql('SELECT nominativo, note FROM ' . $app->table('worktable1') . ' ORDER BY id'));
    same(array(array('Rossi, Anna', 'say "hi"'), array('say "hi"', "two\nlines"), array('Long', str_repeat('x', 5000))), $rows, 'the rows');
});

// no page is running: the positions of day, month and year come from the translations
test('import: a date typed as text, in a workbook uploaded through the API', function (TestApp $app) {
    $sheet = run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'app.class.inc.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

$_CAMILA['worktable_configurator_force_lang'] = 'it';
$dir = __DIR__ . '/var/import-date';
mkdir("$dir/xls/it", 0700, true);
$book = IOFactory::load(__DIR__ . '/../../tests/fixture/01_Rubrica.xlsx');
$book->getSheet(1)->setCellValue('L4', 'Data');   // "Note" becomes a date
IOFactory::createWriter($book, 'Xls')->save("$dir/xls/it/73_rubrica.xls");
$app = new CamilaApp();
$app->db = $_CAMILA['db'];
$app->lang = 'it';
$app->resetWorkTables($dir);

$rows = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$rows->getActiveSheet()->fromArray(array('Nominativo', 'Note'));
$rows->getActiveSheet()->setCellValue('A2', 'Rossi');
$rows->getActiveSheet()->setCellValueExplicit('B2', '21/03/1980', 's');
IOFactory::createWriter($rows, 'Xlsx')->save(__DIR__ . '/var/dates.xlsx');
$db = $_CAMILA['db'];
$db->SetFetchMode(ADODB_FETCH_ASSOC);
// a title of its own: the fixture's sheet has the same one
$db->Execute('update ' . CAMILA_TABLE_WORKT . " set short_title='DATE' where filename=" . $db->qstr('73_rubrica.xls'));
$row = $db->Execute('select tablename from ' . CAMILA_TABLE_WORKT . ' where filename=' . $db->qstr('73_rubrica.xls'))->fields;
echo "\nRESULT ", json_encode(array('table' => $row['tablename'])), "\n";
CODE);
    $response = $app->visitor()->request('POST', 'cf_api.php/tables/date/import',
        array('file' => new CURLFile("{$app->dir}/var/dates.xlsx", 'application/octet-stream', 'dates.xlsx')),
        array('X-API-Key: token-admin1'));
    same(200, $response->status, $response->body);
    same(1, $response->json()['imported'], 'imported: ' . $response->body);
    same('1980-03-21', substr((string) $app->value("SELECT note FROM {$sheet['table']}"), 0, 10), 'the date');
});

// a cell left empty is NULL however the row arrives, as the form and the API write it
test('import: a cell left empty stays empty, and a decimal keeps its comma', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'app.class.inc.php';
require_once CAMILA_DIR . 'db/import.inc.php';
require_once CAMILA_DIR . 'worktable.class.inc.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

$db = $_CAMILA['db'];
$_CAMILA['worktable_configurator_force_lang'] = 'it';
$dir = __DIR__ . '/var/import-empty';
mkdir("$dir/xls/it", 0700, true);
// a sheet with a number, a decimal, a date and a date with a time after its name
$book = IOFactory::load(__DIR__ . '/../../tests/fixture/01_Rubrica.xlsx');
$conf = $book->getSheet(1);
$conf->setCellValue('B18', 'TIPI');
foreach (array('C4' => 'Numero Intero', 'D4' => 'Numero Decimale', 'E4' => 'Data', 'F4' => 'Data e ora',
    'B14' => null, 'B15' => null, 'F14' => null, 'F15' => null) as $cell => $value) {
    $conf->setCellValue($cell, $value);
}
IOFactory::createWriter($book, 'Xls')->save("$dir/xls/it/75_types.xls");
$a = new CamilaApp();
$a->db = $db;
$a->lang = 'it';
$a->resetWorkTables($dir);

$db->SetFetchMode(ADODB_FETCH_ASSOC);
$sheet = $db->Execute('select id, tablename from ' . CAMILA_TABLE_WORKT . ' where filename=' . $db->qstr('75_types.xls'))->fields;
$columns = array_slice($db->GetAll('select name, col_name from ' . CAMILA_TABLE_WORKC
    . ' where wt_id=' . $db->qstr($sheet['id']) . ' order by sequence'), 0, 6);
$names = array_column($columns, 'name');
$cols = array_column($columns, 'col_name');   // name, integer, decimal, date, date and time, text

$_CAMILA['user'] = 'admin1';
$_CAMILA['user_name'] = $_CAMILA['user_surname'] = '';
$r = array('table' => $sheet['tablename'], 'id' => $sheet['id'], 'columns' => $cols);

$rows = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$rows->getActiveSheet()->fromArray(array($names, array('xlsx-empty', null, null, null, null, null)));
$rows->getActiveSheet()->fromArray(array('xlsx-values', 0, '1.234,5', null, null, 'x'), null, 'A3', true);
IOFactory::createWriter($rows, 'Xlsx')->save(__DIR__ . '/var/empty.xlsx');
$configurator = new configurator();
$configurator->db = $db;
$r['xlsx'] = $configurator->importXlsData($sheet['id'], __DIR__ . '/var/empty.xlsx', 'empty.xlsx', 0);

file_put_contents(__DIR__ . '/var/empty.csv', 'id,' . implode(',', $cols) . "\r\n"
    . "900,csv-empty,,,,,\r\n"
    . "901,csv-values,0,\"1,5\",,,x\r\n");
$r['csv'] = CSV_import(__DIR__ . '/var/empty.csv', $sheet['tablename'], $db);

$wt = new CamilaWorkTable();
$wt->db = $db;
$r['program'] = $wt->insertRow('TIPI', 'it', $names, array('program-empty', '', '', '', '', '')) !== false;
echo "\nRESULT ", json_encode($r), "\n";
CODE);
    list($name, $int, $decimal, $date, $time, $text) = $r['columns'];
    $saved = array();
    foreach ($app->sql("SELECT $name AS n, $int AS i, $decimal AS f, $date AS d, $time AS t, $text AS s FROM {$r['table']}") as $row) {
        $name = strtolower(array_shift($row));
        // 0 and 1.5 are the same numbers however the driver returns them
        foreach (array('i', 'f') as $column) {
            if (is_numeric($row[$column])) {
                $row[$column] = (float) $row[$column];
            }
        }
        $saved[$name] = array_values($row);
    }
    ksort($saved);
    $empty = array(null, null, null, null, null);
    same(array(
        'csv-empty' => $empty,
        'csv-values' => array(0.0, 1.5, null, null, 'x'),
        'program-empty' => $empty,
        'xlsx-empty' => $empty,
        'xlsx-values' => array(0.0, 1234.5, null, null, 'x'),
    ), $saved, 'saved, ' . json_encode($r));

    // the list and the form of a row whose decimal is empty open without warnings
    copy("{$app->dir}/cf_worktable1.php", "{$app->dir}/cf_worktable{$r['id']}.php");
    $admin = $app->login('admin1');
    $list = $admin->get("cf_worktable{$r['id']}.php")->body;
    preg_match_all('#href=["\']([^"\']*camila_update=[^"\']*)#', $list, $links);
    check(count($links[1]) > 1, 'no link to edit a row');
    foreach ($links[1] as $link) {
        if (!str_contains($link, 'camila_update=new')) {
            same(200, $admin->get(html_entity_decode($link))->status, $link);
        }
    }
});
