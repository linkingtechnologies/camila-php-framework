<?php
PHP_SAPI === 'cli' || exit;

// What the records API does when it writes, today. The writes are to move into lib/worktable (see
// lib/worktable/ROWS.md): what is asserted here must not change when they do. Several of these
// answers are not what one would design; they are what applications rely on.

const WRITES_ROWS = 'records/rubrica';

/* Adds to the sheet one column for each rule a definition can have. Returns the name of each column
   of the data table, by label. */
function writes_columns(TestApp $app): array
{
    $admin = $app->login('admin1');
    $columns = array(
        array('label' => 'Req', 'type' => 'string', 'required' => true),
        array('label' => 'Uni', 'type' => 'string', 'unique' => true),
        array('label' => 'Ro', 'type' => 'string', 'readonly' => true),
        array('label' => 'Opt', 'type' => 'string-listofvalues', 'options' => array('a', 'b')),
        array('label' => 'Breve', 'type' => 'string', 'maxlength' => 3),
        array('label' => 'Def', 'type' => 'string', 'default' => 'hello'),
        array('label' => 'Up', 'type' => 'string', 'forceCase' => 'upper'),
        array('label' => 'Num', 'type' => 'integer'),
        array('label' => 'Day', 'type' => 'date'),
        array('label' => 'Auto', 'type' => 'autoincrement'),
        array('label' => 'Double', 'type' => 'formula', 'fieldOptions' => '2*21'),
    );
    foreach ($columns as $column) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns', $column, 201);
    }
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    return array_column($app->sql('SELECT name, col_name FROM ' . $app->table('camila_worktables_cols')
        . ' WHERE wt_id=1'), 'col_name', 'name');
}

/* One request of the ordinary user, answered 200: what it says. */
function writes_send(TestApp $app, string $method, string $path, ?array $body = null, string $token = OPERATOR)
{
    $response = $app->visitor()->api($method, $path, $body, $token);
    same(200, $response->status, "$method $path: {$response->body}");
    return $response->json();
}

/* Columns of one row, as the database has them. */
function writes_row(TestApp $app, int $id, array $columns): array
{
    return $app->sql('SELECT ' . implode(', ', $columns) . ' FROM ' . $app->table('worktable1') . " WHERE id=$id")[0];
}

test('writes: a row is not held to its definition', function (TestApp $app) {
    $names = writes_columns($app);

    $id = (int) writes_send($app, 'POST', WRITES_ROWS, array('opt' => 'zzz', 'breve' => 'abcdefgh', 'up' => 'lower'));
    $row = writes_row($app, $id, array($names['Req'], $names['Opt'], $names['Breve'], $names['Up'],
        $names['Def'], $names['Auto']));
    same(array(null, 'zzz', 'abcdefgh', 'lower', null, null), array_values($row),
        'required, options, maximum length, forced case, default, automatic number');

    writes_send($app, 'POST', WRITES_ROWS, array('uni' => 'same'));
    writes_send($app, 'POST', WRITES_ROWS, array('uni' => 'same'));
    same(2, (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('worktable1') . " WHERE {$names['Uni']}='same'"),
        'a value that should be unique');

    same(1, writes_send($app, 'PUT', WRITES_ROWS . "/$id", array('ro' => 'changed')), 'read only');
    same('changed', writes_row($app, $id, array($names['Ro']))[$names['Ro']], 'read only');

    // a date is whatever PHP reads as one
    $id = (int) writes_send($app, 'POST', WRITES_ROWS, array('day' => '5 March 2026'));
    same('2026-03-05', writes_row($app, $id, array($names['Day']))[$names['Day']], 'date');

    // a formula is computed by the classic pages, not by the API
    same(null, writes_send($app, 'GET', WRITES_ROWS . "/$id?include=double")['double'], 'formula');

    // SQLite and GrugletDB keep a text in a number; MySQL has its own say
    if ($app->database !== 'mysql') {
        $id = (int) writes_send($app, 'POST', WRITES_ROWS, array('num' => 'abc'));
        same('abc', writes_row($app, $id, array($names['Num']))[$names['Num']], 'a text in a number');
    }
}, array('quick' => true));

test('writes: what the client sends and what the system decides', function (TestApp $app) {
    $names = writes_columns($app);
    $table = $app->table('worktable1');

    // system columns and unknown ones are left aside
    $id = (int) writes_send($app, 'POST', WRITES_ROWS,
        array('nominativo' => 'a', 'created_by' => 'someone', 'mod_num' => 9, 'nope' => 'x'));
    $row = writes_row($app, $id, array('created_by', 'mod_num'));
    same(array('oper1', 0), array($row['created_by'], (int) $row['mod_num']), 'system columns of a new row');

    // but not the id: the request fails
    $refused = $app->visitor()->api('POST', WRITES_ROWS, array('id' => 5, 'nominativo' => 'b'), OPERATOR);
    check($refused->status >= 400, "a row with an id of the client answered {$refused->status}");
    same(1, (int) $app->value("SELECT COUNT(*) FROM $table"), 'rows');
    same(1, writes_send($app, 'PUT', WRITES_ROWS . "/$id", array('id' => 7, 'titolo' => 't')), 'id in an update');
    same('t', $app->value("SELECT titolo FROM $table WHERE id=$id"), 'the row keeps its id');

    // empty numbers and dates are no value
    $id2 = (int) writes_send($app, 'POST', WRITES_ROWS, array('num' => '', 'day' => ''));
    same(array(null, null), array_values(writes_row($app, $id2, array($names['Num'], $names['Day']))), 'empty');

    // an update counts itself, and does not look at the version it was made from
    writes_send($app, 'PUT', WRITES_ROWS . "/$id", array('titolo' => 'first', 'mod_num' => 0));
    same(1, writes_send($app, 'PUT', WRITES_ROWS . "/$id", array('titolo' => 'second', 'mod_num' => 0)),
        'a second writer');
    $row = writes_row($app, $id, array('titolo', 'mod_num'));
    same(array('second', 3), array($row['titolo'], (int) $row['mod_num']), 'the last writer wins');
}, array('quick' => true));

