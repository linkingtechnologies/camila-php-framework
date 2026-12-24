<?php
PHP_SAPI === 'cli' || exit;

// The titles of the sheets: the API, formulas and movements find a sheet by its title.
// run_in_app() is in codes.php.

test('sheets: a person cannot give two sheets the same title, an import keeps the titles it has', function (TestApp $app) {
    $titles = function () use ($app) {
        return array_column($app->sql('SELECT short_title FROM ' . $app->table('camila_worktables') . ' ORDER BY id'), 'short_title');
    };

    // the same definition imported again, as an installation or a plugin does; and a plain
    // spreadsheet, with no configuration sheet, for the guided procedure
    run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'app.class.inc.php';
$_CAMILA['worktable_configurator_force_lang'] = 'it';
$dir = __DIR__ . '/var/again';
mkdir("$dir/xls/it", 0700, true);
copy(__DIR__ . '/../../tests/fixture/01_Rubrica.xlsx', "$dir/xls/it/02_Rubrica.xlsx");
$camila = new CamilaApp();
$camila->db = $_CAMILA['db'];
$camila->lang = 'it';
$camila->resetWorkTables($dir);
$book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$book->getActiveSheet()->fromArray(array('Nome'), null, 'A1');
\PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save("$dir/plain.xlsx");
echo "\nRESULT []\n";
CODE);
    same(array('RUBRICA', 'RUBRICA'), $titles(), 'after the import');

    foreach (array('cf_worktable_wizard', 'cf_worktable_wizard_step3', 'cf_worktable_admin') as $view) {
        file_put_contents("{$app->dir}/$view.php", "<?php\nrequire '../../camila/header.php';\n"
            . "require '../../camila/views/$view.inc.php';\nrequire '../../camila/footer.php';\n");
    }
    $admin = $app->login('admin1');

    // reconfiguration: an accent does not make another name for the API
    $rename = function (int $id, string $title) use ($admin) {
        $admin->get('cf_worktable_wizard_step3.php?' . http_build_query(array('camila_custom' => $id,
            'camila_phpform_sent' => 1, 'camila_short_title' => $title, 'camila_full_title' => '',
            'camila_order_field' => 'nominativo', 'camila_order_dir' => 'asc', 'camila_canupdate' => 'y',
            'camila_caninsert' => 'y', 'camila_candelete' => 'y', 'camila_returl' => 'index.php')));
    };
    $app->sql('UPDATE ' . $app->table('camila_worktables') . " SET short_title = 'ALTRA' WHERE id = 2");
    $rename(2, 'Rùbrica');
    same(array('RUBRICA', 'Rùbrica 2'), $titles(), 'a title already taken');
    $rename(1, 'RUBRICA');
    same(array('RUBRICA', 'Rùbrica 2'), $titles(), 'a sheet keeps its own name');

    // the guided procedure: the default name, then the title of a configuration sheet
    $upload = function (string $file) use ($app, $admin) {
        // the uploaded file waits in the temporary folder, and the procedure removes it
        copy($file, "{$app->dir}/var/tmp/upload.xlsx");
        $admin->get('cf_worktable_wizard.php?' . http_build_query(array('configurator_step' => 2,
            'configurator_filename' => 'upload.xlsx', 'configurator_sheet' => 1, 'configurator_wtname' => 'NOME',
            'configurator_wtdesc' => 'DESCRIZIONE')));
    };
    $upload("{$app->dir}/var/again/plain.xlsx");
    $upload("{$app->dir}/var/again/plain.xlsx");
    $upload(dirname(__DIR__) . '/fixture/01_Rubrica.xlsx');
    same(array('RUBRICA', 'Rùbrica 2', 'NOME', 'NOME 2', 'RUBRICA 3'), $titles(), 'new sheets');

    // the list of the sheets, where a row is edited in a form
    preg_match_all('#href=["\'](cf_worktable_admin\.php\?[^"\']*camila_update=[^"\']*)#', $admin->get('cf_worktable_admin.php')->body, $links);
    $edit = null;
    foreach ($links[1] as $link) {
        $link = html_entity_decode($link);
        if (str_contains(urldecode($link), 'i:4;') || str_contains(urldecode($link), '"4";')) {
            $edit = $link;
        }
    }
    check($edit !== null, 'no link to edit the fourth sheet');
    $form = new DOMDocument();
    @$form->loadHTML('<?xml encoding="utf-8">' . $admin->get($edit)->body);
    $fields = array();
    foreach ($form->getElementsByTagName('input') as $input) {
        if ($input->getAttribute('name') !== '' && !in_array($input->getAttribute('type'), array('checkbox', 'radio'))) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
    }
    foreach ($form->getElementsByTagName('select') as $select) {
        foreach ($select->getElementsByTagName('option') as $option) {
            if ($option->hasAttribute('selected') || !isset($fields[$select->getAttribute('name')])) {
                $fields[$select->getAttribute('name')] = $option->getAttribute('value');
            }
        }
    }
    $name = current(preg_grep('/short_title$/', array_keys($fields)));
    check($name !== false, 'no title in the form: ' . implode(', ', array_keys($fields)));
    $fields[$name] = 'nome';
    $admin->post('cf_worktable_admin.php', $fields);
    same(array('RUBRICA', 'Rùbrica 2', 'NOME', 'nome 2', 'RUBRICA 3'), $titles(), 'edited in the list');
});
