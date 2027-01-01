<?php
PHP_SAPI === 'cli' || exit;

// Reading the worktable definitions through the API (camila/specs/api/worktables/design.md).
// worktable_admin() and worktable_add_column() are in worktables.php.

function worktable_api_get(TestVisitor $admin, string $path): array
{
    $response = $admin->api('GET', $path, null, 'token-admin1');
    same(200, $response->status, "$path: {$response->body}");
    return $response->json();
}

test('worktables api: only administrators read the definitions', function (TestApp $app) {
    $oper = $app->login('oper1');
    foreach (array('worktables', 'worktables/1', 'worktable-field-types', 'worktable-categories') as $path) {
        same(403, $oper->api('GET', $path, null, 'token-oper1')->status, $path);
    }
}, array('quick' => true));

test('worktables api: the list and the definition of a worktable', function (TestApp $app) {
    $admin = $app->login('admin1');
    $list = worktable_api_get($admin, 'worktables')['worktables'];
    same(1, count($list), 'worktables');
    $sheet = $list[0];
    same(array(1, 'rubrica', 'RUBRICA', true, false), array($sheet['id'], $sheet['name'], $sheet['label'],
        $sheet['exists'], $sheet['pending']), 'the sheet of the test application');
    check(!array_key_exists('columns', $sheet) && !array_key_exists('records', $sheet), 'the list says too much');

    $definition = worktable_api_get($admin, 'worktables/1');
    same($sheet, array_diff_key($definition, array('columns' => 0)), 'not the object of the list');
    same('asc', $definition['order']['direction'], 'order');
    check(in_array($definition['order']['column'], array_column($definition['columns'], 'id'), true),
        'the order is not a column of the worktable');

    // what GET /columns says of a column is said here in the same words
    $described = array();
    foreach (worktable_api_get($admin, 'columns/rubrica')['columns'] as $column) {
        $described[$column['name']] = $column;
    }
    foreach ($definition['columns'] as $column) {
        check($column['applied'], "{$column['name']} is not applied");
        $other = $described[$column['name']] ?? null;
        check($other !== null, "{$column['name']} is not a column of /columns");
        foreach (array('label', 'abbrev', 'type', 'sequence', 'required', 'readonly', 'unique', 'visible',
            'maxlength', 'default', 'options') as $key) {
            // the definition says an empty value where /columns says nothing
            $empty = array('options' => array(), 'default' => '')[$key] ?? null;
            same($other[$key] ?? $empty, $column[$key] ?? $empty, "{$column['name']}: $key");
        }
        foreach (array('forceCase', 'fieldOptions', 'help', 'autosuggest', 'size') as $key) {
            check(array_key_exists($key, $column), "{$column['name']}: no $key");
        }
    }

    foreach (array('worktables/99', 'worktables/rubrica', 'worktables/1x') as $path) {
        same(404, $admin->api('GET', $path, null, 'token-admin1')->status, $path);
    }
});

test('worktables api: the definition shows what is not applied yet', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_column($admin);
    worktable_delete_column($app, $admin, 'titolo');

    $definition = worktable_api_get($admin, 'worktables/1');
    same(true, $definition['pending'], 'pending');
    $columns = array_column($definition['columns'], null, 'name');
    check(isset($columns['nuovo-campo']), 'the new column is not there');
    same(false, $columns['nuovo-campo']['applied'], 'applied');
    check(!isset($columns['titolo']), 'a removed column is there');

    // a worktable never applied has no table: /columns does not know it, the definition does
    copy(dirname(__DIR__) . '/fixture/01_Rubrica.xlsx', "{$app->dir}/var/tmp/upload.xlsx");
    file_put_contents("{$app->dir}/cf_worktable_wizard.php", "<?php\nrequire '../../camila/header.php';\n"
        . "require '../../camila/views/cf_worktable_wizard.inc.php';\nrequire '../../camila/footer.php';\n");
    $admin->get('cf_worktable_wizard.php?' . http_build_query(array('configurator_step' => 2,
        'configurator_filename' => 'upload.xlsx', 'configurator_sheet' => 1, 'configurator_wtname' => 'NOME',
        'configurator_wtdesc' => 'DESCRIZIONE')));
    $draft = worktable_api_get($admin, 'worktables/2');
    same(array(false, true), array($draft['exists'], $draft['pending']), 'a draft');
    check(count($draft['columns']) > 0, 'a draft without columns');
    same(2, count(worktable_api_get($admin, 'worktables')['worktables']), 'the list leaves the draft out');
});

test('worktables api: field types and categories', function (TestApp $app) {
    $admin = $app->login('admin1');
    $types = array_column(worktable_api_get($admin, 'worktable-field-types')['types'], null, 'type');
    check(isset($types['string'], $types['string-listofvalues'], $types['lookup']), 'types are missing');
    foreach ($types as $type) {
        check($type['label'] !== '' && $type['dbType'] !== '', "{$type['type']}: no label or database type");
    }
    $categories = worktable_api_get($admin, 'worktable-categories')['categories'];
    same(range(1, 9), array_column($categories, 'number'), 'numbers');
    check($categories[0]['label'] !== '' && array_key_exists('description', $categories[0]), 'no names');
});

test('worktables api: the category is the one the menu shows a worktable under', function (TestApp $app) {
    // a definition that names a category, imported as an installation or a plugin does;
    // run_in_app() is in codes.php
    run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'app.class.inc.php';
$_CAMILA['worktable_configurator_force_lang'] = 'it';
$dir = __DIR__ . '/var/categories';
mkdir("$dir/xls/it", 0700, true);
$book = \PhpOffice\PhpSpreadsheet\IOFactory::load(__DIR__ . '/../../tests/fixture/01_Rubrica.xlsx');
$book->getSheet(1)->setCellValue('B18', 'PROVA')->setCellValue('B25', 'Magazzino');
\PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save("$dir/xls/it/02_Prova.xlsx");
$camila = new CamilaApp();
$camila->db = $_CAMILA['db'];
$camila->lang = 'it';
$camila->resetWorkTables($dir);
echo "\nRESULT []\n";
CODE);
    $admin = $app->login('admin1');
    $categories = array_column(worktable_api_get($admin, 'worktable-categories')['categories'], 'label', 'number');
    $sheet = worktable_api_get($admin, 'worktables/2');
    same('Magazzino', $categories[$sheet['category']] ?? null, 'the category of the definition');
    same(null, worktable_api_get($admin, 'worktables/1')['category'], 'a sheet in no category');

    // taken out of it: the administration page clears the menu entry, not the sheet settings
    $app->sql('UPDATE ' . $app->table('camila_pages') . " SET parent = '' WHERE url = 'cf_worktable2.php'");
    same(null, worktable_api_get($admin, 'worktables/2')['category'], 'still in the category');
});

