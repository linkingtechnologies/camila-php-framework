<?php
// The package of the worktables, lib/worktable (see its README.md).
PHP_SAPI === 'cli' || exit;

// The records API, formulas and lookups find sheets and columns by these names: a change here
// changes the URLs of existing installations.
test('worktable package: a label keeps the name it has always had', function (TestApp $app) {
    $italian = array(
        'Nominativo' => 'nominativo',
        'Data  Inizio.v2' => 'data-inizio-v2',
        'L\'Ente "A"' => 'l-ente-a',
        'Città' => 'citta',
        'Qualità dell\'aria' => 'qualita-dell-aria',
        'Perché è così' => 'perche-e-cosi',
        'ÀÈÌÒÙ ÉÍÓÚ' => 'aeiou-eiou',
        'N° volontari' => 'n°-volontari',
        '1ª squadra' => '1a-squadra',
        '2º turno' => '2o-turno',
        'Costo €' => 'costo-e',
        'Prix £' => 'prix',
        'Straße' => 'strase',
        'Über Öl' => 'uber-ol',
        'Ærø Øst' => 'aero-ost',
        'Łódź' => 'lodz',
        'Đặng Thị Hồng' => 'dang-thi-hong',
        'Čačak Šid Žár' => 'cacak-sid-zar',
        'Œuvre ﬁne' => 'oeuvre-ﬁne',
        'İstanbul ışık' => 'istanbul-isik',
        'Ελλάδα Москва' => 'Ελλάδα-Москва',
    );
    $german = array(
        'Straße' => 'strasse',
        'Über Öl' => 'ueber-oel',
    );
    $r = run_in_app($app, '$labels = ' . var_export(array(array_keys($italian), array_keys($german)), true) . ';
require_once CAMILA_DIR . "worktable.class.inc.php";
$names = new CamilaWorkTable();
$r = array();
foreach (array("it", "de") as $i => $lang)
    foreach ($labels[$i] as $label)
        $r[$lang][$label] = $names->getSheetApiName($label, $lang);
echo "\nRESULT " . json_encode($r) . "\n";');
    same($italian, $r['it'], 'Italian');
    same($german, $r['de'], 'German');
});

// Stored in the definition: it decides which column of the table holds the values.
test('worktable package: the name of a column of the table', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
use LinkingTechnologies\Worktable\Names;
$r = array(Names::columnName('Data inizio 2', array()), Names::columnName('Città', array()),
    Names::columnName('Order', array()), Names::columnName('Note', array('note', 'note1')), Names::columnName('123', array()),
    Names::apiName("Citta\u{0300} d'arte", 'it'));
echo "\nRESULT " . json_encode($r) . "\n";
CODE);
    same(array('datainizio', 'citt', 'order1', 'note2', 'field', 'citta-d-arte'), $r, 'names');
});

// what differs from a database to another, and ADOdb, stay in two classes: a version in another
// language writes those again and translates the rest
test('worktable package: only Schema and Database know the database', function (TestApp $app) {
    $found = array();
    foreach (glob($app->root . '/lib/worktable/src/*.php') as $file) {
        if (in_array(basename($file), array('Schema.php', 'Database.php'), true))
            continue;
        if (preg_match('/->connection\b|databaseType|ADODB_|NewDataDictionary|->Meta[A-Z]|SetFetchMode|\bpragma\b|sqlite_master/i',
            php_strip_whitespace($file), $match))
            $found[] = basename($file) . ': ' . $match[0];
    }
    same(array(), $found, 'database specifics outside Schema and Database');
});

test('worktable package: it uses nothing of the framework', function (TestApp $app) {
    $files = glob($app->root . '/lib/worktable/src/*.php');
    check(count($files) > 0, 'no source file found');
    $found = array();
    foreach ($files as $file) {
        // comments aside
        if (preg_match('/CAMILA_|\$_CAMILA|camila_|\$_(GET|POST|REQUEST|SERVER|SESSION|COOKIE|FILES)\b|\b(echo|print)\s|\b(exit|die|header|setcookie)\s*\(/',
            php_strip_whitespace($file), $match))
            $found[] = basename($file) . ': ' . $match[0];
    }
    same(array(), $found, 'what the package takes from the framework');
});
