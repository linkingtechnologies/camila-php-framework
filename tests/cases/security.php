<?php
PHP_SAPI === 'cli' || exit;

// Requests another site can make a browser send: markup in the address, links that change things.

test('security: the filter does not write the address back as markup', function (TestApp $app) {
    $app->visitor()->api('POST', 'records/rubrica', array('nominativo' => 'Rossi'), 'token-admin1');
    $oper = $app->login('oper1');
    $markup = '"\'><zzq>';
    $filter = array('camila_w1f' => 'nominativo', 'camila_w1c' => 'like', 'camila_w1v' => 'a',
        'camila_w2w' => 'and', 'camila_w2f' => 'titolo', 'camila_w2c' => 'like', 'camila_w2v' => 'b');

    foreach (array_merge(array_keys($filter), array('f0', 'd', 'camila_pagnum', 'zz')) as $name) {
        foreach (array($markup, "_C_$markup", $markup . '__x') as $value) {
            $response = $oper->get('cf_worktable1.php?' . http_build_query(array($name => $value) + $filter));
            check(!str_contains($response->body, '<zzq>'), "$name came back as markup");
        }
    }
    $response = $oper->get('cf_worktable1.php?' . http_build_query(array($markup => '1') + $filter));
    check(!str_contains($response->body, '<zzq>'), 'the name of a parameter came back as markup');
}, array('quick' => true));

test('security: a link from another site does not administer', function (TestApp $app) {
    file_put_contents("{$app->dir}/cf_worktable_wizard_step2.php", "<?php\nrequire '../../camila/header.php';\n"
        . "require '../../camila/views/cf_worktable_wizard_step2.inc.php';\nrequire '../../camila/footer.php';\n");
    $columns = fn() => (int) $app->value('SELECT COUNT(*) FROM ' . $app->table('camila_worktables_cols') . ' WHERE wt_id = 1');
    $add = 'cf_worktable_wizard_step2.php?camila_custom=1&camila_addfield=y';
    $admin = $app->login('admin1');
    $before = $columns();

    // the browser sends the session cookie, not the SameSite=Strict one
    $admin->keepStrictCookies(false);
    foreach (array($add, 'cf_admin.php?users', 'cf_app.php?admin', 'cf_app.php?admin&json=plugins', 'index.php?dashboard=x') as $path) {
        $response = $admin->get($path);
        check(str_contains($response->body, 'Accesso alla pagina non consentito'), "$path was served");
    }
    same($before, $columns(), 'a column was added by a link from another site');

    // the same session, from the pages of the application
    $admin->keepStrictCookies(true);
    check(!str_contains($admin->get('cf_app.php?admin')->body, 'non consentito'), 'the administration is closed to its pages');
    $admin->get($add);
    same($before + 1, $columns(), 'the column was not added from the application');
}, array('quick' => true));