test('worktables api: a column of each type has the database type the list says', function (TestApp $app) {
    $admin = worktable_admin($app);
    $types = array_column(worktable_api_get($admin, 'worktable-field-types')['types'], 'dbType', 'type');
    $columns = $app->table('camila_worktables_cols');
    $n = 0;
    foreach (array_keys($types) as $type) {
        $n++;
        // a card lookup says which sheet and column it takes its values from
        $options = $type === 'lookup' ? 'RUBRICA(Nominativo)' : '';
        $app->sql("INSERT INTO $columns (id, wt_id, name, col_name, type, field_options, sequence, applied_to_database,"
            . " is_deleted) VALUES (" . (20000 + $n) . ", 1, 'Prova $n', 'prova$n', '$type', '$options', "
            . (100 + $n) . ", 'n', 'n')");
    }
    worktable_apply($admin);

    $described = array_column(worktable_api_get($admin, 'columns/rubrica')['columns'], null, 'name');
    $n = 0;
    foreach ($types as $type => $dbType) {
        $column = $described['prova-' . (++$n)] ?? null;
        check($column !== null, "no column of type $type");
        // where the two names are the same, /columns says it once
        same($dbType, $column['dbType'] ?? $column['type'], "database type of $type");
    }
});

function worktable_api_patch(TestVisitor $admin, string $path, array $body, int $status = 200): array
{
    $response = $admin->api('PATCH', $path, $body, 'token-admin1');
    same($status, $response->status, "$path " . json_encode($body) . ": {$response->body}");
    return (array) $response->json();
}

test('worktables api: changing the label changes the name, and the data stays', function (TestApp $app) {
    $admin = $app->login('admin1');
    worktable_add_row($admin, array('nominativo' => 'Rossi'));

    $changed = worktable_api_patch($admin, 'worktables/1', array('label' => 'Elenco soci', 'description' => 'Persone'));
    same(array('elenco-soci', 'Elenco soci', 'Persone', 'rubrica'), array($changed['name'], $changed['label'],
        $changed['description'], $changed['previousName']), 'the answer');
    // at once, with the schema of the records API already read above
    same(200, $admin->api('GET', 'records/elenco-soci', null, 'token-admin1')->status, 'the new name');
    check($admin->api('GET', 'records/rubrica', null, 'token-admin1')->status !== 200, 'the old name still answers');
    same(1, count(worktable_rows($app)), 'rows');
    $menu = worktable_menu($app, 'cf_worktable1.php');
    same(array('Elenco soci', 'Persone'), array($menu['short_title'], $menu['full_title']), 'the menu');

    $again = worktable_api_patch($admin, 'worktables/1', array('description' => 'Altro'));
    check(!isset($again['previousName']), 'a name that did not change');
    worktable_api_patch($admin, 'worktables/1', array('description' => ''));
    same('', (string) worktable_menu($app, 'cf_worktable1.php')['full_title'], 'the menu keeps the old description');
});

test('worktables api: what users may do is what the records API enforces', function (TestApp $app) {
    $admin = worktable_admin($app);
    $oper = $app->login('oper1');
    $may = fn() => $oper->api('GET', 'permissions/rubrica', null, 'token-oper1')->json()['can'];
    same(true, $may()['create'], 'before');
    // a column not applied yet must not get into the scripts written by the change
    worktable_add_column($admin);

    $changed = worktable_api_patch($admin, 'worktables/1', array('can' => array('create' => false, 'delete' => false)));
    same(array('create' => false, 'update' => true, 'delete' => false), $changed['can'], 'the answer');
    same(array(false, true, false), array($may()['create'], $may()['update'], $may()['delete']), 'permissions');
    same(403, $oper->api('POST', 'records/rubrica', array('nominativo' => 'x'), 'token-oper1')->status, 'a user inserts');
    $page = $admin->get('cf_worktable1.php');
    same(200, $page->status, 'the page of the sheet');
    check(!str_contains($page->body, 'nuovocampo'), 'the page asks for a column the table does not have');

    $column = array_column($changed['columns'], 'id', 'name');
    $changed = worktable_api_patch($admin, 'worktables/1', array('order' => array('column' => $column['ruolo'], 'direction' => 'desc')));
    same(array('column' => $column['ruolo'], 'direction' => 'desc'), $changed['order'], 'order');
    worktable_api_patch($admin, 'worktables/1', array('order' => array('column' => $column['nuovo-campo'])), 409);
});

test('worktables api: category, position and visibility', function (TestApp $app) {
    $admin = $app->login('admin1');
    $category = worktable_api_patch($admin, 'worktable-categories/2', array('label' => 'Magazzino', 'description' => 'Cose'));
    same(array('number' => 2, 'label' => 'Magazzino', 'description' => 'Cose'), $category, 'the category');

    $changed = worktable_api_patch($admin, 'worktables/1', array('category' => 2, 'sequence' => 5, 'visibilityFilter' => 'admin'));
    same(array(2, 5, 'admin'), array($changed['category'], $changed['sequence'], $changed['visibilityFilter']), 'the answer');
    $menu = worktable_menu($app, 'cf_worktable1.php');
    same(array('cf_app.php?cat2', '5', '1'), array($menu['parent'], (string) $menu['label_order'], (string) $menu['level']), 'the menu');
    same('yes', worktable_menu($app, 'cf_app.php?cat2')['visible'], 'the category is not shown');

    // renamed with a worktable in it
    worktable_api_patch($admin, 'worktable-categories/2', array('label' => 'Depositi'));
    same('Depositi', $app->value('SELECT category FROM ' . $app->table('camila_worktables') . ' WHERE id = 1'), 'name in the settings');
    same(2, worktable_api_get($admin, 'worktables/1')['category'], 'still in it');

    // changing something else leaves it where it is
    worktable_api_patch($admin, 'worktables/1', array('description' => 'x'));
    same(2, worktable_api_get($admin, 'worktables/1')['category'], 'moved by another change');

    same(null, worktable_api_patch($admin, 'worktables/1', array('category' => null))['category'], 'out');
    same('no', worktable_menu($app, 'cf_app.php?cat2')['visible'], 'an empty category is shown');
});

