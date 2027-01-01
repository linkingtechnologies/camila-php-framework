<?php
PHP_SAPI === 'cli' || exit;

// Which rows a user sees, by the visibility of the user and by the VG and VP columns of a sheet.
// Installations rely on this: a change of what is asserted here changes what their users see.

/* Gives the ordinary user a visibility: "all", "group" or "personal". The group is what keeps the
   user from being an administrator. */
function visibility_user(TestApp $app, string $type): void
{
    $app->sql('UPDATE ' . $app->table('camila_users')
        . " SET grp='ORG-A', visibility_type='$type' WHERE username='oper1'");
}

/* Adds to the sheet a VG column, "ente", and a VP column, "assegnatario". */
function visibility_columns(TestApp $app): void
{
    $admin = $app->login('admin1');
    worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => 'Ente', 'fieldOptions' => 'VG'), 201);
    worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => 'Assegnatario', 'fieldOptions' => 'VP'), 201);
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
}

/* Three rows: "zzalfa" inserted by oper1, of ORG-A, assigned to admin1; "zzbravo" inserted by
   admin1, of ORG-B, assigned to oper1; "zzcharlie" inserted by admin1, of ORG-A, assigned to admin1. */
function visibility_rows(TestApp $app, bool $columns): void
{
    $table = $app->table('worktable1');
    $rows = array('zzalfa' => array('oper1', 'ORG-A', 'admin1'), 'zzbravo' => array('admin1', 'ORG-B', 'oper1'),
        'zzcharlie' => array('admin1', 'ORG-A', 'admin1'));
    foreach ($rows as $name => list($author, $group, $assigned)) {
        $values = array('nominativo' => $name)
            + ($columns ? array('ente' => $group, 'assegnatario' => $assigned) : array());
        $id = (int) $app->visitor()->api('POST', 'records/rubrica', $values, ADMIN)->json();
        $app->sql("UPDATE $table SET created_by='$author' WHERE id=$id");
    }
}

/* The rows named in a text, as "alfa bravo". */
function visibility_names(string $text): string
{
    preg_match_all('/zz(alfa|bravo|charlie|delta)/i', $text, $matches);
    $names = array_unique(array_map('strtolower', $matches[1]));
    sort($names);
    return implode(' ', $names);
}

/* The rows the ordinary user gets, by way of reading. */
function visibility_seen(TestApp $app, string $type): array
{
    visibility_user($app, $type);
    $oper = $app->login('oper1');
    $query = run_in_app($app, '$type = ' . var_export($type, true) . ';' . <<<'CODE'

$_CAMILA['user'] = 'oper1';
$_CAMILA['user_group'] = 'ORG-A';
$_CAMILA['adm_user_group'] = 'ORG-A';
$_CAMILA['user_visibility_type'] = $type;
$wt = new CamilaWorkTable();
$wt->db = $_CAMILA['db'];
$result = $wt->startExecuteQuery('SELECT ${RUBRICA.Nominativo} FROM ${RUBRICA}');
$names = array();
while (!$result->EOF) {
    $names[] = reset($result->fields);
    $result->MoveNext();
}
echo "\nRESULT " . json_encode($names) . "\n";
CODE);
    return array(
        'list page' => visibility_names($oper->get('cf_worktable1.php')->body),
        'api' => visibility_names($oper->api('GET', 'records/rubrica', null, OPERATOR)->body),
        'suggestions' => visibility_names($oper->get(autosuggest_url($app->table('worktable1'),
            array('input' => 'zz')))->body),
        'report query' => visibility_names(implode(' ', $query)),
    );
}

/* What visibility_seen() answers when the list page shows $page and every other way shows $others. */
function visibility_expected(string $page, string $others): array
{
    return array('list page' => $page, 'api' => $others, 'suggestions' => $others, 'report query' => $others);
}

const VISIBILITY_EVERY_ROW = 'alfa bravo charlie';

test('visibility: a sheet without VG and VP columns', function (TestApp $app) {
    visibility_rows($app, false);
    same(visibility_expected(VISIBILITY_EVERY_ROW, VISIBILITY_EVERY_ROW), visibility_seen($app, 'all'), 'all');
    same(visibility_expected(VISIBILITY_EVERY_ROW, VISIBILITY_EVERY_ROW), visibility_seen($app, 'group'), 'group');
    // only the list page restricts a "personal" user, to the rows inserted under that name
    same(visibility_expected('alfa', VISIBILITY_EVERY_ROW), visibility_seen($app, 'personal'), 'personal');
}, array('quick' => true));

