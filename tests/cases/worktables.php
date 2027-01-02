<?php
PHP_SAPI === 'cli' || exit;

// Reconfiguring a sheet from the administration pages: columns added and removed, the
// sheet emptied ("rebuild") and deleted. Sheet 1 of the test application is Rubrica.

/* An administrator, with the pages of the configuration procedure in the application. */
function worktable_admin(TestApp $app): TestVisitor
{
    foreach (array('cf_worktable_wizard_step2', 'cf_worktable_wizard_step3', 'cf_worktable_admin') as $view) {
        file_put_contents("{$app->dir}/$view.php", "<?php\nrequire '../../camila/header.php';\n"
            . "require '../../camila/views/$view.inc.php';\nrequire '../../camila/footer.php';\n");
    }
    return $app->login('admin1');
}

/* Sends the confirmation form of a page: its fields as they are, and its button. */
function worktable_confirm(TestVisitor $admin, string $path): TestResponse
{
    $page = new DOMDocument();
    @$page->loadHTML('<?xml encoding="utf-8">' . $admin->get($path)->body);
    foreach ($page->getElementsByTagName('form') as $form) {
        $fields = array();
        foreach ($form->getElementsByTagName('input') as $input) {
            if ($input->getAttribute('name') !== '') {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }
        if (!preg_grep('/_phpform_sent$/', array_keys($fields))) {
            continue;   // the search box of the page
        }
        foreach ($form->getElementsByTagName('select') as $select) {
            foreach ($select->getElementsByTagName('option') as $option) {
                if ($option->hasAttribute('selected') || !isset($fields[$select->getAttribute('name')])) {
                    $fields[$select->getAttribute('name')] = $option->getAttribute('value');
                }
            }
        }
        foreach ($form->getElementsByTagName('button') as $button) {
            if ($button->getAttribute('type') === 'submit') {
                $fields[$button->getAttribute('name')] = $button->getAttribute('value');
            }
        }
        return $admin->post($form->getAttribute('action'), $fields);
    }
    throw new TestFailure("no form to confirm in $path");
}

function worktable_add_column(TestVisitor $admin): void
{
    $admin->get('cf_worktable_wizard_step2.php?camila_custom=1&camila_addfield=y');
}

/* The "delete" link of a column in the list, then the confirmation. */
function worktable_delete_column(TestApp $app, TestVisitor $admin, string $column): void
{
    $id = $app->value('SELECT id FROM ' . $app->table('camila_worktables_cols') . " WHERE wt_id = 1 AND col_name = '$column'");
    preg_match_all('#href=["\'](cf_worktable_wizard_step2\.php\?[^"\']*camila_delete=[^"\']*)#',
        $admin->get('cf_worktable_wizard_step2.php?camila_custom=1')->body, $links);
    foreach ($links[1] as $link) {
        $link = html_entity_decode($link);
        // the link carries the id serialized as the driver returned it: a number or a string
        if (preg_match('/camilakey_id";(i:|s:\d+:")' . $id . '"?;/', urldecode($link))) {
            worktable_confirm($admin, $link);
            return;
        }
    }
    throw new TestFailure("no link to delete the column $column");
}

/* The last step of the procedure: the table of the sheet follows its definition. */
function worktable_apply(TestVisitor $admin): void
{
    $response = $admin->get('cf_worktable_wizard_step3.php?' . http_build_query(array('camila_custom' => 1,
        'camila_phpform_sent' => 1, 'camila_short_title' => 'RUBRICA', 'camila_full_title' => '',
        'camila_order_field' => 'nominativo', 'camila_order_dir' => 'asc', 'camila_canupdate' => 'y',
        'camila_caninsert' => 'y', 'camila_candelete' => 'y', 'camila_returl' => 'index.php')));
    same(200, $response->status, 'the configuration was not applied');
    check(!str_contains($response->body, ' - KO - '), 'the table could not be created');
}

/* name => label of the columns the API shows */
function worktable_api_columns(TestVisitor $admin): array
{
    $columns = $admin->api('GET', 'columns/rubrica', null, 'token-admin1')->json()['columns'];
    return array_column(array_map(fn($c) => $c + array('label' => ''), $columns), 'label', 'name');
}

function worktable_table_columns(TestApp $app): array
{
    return $app->columns($app->table('worktable1'));
}

function worktable_rows(TestApp $app): array
{
    return $app->sql('SELECT * FROM ' . $app->table('worktable1') . ' ORDER BY id');
}

function worktable_add_row(TestVisitor $admin, array $values): int
{
    $response = $admin->api('POST', 'records/rubrica', $values, 'token-admin1');
    same(200, $response->status, 'the row was not saved: ' . $response->body);
    return (int) $response->json();
}

test('worktables: a new column keeps the rows, and can be written and read', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => "Rossi d'Ambrà", 'titolo' => 'a', 'note' => "due\nrighe"));
    worktable_add_row($admin, array('nominativo' => 'Verdi'));
    $before = worktable_rows($app);

    worktable_add_column($admin);
    check(!in_array('nuovocampo', worktable_table_columns($app), true), 'the table changed before the last step');
    worktable_apply($admin);

    check(in_array('nuovocampo', worktable_table_columns($app), true), 'no column in the table');
    $after = worktable_rows($app);
    same($before, array_map(function ($row) {
        unset($row['nuovocampo']);
        return $row;
    }, $after), 'the rows changed');
    same('Nuovo campo', worktable_api_columns($admin)['nuovo-campo'] ?? null, 'the API does not show the column');
    check(str_contains($admin->get('cf_worktable1.php?camila_update=new')->body, 'Nuovo campo'), 'not in the form');

    $id = worktable_add_row($admin, array('nominativo' => 'Bianchi', 'nuovo-campo' => 'scritto'));
    same('scritto', $app->value('SELECT nuovocampo FROM ' . $app->table('worktable1') . " WHERE id = $id"), 'not written');

    // a second one gets another name, and the first keeps its values
    worktable_add_column($admin);
    worktable_apply($admin);
    check(in_array('nuovocampo1', worktable_table_columns($app), true), 'no second column');
    same('scritto', $app->value('SELECT nuovocampo FROM ' . $app->table('worktable1') . " WHERE id = $id"), 'lost');
    same(3, count(worktable_rows($app)), 'rows after the second column');

    // the copy used to rebuild the table does not stay, and the index is there again
    check(!in_array('temp_' . $app->table('worktable1'), $app->tables(), true), 'the temporary table is still there');
    check(in_array($app->table('worktable1') . '_uuid', $app->indexes($app->table('worktable1')), true), 'the index is gone');
});