test('writes: the answers for several rows and for missing ones', function (TestApp $app) {
    $names = writes_columns($app);
    $ids = writes_send($app, 'POST', WRITES_ROWS, array(array('num' => 1), array('num' => 2)));
    list($a, $b) = $ids;

    same(0, writes_send($app, 'PUT', WRITES_ROWS . '/999999', array('titolo' => 'x')), 'update of no row');
    same(array(1, 1), writes_send($app, 'PUT', WRITES_ROWS . "/$a,$b",
        array(array('titolo' => 'one'), array('titolo' => 'two'))), 'update of two rows');
    // PATCH adds to what is there
    same(1, writes_send($app, 'PATCH', WRITES_ROWS . "/$a", array('num' => 5)), 'increment');
    same(6, (int) writes_row($app, (int) $a, array($names['Num']))[$names['Num']], 'increment');

    same(0, writes_send($app, 'DELETE', WRITES_ROWS . '/999999'), 'delete of no row');
    same(array(1, 0), writes_send($app, 'DELETE', WRITES_ROWS . "/$a,999999"), 'delete of two');
    // the row is gone from the table, not marked
    same(1, (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('worktable1')), 'rows');
}, array('quick' => true));

test('writes: a replica keeps what it is sent, and the next id follows', function (TestApp $app) {
    same(500000, writes_send($app, 'POST', WRITES_ROWS . '?_replica=1',
        array('id' => 500000, 'nominativo' => 'r', 'created_by' => 'someone', 'mod_num' => 3), ADMIN), 'id');
    $row = writes_row($app, 500000, array('created_by', 'mod_num', 'created'));
    same(array('someone', 3, null), array($row['created_by'], (int) $row['mod_num'], $row['created']), 'as sent');
    same(500001, writes_send($app, 'POST', WRITES_ROWS, array('nominativo' => 'n')), 'the next id');
}, array('quick' => true));

test('writes: with uuid a row is reached by its uuid or its number', function (TestApp $app) {
    // a new row is answered with its number
    $number = writes_send($app, 'POST', WRITES_ROWS, array('nominativo' => 'a'));
    check(is_int($number), 'answer of a creation: ' . json_encode($number));
    $row = writes_send($app, 'GET', WRITES_ROWS . "/$number?include=nominativo");
    same($number, (int) $row['id2'], 'the number of the row');
    foreach (array($row['id'], $number) as $key) {
        same(1, writes_send($app, 'PUT', WRITES_ROWS . "/$key", array('titolo' => "by $key")), "update by $key");
    }
    same(1, writes_send($app, 'DELETE', WRITES_ROWS . "/{$row['id']}"), 'delete by uuid');
}, array('flags' => array('CAMILA_APPLICATION_UUID_ENABLED'), 'quick' => true));

test('writes: the answers when the database refuses, and what an administrator adds', function (TestApp $app) {
    $table = $app->table('worktable1');
    $id = (int) writes_send($app, 'POST', WRITES_ROWS, array('nominativo' => 'a'), ADMIN);
    $refused = function (string $path, array $body) use ($app) {
        $response = $app->visitor()->api('POST', $path, $body, ADMIN);
        return array($response->status, $response->json()['code'] ?? $response->body);
    };
    same(array(500, 9999), $refused(WRITES_ROWS, array('id' => $id, 'nominativo' => 'b')), 'an id of the client');
    same(array(409, 1009), $refused(WRITES_ROWS . '?_replica=1', array('id' => $id, 'nominativo' => 'b')),
        'a replica of an id that is there');

    // all or none
    $batch = $app->visitor()->api('POST', WRITES_ROWS,
        array(array('nominativo' => 'c'), array('id' => $id, 'nominativo' => 'd')), ADMIN);
    same(424, $batch->status, $batch->body);
    same(1, (int) $app->value("SELECT COUNT(*) FROM $table"), 'rows');

    // _sys writes the system columns the system leaves alone
    $sys = (int) writes_send($app, 'POST', WRITES_ROWS . '?_sys=1', array('nominativo' => 'e', 'grp' => 'G'), ADMIN);
    same('G', writes_row($app, $sys, array('grp'))['grp'], 'a system column of a new row');
    writes_send($app, 'PUT', WRITES_ROWS . "/$sys?_sys=1", array('created_by' => 'someone'), ADMIN);
    same(array('someone', 1), array_values(writes_row($app, $sys, array('created_by', 'mod_num'))), 'on update');

    // a replica that changes a row writes what it is sent, and nothing of its own
    same(1, writes_send($app, 'PUT', WRITES_ROWS . "/$id?_replica=1",
        array('nominativo' => 'f', 'mod_num' => 9, 'last_upd_by' => 'there'), ADMIN), 'rows');
    same(array('f', 9, 'there'), array_values(writes_row($app, $id, array('nominativo', 'mod_num', 'last_upd_by'))),
        'as sent');
}, array('quick' => true));