test('worktables api: a change that is refused changes nothing', function (TestApp $app) {
    $admin = $app->login('admin1');
    $before = worktable_api_get($admin, 'worktables/1');
    $categories = worktable_api_get($admin, 'worktable-categories');

    foreach (array(
        array(), array('nome' => 'x'), array('label' => ''), array('label' => '...'), array('label' => str_repeat('a', 51)),
        array('label' => 7), array('description' => str_repeat('a', 51)), array('category' => 10), array('category' => '2'),
        array('sequence' => 0), array('order' => array('column' => 999999)), array('order' => array('direction' => 'su')),
        array('can' => array('read' => false)), array('can' => array('create' => 'no')),
        // one good field does not let a bad one through
        array('label' => 'Buona', 'category' => 99),
    ) as $body) {
        worktable_api_patch($admin, 'worktables/1', $body, 400);
    }
    foreach (array(array(), array('label' => 'a,b'), array('label' => ''), array('number' => 3)) as $body) {
        worktable_api_patch($admin, 'worktable-categories/1', $body, 400);
    }
    worktable_api_patch($admin, 'worktable-categories/1', array('label' => $categories['categories'][1]['label']), 409);
    worktable_api_patch($admin, 'worktables/99', array('label' => 'x'), 404);
    worktable_api_patch($admin, 'worktable-categories/10', array('label' => 'x'), 404);

    $oper = $app->login('oper1');
    same(403, $oper->api('PATCH', 'worktables/1', array('label' => 'x'), 'token-oper1')->status, 'a user');
    same(403, $oper->api('PATCH', 'worktable-categories/1', array('label' => 'x'), 'token-oper1')->status, 'a user');

    same($before, worktable_api_get($admin, 'worktables/1'), 'the worktable changed');
    same($categories, worktable_api_get($admin, 'worktable-categories'), 'a category changed');
});

function worktable_api_send(TestVisitor $admin, string $method, string $path, ?array $body = null, int $status = 200): array
{
    $response = $admin->api($method, $path, $body, 'token-admin1');
    same($status, $response->status, "$method $path " . json_encode($body) . ": {$response->body}");
    return (array) $response->json();
}

/* API name of a column => its id */
function worktable_column_ids(TestVisitor $admin, int $id = 1): array
{
    return array_column(worktable_api_get($admin, "worktables/$id")['columns'], 'id', 'name');
}

test('worktables api: a column is added, applied, written and removed', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => 'Rossi'));
    $rows = count(worktable_rows($app));

    // an apostrophe goes into the generated scripts
    $column = worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => "Data d'arrivo", 'type' => 'date'), 201);
    same(array("Data d'arrivo", 'date', false, false), array($column['label'], $column['type'], $column['applied'],
        $column['required']), 'the column');
    check(worktable_api_get($admin, 'worktables/1')['pending'], 'not pending');
    check(!isset(worktable_api_columns($admin)[$column['name']]), '/columns shows a column the table does not have');

    $applied = worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same(false, $applied['pending'], 'still pending');
    check(isset(worktable_api_columns($admin)[$column['name']]), '/columns does not show it at once');
    $row = worktable_add_row($admin, array('nominativo' => 'Verdi', $column['name'] => '2026-03-01'));
    same('2026-03-01', $admin->api('GET', "records/rubrica/$row", null, 'token-admin1')->json()[$column['name']], 'value');
    same(200, $admin->get('cf_worktable1.php')->status, 'the page of the sheet');
    check(str_contains($admin->get('cf_worktable1.php?camila_update=new')->body, "arrivo"), 'not in the form');
    // applying again changes nothing
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same($rows + 1, count(worktable_rows($app)), 'rows');

    $renamed = worktable_api_send($admin, 'PATCH', "worktables/1/columns/{$column['id']}", array('label' => 'Arrivo'));
    same(array('arrivo', $column['name'], false), array($renamed['name'], $renamed['previousName'], $renamed['applied']), 'renamed');
    check(worktable_api_get($admin, 'worktables/1')['pending'], 'a change is not pending');
    same('2026-03-01', $admin->api('GET', "records/rubrica/$row", null, 'token-admin1')->json()['arrivo'], 'the new name');

    worktable_api_send($admin, 'DELETE', "worktables/1/columns/{$column['id']}");
    check(!isset(worktable_column_ids($admin)['arrivo']), 'still in the definition');
    check(!array_key_exists('arrivo', $admin->api('GET', "records/rubrica/$row", null, 'token-admin1')->json()), 'still served');
    check(worktable_api_get($admin, 'worktables/1')['pending'], 'a removal is not pending');
    same(false, worktable_api_send($admin, 'POST', 'worktables/1/apply')['pending'], 'applied');
    $col = $app->value('SELECT col_name FROM ' . $app->table('camila_worktables_cols') . " WHERE id = {$column['id']}");
    same('2026-03-01', $app->value("SELECT $col FROM " . $app->table('worktable1') . " WHERE id = $row"), 'the value was erased');
});

