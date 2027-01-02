<?php
PHP_SAPI === 'cli' || exit;

// The CRUD API: records, protected data, batch and parallel writes.

const ADMIN = 'token-admin1';
const OPERATOR = 'token-oper1';

test('api: create, read, update, delete', function (TestApp $app) {
    $v = $app->visitor();
    $table = $app->table('worktable1');

    $created = $v->api('POST', 'records/rubrica', array('nominativo' => "Rossi d'Ambrà", 'titolo' => 'a'), ADMIN);
    same(200, $created->status, 'create: ' . $created->body);
    $id = $created->json();

    $read = $v->api('GET', "records/rubrica/$id?include=nominativo,titolo", null, ADMIN);
    same(array('nominativo' => "Rossi d'Ambrà", 'titolo' => 'a'), $read->json(), 'read');

    $list = $v->api('GET', 'records/rubrica?filter=titolo,eq,a&include=nominativo', null, ADMIN);
    same(1, count($list->json()['records']), 'filter: ' . $list->body);
    $list = $v->api('GET', 'records/rubrica?filter=nominativo,eq,' . rawurlencode("x' OR '1'='1"), null, ADMIN);
    same(array(), $list->json()['records'], 'a quote in a filter changed the query');

    same('1', trim($v->api('PUT', "records/rubrica/$id", array('titolo' => 'b'), ADMIN)->body), 'update');
    same('b', $app->value("SELECT titolo FROM $table WHERE id=$id"), 'the update was not saved');

    same('1', trim($v->api('DELETE', "records/rubrica/$id", null, ADMIN)->body), 'delete');
    $list = $v->api('GET', 'records/rubrica', null, ADMIN);
    same(array(), $list->json()['records'], 'a deleted record is still listed');
}, array('quick' => true, 'adodb' => true));

test('api: framework tables cannot be reached', function (TestApp $app) {
    $v = $app->visitor();
    foreach (array($app->table('camila_users'), 'camila_users', $app->table('camila_login_audit')) as $name) {
        $response = $v->api('GET', "records/$name", null, ADMIN);
        check($response->status >= 400, "records/$name answered {$response->status}");
    }
    $openapi = $v->api('GET', 'openapi', null, ADMIN)->body;
    check(str_contains($openapi, 'rubrica'), 'openapi does not list the worktable');
    check(!str_contains($openapi, 'camila_users'), 'openapi lists the users table');
}, array('quick' => true, 'adodb' => true));

test('api: _sys and _replica are for administrators', function (TestApp $app) {
    $v = $app->visitor();
    foreach (array('_sys', '_replica') as $flag) {
        // the table is hidden from whoever asks for the flag without the right
        $refused = $v->api('GET', "records/rubrica?$flag=1", null, OPERATOR)->status;
        check($refused === 403 || $refused === 404, "$flag as ordinary user answered $refused");
        same(200, $v->api('GET', "records/rubrica?$flag=1", null, ADMIN)->status, "$flag as administrator");
    }
    $v->api('POST', 'records/rubrica', array('nominativo' => 'x'), OPERATOR);
    check(!str_contains($v->api('GET', 'records/rubrica', null, OPERATOR)->body, 'created_by'),
        'the audit columns are visible without _sys');
}, array('adodb' => true));

test('api: a sheet that is read only for users refuses their writes', function (TestApp $app) {
    $v = $app->visitor();
    $table = $app->table('worktable1');
    $id = $v->api('POST', 'records/rubrica', array('nominativo' => 'x', 'titolo' => 'a'), ADMIN)->json();

    // no insert, no changes, no delete
    worktable_api_patch($app->login('admin1'), 'worktables/1',
        array('can' => array('create' => false, 'update' => false, 'delete' => false)));
    same(false, $v->api('GET', 'permissions/rubrica', null, OPERATOR)->json()['can']['create'], 'permissions');
    foreach (array(
        array('POST', 'records/rubrica', array('nominativo' => 'no')),
        array('POST', 'records/rubrica', array(array('nominativo' => 'no'))),
        array('PUT', "records/rubrica/$id", array('titolo' => 'no')),
        array('PATCH', "records/rubrica/$id", array('titolo' => 1)),
        array('DELETE', "records/rubrica/$id", null),
        array('DELETE', "attachments/rubrica/$id", null),
    ) as list($method, $path, $body)) {
        same(403, $v->api($method, $path, $body, OPERATOR)->status, "$method $path as ordinary user");
    }
    same(1, (int) $app->value("SELECT COUNT(*) FROM $table WHERE IFNULL(is_deleted, '') <> 'y'"), 'rows');
    same('a', $app->value("SELECT titolo FROM $table WHERE id=$id"), 'the record was changed');
    same(200, $v->api('GET', "records/rubrica/$id", null, OPERATOR)->status, 'reading is still allowed');
    same('1', trim($v->api('PUT', "records/rubrica/$id", array('titolo' => 'b'), ADMIN)->body), 'administrator');
}, array('quick' => true, 'adodb' => true));

