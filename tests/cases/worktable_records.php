<?php
// Reading and writing rows through lib/worktable (ROWS.md), against what the records API does on the
// same data.
PHP_SAPI === 'cli' || exit;

/* The answers of the package to $calls, for an actor: array('find', filters, order, page, size,
   columns), array('get', id, columns), array('create', values) and so on, with the methods of
   Records. $worktable: its id; $options: those of Records::open(); $setup: code that adds to them. */
function records_ask(TestApp $app, array $actor, array $calls, int $worktable = 1,
    array $options = array(), string $setup = ''): array
{
    $given = var_export(array($actor, $calls, $worktable, $options), true);
    return run_in_app($app, <<<CODE
use LinkingTechnologies\Worktable\{Actor, Conflict, Forbidden, InvalidQuery, InvalidRecord, Records};
list(\$actor, \$calls, \$worktable, \$options) = $given;
\$options += array('uuid' => defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true);
$setup
\$answers = array();
try {
    \$records = Records::open(CamilaVisibility::catalogue(), CamilaVisibility::rules(), CAMILA_LANG,
        \$worktable, new Actor(...\$actor), \$options);
    foreach (\$calls as \$call) {
        \$method = array_shift(\$call);
        try {
            \$answers[] = \$records === null ? 'no worktable' : \$records->\$method(...\$call);
        } catch (InvalidQuery \$e) {
            \$answers[] = array('refused' => \$e->getMessage());
        } catch (InvalidRecord \$e) {
            \$answers[] = array('invalid' => \$e->errors) + (\$e->row === null ? array() : array('row' => \$e->row));
        } catch (Conflict \$e) {
            \$answers[] = array('conflict' => \$e->reason) + \$e->details;
        } catch (Forbidden \$e) {
            \$answers[] = 'forbidden';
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

/* A row as the records API reads it, without what differs from row to row. */
function records_stored(TestApp $app, int $id): array
{
    $response = $app->visitor()->api('GET', "records/rubrica/$id", null, ADMIN);
    same(200, $response->status, "row $id: {$response->body}");
    $row = $response->json();
    unset($row['id'], $row['uuid'], $row['created'], $row['last_upd']);
    // a token has no user name: the API leaves it null, an Actor has an empty one
    return array_map(fn($value) => $value === '' ? null : $value, $row);
}

function records_count(TestApp $app): int
{
    return (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('worktable1'));
}

/* Columns with a rule each. */
function records_rules(TestApp $app): void
{
    $admin = $app->login('admin1');
    $columns = array(
        array('label' => 'Codice', 'unique' => true),
        array('label' => 'Stato', 'type' => 'string-listofvalues', 'options' => array('aperto', 'chiuso'),
            'default' => 'aperto'),
        array('label' => 'Quanti', 'type' => 'integer', 'maxlength' => 3),
        array('label' => 'Giorno', 'type' => 'date'),
        array('label' => 'Sigla', 'forceCase' => 'upper', 'maxlength' => 3),
        array('label' => 'Numero', 'type' => 'autoincrement'),
        array('label' => 'Fisso', 'readonly' => true),
    );
    foreach ($columns as $column) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns', $column, 201);
    }
    worktable_api_send($admin, 'POST', 'worktables/1/columns',
        array('label' => 'Rif', 'type' => 'lookup', 'fieldOptions' => 'Rubrica(Codice)'), 201);
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
}

test('worktable records: a row the package writes is the one the records API writes', function (TestApp $app) {
    $values = array('nominativo' => 'ROSSI', 'titolo' => 'a');
    $first = (int) $app->visitor()->api('POST', 'records/rubrica', $values, ADMIN)->json();
    $written = records_stored($app, $first);
    // who the API says is writing, for the package to say the same
    $actor = array('user' => (string) $written['created_by'], 'administrator' => true,
        'surname' => (string) $written['created_by_surname'], 'name' => (string) $written['created_by_name']);

    list($second) = records_ask($app, $actor, array(array('create', $values)));
    same($first + 1, $second, 'numbers of one counter');
    same($written, records_stored($app, $second), 'a new row');

    same(200, $app->visitor()->api('PUT', "records/rubrica/$first", array('titolo' => 'b'), ADMIN)->status, 'put');
    $answers = records_ask($app, $actor, array(
        array('version', $second),
        array('update', $second, array('titolo' => 'b')),
        array('version', $second),
    ));
    same(array(0, true, 1), $answers, 'update');
    same(records_stored($app, $first), records_stored($app, $second), 'a changed row');

    $answers = records_ask($app, $actor, array(
        array('update', $second, array('titolo' => 'c'), 0),
        array('update', $second, array('titolo' => 'd'), 1),
        array('update', $second, array()),
        array('version', $second),
        array('delete', $second),
        array('delete', $second),
        array('update', $second, array('titolo' => 'e')),
        array('version', $second),
    ));
    same(array(array('conflict' => 'stale'), true, true, 2, true, false, false, null), $answers,
        'a version that is old, then a row that is gone');
    same(404, $app->visitor()->api('GET', "records/rubrica/$second", null, ADMIN)->status, 'deleted');
}, array('quick' => true));

test('worktable records: what breaks the definition is not written', function (TestApp $app) {
    records_rules($app);
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('create', array()),
        array('create', array('nominativo' => 'x', 'nope' => 1, 'created_by' => 'z', 'id' => 5)),
        array('create', array('nominativo' => 'x', 'quanti' => 'abc', 'giorno' => 'domani', 'sigla' => 'abcd',
            'stato' => 'boh')),
        array('create', array('nominativo' => 'primo', 'codice' => 'A1', 'sigla' => 'ab', 'quanti' => '')),
        array('create', array('nominativo' => 'b', 'codice' => 'A1')),
        array('create', array('nominativo' => 'b', 'codice' => 'B2', 'rif' => 'zz')),
        array('create', array('nominativo' => 'b', 'codice' => 'B2', 'rif' => 'A1', 'numero' => 10)),
        array('create', array('nominativo' => 'c')),
    ));
    same(array('invalid' => array('nominativo' => 'required')), $answers[0], 'nothing given');
    same(array('invalid' => array('nope' => 'unknown', 'created_by' => 'unknown', 'id' => 'unknown')),
        $answers[1], 'columns that are not there');
    same(array('invalid' => array('quanti' => 'type', 'giorno' => 'type', 'sigla' => 'too_long',
        'stato' => 'option')), $answers[2], 'wrong values');
    check(is_int($answers[3]), 'a good row: ' . json_encode($answers[3]));
    same(array('conflict' => 'duplicate', 'columns' => array('codice')), $answers[4], 'unique');
    same(array('invalid' => array('rif' => 'lookup')), $answers[5], 'lookup');
    same(3, records_count($app), 'rows written');

    list(, $first, $second, $third) = array(null, $answers[3], $answers[6], $answers[7]);
    $columns = array('nominativo', 'sigla', 'stato', 'numero', 'quanti');
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('get', $first, $columns),
        array('get', $second, array('numero')),
        array('get', $third, array('numero')),
        array('update', $first, array('codice' => 'A1', 'quanti' => 7)),
        array('update', $first, array('codice' => 'B2')),
        array('update', $first, array('nominativo' => '')),
        array('update', $first, array('rif' => 'nope')),
        array('get', $first, array('codice', 'quanti')),
    ));
    same(array('id' => $first, 'nominativo' => 'PRIMO', 'sigla' => 'AB', 'stato' => 'aperto', 'numero' => 1,
        'quanti' => null), $answers[0], 'default, case, number');
    same(array(10, 11), array($answers[1]['numero'], $answers[2]['numero']), 'numbers');
    same(true, $answers[3], 'its own unique value');
    same(array('conflict' => 'duplicate', 'columns' => array('codice')), $answers[4], 'unique on update');
    same(array('invalid' => array('nominativo' => 'required')), $answers[5], 'emptied');
    same(array('invalid' => array('rif' => 'lookup')), $answers[6], 'lookup on update');
    same(array('id' => $first, 'codice' => 'A1', 'quanti' => 7), $answers[7], 'what stayed');
}, array('quick' => true));