test('worktables api: a type changes only when every value can be converted', function (TestApp $app) {
    $admin = $app->login('admin1');
    $table = $app->table('worktable1');
    worktable_add_row($admin, array('nominativo' => 'a', 'ruolo' => '12'));
    worktable_add_row($admin, array('nominativo' => 'b', 'ruolo' => 'capo'));
    $empty = worktable_add_row($admin, array('nominativo' => 'c', 'ruolo' => ''));
    $app->sql("UPDATE $table SET ruolo = '' WHERE id = $empty");
    $id = worktable_column_ids($admin)['ruolo'];
    $before = worktable_rows($app);

    $refused = worktable_api_send($admin, 'PATCH', "worktables/1/columns/$id", array('type' => 'integer'), 409);
    same(array($id, 1), array($refused['column'], $refused['invalidRows']), 'what is wrong');
    same(false, worktable_api_get($admin, 'worktables/1')['pending'], 'something was changed');

    // text to text does not touch the database
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/$id", array('type' => 'string-listofvalues', 'options' => array('12', 'capo')));

    $app->sql("UPDATE $table SET ruolo = '7' WHERE ruolo = 'capo'");
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/$id", array('type' => 'integer'));
    // a row written in between: apply checks again, and leaves the table as it is
    $app->sql("UPDATE $table SET ruolo = 'x' WHERE nominativo = 'b'");
    $refused = worktable_api_send($admin, 'POST', 'worktables/1/apply', null, 409);
    same(1, $refused['invalidRows'], 'apply');
    same(3, count(worktable_rows($app)), 'rows');
    check(!in_array("temp_$table", $app->tables(), true), 'a copy was left');

    $app->sql("UPDATE $table SET ruolo = '7' WHERE nominativo = 'b'");
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same(array('12', '7', null), array_map(fn($row) => $row['ruolo'] === null ? null : (string) $row['ruolo'],
        worktable_rows($app)), 'the values');
    same('integer', array_column(worktable_api_get($admin, 'columns/rubrica')['columns'], null, 'name')['ruolo']['type'], 'the type');
    same(array_column($before, 'nominativo'), array_column(worktable_rows($app), 'nominativo'), 'rows lost');
});

test('worktables api: changing every column does not empty the table', function (TestApp $app) {
    $admin = $app->login('admin1');
    worktable_add_row($admin, array('nominativo' => 'Rossi'));
    worktable_add_row($admin, array('nominativo' => 'Verdi'));
    $before = worktable_rows($app);

    foreach (worktable_column_ids($admin) as $id) {
        worktable_api_send($admin, 'PATCH', "worktables/1/columns/$id", array('help' => 'x', 'type' => 'textarea'));
    }
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same(array_column($before, 'nominativo'), array_column(worktable_rows($app), 'nominativo'), 'the rows are gone');
    same(array_column($before, 'uuid'), array_column(worktable_rows($app), 'uuid'), 'the rows are others');
});

test('worktables api: a draft is applied and gets its table', function (TestApp $app) {
    $admin = $app->login('admin1');
    copy(dirname(__DIR__) . '/fixture/01_Rubrica.xlsx', "{$app->dir}/var/tmp/upload.xlsx");
    file_put_contents("{$app->dir}/cf_worktable_wizard.php", "<?php\nrequire '../../camila/header.php';\n"
        . "require '../../camila/views/cf_worktable_wizard.inc.php';\nrequire '../../camila/footer.php';\n");
    $admin->get('cf_worktable_wizard.php?' . http_build_query(array('configurator_step' => 2,
        'configurator_filename' => 'upload.xlsx', 'configurator_sheet' => 1, 'configurator_wtname' => 'NOME',
        'configurator_wtdesc' => 'DESCRIZIONE')));
    worktable_api_send($admin, 'PATCH', 'worktables/2', array('label' => "L'elenco", 'can' => array('delete' => false)));
    worktable_api_send($admin, 'POST', 'worktables/2/columns', array('label' => 'Extra'), 201);

    $applied = worktable_api_send($admin, 'POST', 'worktables/2/apply');
    same(array(true, false, array('create' => true, 'update' => true, 'delete' => false)),
        array($applied['exists'], $applied['pending'], $applied['can']), 'applied');
    same(200, $admin->api('POST', 'records/' . rawurlencode($applied['name']), array('extra' => 'x'), 'token-admin1')->status, 'a row');
    $menu = worktable_menu($app, 'cf_worktable2.php');
    same(array("L'elenco", 'yes'), array($menu['short_title'], $menu['visible']), 'the menu');
    file_put_contents("{$app->dir}/cf_worktable2.php", "<?php\nrequire '../../camila/header.php';\n"
        . "require CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . '2.inc.php';\nrequire '../../camila/footer.php';\n");
    check(str_contains($app->login('admin1')->get('cf_worktable2.php')->body, 'Extra'), 'the page of the sheet');
});

test('worktables api: columns that are refused', function (TestApp $app) {
    $admin = $app->login('admin1');
    $before = worktable_api_get($admin, 'worktables/1');
    $ids = worktable_column_ids($admin);
    $ruolo = $ids['ruolo'];

    foreach (array(
        array(), array('type' => 'string'), array('label' => ''), array('label' => str_repeat('a', 41)),
        array('label' => 'a,b'), array('label' => 'a=b'), array('label' => 'x', 'type' => 'boh'),
        array('label' => 'x', 'options' => array('a,b')), array('label' => 'x', 'options' => 'a'),
        array('label' => 'x', 'required' => 'y'), array('label' => 'x', 'size' => 0), array('label' => 'x', 'name' => 'y'),
        array('label' => 'x', 'type' => 'lookup'), array('label' => 'x', 'type' => 'lookup', 'fieldOptions' => 'ALTRA(Nome)'),
    ) as $body) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns', $body, 400);
    }
    foreach (array('Ruolo', 'RUOLO', 'id', 'Uuid', 'Created') as $label) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => $label), 409);
    }
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/$ruolo", array('label' => 'Nominativo'), 409);
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/$ruolo", array(), 400);
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/999999", array('label' => 'x'), 404);
    worktable_api_send($admin, 'PATCH', "worktables/99/columns/$ruolo", array('label' => 'x'), 404);
    worktable_api_send($admin, 'DELETE', "worktables/1/columns/999999", null, 404);
    worktable_api_send($admin, 'POST', 'worktables/99/columns', array('label' => 'x'), 404);
    worktable_api_send($admin, 'POST', 'worktables/99/apply', null, 404);
    worktable_api_send($admin, 'POST', 'worktables/x/apply', null, 404);

    $oper = $app->login('oper1');
    foreach (array(array('POST', 'worktables/1/columns'), array('PATCH', "worktables/1/columns/$ruolo"),
        array('DELETE', "worktables/1/columns/$ruolo"), array('POST', 'worktables/1/apply')) as list($method, $path)) {
        same(403, $oper->api($method, $path, array('label' => 'x'), 'token-oper1')->status, "$method $path");
    }
    same($before, worktable_api_get($admin, 'worktables/1'), 'the worktable changed');

    // a lookup that says where it looks, and every property read back
    $all = array('label' => 'Scheda', 'abbrev' => 'Sc', 'type' => 'lookup', 'fieldOptions' => 'RUBRICA(Nominativo)',
        'sequence' => 50, 'options' => array(), 'size' => null, 'maxlength' => 30, 'required' => true,
        'readonly' => true, 'visible' => false, 'unique' => true, 'default' => 'x', 'forceCase' => 'upper',
        'help' => "Cos'e", 'autosuggest' => array('worktable' => '', 'column' => ''));
    $column = worktable_api_send($admin, 'POST', 'worktables/1/columns', $all, 201);
    foreach ($all as $key => $value) {
        same($value, $column[$key], $key);
    }
});