test('worktables: a removed column leaves the sheet, its values stay in the table', function (TestApp $app) {
    $admin = worktable_admin($app);
    $id = worktable_add_row($admin, array('nominativo' => 'Rossi', 'titolo' => 'dott.', 'ruolo' => 'capo'));

    worktable_delete_column($app, $admin, 'titolo');
    worktable_apply($admin);

    $columns = worktable_api_columns($admin);
    check(!isset($columns['titolo']), 'the API still shows the column');
    check(isset($columns['nominativo'], $columns['ruolo']), 'other columns are gone');
    check(!preg_grep('/removed/', array_keys($columns)), 'the hidden name of a removed column shows');
    $read = $admin->api('GET', "records/rubrica/$id", null, 'token-admin1')->json();
    check(!array_key_exists('titolo', $read), 'the API still gives the value');
    same('capo', $read['ruolo'], 'another value was lost');
    check(!str_contains($admin->get('cf_worktable1.php?camila_update=new')->body, 'Titolo:'), 'still in the form');
    same('dott.', $app->value('SELECT titolo FROM ' . $app->table('worktable1') . " WHERE id = $id"), 'value erased');

    // a column added afterwards does not take the name, nor the values, of a removed one
    worktable_add_column($admin);
    worktable_apply($admin);
    $app->sql('UPDATE ' . $app->table('worktable1') . " SET nuovocampo = 'vecchio' WHERE id = $id");
    worktable_delete_column($app, $admin, 'nuovocampo');
    worktable_add_column($admin);
    worktable_apply($admin);
    $row = worktable_rows($app)[0];
    same(array('vecchio', null), array($row['nuovocampo'], $row['nuovocampo1']), 'the old values came back');

    // the label of a removed column can be used again, and the API serves the new one
    $columns = worktable_api_columns($admin);
    check(isset($columns['nuovo-campo']), 'the new column with an old label is hidden');
    $written = worktable_add_row($admin, array('nominativo' => 'Verdi', 'nuovo-campo' => 'nuovo'));
    same('nuovo', $app->value('SELECT nuovocampo1 FROM ' . $app->table('worktable1') . " WHERE id = $written"), 'written elsewhere');
});