test('worktable records: several rows are written all or none', function (TestApp $app) {
    records_rules($app);
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('createMany', array(array('nominativo' => 'a'), array())),
        array('createMany', array(array('nominativo' => 'a', 'codice' => '1'),
            array('nominativo' => 'b', 'codice' => '1'))),
        array('find', array(), null, 1, 20, array()),
        array('createMany', array(array('nominativo' => 'a'), array('nominativo' => 'b'))),
        array('find', array(), null, 1, 20, array('numero')),
    ));
    same(array('invalid' => array('nominativo' => 'required'), 'row' => 1), $answers[0], 'a wrong row');
    same(array('conflict' => 'duplicate', 'columns' => array('codice'), 'row' => 1), $answers[1],
        'two rows with one value');
    same(0, $answers[2]['total'], 'nothing written');
    same($answers[3], array_column($answers[4]['records'], 'id'), 'ids');
    same(array(1, 2), array_column($answers[4]['records'], 'numero'), 'numbers');
}, array('quick' => true));

test('worktable records: inside a transaction of the caller, several rows are still all or none', function (TestApp $app) {
    $setup = <<<'CODE'
$_CAMILA['db']->BeginTrans();
register_shutdown_function(function () { global $_CAMILA; $_CAMILA['db']->CommitTrans(); });
CODE;
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('create', array('nominativo' => 'before')),
        array('createMany', array(array('nominativo' => 'a'), array())),
        array('create', array('nominativo' => 'after')),
    ), 1, array(), $setup);
    same(array('invalid' => array('nominativo' => 'required'), 'row' => 1), $answers[1], 'a wrong row');
    same(2, records_count($app), 'what the caller wrote around it');

    // refused by what is in the table, after its first row was written
    worktable_api_send($app->login('admin1'), 'POST', 'worktables/1/columns',
        array('label' => 'Codice', 'unique' => true), 201);
    worktable_api_send($app->login('admin1'), 'POST', 'worktables/1/apply');
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('createMany', array(array('nominativo' => 'a', 'codice' => '1'),
            array('nominativo' => 'b', 'codice' => '1'))),
        array('create', array('nominativo' => 'last')),
    ), 1, array(), $setup);
    same('duplicate', $answers[0]['conflict'] ?? null, 'two rows with one value');
    same(3, records_count($app), 'the first of the two is not kept');
}, array('quick' => true));