test('worktables api: apply stops at the rows a failed update left aside', function (TestApp $app) {
    $admin = $app->login('admin1');
    worktable_add_row($admin, array('nominativo' => 'Rossi'));
    $table = $app->table('worktable1');
    $app->sql("CREATE TABLE temp_$table AS SELECT * FROM $table");
    worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => 'Extra'), 201);
    $refused = worktable_api_send($admin, 'POST', 'worktables/1/apply', null, 409);
    check(str_contains($refused['message'], "temp_$table"), 'the table is not named');
    check(str_contains($refused['message'], 'Configurazione non applicata'), 'not in the words of the application');
    same(1, (int) $app->value("SELECT COUNT(*) FROM temp_$table"), 'the copy');
}, array('db' => array('sqlite', 'grugletdb')));

test('worktables: the classic pages mark a change, and do not convert what cannot be', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => 'Rossi', 'ruolo' => 'capo'));
    $id = worktable_column_ids($admin)['ruolo'];

    worktable_edit_row($app, 'cf_worktable_wizard_step2', (string) $id, array('cols_type' => 'integer'),
        '?camila_custom=1');
    // the helper logged in again, which closes the session above
    $admin = $app->login('admin1');
    same(true, worktable_api_get($admin, 'worktables/1')['pending'], 'not marked');
    $body = $admin->get('cf_worktable_wizard_step3.php?camila_custom=1&camila_returl=index.php')->body;
    check(str_contains($body, 'non si possono convertire'), 'the conversion was not stopped');
    same(array('capo'), array_column(worktable_rows($app), 'ruolo'), 'the value');
});

/* A worktable from a spreadsheet, sent as a browser sends a form with a file. */
function worktable_api_upload(TestVisitor $admin, string $file, string $name, array $fields = array(), int $status = 201): array
{
    $response = $admin->request('POST', 'cf_api.php/worktables', $fields + array('file' => new CURLFile($file, 'application/octet-stream', $name)),
        array('X-API-Key: token-admin1'));
    same($status, $response->status, "upload of $name " . json_encode($fields) . ": {$response->body}");
    return (array) $response->json();
}

/* What a creation or a deletion can leave behind. */
function worktable_leftovers(TestApp $app): array
{
    $tables = preg_grep('/worktable\d+$/', $app->tables());
    sort($tables);
    $count = fn($table) => (int) $app->value('SELECT COUNT(*) FROM ' . $app->table($table));
    $scripts = array_map('basename', glob("{$app->dir}/var/worktables/*.inc.php"));
    return array($count('camila_worktables'), $count('camila_worktables_cols'), $count('camila_bookmarks'), $tables, $scripts);
}

/* A workbook whose first row has $names, and no configuration sheet. */
function worktable_spreadsheet(TestApp $app, array $names): string
{
    $file = "{$app->dir}/var/tmp/names.xlsx";
    run_in_app($app, 'require_once CAMILA_DIR . "datagrid/php-excel-reader/excel_reader_wrapper.php";'
        . '$book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();'
        . '$book->getActiveSheet()->fromArray(' . var_export($names, true) . ');'
        . '(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save(' . var_export($file, true) . ');'
        . 'echo "\nRESULT []\n";');
    return $file;
}