test('api: importing a sheet is for administrators', function (TestApp $app) {
    $v = $app->visitor();
    $body = array('filepath' => '/plugins/none.xlsx');
    same(403, $v->api('POST', 'tables/rubrica/import', $body, OPERATOR)->status, 'import as a user');
    $response = $v->api('POST', 'tables/rubrica/import', $body, ADMIN);
    same(404, $response->status, 'import as administrator, file that is not there');
    check(str_contains($response->body, 'file not found'), 'the administrator reaches the file check');
}, array('quick' => true));

test('api: a batch is saved whole or not at all', function (TestApp $app) {
    $v = $app->visitor();
    $table = $app->table('worktable1');
    $count = "SELECT COUNT(*) FROM $table";

    $batch = $v->api('POST', 'records/rubrica', array(
        array('nominativo' => 'b1', 'titolo' => 'x1'),
        array('nominativo' => 'b2', 'titolo' => 'x2'),
        array('nominativo' => 'b3', 'titolo' => 'x3'),
    ), ADMIN);
    same(200, $batch->status, 'batch create: ' . $batch->body);
    $ids = $batch->json();
    same(3, count(array_unique($ids)), 'batch ids: ' . $batch->body);
    same(3, $app->value($count), 'rows after the batch');

    $app->sql("CREATE UNIQUE INDEX test_titolo ON $table(titolo)");
    $refused = $v->api('POST', 'records/rubrica', array(
        array('nominativo' => 'r1', 'titolo' => 'new'),
        array('nominativo' => 'r2', 'titolo' => 'x1'),
    ), ADMIN);
    same(424, $refused->status, 'a batch with a duplicate: ' . $refused->body);
    same(3, $app->value($count), 'part of the refused batch was saved');

    $next = $v->api('POST', 'records/rubrica', array('nominativo' => 'after'), ADMIN);
    // gaps are fine (not every database gives the numbers back), reusing one is not
    same(true, $next->json() > max($ids), 'id after a refused batch: ' . $next->body);
}, array('quick' => true, 'adodb' => true));

test('api: first record when the sequence table is missing', function (TestApp $app) {
    $app->sql('DROP TABLE IF EXISTS ' . $app->table('worktableseq'));
    $response = $app->visitor()->api('POST', 'records/rubrica', array('nominativo' => 'first'), ADMIN);
    same(200, $response->status, $response->body);
    same(100000, $response->json(), 'first id');
});

test('api: parallel writes on a new database', function (TestApp $app) {
    $table = $app->table('worktable1');
    // the sequence table does not exist until the first record
    for ($round = 0; $round < 5; $round++) {
        $app->reset($app->flags);
        $app->sql('DROP TABLE IF EXISTS ' . $app->table('worktableseq'));
        $requests = array_fill(0, 8, array('POST', 'records/rubrica', array('nominativo' => 'first')));
        foreach ($app->parallel($requests, ADMIN) as $answer) {
            same(200, $answer[0], "round $round: {$answer[1]}");
        }
        same(8, $app->value("SELECT COUNT(DISTINCT id) FROM $table"), "round $round: ids");
        same(1, $app->value('SELECT COUNT(*) FROM ' . $app->table('worktableseq')), "round $round: counter rows");
    }
}, array('adodb' => true));

test('api: parallel writes', function (TestApp $app) {
    $table = $app->table('worktable1');
    $rounds = 3;
    for ($round = 0; $round < $rounds; $round++) {
        $requests = array();
        for ($i = 0; $i < 8; $i++) {
            $requests[] = $i % 2
                ? array('POST', 'records/rubrica', array('nominativo' => "single$i"))
                : array('POST', 'records/rubrica', array_fill(0, 5, array('nominativo' => "batch$i")));
        }
        foreach ($app->parallel($requests, ADMIN) as $answer) {
            same(200, $answer[0], "round $round: a parallel create failed: {$answer[1]}");
        }
    }
    same($rounds * 24, $app->value("SELECT COUNT(*) FROM $table"), 'rows saved');
    same($rounds * 24, $app->value("SELECT COUNT(DISTINCT id) FROM $table"), 'ids used twice');
}, array('adodb' => true));

