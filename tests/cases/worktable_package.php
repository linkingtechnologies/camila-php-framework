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

// as an application that is not the framework uses it: it keeps nothing of its own but a name, and
// shows nothing. A deletion tells it when the table is gone, before and after the definition goes.
test('worktable package: an application gets its calls in order', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
use LinkingTechnologies\Worktable\{Catalogue, Database, Host, Lock, Tables, Worktables};

$database = new Database($_CAMILA['db']);
$catalogue = new Catalogue($database, CAMILA_TABLE_WORKT, CAMILA_TABLE_WORKC,
    CAMILA_APPLICATION_PREFIX . 'worktablecolseq');
$tables = new Tables($database, $catalogue, new Lock(CAMILA_WORKTABLES_DIR), CAMILA_TABLE_WORKP);
$host = new class($catalogue, $tables) implements Host {
    public $calls = array();
    public function __construct(private $catalogue, private $tables) {}
    private function state($id): string
    {
        return (in_array(strtolower($this->tables->name($id)), $this->tables->existing(), true) ? 'table' : 'no table')
            . ($this->catalogue->worktable($id) === null ? ', no definition' : ', definition');
    }
    public function newWorktableColumns(int $id): array { return array('scriptname' => "page$id"); }
    public function categories(array $worktables): array { return array(); }
    public function categoryName($number, string $language): string { return "category $number"; }
    public function publish($id, array $settings, string $language) { $this->calls[] = "publish {$settings['label']}"; }
    public function applied($id, array $result) { $this->calls[] = 'applied: ' . $this->state($id); }
    public function changed($id) { $this->calls[] = 'changed'; }
    public function deleting($id, array $worktable) { $this->calls[] = "deleting {$worktable['scriptname']}: " . $this->state($id); }
    public function deleted($id, array $worktable) { $this->calls[] = 'deleted: ' . $this->state($id); }
};
$worktables = new Worktables($catalogue, $tables, $host, 'it', 99);

$made = $worktables->create(array('label' => 'Materiali', 'columns' => array(array('label' => 'Nome'))), 'it');
$worktables->columns($made['id'])->add(array('label' => 'Note'));
$worktables->update($made['id'], array('label' => 'Magazzino'), 'it');
$worktables->apply($made['id'], 'it');
$worktables->delete($made['id']);
echo "\nRESULT " . json_encode($host->calls) . "\n";
CODE);
    same(array('publish Materiali', 'publish Materiali', 'applied: table, definition',
        'publish Magazzino', 'changed', 'applied: table, definition',
        'deleting page2: no table, definition', 'deleted: no table, no definition'), $r, 'calls');
});

// what whoever writes and reads the rows asks the package: the API does, and so would another one
test('worktable package: the rules of the rows', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
use LinkingTechnologies\Worktable\Rows;
$quote = fn($value) => "'$value'";
$columns = array('personal' => '', 'group' => 'ente');
echo "\nRESULT " . json_encode(array(
    array_keys(Rows::inserted(5, null, 'now', 'anna', 'Rossi', 'Anna')),
    array_slice(array_keys(Rows::inserted(5, 'u', 'now', 'anna', 'Rossi', 'Anna')), 0, 2),
    Rows::visibility('group', $columns, 'anna', 'A', $quote),
    Rows::visibility('personal', $columns, 'anna', 'A', $quote),
    Rows::visibility('', $columns, 'anna', 'A', $quote),
    Rows::restricted('', "ente='A'"), Rows::restricted(' WHERE a=1 OR b=2', "ente='A'"),
    Rows::withUuidAsId(array(array('id' => 7, 'uuid' => 'u')), 'id'),
)) . "\n";
CODE);
    same(array('id', 'created_by', 'created', 'created_src', 'created_by_surname', 'created_by_name',
        'last_upd', 'last_upd_by', 'last_upd_src', 'last_upd_by_surname', 'last_upd_by_name', 'mod_num'), $r[0], 'a new row');
    same(array('id', 'uuid'), $r[1], 'with a uuid');
    same(array("ente='A'", '', ''), array($r[2], $r[3], $r[4]), 'visibility');
    same(array(" WHERE ente='A' ", " WHERE (a=1 OR b=2) AND ente='A' "), array($r[5], $r[6]), 'where');
    same(array(array('id' => 'u', 'id2' => 7)), $r[7], 'the uuid as id');
});

// the word of the language of the application is found anywhere in the options, as it always was;
// the words of the other languages only on their own
test('worktable package: the words that mark a visibility column', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
$visibility = new \LinkingTechnologies\Worktable\Visibility(array('group' => array('VG', 'GV'), 'personal' => array('VP', 'PV')));
$marked = array();
foreach (array('VP', 'autofocusVP', 'PV', 'autofocus, pv', 'PROVINCE(PV)', '${ELENCO.PV}', 'D.V.G.', '') as $options)
    $marked[] = $visibility->marks($options, 'personal');
echo "\nRESULT " . json_encode($marked) . "\n";
CODE);
    same(array(true, true, true, true, false, false, false, false), $r, 'personal');
});