test('worktables: after a failed update the copy of the rows is not dropped', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => 'Rossi'));
    worktable_add_row($admin, array('nominativo' => 'Verdi'));
    $table = $app->table('worktable1');
    // a column the definition does not know makes the copy into the new table fail
    $app->sql("ALTER TABLE $table ADD COLUMN estranea TEXT");

    $apply = 'cf_worktable_wizard_step3.php?' . http_build_query(array('camila_custom' => 1, 'camila_returl' => 'index.php'));
    worktable_add_column($admin);
    // only a change of type writes the table again
    $app->sql('UPDATE ' . $app->table('camila_worktables_cols') . " SET type = 'textarea' WHERE wt_id = 1 AND col_name = 'ruolo'");
    check(str_contains($admin->get($apply)->body, 'estranea'), 'the copy did not fail');
    same(array(), worktable_rows($app), 'the failure was not the expected one');
    same(2, (int) $app->value("SELECT COUNT(*) FROM temp_$table"), 'no copy of the rows');

    // trying again, even with a new row in the sheet, stops before touching anything
    $app->sql("INSERT INTO $table (id, nominativo) VALUES (100, 'Neri')");
    $again = $admin->get($apply)->body;
    check(str_contains($again, "temp_$table"), 'no message with the name of the table');
    same(array('Rossi', 'Verdi'), array_column($app->sql("SELECT nominativo FROM temp_$table ORDER BY id"), 'nominativo'), 'copy lost');
    same(array('Neri'), array_column(worktable_rows($app), 'nominativo'), 'the sheet changed');

    // once the rows are recovered and the copy removed, the update goes through
    $app->sql("DROP TABLE temp_$table");
    worktable_apply($admin);
    check(in_array('nuovocampo', worktable_table_columns($app), true), 'the column was not added');
}, array('db' => array('sqlite', 'grugletdb')));   // MySQL alters the table, without a copy

test('worktables: rebuild empties the sheet and keeps its columns',function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => 'Rossi'));
    $columns = worktable_table_columns($app);

    // the question alone changes nothing
    $path = 'cf_worktable_admin.php?camila_worktable_op=rebuild&camila_custom=1';
    $admin->get($path);
    same(1, count(worktable_rows($app)), 'emptied without a confirmation');

    worktable_confirm($admin, $path);
    same(array(), worktable_rows($app), 'the rows are still there');
    same($columns, worktable_table_columns($app), 'the columns changed');
    worktable_add_row($admin, array('nominativo' => 'Verdi'));
});

test('worktables: a deleted sheet loses its table and its definition', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => 'Rossi'));
    // a column removed from the sheet keeps its row in the definition: that goes too
    worktable_delete_column($app, $admin, 'titolo');

    $path = 'cf_worktable_admin.php?camila_worktable_op=delete&camila_custom=1';
    $admin->get($path);
    same(1, count(worktable_rows($app)), 'deleted without a confirmation');

    worktable_confirm($admin, $path);
    check(!in_array($app->table('worktable1'), $app->tables(), true), 'the table is still there');
    same(0, (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('camila_worktables') . ' WHERE id = 1'), 'sheet');
    same(0, (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('camila_worktables_cols') . ' WHERE wt_id = 1'), 'columns');
    same(404, $admin->api('GET', 'records/rubrica', null, 'token-admin1')->status, 'the API still serves it');
    same(array(), glob("{$app->dir}/var/worktables/*.inc.php"), 'the generated scripts');
    $menu = worktable_menu($app, 'cf_worktable1.php');
    same(array('no', ''), array($menu['visible'], (string) $menu['parent']), 'the menu');
});