test('api: group visibility holds for lists and for single records', function (TestApp $app) {
    $v = $app->visitor();
    $table = $app->table('worktable1');
    $mine = $v->api('POST', 'records/rubrica', array('nominativo' => 'mine', 'titolo' => 'ORG-A'), ADMIN)->json();
    $theirs = $v->api('POST', 'records/rubrica', array('nominativo' => 'theirs', 'titolo' => 'ORG-B'), ADMIN)->json();

    // "titolo" becomes the VG column of the sheet
    $app->sql('UPDATE ' . $app->table('camila_worktables_cols') . " SET field_options='VG' WHERE col_name='titolo'");
    $app->sql('UPDATE ' . $app->table('camila_users')
        . " SET grp='ORG-A', visibility_type='group' WHERE username='oper1'");

    $attachments = "{$app->dir}/var/files/attachments/rubrica";
    if (!is_dir($attachments)) {
        mkdir($attachments, 0700, true);
    }
    foreach (array($mine, $theirs) as $id) {
        file_put_contents("$attachments/$id.bin", 'x');
        file_put_contents("$attachments/$id.meta", 'image/png');
    }

    try {
        $who = $v->api('GET', 'whoami', null, OPERATOR)->json();
        same('group', $who['visibilityType'], 'the API does not know the visibility of the user');
        same('oper1', $who['user'], 'the API does not know who the user is');

        $list = $v->api('GET', 'records/rubrica?include=titolo', null, OPERATOR)->json();
        same(array('ORG-A'), array_column($list['records'], 'titolo'), 'list');
        $values = $v->api('GET', 'records/rubrica/distinct/titolo', null, OPERATOR)->json();
        same(array('ORG-A'), array_column($values['records'], 'titolo'), 'distinct values');

        same(200, $v->api('GET', "records/rubrica/$mine", null, OPERATOR)->status, 'read own record');
        same(404, $v->api('GET', "records/rubrica/$theirs", null, OPERATOR)->status, 'read by id');

        same('1', trim($v->api('PUT', "records/rubrica/$mine", array('nominativo' => 'kept'), OPERATOR)->body),
            'update own record');
        same('0', trim($v->api('PUT', "records/rubrica/$theirs", array('nominativo' => 'changed'), OPERATOR)->body),
            'update by id');
        same('theirs', strtolower($app->value("SELECT nominativo FROM $table WHERE id=$theirs")),
            'the record of another group was changed');

        same('0', trim($v->api('DELETE', "records/rubrica/$theirs", null, OPERATOR)->body), 'delete by id');
        same(1, (int) $app->value("SELECT COUNT(*) FROM $table WHERE id=$theirs"),
            'the record of another group was deleted');

        same(200, $v->api('GET', "attachments/rubrica/$mine", null, OPERATOR)->status, 'own attachment');
        same(404, $v->api('GET', "attachments/rubrica/$theirs", null, OPERATOR)->status, 'attachment by id');
        same(404, $v->api('DELETE', "attachments/rubrica/$theirs", null, OPERATOR)->status, 'attachment removal');
        check(is_file("$attachments/$theirs.bin"), 'the attachment of another group was removed');
        $ids = $v->api('GET', 'attachments/rubrica', null, OPERATOR)->json();
        same(array((string) $mine), array_column($ids['ids'], 'id'), 'attachment list');

        same(200, $v->api('GET', "records/rubrica/$theirs", null, ADMIN)->status,
            'a user with full visibility lost access');
    } finally {
        remove_tree($attachments, true);
    }
}, array('quick' => true, 'adodb' => true));

