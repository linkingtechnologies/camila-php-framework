<?php
PHP_SAPI === 'cli' || exit;

// Characters of 4 bytes, most emoji among them, are saved as they are. A MySQL database in
// utf8mb3 cannot hold them: there they become "[emoji]", and the row is not refused.

const TEXT_TYPED = "Allagata \u{1F30A}\u{1F692}, per\u{00F2} \u{20AC} \u{26A0}";   // € and ⚠ take 3 bytes
const TEXT_TYPED_REPLACED = "Allagata [emoji], per\u{00F2} \u{20AC} \u{26A0}";
const TEXT_FAMILY = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} ok";      // one symbol made of several
const TEXT_FAMILY_REPLACED = '[emoji] ok';

/* What the sheet is expected to keep: $intact, unless its database is MySQL in utf8mb3. */
function text_kept(TestApp $app, string $intact, string $replaced): string
{
    if ($app->database !== 'mysql') {
        return $intact;
    }
    $old = $app->sql("SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()"
        . " AND TABLE_NAME = '" . $app->table('worktable1') . "' AND CHARACTER_SET_NAME IN ('utf8', 'utf8mb3')");
    return $old[0]['n'] ? $replaced : $intact;
}

/* Fills the form of a new record of sheet 1 and sends it. */
function text_send_form(TestApp $app, array $values): void
{
    $admin = $app->login('admin1');
    $page = new DOMDocument();
    @$page->loadHTML('<?xml encoding="utf-8">' . $admin->get('cf_worktable1.php?camila_update=new')->body);
    foreach ($page->getElementsByTagName('form') as $form) {
        $fields = array();
        foreach (array('input', 'textarea') as $tag) {
            foreach ($form->getElementsByTagName($tag) as $input) {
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
        $prefix = $app->table('worktable1') . '_';
        if (!isset($fields[$prefix . 'phpform_sent'])) {
            continue;   // the search box of the page
        }
        foreach ($values as $name => $value) {
            $fields[$prefix . $name] = $value;
        }
        foreach ($form->getElementsByTagName('button') as $button) {
            if ($button->getAttribute('name') === 'submit_button') {
                $fields['submit_button'] = $button->getAttribute('value');
            }
        }
        same(200, $admin->post($form->getAttribute('action'), $fields)->status, 'the form was not accepted');
        return;
    }
    throw new TestFailure('no form for a new record');
}

test('text: emoji saved through the API', function (TestApp $app) {
    $api = $app->visitor();
    $first = $api->api('POST', 'records/rubrica', array('nominativo' => 'a', 'note' => TEXT_TYPED), ADMIN);
    same(200, $first->status, 'create: ' . $first->body);
    $update = $api->api('PUT', 'records/rubrica/' . $first->json(), array('note' => TEXT_FAMILY), ADMIN);
    same(200, $update->status, 'update: ' . $update->body);
    $batch = $api->api('POST', 'records/rubrica', array(
        array('nominativo' => 'b', 'note' => TEXT_TYPED), array('nominativo' => 'c', 'note' => TEXT_TYPED)), ADMIN);
    same(200, $batch->status, 'batch: ' . $batch->body);

    $typed = text_kept($app, TEXT_TYPED, TEXT_TYPED_REPLACED);
    same(array(text_kept($app, TEXT_FAMILY, TEXT_FAMILY_REPLACED), $typed, $typed),
        array_column($app->sql('SELECT note FROM ' . $app->table('worktable1') . ' ORDER BY id'), 'note'), 'saved');
}, array('quick' => true, 'adodb' => true));

test('text: emoji saved from a form, a program and the imports', function (TestApp $app) {
    text_send_form($app, array('nominativo' => 'form', 'note' => TEXT_TYPED));
    $r = run_in_app($app, <<<'CODE'
require_once CAMILA_DIR . 'db/import.inc.php';
$text = "Allagata \u{1F30A}\u{1F692}, per\u{00F2} \u{20AC} \u{26A0}";
$db = $_CAMILA['db'];
$_CAMILA['user'] = 'admin1';
$_CAMILA['user_name'] = $_CAMILA['user_surname'] = '';
$r = array();

// insertRow, as the plugins do
$wt = new CamilaWorkTable();
$wt->db = $db;
$r['insertRow'] = $wt->insertRow('RUBRICA', 'it', array('Nominativo', 'Note'), array('program', $text)) !== false;

$book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$book->getActiveSheet()->fromArray(array(array('Nominativo', 'Note'), array('xlsx', $text)));
\PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save(__DIR__ . '/var/emoji.xlsx');
$configurator = new configurator();
$configurator->db = $db;
$db->SetFetchMode(ADODB_FETCH_ASSOC);   // insertRow leaves the connection on numbered fields
$r['xlsx'] = $configurator->importXlsData('1', __DIR__ . '/var/emoji.xlsx', 'emoji.xlsx', 0);

file_put_contents(__DIR__ . '/var/emoji.csv', "id,nominativo,note\r\n1,csv,\"$text\"\r\n");
$r['csv'] = CSV_import(__DIR__ . '/var/emoji.csv', CAMILA_TABLE_WORKP . '1', $db);
echo "\nRESULT ", json_encode($r), "\n";
CODE);
    $saved = array();
    foreach ($app->sql('SELECT nominativo, note FROM ' . $app->table('worktable1')) as $row) {
        $saved[strtolower($row['nominativo'])] = $row['note'];
    }
    ksort($saved);
    $typed = text_kept($app, TEXT_TYPED, TEXT_TYPED_REPLACED);
    same(array('csv' => $typed, 'form' => $typed, 'program' => $typed, 'xlsx' => $typed), $saved,
        'saved, ' . json_encode($r));
}, array('quick' => true));