test('worktable records: lists from a query and defaults come from the application', function (TestApp $app) {
    $admin = $app->login('admin1');
    worktable_api_send($admin, 'POST', 'worktables/1/columns',
        array('label' => 'Scelta', 'type' => 'string-listofvalues', 'options' => array('select x from y')), 201);
    worktable_api_send($admin, 'POST', 'worktables/1/columns',
        array('label' => 'Giorno', 'type' => 'date', 'default' => 'oggi'), 201);
    worktable_api_send($admin, 'POST', 'worktables/1/apply');

    $values = array('nominativo' => 'a', 'scelta' => 'uno', 'giorno' => '2026-01-01');
    list($answer) = records_ask($app, RECORDS_ADMIN, array(array('create', $values)));
    same(array('invalid' => array('scelta' => 'unchecked')), $answer, 'nobody can run the query');

    $setup = <<<'CODE'
$options['list'] = fn(string $query) => $query === 'select x from y' ? array('uno', 'due') : array();
$options['default'] = fn(string $text) => $text === 'oggi' ? '2027-01-02' : $text;
CODE;
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('create', array('nominativo' => 'a', 'scelta' => 'tre')),
        array('create', array('nominativo' => 'a', 'scelta' => 'due')),
    ), 1, array(), $setup);
    same(array('invalid' => array('scelta' => 'option')), $answers[0], 'not in the list');
    same('2027-01-02', $app->value('SELECT giorno FROM ' . $app->table('worktable1')), 'default');
}, array('quick' => true));

