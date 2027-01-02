<?php
// Reading rows through lib/worktable (ROWS.md), against what the records API answers on the same data.
PHP_SAPI === 'cli' || exit;

/* The answers of the package to $calls, for an actor: array('find', filters, order, page, size,
   columns), array('get', id, columns) or array('can'). $worktable: its id. */
function records_ask(TestApp $app, array $actor, array $calls, int $worktable = 1): array
{
    $given = var_export(array($actor, $calls, $worktable), true);
    return run_in_app($app, <<<CODE
use LinkingTechnologies\Worktable\{Actor, InvalidQuery, Records};
list(\$actor, \$calls, \$worktable) = $given;
\$uuid = defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true;
\$answers = array();
try {
    \$records = Records::open(CamilaVisibility::catalogue(), CamilaVisibility::rules(), CAMILA_LANG,
        \$worktable, new Actor(...\$actor), \$uuid);
    foreach (\$calls as \$call) {
        \$method = array_shift(\$call);
        try {
            \$answers[] = \$records === null ? 'no worktable' : \$records->\$method(...\$call);
        } catch (InvalidQuery \$e) {
            \$answers[] = array('refused' => \$e->getMessage());
        }
    }
} catch (\InvalidArgumentException \$e) {
    \$answers = array('refused' => \$e->getMessage());
}
echo "\\nRESULT " . json_encode(\$answers) . "\\n";
CODE);
}

const RECORDS_ADMIN = array('user' => 'admin1', 'administrator' => true);

/* Columns of the other types, and rows with and without values. */
function records_sheet(TestApp $app): array
{
    $admin = $app->login('admin1');
    foreach (array('Num' => 'integer', 'Day' => 'date', 'Quando' => 'datetime', 'Reale' => 'float') as $label => $type) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => $label, 'type' => $type), 201);
    }
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    $rows = array(
        array('nominativo' => 'Rossi Anna', 'titolo' => 'a', 'num' => 5, 'day' => '2026-03-05',
            'quando' => '2026-03-05 10:11:12', 'reale' => 1.5),
        array('nominativo' => 'Bianchi Ugo', 'titolo' => 'b', 'num' => 12, 'day' => '2025-12-31'),
        array('nominativo' => "D'Ambrà 50%_x", 'titolo' => 'a'),
        array('nominativo' => 'Verdi', 'num' => 5),
    );
    $ids = array();
    foreach ($rows as $row) {
        $ids[] = (int) $app->visitor()->api('POST', 'records/rubrica', $row, ADMIN)->json();
    }
    return $ids;
}

/* What the records API answers, in the words of the package. */
function records_api(TestApp $app, array $filters, ?string $order, int $page, int $size,
    string $token = ADMIN): array
{
    $query = "page=$page,$size" . ($order === null ? '' : '&order=' . rawurlencode($order));
    foreach ($filters as $filter) {
        $query .= '&filter=' . rawurlencode($filter);
    }
    $response = $app->visitor()->api('GET', "records/rubrica?$query", null, $token);
    same(200, $response->status, "$query: {$response->body}");
    $records = array_map(function (array $record) {
        unset($record['uuid']);
        return $record;
    }, $response->json()['records']);
    return array('records' => $records, 'total' => $response->json()['results']);
}

test('worktable records: the same rows and values as the records API', function (TestApp $app) {
    $ids = records_sheet($app);
    $asked = array(
        'all' => array(array()),
        'equal' => array(array('titolo,eq,a')),
        'an empty filter' => array(array('')),
        'contains' => array(array('nominativo,cs,OSS')),
        'starts' => array(array('nominativo,sw,b')),
        'ends' => array(array('nominativo,ew,di')),
        'a quote' => array(array("nominativo,sw,D'A")),
        'a percent' => array(array('nominativo,cs,%')),
        'an underscore' => array(array('nominativo,ew,%_x')),
        'not equal, empty values left out' => array(array('num,neq,5')),
        'less' => array(array('num,lt,12')),
        'at most' => array(array('num,le,12')),
        'more' => array(array('day,gt,2025-12-31')),
        'at least' => array(array('day,ge,2025-12-31')),
        'in' => array(array('titolo,in,b,c')),
        'not in' => array(array('titolo,nin,b,c')),
        'between' => array(array('num,bt,6,20')),
        'between one value' => array(array('num,bt,6')),
        'null' => array(array('num,is,')),
        'not null' => array(array('num,nis,')),
        'does not contain' => array(array('nominativo,ncs,i')),
        'two filters' => array(array('num,eq,5', 'titolo,eq,a')),
        'the id' => array(array("id,gt,{$ids[1]}")),
        'sorted' => array(array(), 'nominativo,desc'),
        'sorted, second page' => array(array(), 'num,asc', 2, 2),
        'a page after the last' => array(array(), null, 9, 2),
    );
    $calls = array();
    foreach ($asked as $what => $given) {
        $asked[$what] += array(1 => null, 2 => 1, 3 => 20);
        $calls[] = array_merge(array('find'), array($asked[$what][0], $asked[$what][1], $asked[$what][2], $asked[$what][3]));
    }
    $calls[] = array('get', $ids[0]);
    $calls[] = array('get', 999999);
    $calls[] = array('get', 'not a number');
    $calls[] = array('get', $ids[0], array('num', 'nominativo'));
    $calls[] = array('find', array(), null, 1, 1, array());
    $calls[] = array('can');
    $answers = records_ask($app, RECORDS_ADMIN, $calls);

    $i = 0;
    foreach ($asked as $what => list($filters, $order, $page, $size)) {
        same(records_api($app, $filters, $order, $page, $size), $answers[$i++], $what);
    }
    same(records_api($app, array("id,eq,{$ids[0]}"), null, 1, 1)['records'][0], $answers[$i], 'one row');
    same(array(null, null), array($answers[$i + 1], $answers[$i + 2]), 'rows that are not there');
    same(array('id' => $ids[0], 'num' => 5, 'nominativo' => 'Rossi Anna'), $answers[$i + 3], 'some columns');
    same(array('records' => array(array('id' => $ids[0])), 'total' => 4), $answers[$i + 4], 'no columns');
    same(array('create' => true, 'read' => true, 'update' => true, 'delete' => true), $answers[$i + 5], 'can');
}, array('quick' => true));