test('worktables api: a worktable is created from its columns, emptied and deleted', function (TestApp $app) {
    $admin = $app->login('admin1');
    $before = worktable_leftovers($app);
    $body = array('label' => 'Materiali', 'description' => 'Magazzino', 'category' => 2,
        'columns' => array(array('label' => 'Tipologia'), array('label' => 'Numero', 'type' => 'integer')));

    $made = worktable_api_send($admin, 'POST', 'worktables', $body, 201);
    same(array(2, 'materiali', 'Magazzino', 2, true, false, array('tipologia', 'numero')),
        array($made['id'], $made['name'], $made['description'], $made['category'], $made['exists'], $made['pending'],
            array_column($made['columns'], 'name')), 'created');
    $menu = worktable_menu($app, 'cf_worktable2.php');
    same(array('Materiali', 'yes', 'cf_app.php?cat2'), array($menu['short_title'], $menu['visible'], $menu['parent']), 'menu');
    same(200, $admin->api('POST', 'records/materiali', array('tipologia' => 'Tenda', 'numero' => 3), 'token-admin1')->status, 'a row');

    // emptying keeps the definition, and takes what was not applied yet
    worktable_api_send($admin, 'POST', 'worktables/2/columns', array('label' => 'Note'), 201);
    $emptied = worktable_api_send($admin, 'POST', 'worktables/2/empty');
    same(array(false, array('tipologia', 'numero', 'note')), array($emptied['pending'], array_column($emptied['columns'], 'name')), 'emptied');
    same(array(), $admin->api('GET', 'records/materiali', null, 'token-admin1')->json()['records'], 'rows');
    same(200, $admin->api('POST', 'records/materiali', array('tipologia' => 'Branda', 'note' => 'x'), 'token-admin1')->status, 'a new row');

    // a bookmark, and the copy a failed update would leave: both go with the worktable
    $table = $app->table('worktable2');
    $app->sql('INSERT INTO ' . $app->table('camila_bookmarks') . " (id, url, base_url, sequence, lang, title)"
        . " VALUES ('900', 'cf_worktable2.php', 'cf_worktable2.php', 1, 'it', 'Tende')");
    $app->sql("CREATE TABLE temp_$table AS SELECT * FROM $table");

    same(array('status' => 'ok', 'id' => 2), worktable_api_send($admin, 'DELETE', 'worktables/2'), 'deleted');
    same($before, worktable_leftovers($app), 'something was left');
    check(!in_array("temp_$table", $app->tables(), true), 'the copy was left');
    worktable_api_send($admin, 'GET', 'worktables/2', null, 404);
    worktable_api_send($admin, 'DELETE', 'worktables/2', null, 404);
    same(404, $admin->api('GET', 'records/materiali', null, 'token-admin1')->status, 'still served');
    $menu = worktable_menu($app, 'cf_worktable2.php');
    same(array('cf_worktable2.php', 'no', ''), array($menu['short_title'], $menu['visible'], (string) $menu['parent']), 'menu after');
    same('no', worktable_menu($app, 'cf_app.php?cat2')['visible'], 'the empty category');
    // the address of the page is still there: opening it must not break
    file_put_contents("{$app->dir}/cf_worktable2.php", "<?php\nrequire '../../camila/header.php';\n"
        . "require CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . '2.inc.php';\nrequire '../../camila/footer.php';\n");
    $admin->get('cf_worktable2.php');

    // the next one takes the id, and nothing of the one before
    $again = worktable_api_send($admin, 'POST', 'worktables', array('label' => 'Altro', 'columns' => array(array('label' => 'Nome'))), 201);
    same(array(2, null, array('nome')), array($again['id'], $again['category'], array_column($again['columns'], 'name')), 'the next');
    same(array(), $admin->api('GET', 'records/altro', null, 'token-admin1')->json()['records'], 'rows of the next');
});

test('worktables api: a draft is created, and applied later', function (TestApp $app) {
    $admin = $app->login('admin1');
    $draft = worktable_api_send($admin, 'POST', 'worktables', array('label' => 'Rubrica', 'apply' => false,
        'columns' => array(array('label' => 'Nome'))), 201);
    same(array('Rubrica 2', false, true), array($draft['label'], $draft['exists'], $draft['pending']), 'draft');
    check(!in_array($app->table('worktable2'), $app->tables(), true), 'it has a table');
    same(true, worktable_api_send($admin, 'POST', 'worktables/2/apply')['exists'], 'applied');

    $bare = worktable_api_send($admin, 'POST', 'worktables', array('label' => 'Vuota', 'apply' => false), 201);
    same(array(), $bare['columns'], 'no columns');
    worktable_api_send($admin, 'POST', 'worktables/3/empty', null, 409);
    worktable_api_send($admin, 'DELETE', 'worktables/3');
});

test('worktables api: a table the database refuses is not marked as applied', function (TestApp $app) {
    $admin = $app->login('admin1');
    $id = worktable_api_send($admin, 'POST', 'worktables', array('label' => 'Doppia', 'apply' => false,
        'columns' => array(array('label' => 'Uno'), array('label' => 'Due'))), 201)['id'];
    // a name no database takes, which the API never gives: SQLite and GrugletDB refuse the digit it
    // starts with, MySQL its length (64 characters at most)
    $columns = $app->table('camila_worktables_cols');
    $app->sql("UPDATE $columns SET col_name = '" . '1' . str_repeat('x', 70) . "' WHERE wt_id = $id AND col_name = 'due'");
    worktable_api_send($admin, 'POST', "worktables/$id/apply", null, 500);
    same(0, (int) $app->value("SELECT COUNT(*) FROM $columns WHERE wt_id = $id AND applied_to_database <> 'n'"), 'marked as applied');
    check(!in_array($app->table("worktable$id"), $app->tables(), true), 'a table was made');
    // the failures of that apply are the ones expected
    @unlink("{$app->dir}/var/log/php-errors.log");
});

test('worktables api: creations that are refused leave nothing', function (TestApp $app) {
    $admin = $app->login('admin1');
    $before = worktable_leftovers($app);
    $one = array(array('label' => 'Nome'));
    $ok = array('label' => 'Nuova', 'columns' => $one);

    foreach (array(
        array(), array('columns' => $one), array('label' => ''), array('label' => str_repeat('a', 51)) + $ok,
        array('label' => '  ') + $ok, array('description' => str_repeat('a', 51)) + $ok, array('category' => 99) + $ok,
        array('category' => '2') + $ok, array('apply' => 'yes') + $ok, array('name' => 'x') + $ok,
        array('columns' => 'Nome') + $ok, array('columns' => array('a' => array('label' => 'x'))) + $ok,
        array('columns' => array(array())) + $ok, array('columns' => array(array('type' => 'string'))) + $ok,
        array('columns' => array(array('label' => 'x', 'type' => 'boh'))) + $ok,
        array('columns' => array(array('label' => 'x', 'type' => 'lookup'))) + $ok, array('label' => 'Senza colonne'),
    ) as $body) {
        worktable_api_send($admin, 'POST', 'worktables', $body, 400);
    }
    foreach (array(array('Nome', 'nome'), array('Id'), array('Created')) as $labels) {
        worktable_api_send($admin, 'POST', 'worktables', array('label' => 'Nuova',
            'columns' => array_map(fn($label) => array('label' => $label), $labels)), 409);
    }

    $oper = $app->login('oper1');
    foreach (array(array('POST', 'worktables'), array('DELETE', 'worktables/1'), array('POST', 'worktables/1/empty')) as list($method, $path)) {
        same(403, $oper->api($method, $path, $ok, 'token-oper1')->status, "$method $path");
    }
    // a path under a worktable that is not a route does not reach the one that deletes it
    foreach (array('worktables/99', 'worktables/x', 'worktables', 'worktables/1/columns', 'worktables/1/empty', 'worktables/1/x') as $path) {
        same(404, $admin->api('DELETE', $path, null, 'token-admin1')->status, "DELETE $path");
    }
    worktable_api_send($admin, 'POST', 'worktables/99/empty', null, 404);
    same($before, worktable_leftovers($app), 'something was written');

    // a creation that fails half way: the table is there, its page cannot be written
    $script = "{$app->dir}/var/worktables/" . $app->table('worktable2') . '.inc.php';
    mkdir($script);
    worktable_api_send($admin, 'POST', 'worktables', $ok, 500);
    rmdir($script);
    // the warning of that failure is the one expected
    check(preg_grep('/fopen\(.*worktable2\.inc\.php/', $app->phpErrors()) !== array(), 'it failed for another reason');
    unlink("{$app->dir}/var/log/php-errors.log");
    same($before, worktable_leftovers($app), 'the half made one was left');

    // there are no pages beyond the 99th
    $app->sql('INSERT INTO ' . $app->table('camila_worktables') . " (id, short_title) VALUES (99, 'Ultima')");
    worktable_api_send($admin, 'POST', 'worktables', $ok, 409);
});