test('worktable records: a user writes in the rows and columns that are theirs', function (TestApp $app) {
    visibility_columns($app);
    $admin = $app->login('admin1');
    worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => 'Fisso', 'readonly' => true), 201);
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    visibility_rows($app, true);
    $table = $app->table('worktable1');
    $number = fn(string $name) => (int) $app->value("SELECT id FROM $table WHERE nominativo='$name'");
    $bravo = $number('zzbravo');   // of ORG-B, assigned to oper1
    $charlie = $number('zzcharlie');   // of ORG-A, assigned to admin1

    $columns = array('ente', 'assegnatario');
    $actor = array('user' => 'oper1', 'visibility' => 'personal', 'group' => 'ORG-A');
    $answers = records_ask($app, $actor, array(
        array('create', array('nominativo' => 'x')),
        array('update', $charlie, array('nominativo' => 'x')),
        array('delete', $charlie),
        array('create', array('nominativo' => 'x', 'ente' => 'ORG-B')),
        array('update', $bravo, array('ente' => 'ORG-B', 'nominativo' => 'zzbravo')),
        array('update', $bravo, array('ente' => 'ORG-C')),
        array('update', $bravo, array('fisso' => 'x')),
    ));
    check(is_int($answers[0]), 'a row of the user: ' . json_encode($answers[0]));
    same(array(false, false), array($answers[1], $answers[2]), 'a row of another');
    same(array('invalid' => array('ente' => 'group')), $answers[3], 'another group');
    same(true, $answers[4], 'the group the row has already');
    same(array('invalid' => array('ente' => 'group')), $answers[5], 'another group on a row');
    same(array('invalid' => array('fisso' => 'read_only')), $answers[6], 'read only');
    foreach (array($actor, array('user' => 'oper1')) as $who) {
        list($emptied) = records_ask($app, $who, array(array('update', $bravo, array('ente' => ''))));
        same(array('invalid' => array('ente' => 'group')), $emptied, 'a group is not taken away');
    }
    list($new) = records_ask($app, RECORDS_ADMIN, array(array('get', $answers[0], $columns)));
    same(array('ente' => 'ORG-A', 'assegnatario' => 'oper1'), array_intersect_key($new, array_flip($columns)),
        'group and person of a new row');
    same('ZZCHARLIE', strtoupper((string) $app->value("SELECT nominativo FROM $table WHERE id=$charlie")), 'kept');

    // who sees by group is not written as its person, as in the forms
    list($id) = records_ask($app, array('user' => 'oper1', 'visibility' => 'group', 'group' => 'ORG-A'),
        array(array('create', array('nominativo' => 'y'))));
    same(null, $app->value("SELECT assegnatario FROM $table WHERE id=$id"), 'no person');

    // the person of a row is chosen only by who sees by group, as in the forms
    foreach (array($actor, array('user' => 'oper1', 'visibility' => 'all'), array('user' => 'oper1')) as $who) {
        $answers = records_ask($app, $who, array(
            array('create', array('nominativo' => 'x', 'assegnatario' => 'admin1')),
            array('update', $bravo, array('assegnatario' => 'admin1')),
            array('update', $bravo, array('assegnatario' => '')),
            array('update', $bravo, array('assegnatario' => 'oper1', 'nominativo' => 'zzbravo')),
            array('create', array('nominativo' => 'x', 'assegnatario' => 'oper1')),
        ));
        same(array_fill(0, 3, array('invalid' => array('assegnatario' => 'person'))),
            array_slice($answers, 0, 3), 'another person');
        same(true, $answers[3], 'the person the row has already');
        check(is_int($answers[4]), 'a row of oneself: ' . json_encode($answers[4]));
    }
    // a row of another is not taken for oneself
    list($taken) = records_ask($app, array('user' => 'oper1', 'visibility' => 'all'),
        array(array('update', $charlie, array('assegnatario' => 'oper1'))));
    same(array('invalid' => array('assegnatario' => 'person')), $taken, 'the person of a row of another');
    $byGroup = records_ask($app, array('user' => 'oper1', 'visibility' => 'group', 'group' => 'ORG-A'), array(
        array('create', array('nominativo' => 'x', 'assegnatario' => 'admin1')),
        array('update', $charlie, array('assegnatario' => 'oper1')),
        array('update', $charlie, array('assegnatario' => 'admin1')),
    ));
    check(is_int($byGroup[0]), 'who sees by group names a person: ' . json_encode($byGroup[0]));
    same(array(true, true), array_slice($byGroup, 1), 'and changes it');
    same(array(true), records_ask($app, RECORDS_ADMIN,
        array(array('update', $bravo, array('assegnatario' => 'admin1')))), 'an administrator changes it');
    records_ask($app, RECORDS_ADMIN, array(array('update', $bravo, array('assegnatario' => 'oper1'))));

    list($id, $fixed) = records_ask($app, RECORDS_ADMIN, array(
        array('create', array('nominativo' => 'z', 'ente' => 'ORG-B')),
        array('update', $bravo, array('fisso' => 'x')),
    ));
    same(array(true, true), array(is_int($id), $fixed), 'an administrator may');

    $app->sql('UPDATE ' . $app->table('camila_worktables') . " SET caninsert='n', canupdate='n', candelete='n' WHERE id=1");
    $forbidden = records_ask($app, $actor, array(
        array('create', array('nominativo' => 'x')),
        array('createMany', array(array('nominativo' => 'x'))),
        array('update', $bravo, array('nominativo' => 'x')),
        array('delete', $bravo),
    ));
    same(array_fill(0, 4, 'forbidden'), $forbidden, 'what the worktable does not allow');
    same(array(true), records_ask($app, RECORDS_ADMIN, array(array('delete', $bravo))), 'an administrator may');
}, array('quick' => true));