test('visibility: a sheet with VG and VP columns', function (TestApp $app) {
    visibility_columns($app);
    visibility_rows($app, true);
    same(visibility_expected(VISIBILITY_EVERY_ROW, VISIBILITY_EVERY_ROW), visibility_seen($app, 'all'), 'all');
    same(visibility_expected('alfa charlie', 'alfa charlie'), visibility_seen($app, 'group'), 'group');
    // the VP column says whose a row is, whoever inserted it: "zzbravo" is the one assigned to the user
    same(visibility_expected('bravo', 'bravo'), visibility_seen($app, 'personal'), 'personal');
    $update = function (string $group) use ($app) {
        $id = $app->value('SELECT id FROM ' . $app->table('worktable1') . " WHERE ente='$group' ORDER BY id");
        return trim($app->visitor()->api('PUT', "records/rubrica/$id", array('titolo' => 'x'), OPERATOR)->body);
    };
    same('1', $update('ORG-B'), 'a "personal" user updates an own row');
    same('0', $update('ORG-A'), 'a "personal" user updates the row of another');

    // the API does not fill in the group: its author does not see the row
    visibility_user($app, 'group');
    $created = $app->visitor()->api('POST', 'records/rubrica', array('nominativo' => 'zzdelta'), OPERATOR);
    same(200, $created->status, 'create');
    same('alfa charlie', visibility_names($app->visitor()->api('GET', 'records/rubrica', null, OPERATOR)->body),
        'a row created with no group');
}, array('quick' => true));

// the records API asks the definition of the sheet, not the scripts written when it was updated
test('visibility: the API follows the definition of the sheet', function (TestApp $app) {
    $admin = $app->login('admin1');
    foreach (array('Ente', 'Assegnatario') as $label) {
        worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => $label), 201);
    }
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    visibility_rows($app, true);
    visibility_user($app, 'personal');
    $seen = fn() => visibility_names($app->visitor()->api('GET', 'records/rubrica', null, OPERATOR)->body);
    $page = fn() => visibility_names($app->login('oper1')->get('cf_worktable1.php')->body);
    $id = $app->value('SELECT id FROM ' . $app->table('camila_worktables_cols') . " WHERE col_name='assegnatario'");

    // marked after the sheet was generated: the API filters at once, the list page once updated
    worktable_api_send($admin, 'PATCH', "worktables/1/columns/$id", array('fieldOptions' => 'VP'));
    same('bravo', $seen(), 'API, before the update');
    same('alfa', $page(), 'list page, before the update');
    worktable_api_send($admin, 'POST', 'worktables/1/apply');
    same('bravo', $page(), 'list page, after the update');

    // a column not yet in the table does not count, and the query does not fail
    worktable_api_send($admin, 'POST', 'worktables/1/columns', array('label' => 'Altro', 'fieldOptions' => 'VP'), 201);
    same('bravo', $seen(), 'with a column to be applied');

    // a removed column filters until the removal is applied
    worktable_api_send($admin, 'DELETE', "worktables/1/columns/$id", null, 200);
    same('bravo', $seen(), 'removed, before the update');
}, array('quick' => true, 'adodb' => true));

test('visibility: the forms fill in the VG and VP columns', function (TestApp $app) {
    visibility_columns($app);
    // the fields of the form of a new row that hold the group or the name of the user
    $filled = function (string $type) use ($app) {
        visibility_user($app, $type);
        $page = new DOMDocument();
        @$page->loadHTML('<?xml encoding="utf-8">' . $app->login('oper1')->get('cf_worktable1.php?camila_update=new')->body);
        $values = array();
        foreach ($page->getElementsByTagName('input') as $input) {
            if (in_array(strtolower($input->getAttribute('value')), array('org-a', 'oper1'))) {
                $values[$input->getAttribute('name')] = strtolower($input->getAttribute('value'));
            }
        }
        return array_values($values);
    };
    same(array('org-a', 'oper1'), $filled('all'), 'all');
    same(array('org-a'), $filled('group'), 'group');
    same(array('org-a', 'oper1'), $filled('personal'), 'personal');
}, array('quick' => true));