test('worktables api: a worktable is created from a spreadsheet', function (TestApp $app) {
    $admin = $app->login('admin1');
    $fixture = dirname(__DIR__) . '/fixture/01_Rubrica.xlsx';
    $original = worktable_api_get($admin, 'worktables/1');
    $definition = fn($worktable) => array_map(fn($column) => array_diff_key($column, array('id' => 0, 'applied' => 0)), $worktable['columns']);

    // as the installation reads it: columns and their properties from the configuration sheet
    $made = worktable_api_upload($admin, $fixture, '01_Rubrica.xlsx');
    same(array(2, $original['label'] . ' 2', $original['category'], true, false),
        array($made['id'], $made['label'], $made['category'], $made['exists'], $made['pending']), 'created');
    same($definition($original), $definition($made), 'the columns');
    same($original['can'], $made['can'], 'can');
    same(array(), $admin->api('GET', 'records/' . rawurlencode($made['name']), null, 'token-admin1')->json()['records'], 'rows');

    $named = worktable_api_upload($admin, $fixture, 'x.xlsx', array('label' => 'Contatti', 'description' => 'Numeri utili', 'apply' => 'false'));
    same(array('contatti', 'Numeri utili', false), array($named['name'], $named['description'], $named['exists']), 'asked for');

    // the names alone, in the first row
    $names = worktable_api_upload($admin, worktable_spreadsheet($app, array('Nome', 'Luogo di nascita')), 'names.xlsx',
        array('label' => 'Persone'));
    same(array(array('nome', 'string'), array('luogo-di-nascita', 'string')),
        array_map(fn($column) => array($column['name'], $column['type']), $names['columns']), 'from the names');

    // two columns of the same name in a definition with its configuration sheet: the installation
    // takes them, and so does this
    $twice = "{$app->dir}/var/tmp/twice.xlsx";
    run_in_app($app, 'require_once CAMILA_DIR . "datagrid/php-excel-reader/excel_reader_wrapper.php";'
        . '$book = \PhpOffice\PhpSpreadsheet\IOFactory::load(' . var_export($fixture, true) . ');'
        . '$book->getSheet(0)->setCellValue("B1", $book->getSheet(0)->getCell("A1")->getValue());'
        . '$book->getSheet(1)->setCellValue("C1", $book->getSheet(1)->getCell("B1")->getValue());'
        . '(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save(' . var_export($twice, true) . ');'
        . 'echo "\nRESULT []\n";');
    $doubled = array_column(worktable_api_upload($admin, $twice, 'twice.xlsx', array('label' => 'Doppia'))['columns'], 'name');
    same($doubled[0], $doubled[1], 'the two names');

    $before = worktable_leftovers($app);
    $text = "{$app->dir}/var/tmp/text.txt";
    file_put_contents($text, 'not a workbook');
    worktable_api_upload($admin, $fixture, 'rubrica.csv', array(), 400);
    worktable_api_upload($admin, $text, 'text.xlsx', array('label' => 'x'), 400);
    worktable_api_upload($admin, $fixture, 'x.xlsx', array('sheet' => 'a'), 400);
    worktable_api_upload($admin, $fixture, 'x.xlsx', array('sheet' => '7'), 400);
    worktable_api_upload($admin, $fixture, 'x.xlsx', array('apply' => 'yes'), 400);
    worktable_api_upload($admin, $fixture, 'x.xlsx', array('category' => '2'), 400);
    worktable_api_upload($admin, worktable_spreadsheet($app, array('Nome')), 'names.xlsx', array(), 400);   // no label
    foreach (array(array('Nome', 'nome'), array('ID', 'Nome')) as $bad) {
        worktable_api_upload($admin, worktable_spreadsheet($app, $bad), 'names.xlsx', array('label' => 'x'), 409);
    }
    worktable_api_upload($admin, worktable_spreadsheet($app, array(str_repeat('a', 41))), 'names.xlsx', array('label' => 'x'), 400);
    same($before, worktable_leftovers($app), 'something was written');
});

test('worktables api: a sheet being updated refuses a second update', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => 'Rossi'));
    $table = $app->table('worktable1');
    $column = worktable_column_ids($admin)['ruolo'];
    $state = fn() => array(worktable_api_get($admin, 'worktables/1'), worktable_rows($app));
    $before = $state();

    // as another request does, in the middle of its update
    $lock = fopen("{$app->dir}/var/worktables/$table.lock", 'c');
    check(flock($lock, LOCK_EX | LOCK_NB), 'the lock was not taken');
    foreach (array(array('POST', 'worktables/1/apply'), array('POST', 'worktables/1/empty'), array('DELETE', 'worktables/1'),
        array('PATCH', 'worktables/1', array('label' => 'Altra')), array('POST', 'worktables/1/columns', array('label' => 'Altra')),
        array('PATCH', "worktables/1/columns/$column", array('label' => 'Altra')),
        array('DELETE', "worktables/1/columns/$column")) as $request) {
        worktable_api_send($admin, $request[0], $request[1], $request[2] ?? null, 409);
    }
    check(str_contains(worktable_api_send($admin, 'POST', 'worktables/1/apply', null, 409)['message'], 'in corso'),
        'not in the words of the application');
    foreach (array('delete', 'rebuild') as $operation) {
        $page = worktable_confirm($admin, "cf_worktable_admin.php?camila_custom=1&camila_worktable_op=$operation");
        check(str_contains($page->body, 'in corso'), "the classic $operation did not say the sheet is busy");
    }
    same($before, $state(), 'something changed');
    // the rows are not part of the definition: they are still written
    worktable_add_row($admin, array('nominativo' => 'Verdi'));

    flock($lock, LOCK_UN);
    fclose($lock);
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
});

