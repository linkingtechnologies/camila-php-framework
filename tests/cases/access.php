<?php
PHP_SAPI === 'cli' || exit;

// Who can get in: web login, sessions, API tokens, second factor, audit.

function whoami_status(TestVisitor $visitor, ?string $token = null): int
{
    return $visitor->api('GET', 'records/rubrica', null, $token)->status;
}

test('access: nothing is served without a login', function (TestApp $app) {
    $anonymous = $app->visitor();
    foreach (array('index.php', 'cf_worktable1.php', 'cf_docs.php') as $page) {
        check($anonymous->get($page)->isLoginForm(), "$page did not ask for a password");
    }
    // the administration page refuses outright instead of showing the form
    foreach (array('', '?users', '?dbquery', '?dbexport', '?dbschema', '?dbfiles') as $query) {
        $page = $anonymous->get("cf_admin.php$query");
        check($page->isLoginForm() || str_contains($page->body, 'non consentito'), "cf_admin.php$query was served");
        check(!str_contains($page->body, 'admin1'), "cf_admin.php$query shows the users");
    }
    foreach (array(
        array('GET', 'records/rubrica'),
        array('POST', 'records/rubrica'),
        array('DELETE', 'records/rubrica/1'),
        array('GET', 'columns'),
        array('GET', 'openapi'),
        array('GET', 'whoami'),
    ) as $call) {
        $status = $anonymous->api($call[0], $call[1], $call[0] === 'POST' ? array('nominativo' => 'x') : null)->status;
        check($status === 401 || $status === 403, "$call[0] $call[1] without a login answered $status");
        $status = $anonymous->api($call[0], $call[1], null, 'wrong-token')->status;
        check($status === 401 || $status === 403, "$call[0] $call[1] with a wrong token answered $status");
    }
    same(0, $app->value('SELECT COUNT(*) FROM ' . $app->table('worktable1')), 'an anonymous call saved a record');
}, array('quick' => true, 'adodb' => true));

test('access: administration pages refuse ordinary users', function (TestApp $app) {
    $operator = $app->login('oper1');
    check(!$operator->get('index.php')->isLoginForm(), 'the operator did not get in');
    foreach (array('?users', '?dbquery', '?dbexport', '?dbschema', '?dbfiles') as $query) {
        $page = $operator->get("cf_admin.php$query");
        check(str_contains($page->body, 'non consentito') && !str_contains($page->body, 'admin1'),
            "cf_admin.php$query was served to an ordinary user");
    }
}, array('quick' => true));

test('access: the error page does not show the server', function (TestApp $app) {
    $body = $app->visitor()->get('cf_admin.php')->body;
    check(str_contains($body, 'non consentito'), 'no error page');
    foreach (array($app->root, str_replace('/', '\\', $app->root), 'header.php') as $secret) {
        check(!str_contains($body, $secret), "the error page shows $secret");
    }
    $log = (string) @file_get_contents("{$app->dir}/var/log/camila-errors.log");
    check(str_contains($log, 'header.php'), 'the trace was not written in the log');
}, array('quick' => true));

test('access: the legacy API script answers 404', function (TestApp $app) {
    same(404, $app->visitor()->get('cf_api_controller.php?q=select+1')->status, 'cf_api_controller.php');
}, array('quick' => true));

test('access: password login, then logout', function (TestApp $app) {
    check($app->login('admin1', 'wrong password')->get('index.php')->isLoginForm(), 'a wrong password got in');
    check($app->login("admin1' OR '1'='1")->get('index.php')->isLoginForm(), 'a forged user name got in');

    $admin = $app->login('admin1');
    check(!$admin->get('index.php')->isLoginForm(), 'the right password did not get in');
    same(200, whoami_status($admin), 'the browser session does not reach the API');

    $admin->get('cf_logout.php');
    check($admin->get('index.php')->isLoginForm(), 'still logged in after logout');
    same(403, whoami_status($admin), 'the API still accepts the session after logout');
}, array('quick' => true));

test('access: a second login closes the first session', function (TestApp $app) {
    $first = $app->login('admin1');
    $second = $app->login('admin1');
    check(!$second->get('index.php')->isLoginForm(), 'the second login did not get in');
    check($first->get('index.php')->isLoginForm(), 'the first session still opens pages');
    same(403, whoami_status($first), 'the first session still reaches the API');
});

test('access: an expired session is refused by the API', function (TestApp $app) {
    $admin = $app->login('admin1');
    same(200, whoami_status($admin), 'logged in');
    $app->sql('UPDATE ' . $app->table('camila_users') . " SET session_end='2000-01-01 00:00:00'");
    same(403, whoami_status($admin), 'the expired session still reaches the API');
});

test('access: API token', function (TestApp $app) {
    $script = $app->visitor();
    same(200, whoami_status($script, 'token-admin1'), 'a valid token was refused');
    same(200, whoami_status($script, 'token-oper1'), 'a valid token was refused');
    $app->sql('UPDATE ' . $app->table('camila_users') . " SET token='' WHERE username='oper1'");
    same(403, whoami_status($script, 'token-oper1'), 'a removed token still works');
}, array('adodb' => true));

test('access: hashed API token', function (TestApp $app) {
    $users = $app->table('camila_users');
    same(200, whoami_status($app->visitor(), 'token-admin1'), 'a token saved in clear was refused');
    $stored = (string) $app->value("SELECT token FROM $users WHERE username='admin1'");
    same('sha256:' . hash('sha256', 'token-admin1'), $stored, 'the token was not replaced by its hash');
    same(200, whoami_status($app->visitor(), 'token-admin1'), 'the token no longer works once hashed');
    same(403, whoami_status($app->visitor(), $stored), 'the stored hash works as a token');
}, array('flags' => array('CAMILA_AUTH_TOKEN_HASHING'), 'adodb' => true));

test('access: with MFA a password alone does not open a session', function (TestApp $app) {
    $admin = $app->login('admin1');
    $page = $admin->get('index.php');
    check(str_contains($page->body, 'cf_logout') === false && whoami_status($admin) === 403,
        'the password alone was enough');
}, array('flags' => array('CAMILA_MFA_ENABLED')));

test('access: logins are written in the audit table', function (TestApp $app) {
    $app->login('admin1', 'wrong password');
    $app->login('nobody');
    $app->login('admin1');
    $rows = $app->sql('SELECT event, username, reason FROM ' . $app->table('camila_login_audit') . ' ORDER BY id');
    same(array('login_fail/admin1/bad_password', 'login_fail/nobody/unknown_user', 'login_ok/admin1/password'),
        array_map(function ($r) { return "{$r['event']}/{$r['username']}/{$r['reason']}"; }, $rows), 'audit rows');
    $text = json_encode($app->sql('SELECT * FROM ' . $app->table('camila_login_audit')));
    check(!str_contains($text, TestApp::PASSWORD) && !str_contains($text, 'wrong password'), 'a password is in the audit');
}, array('flags' => array('CAMILA_LOGIN_AUDIT')));
