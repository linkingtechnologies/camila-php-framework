<?php
PHP_SAPI === 'cli' || exit;

// Who may add, change and delete the rows of a sheet through the API: administrators all, the others
// what the settings of the sheet allow. Everyone who gets in reads.

test('permissions: each setting of a sheet stops users, not administrators', function (TestApp $app) {
    $admin = $app->login('admin1');
    $v = $app->visitor();
    $may = fn(string $token) => $v->api('GET', 'permissions/rubrica', null, $token)->json()['can'];
    $all = array('create' => true, 'read' => true, 'update' => true, 'delete' => true);
    $id = $v->api('POST', 'records/rubrica', array('nominativo' => 'x'), ADMIN)->json();

    $requests = array(
        'create' => array('POST', 'records/rubrica', array('nominativo' => 'y')),
        'update' => array('PUT', "records/rubrica/$id", array('titolo' => 't')),
        'delete' => array('DELETE', 'records/rubrica/999999', null),
    );
    foreach (array_keys($requests) as $denied) {
        $can = array('create' => true, 'update' => true, 'delete' => true);
        $can[$denied] = false;
        worktable_api_patch($admin, 'worktables/1', array('can' => $can));

        same(array_replace($all, array($denied => false)), $may(OPERATOR), "a user, no $denied");
        same($all, $may(ADMIN), "an administrator, no $denied");
        foreach ($requests as $action => list($method, $path, $body)) {
            same($action === $denied ? 403 : 200, $v->api($method, $path, $body, OPERATOR)->status,
                "a user, $action with no $denied");
        }
    }
}, array('quick' => true, 'adodb' => true));

test('permissions: the catalogue is asked, and no file is written', function (TestApp $app) {
    $admin = $app->login('admin1');
    $v = $app->visitor();
    $files = "{$app->dir}/var/worktables/*.access.inc.php";
    $insert = fn(string $token) => $v->api('POST', 'records/rubrica', array('nominativo' => 'x'), $token)->status;
    $setting = function (string $value) use ($app) {
        $app->sql('UPDATE ' . $app->table('camila_worktables') . " SET caninsert='$value' WHERE id=1");
    };

    worktable_api_patch($admin, 'worktables/1', array('can' => array('create' => false)));
    same(array(), glob($files), 'files of permissions');

    // a file an earlier version left behind is not obeyed
    file_put_contents("{$app->dir}/var/worktables/" . $app->table('worktable1') . '.access.inc.php',
        "<?php\n\$camila_access_c=\$camila_access_r=\$camila_access_u=\$camila_access_d=array(1=>true);\n");
    same(403, $insert(OPERATOR), 'with a file that allows');

    $setting('y');
    same(200, $insert(OPERATOR), 'the setting allows');
    // a sheet that does not say does not allow
    $setting('');
    same(403, $insert(OPERATOR), 'no setting');
    same(200, $insert(ADMIN), 'no setting, an administrator');
}, array('quick' => true, 'adodb' => true));