test('worktables: a new sheet does not take the columns a deleted one left', function (TestApp $app) {
    file_put_contents("{$app->dir}/cf_worktable_wizard.php", "<?php\nrequire '../../camila/header.php';\n"
        . "require '../../camila/views/cf_worktable_wizard.inc.php';\nrequire '../../camila/footer.php';\n");
    $admin = $app->login('admin1');
    $columns = $app->table('camila_worktables_cols');
    // what older versions left behind: a removed column of a sheet that is gone
    $next = 1 + (int) $app->value('SELECT MAX(id) FROM ' . $app->table('camila_worktables'));
    $app->sql("INSERT INTO $columns (id, wt_id, name, col_name, is_deleted) VALUES (1, $next, 'Vecchia', 'nominativo', 'y')");

    copy(dirname(__DIR__) . '/fixture/01_Rubrica.xlsx', "{$app->dir}/var/tmp/upload.xlsx");
    $admin->get('cf_worktable_wizard.php?' . http_build_query(array('configurator_step' => 2,
        'configurator_filename' => 'upload.xlsx', 'configurator_sheet' => 1, 'configurator_wtname' => 'NOME',
        'configurator_wtdesc' => 'DESCRIZIONE')));

    check((int) $app->value("SELECT COUNT(*) FROM $columns WHERE wt_id = $next") > 0, 'the sheet was not created');
    same(0, (int) $app->value("SELECT COUNT(*) FROM $columns WHERE wt_id = $next AND name = 'Vecchia'"), 'inherited');
});

/* Edits one row of an administration list as a person does: the form of the row, with $changes
   (by the end of the field name), and its button. */