test('worktables api: applies sent together leave the rows and no copy', function (TestApp $app) {
    $admin = $app->login('admin1');
    $table = $app->table('worktable1');
    $app->sql("INSERT INTO $table (id, nominativo) VALUES (1000000, 'x')");
    // enough rows for one apply to be still copying when the next arrives, and few enough for
    // GrugletDB, which stops a SELECT at 32 MiB
    for ($n = 1; $n < 4096; $n *= 2)
        $app->sql("INSERT INTO $table (id, nominativo) SELECT id + $n, nominativo FROM $table");

    for ($round = 1; $round <= 3; $round++) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => "Prova $round"), 201);
        $answers = $app->parallel(array_fill(0, 3, array('POST', 'worktables/1/apply', array())), 'token-admin1');
        $statuses = array_column($answers, 0);
        sort($statuses);
        check(!array_diff($statuses, array(200, 409)) && $statuses[0] === 200, 'answers ' . implode(' ', $statuses));
        same(4096, (int) $app->value("SELECT COUNT(*) FROM $table"), 'rows');
        check(!in_array("temp_$table", $app->tables(), true), 'a copy was left');
    }
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
});

test('worktables api: a table larger than one SELECT of GrugletDB is updated, emptied and deleted', function (TestApp $app) {
    $admin = $app->login('admin1');
    $table = $app->table('worktable1');
    // 36 MiB in 900 rows: GrugletDB stops a SELECT at 32. Sparse ids, as rows deleted leave them
    $text = str_repeat('x', 40000);
    run_in_app($app, 'global $_CAMILA; for ($i = 1; $i <= 900; $i++)'
        . ' $_CAMILA["db"]->Execute("insert into ' . $table . ' (id, nominativo, ruolo) values (" . ($i * 977) . ", \'' . $text . '\', " . ($i % 2 ? "\'\'" : "\'7\'") . ")");'
        . ' echo "\nRESULT []\n";');
    $state = fn() => array((int) $app->value("SELECT COUNT(*) FROM $table"), (int) $app->value("SELECT SUM(LENGTH(nominativo)) FROM $table"),
        in_array("temp_$table", $app->tables(), true));
    $full = array(900, 36000000, false);
    same($full, $state(), 'the rows of the test');

    worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => 'Altre note'), 201);
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same($full, $state(), 'a column added');

    // the values are read to check them, and the empty ones become NULL
    $ids = worktable_column_ids($admin);
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/{$ids['nominativo']}", array('type' => 'textarea'));
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/{$ids['ruolo']}", array('type' => 'integer'));
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same($full, $state(), 'two types changed');
    same(array(450, 3150), array((int) $app->value("SELECT COUNT(*) FROM $table WHERE ruolo IS NULL"),
        (int) $app->value("SELECT SUM(ruolo) FROM $table")), 'the converted values');
    check(worktable_api_add_and_read($admin) !== null, 'no row written after the updates');

    worktable_api_send($admin, 'POST', 'worktables/1/empty');
    same(0, (int) $app->value("SELECT COUNT(*) FROM $table"), 'emptied');
    worktable_api_send($admin, 'DELETE', 'worktables/1');
    check(!in_array($table, $app->tables(), true), 'the table is still there');
}, array('db' => array('sqlite', 'grugletdb')));   // the column of MySQL does not take such a text

function worktable_api_add_and_read(TestVisitor $admin): ?array
{
    $id = $admin->api('POST', 'records/rubrica', array('nominativo' => 'dopo'), 'token-admin1');
    return $id->status === 200 ? $admin->api('GET', "records/rubrica/{$id->body}", null, 'token-admin1')->json() : null;
}

test('worktables api: columns are added to the table, which is written again only when a type changes', function (TestApp $app) {
    $admin = $app->login('admin1');
    $table = $app->table('worktable1');
    $row = worktable_add_row($admin, array('nominativo' => 'Rossi', 'ruolo' => '7'));
    // what a new table would not have
    $app->sql("ALTER TABLE $table ADD COLUMN estranea TEXT");
    $app->sql("UPDATE $table SET estranea = 'resta'");
    $kept = fn() => in_array('estranea', worktable_table_columns($app), true)
        ? $app->value("SELECT estranea FROM $table WHERE id = $row") : 'gone';

    $first = worktable_api_get($admin, 'worktables/1')['columns'][0];
    $added = worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => 'Data', 'type' => 'date'), 201);
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/{$added['id']}", array('sequence' => 1));
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/{$first['id']}", array('sequence' => 2, 'label' => 'Chi'));
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same('resta', $kept(), 'the table was written again');
    same(null, $admin->api('GET', "records/rubrica/$row", null, 'token-admin1')->json()['data'], 'the new column');
    // last in the table, first in the sheet: that is how it is described
    $names = array_column(worktable_api_get($admin, 'columns/rubrica')['columns'], 'name');
    check(array_search('data', $names) < array_search('chi', $names), 'the order of /columns: ' . implode(' ', $names));
    same('id', $names[0], 'the first column');

    worktable_api_send($admin, 'DELETE', "worktables/1/columns/{$added['id']}");
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same('resta', $kept(), 'written again to remove a column');

    // a table of an older version may lack a column of the system: it is written again, and gets it
    $app->sql("ALTER TABLE $table DROP COLUMN estranea");
    $app->sql("ALTER TABLE $table DROP COLUMN cf_bool_is_special");
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    check(in_array('cf_bool_is_special', worktable_table_columns($app), true), 'the column of the system');
    same('Rossi', $admin->api('GET', "records/rubrica/$row", null, 'token-admin1')->json()['chi'], 'the row');
}, array('db' => array('sqlite', 'grugletdb')));   // MySQL alters the table through the schema library