test('api: a filter that cannot be applied is refused, not ignored', function (TestApp $app) {
    $visitor = $app->visitor();
    $list = fn (string $query) => $visitor->api('GET', "records/rubrica?$query", null, 'token-admin1');
    foreach (array('filter=id,gte,1', 'filter=id,lte,1', 'filter=id,ngte,1', 'filter=id,like,1', 'filter=id,,1',
        'filter1=id,eq,1&filter2=id,gte,1', 'filter=id,eq,1&filter=id,gte,1',
        'filter=id', 'filter=eq', 'filter1=id&filter2=id,eq,1') as $query) {
        $response = $list($query);
        same(422, $response->status, "$query: $response->body");
        same(1013, json_decode($response->body, true)['code'] ?? null, $query);
    }
    $response = $visitor->api('GET', 'records/rubrica/distinct/nominativo?filter=id,gte,1', null, 'token-admin1');
    same(422, $response->status, "distinct: $response->body");
    foreach (array('eq,1', 'neq,1', 'lt,1', 'le,1', 'gt,1', 'ge,1', 'bt,1,2', 'nbt,1,2', 'cs,1', 'ncs,1', 'sw,1',
        'ew,1', 'in,1,2', 'nin,1,2', 'is', 'nis') as $condition) {
        $response = $list("filter=id,$condition");
        same(200, $response->status, "$condition: $response->body");
    }
    $response = $list('filter=');
    same(200, $response->status, "an empty filter is no filter: $response->body");
    foreach (array('filter=nope,eq,1', 'filter=nope,is', 'filter1=id,eq,1&filter2=nope,eq,1') as $query) {
        $response = $list($query);
        same(404, $response->status, "$query: $response->body");
        $body = json_decode($response->body, true);
        same(1005, $body['code'] ?? null, $query);
        same("Column 'nope' not found", $body['message'] ?? null, $query);
    }
    $response = $visitor->api('GET', 'records/rubrica/distinct/nope', null, 'token-admin1');
    same(404, $response->status, "distinct: $response->body");
    same(1005, json_decode($response->body, true)['code'] ?? null, 'distinct');
    $response = $visitor->api('GET', 'records/rubrica/distinct/nominativo', null, 'token-admin1');
    same(200, $response->status, "distinct: $response->body");
}, array('quick' => true, 'adodb' => true));

// "%" and "_" are characters like the others when a text is searched for
test('api: a search finds "%" and "_" as they are written', function (TestApp $app) {
    $v = $app->visitor();
    $names = array('a!b', 'a\\b', 'mario_rossi', 'marioXrossi', 'sconto 50', 'sconto 50%');
    foreach ($names as $name) {
        same(200, $v->api('POST', 'records/rubrica', array('nominativo' => $name), ADMIN)->status, "create $name");
    }
    foreach (array(
        'cs,o_r' => array('mario_rossi'),
        'sw,mario_' => array('mario_rossi'),
        'ew,50%' => array('sconto 50%'),
        'cs,%' => array('sconto 50%'),
        'cs,_' => array('mario_rossi'),
        'cs,!' => array('a!b'),
        'cs,a\\b' => array('a\\b'),
        'ncs,_' => array('a!b', 'a\\b', 'marioXrossi', 'sconto 50', 'sconto 50%'),
    ) as $filter => $expected) {
        $response = $v->api('GET', 'records/rubrica?include=nominativo&filter=' . rawurlencode("nominativo,$filter"),
            null, ADMIN);
        same(200, $response->status, "$filter: {$response->body}");
        $found = array_column($response->json()['records'], 'nominativo');
        sort($found);
        sort($expected);
        same($expected, $found, $filter);
    }
}, array('quick' => true, 'adodb' => true));

test('api: a column selection that leaves nothing is refused with a clear error', function (TestApp $app) {
    $visitor = $app->visitor();
    $get = fn (string $path) => $visitor->api('GET', "records/rubrica$path", null, 'token-admin1');
    $id = (int) $visitor->api('POST', 'records/rubrica', array('nominativo' => 'Anna'), 'token-admin1')->body;
    $refused = array(
        '?include=nope' => array(404, 1005, "Column 'nope' not found"),
        '?include=nope,altro.nome' => array(404, 1005, "Column 'nope, altro.nome' not found"),
        "/$id?include=nope" => array(404, 1005, "Column 'nope' not found"),
        '/distinct/nominativo?include=nope' => array(404, 1005, "Column 'nope' not found"),
        '?include=' => array(422, 1013, "Input validation failed for 'include and exclude select no column'"),
        '?include=id&exclude=id' => array(422, 1013, "Input validation failed for 'include and exclude select no column'"),
    );
    foreach ($refused as $path => [$status, $code, $message]) {
        $response = $get($path);
        same($status, $response->status, "$path: $response->body");
        $body = json_decode($response->body, true);
        same($code, $body['code'] ?? null, $path);
        same($message, $body['message'] ?? null, $path);
    }
    // a column that exists is enough: the unknown ones are still ignored
    foreach (array('?include=id,nope', "/$id?include=id,nope", '?include=*', '?include=rubrica.id', '?exclude=nope') as $path) {
        $response = $get($path);
        same(200, $response->status, "$path: $response->body");
    }
}, array('quick' => true, 'adodb' => true));