function worktable_edit_row(TestApp $app, string $view, string $key, array $changes, string $query = ''): void
{
    file_put_contents("{$app->dir}/$view.php", "<?php\nrequire '../../camila/header.php';\n"
        . "require '../../camila/views/$view.inc.php';\nrequire '../../camila/footer.php';\n");
    $admin = $app->login('admin1');
    preg_match_all('#href=["\'](' . $view . '\.php\?[^"\']*camila_update=[^"\']*)#', $admin->get("$view.php$query")->body, $links);
    foreach ($links[1] as $link) {
        $link = html_entity_decode($link);
        // the key is serialized in the link, as a number or a string
        if (!preg_match('/"(i:|s:\d+:")?' . preg_quote($key, '/') . '"?;|(i:|s:\d+:")' . preg_quote($key, '/') . '"?;/', urldecode($link))) {
            continue;
        }
        $page = new DOMDocument();
        @$page->loadHTML('<?xml encoding="utf-8">' . $admin->get($link)->body);
        $fields = array();
        foreach ($page->getElementsByTagName('input') as $input) {
            if ($input->getAttribute('name') !== '' && !in_array($input->getAttribute('type'), array('checkbox', 'radio'))) {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }
        foreach ($page->getElementsByTagName('select') as $select) {
            foreach ($select->getElementsByTagName('option') as $option) {
                if ($option->hasAttribute('selected') || !isset($fields[$select->getAttribute('name')])) {
                    $fields[$select->getAttribute('name')] = $option->getAttribute('value');
                }
            }
        }
        foreach ($changes as $name => $value) {
            $field = current(preg_grep("/$name\$/", array_keys($fields)));
            check($field !== false, "no $name in the form: " . implode(', ', array_keys($fields)));
            $fields[$field] = $value;
        }
        same(200, $admin->post("$view.php", $fields)->status, 'the row was not saved');
        return;
    }
    throw new TestFailure("no link to edit $key in $view");
}

/* What the menu knows of the page of a sheet, and of a category. */
function worktable_menu(TestApp $app, string $url): array
{
    $page = $app->sql('SELECT parent, visible, level, label_order FROM ' . $app->table('camila_pages') . " WHERE url = '$url'")[0];
    $text = $app->sql('SELECT short_title, full_title FROM ' . $app->table('camila_pages_lang')
        . " WHERE page_url = '$url' AND lang = 'it'")[0];
    return $page + $text;
}

test('worktables: the administration page writes a sheet into the menu', function (TestApp $app) {
    $category = 'cf_app.php?cat1';
    $label = worktable_menu($app, $category)['short_title'];
    worktable_edit_row($app, 'cf_worktable_admin', '1', array('short_title' => 'ELENCO', 'full_title' => 'Persone',
        'sequence' => '7', 'category' => $label, 'filter' => 'admin'));

    $menu = worktable_menu($app, 'cf_worktable1.php');
    same(array('ELENCO', 'Persone', $category, '7', '1'), array($menu['short_title'], $menu['full_title'],
        $menu['parent'], (string) $menu['label_order'], (string) $menu['level']), 'the page of the sheet');
    same('yes', worktable_menu($app, $category)['visible'], 'the category');
    same(array($category, $label), array_values($app->sql('SELECT category_scriptname, category FROM '
        . $app->table('camila_worktables') . ' WHERE id = 1')[0]), 'the settings of the sheet');

    // renaming the category takes the sheet along
    worktable_edit_row($app, 'cf_worktable_admin_cat', $category, array('short_title' => 'Magazzino'));
    same('Magazzino', worktable_menu($app, $category)['short_title'], 'the category was not renamed');
    same('Magazzino', $app->value('SELECT category FROM ' . $app->table('camila_worktables') . ' WHERE id = 1'),
        'the sheet keeps the old name');

    // out of it again: an empty category is not shown
    worktable_edit_row($app, 'cf_worktable_admin', '1', array('category' => ' '));
    same('', (string) worktable_menu($app, 'cf_worktable1.php')['parent'], 'still under the category');
    same('no', worktable_menu($app, $category)['visible'], 'an empty category is shown');
});

test('worktables: replacing every column keeps the rows', function (TestApp $app) {
    $admin = worktable_admin($app);
    worktable_add_row($admin, array('nominativo' => 'Rossi', 'ruolo' => 'capo'));
    worktable_add_row($admin, array('nominativo' => 'Verdi'));
    $before = worktable_rows($app);

    $defined = $app->sql('SELECT col_name FROM ' . $app->table('camila_worktables_cols') . " WHERE wt_id = 1 AND is_deleted <> 'y'");
    foreach (array_column($defined, 'col_name') as $column) {
        worktable_delete_column($app, $admin, $column);
    }
    worktable_add_column($admin);
    $body = $admin->get('cf_worktable_wizard_step3.php?camila_custom=1&camila_returl=index.php')->body;
    check(!str_contains($body, ' - KO - '), 'the table could not be created');

    same($before, array_map(function ($row) {
        unset($row['nuovocampo']);
        return $row;
    }, worktable_rows($app)), 'the rows changed');
    worktable_add_row($admin, array('nuovo-campo' => 'scritto'));
});

test('worktables: a missing value of a row added by a program is NULL', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
$_CAMILA['user'] = 'admin1';
$wt = new CamilaWorkTable();
$wt->db = $_CAMILA['db'];
$added = $wt->insertRow('RUBRICA', 'it', array('Nominativo', 'Note'), array('a', null)) !== false;
echo "\nRESULT ", json_encode(array('added' => $added)), "\n";
CODE);
    check($r['added'], 'the row was not added');
    same(1, (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('worktable1') . ' WHERE note IS NULL'), 'rows');
});