test('worktable records: without checks values are written as they are sent', function (TestApp $app) {
    visibility_columns($app);
    $actor = array('user' => 'oper1', 'visibility' => 'all', 'group' => 'ORG-A');
    list($id) = records_ask($app, $actor, array(
        array('create', array('nominativo' => 'lower case', 'nope' => 1, 'id' => 7)),
    ), 1, array('checks' => false));
    $table = $app->table('worktable1');
    same('lower case', $app->value("SELECT nominativo FROM $table WHERE id=$id"), 'no forced case');
    same(array(null, null), array($app->value("SELECT ente FROM $table WHERE id=$id"),
        $app->value("SELECT assegnatario FROM $table WHERE id=$id")), 'nothing filled in');
    $answers = records_ask($app, $actor, array(
        array('update', $id, array('ente' => 'ORG-B', 'nominativo' => '')),
        array('update', $id, array('nope' => 1)),
    ), 1, array('checks' => false));
    same(array(true, true), $answers, 'update');
    same('ORG-B', $app->value("SELECT ente FROM $table WHERE id=$id"), 'another group');
    same(1, (int) $app->value("SELECT mod_num FROM $table WHERE id=$id"), 'one change');
}, array('quick' => true));

test('worktable records: a replica keeps its number and who wrote it', function (TestApp $app) {
    $row = array('nominativo' => 'copia', 'id' => 200000, 'created_by' => 'altrove', 'mod_num' => 4);
    same(array('forbidden'), records_ask($app, array('user' => 'oper1'), array(array('create', $row, true))),
        'for administrators only');
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('create', $row, true),
        array('update', 200000, array('last_upd_by' => 'altrove', 'titolo' => 'a', 'mod_num' => 9), null, true),
        array('version', 200000),
        array('create', array('nominativo' => 'nuova')),
    ));
    same(array(200000, true, 9), array_slice($answers, 0, 3), 'answers');
    // moving the counter takes a number of it
    check($answers[3] > 200000, 'the counter was moved: ' . json_encode($answers[3]));
    $table = $app->table('worktable1');
    same(array('altrove', 'altrove'), array($app->value("SELECT created_by FROM $table WHERE id=200000"),
        $app->value("SELECT last_upd_by FROM $table WHERE id=200000")), 'who wrote it');
}, array('quick' => true));