test('api: distinct follows the order and counts the values', function (TestApp $app) {
    foreach (array(array(), array('CAMILA_APPLICATION_UUID_ENABLED')) as $flags) {
        $app->reset($flags);
        $mode = $flags ? 'uuid' : 'numeric';
        $v = $app->visitor();
        foreach (array('b', 'a', 'c', 'a', null) as $i => $title) {
            $v->api('POST', 'records/rubrica', array('nominativo' => "N$i", 'titolo' => $title), ADMIN);
        }
        $get = function (string $query) use ($v) {
            return $v->api('GET', "records/rubrica/distinct/titolo$query", null, ADMIN)->json();
        };
        $values = fn (array $answer) => array_column($answer['records'], 'titolo');

        same(array(null, 'a', 'b', 'c'), $values($get('')), "$mode: ascending by default");
        same(array('c', 'b', 'a', null), $values($get('?order=titolo,desc')), "$mode: descending");
        same(array(null, 'a', 'b', 'c'), $values($get('?order=nominativo,desc')), "$mode: another column");

        $page = $get('?order=titolo,desc&page=1,2');
        same(array('c', 'b'), $values($page), "$mode: first page");
        same(4, $page['results'], "$mode: results are the values, the empty one included");
        same(array('a', null), $values($get('?order=titolo,desc&page=2,2')), "$mode: second page");
        same(2, $get('?filter=titolo,in,a,b&page=1,10')['results'], "$mode: results with a filter");
    }
}, array('quick' => true, 'adodb' => true));

test('api: the templates are read and written only in a known language', function (TestApp $app) {
    $v = $app->visitor();
    if (!is_dir("{$app->dir}/var/templates/it")) {
        mkdir("{$app->dir}/var/templates/it", 0700, true);
    }
    // a .txt file outside the folders of the templates
    file_put_contents("{$app->dir}/var/outside.txt", 'SECRET');
    same(200, $v->api('PUT', 'templates/evento?lang=it', array('value' => 'Esercitazione'), ADMIN)->status, 'write');
    same('Esercitazione', $v->api('GET', 'templates/evento?lang=it', null, ADMIN)->json()['value'], 'read');

    foreach (array('..', '../..', '..%5C..', 'it/..', 'xx', '') as $lang) {
        foreach (array('templates', 'templates/outside') as $path) {
            $response = $v->api('GET', "$path?lang=$lang", null, OPERATOR);
            same(400, $response->status, "GET $path?lang=$lang");
            check(!str_contains($response->body, 'SECRET'), "lang=$lang read a file outside the templates");
        }
        same(400, $v->api('PUT', "templates/outside?lang=$lang", array('value' => 'x'), ADMIN)->status, "PUT lang=$lang");
    }
    same(400, $v->api('GET', 'templates?lang[0][0]=it', null, OPERATOR)->status, 'a lang that is an array');
    same('SECRET', file_get_contents("{$app->dir}/var/outside.txt"), 'a file outside the templates was written');
}, array('quick' => true));

test('api: a row records the user who wrote it', function (TestApp $app) {
    $table = $app->table('worktable1');
    $authorship = fn(int $id) => $app->sql('SELECT created_by, created_src, created_by_surname, created_by_name,'
        . " last_upd_by, last_upd_src FROM $table WHERE id=$id")[0];
    $user = fn(string $name) => $app->sql('SELECT surname, name FROM ' . $app->table('camila_users')
        . " WHERE username='$name'")[0];
    $v = $app->visitor();

    // with a token
    $id = (int) $v->api('POST', 'records/rubrica', array('nominativo' => 'one'), OPERATOR)->json();
    same(array('created_by' => 'oper1', 'created_src' => 'API', 'created_by_surname' => $user('oper1')['surname'],
        'created_by_name' => $user('oper1')['name'], 'last_upd_by' => 'oper1', 'last_upd_src' => 'API'),
        $authorship($id), 'a new row');
    foreach ($v->api('POST', 'records/rubrica', array(array('nominativo' => 'two'), array('nominativo' => 'three')),
        OPERATOR)->json() as $batch) {
        same('oper1', $authorship((int) $batch)['created_by'], 'a row of a batch');
    }

    $v->api('PUT', "records/rubrica/$id", array('nominativo' => 'changed'), ADMIN);
    $changed = $authorship($id);
    same(array('oper1', 'admin1', 'API'), array($changed['created_by'], $changed['last_upd_by'], $changed['last_upd_src']),
        'a changed row');

    // from a page of the application: the session
    $id = (int) $app->login('admin1')->api('POST', 'records/rubrica', array('nominativo' => 'four'))->json();
    same('admin1', $authorship($id)['created_by'], 'a row added with the session');

    // so a "personal" user finds in the list page the rows added through the API too
    visibility_user($app, 'personal');
    $v->api('POST', 'records/rubrica', array('nominativo' => 'zzdelta'), OPERATOR);
    same('delta', visibility_names($app->login('oper1')->get('cf_worktable1.php')->body), 'the list page');
}, array('quick' => true, 'adodb' => true));