// an installation writes the pages once, after all its sheets are configured: those of the sheets
// that were already there too, since a new sheet may be linked to them
test('worktables: installing a sheet linked to an existing one updates the page of that one', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'app.class.inc.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

$_CAMILA['worktable_configurator_force_lang'] = 'it';
$dir = __DIR__ . '/var/linked-sheet';
mkdir("$dir/xls/it", 0700, true);
$book = IOFactory::load(__DIR__ . '/../../tests/fixture/01_Rubrica.xlsx');
$conf = $book->getSheet(1);
$conf->setCellValue('B18', 'FIGLIO');
// "Gruppo" becomes a reference to a row of the sheet the application already has
$conf->setCellValue('D4', 'Riferimento Scheda Dati');
$conf->setCellValue('D13', 'RUBRICA(Nominativo)');
IOFactory::createWriter($book, 'Xls')->save("$dir/xls/it/74_child.xls");
$application = new CamilaApp();
$application->db = $_CAMILA['db'];
$application->lang = 'it';
$application->resetWorkTables($dir);

$pages = function () {
    $all = array();
    foreach (glob(CAMILA_WORKTABLES_DIR . '/*.php') as $file) {
        $all[basename($file)] = file_get_contents($file);
    }
    return $all;
};
$installed = $pages();
configurator::create_all_scripts($_CAMILA['db']);

$db = $_CAMILA['db'];
$db->SetFetchMode(ADODB_FETCH_ASSOC);
echo "\nRESULT ", json_encode(array(
    'outdated' => array_keys(array_diff_assoc($pages(), $installed)),
    'first' => $installed[CAMILA_TABLE_WORKP . '1.inc.php'] ?? '',
    'child' => $db->Execute('select tablename from ' . CAMILA_TABLE_WORKT . ' where filename=' . $db->qstr('74_child.xls'))->fields['tablename'],
)), "\n";
CODE);
    check(str_contains($r['first'], 'lookupChildColumn') && str_contains($r['first'], " from {$r['child']}'"),
        'the page of the existing sheet does not list the rows of the new one');
    same(array(), $r['outdated'], 'pages that change when written again');
});

// the length goes into the code of the generated page: an empty one broke it
test('worktables: a column without a maximum length leaves the pages of the sheet working', function (TestApp $app) {
    $admin = $app->login('admin1');
    $extra = array('string-listofvalues' => array('options' => array('a')),
        'integer-listofvalues' => array('options' => array('1')),
        'lookup' => array('fieldOptions' => 'Rubrica(Nominativo)'));
    $types = array('string', 'string-listofvalues', 'date', 'datetime', 'integer', 'autoincrement', 'float',
        'integer-listofvalues', 'phonenumber', 'hyperlink', 'textarea', 'html-textarea', 'formula', 'query',
        'lookup');
    foreach ($types as $i => $type) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns',
            array('label' => 'Cc' . chr(97 + $i), 'type' => $type, 'maxlength' => null) + ($extra[$type] ?? array()), 201);
    }
    worktable_api_send($admin, 'POST', 'worktables/1/apply');

    $form = function () use ($admin) {
        $response = $admin->get('cf_worktable1.php?camila_update=new');
        same(200, $response->status, 'insert form');
        return $response->body;
    };
    $body = $form();
    // every type that is typed in: textarea, html-textarea and phone number among them
    foreach (array('cca', 'cce', 'ccf', 'cci', 'ccj', 'cck', 'ccl', 'cco') as $field) {
        check(str_contains($body, "_worktable1_$field\""), "no field $field");
    }
    check(!preg_match('/maxlength="(0|-\d+)"/', $body), 'a field nothing can be typed in');

    // a page left broken by an earlier version is written again by a change of the sheet
    $page = glob("{$app->dir}/var/worktables/*_worktable1.inc.php")[0];
    file_put_contents($page, "<?php\nnew form_integer(\$form, 'x', 'X', false, 5, , '');\n");
    worktable_api_patch($admin, 'worktables/1', array('description' => 'Persone'));
    $form();
});