test('worktable records: with uuid a row is changed and deleted by its uuid', function (TestApp $app) {
    list($number) = records_ask($app, RECORDS_ADMIN, array(array('create', array('nominativo' => 'a'))));
    list($row) = records_ask($app, RECORDS_ADMIN, array(array('get', $number)));
    check(strlen($row['id']) === 36, 'uuid: ' . json_encode($row['id']));
    $answers = records_ask($app, RECORDS_ADMIN, array(
        array('update', $row['id'], array('titolo' => 'b')),
        array('version', $number),
        array('delete', $row['id']),
        array('get', $number),
    ));
    same(array(true, 1, true, null), $answers, 'by uuid');
}, array('flags' => array('CAMILA_APPLICATION_UUID_ENABLED'), 'quick' => true));

test('worktable records: an automatic number is the highest and one', function (TestApp $app) {
    records_rules($app);
    records_ask($app, RECORDS_ADMIN, array(array('create', array('nominativo' => 'a', 'numero' => 4))));
    $answer = run_in_app($app, <<<'CODE'
$column = 'numero';
$next = (new LinkingTechnologies\Worktable\Database($_CAMILA['db']))->nextValue(CAMILA_TABLE_WORKP . '1', $column);
echo "\nRESULT " . json_encode(array($next)) . "\n";
CODE);
    same(array(5), $answer, 'the highest and one');
}, array('quick' => true));

// the records API is on such a connection: ADOdb says it has no transactions
test('worktable records: on a connection of ADOdb\'s pdo driver, numbers and transactions', function (TestApp $app) {
    $answer = run_in_app($app, <<<'CODE'
use LinkingTechnologies\Worktable\{Actor, Catalogue, Database, InvalidRecord, Records};
$connection = ADONewConnection('pdo');
$connection->pdoParameters = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
$connection->Connect('sqlite:' . CAMILA_VAR_ROOTDIR . '/db/camila.db');
$database = new Database($connection);
$catalogue = new Catalogue($database, CAMILA_TABLE_WORKT, CAMILA_TABLE_WORKC,
    CAMILA_APPLICATION_PREFIX . 'worktablecolseq');

// a counter that is not there, on its own and inside a transaction that is undone
$out = array($database->nextNumber('zz_seq', 500), $database->nextNumber('zz_seq', 500));
$connection->_connectionID->beginTransaction();
$out[] = $database->nextNumber('zz_seq', 500);
$out[] = $database->nextNumber('zz_seq_new', 7);
$connection->_connectionID->rollBack();
$out[] = $database->nextNumber('zz_seq', 500);
$database->raiseNumber('zz_seq', 500, 900);
$out[] = $database->nextNumber('zz_seq', 500);

$records = Records::open($catalogue, CamilaVisibility::rules(), CAMILA_LANG, 1,
    new Actor('admin1', '', '', true));
$count = fn() => $records->find()['total'];
try {
    $records->createMany(array(array('nominativo' => 'a'), array()));
} catch (InvalidRecord $e) {
    $out[] = $count();
}
$first = $records->create(array('nominativo' => 'a'));
$out[] = $records->createMany(array(array('nominativo' => 'b'), array('nominativo' => 'c')))
    === array($first + 1, $first + 2);
// inside a transaction of the caller, which undoes it
$connection->_connectionID->beginTransaction();
$records->createMany(array(array('nominativo' => 'd')));
$connection->_connectionID->rollBack();
$out[] = $count();
$out[] = $records->update($first, array('titolo' => 'x')) && $records->delete($first);
$out[] = preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $database->timestamp()) === 1;
echo "\nRESULT " . json_encode($out) . "\n";
CODE);
    same(array(500, 501, 502, 7, 502, 901, 0, true, 3, true, true), $answer, 'answers');
}, array('quick' => true, 'db' => array('sqlite')));