test('worktable records: % and _ are searched for as they are written', function (TestApp $app) {
    $ids = records_sheet($app);
    $calls = array();
    foreach (array('nominativo,cs,%', 'nominativo,cs,_', 'nominativo,ew,%_x', 'nominativo,cs,!') as $filter) {
        $calls[] = array('find', array($filter), null, 1, 20, array());
    }
    $found = array_map(fn(array $answer) => array_column($answer['records'], 'id'),
        records_ask($app, RECORDS_ADMIN, $calls));
    same(array(array($ids[2]), array($ids[2]), array($ids[2]), array()), $found, 'rows found');
}, array('quick' => true));

test('worktable records: each user reaches the rows the records API gives them', function (TestApp $app) {
    visibility_columns($app);
    visibility_rows($app, true);
    $table = $app->table('worktable1');
    $hidden = fn(string $name) => (int) $app->value("SELECT id FROM $table WHERE nominativo='$name'");

    foreach (array('all', 'group', 'personal') as $type) {
        visibility_user($app, $type);
        $actor = array('user' => 'oper1', 'visibility' => $type, 'group' => 'ORG-A');
        $calls = array(array('find'), array('get', $hidden('zzalfa'), array('nominativo')),
            array('get', $hidden('zzbravo'), array('nominativo')));
        list($all, $alfa, $bravo) = records_ask($app, $actor, $calls);

        $api = visibility_names($app->visitor()->api('GET', 'records/rubrica', null, OPERATOR)->body);
        same($api, visibility_names(json_encode($all)), "$type: rows");
        same(count(explode(' ', $api)), $all['total'], "$type: total");
        same(array(str_contains($api, 'alfa'), str_contains($api, 'bravo')), array($alfa !== null, $bravo !== null),
            "$type: one row at a time");
    }
}, array('quick' => true));

test('worktable records: what cannot be asked is refused', function (TestApp $app) {
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('find', array('nope,eq,1')),
        array('find', array('created_by,eq,admin1')),
        array('find', array('titolo,zz,1')),
        array('find', array('titolo')),
        array('find', array(), 'nope'),
        array('find', array(), null, 1, 20, array('uuid')),
        array('get', 1, array('nope')),
    ));
    foreach ($answers as $i => $answer) {
        check(isset($answer['refused']), "request $i was answered: " . json_encode($answer));
    }
    same(array('no worktable'), records_ask($app, RECORDS_ADMIN, array(array('find')), 77), 'no such worktable');
    // a visibility the package does not know must not show everything
    check(isset(records_ask($app, array('user' => 'x', 'visibility' => 'Group'), array(array('find')))['refused']),
        'an unknown visibility');
}, array('quick' => true));

test('worktable records: with uuid a row is read by its uuid or its number', function (TestApp $app) {
    $number = (int) $app->visitor()->api('POST', 'records/rubrica', array('nominativo' => 'a'), ADMIN)->json();
    $api = $app->visitor()->api('GET', "records/rubrica/$number?include=nominativo", null, ADMIN)->json();
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('get', $number, array('nominativo')),
        array('get', $api['id'], array('nominativo')),
        array('find', array("id,eq,{$api['id']}"), null, 1, 20, array()),
    ));
    $row = array('id' => $api['id'], 'nominativo' => 'a', 'id2' => $number);
    same(array($row, $row), array($answers[0], $answers[1]), 'one row');
    same(array(array('id' => $api['id'], 'id2' => $number)), $answers[2]['records'], 'found by uuid');
}, array('flags' => array('CAMILA_APPLICATION_UUID_ENABLED'), 'quick' => true));
