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

test('access: an expired session is refused by the pages too', function (TestApp $app) {
    $admin = $app->login('admin1');
    $app->sql('UPDATE ' . $app->table('camila_users') . " SET session_end='2000-01-01 00:00:00'");
    $page = $admin->get('index.php');
    check($page->isLoginForm(), 'the expired session still opens pages');
    check(str_contains($page->body, 'scadut'), 'the sign-in page does not say the session expired');
});

test('access: a login lasts a day at most, in the application\'s own session folder', function (TestApp $app) {
    $app->login('admin1');
    // written in the time zone the application sets (tests/fixture/1270014001.inc.php)
    $stored = (string) $app->value('SELECT session_end FROM ' . $app->table('camila_users') . " WHERE username='admin1'");
    $end = (new DateTime($stored, new DateTimeZone('Europe/Rome')))->getTimestamp();
    check(abs($end - time() - 24 * 3600) < 300, 'the login is not dated to end in 24 hours');
    check(count(glob($app->dir . '/var/sessions/sess_*')) > 0, 'the session is not in var/sessions');
});

test('access: a session left idle for 12 hours is closed', function (TestApp $app) {
    // move the last request of every session back in time
    $age = function (int $seconds) use ($app) {
        foreach (glob($app->dir . '/var/sessions/sess_*') as $file) {
            file_put_contents($file, preg_replace('/camila_last_seen\|i:\d+;/',
                'camila_last_seen|i:' . (time() - $seconds) . ';', file_get_contents($file)));
        }
    };

    $admin = $app->login('admin1');
    $age(11 * 3600);
    same(200, whoami_status($admin), 'closed before the limit');
    $age(13 * 3600);
    same(403, whoami_status($admin), 'the idle session still reaches the API');
    check($admin->get('index.php')->isLoginForm(), 'the idle session still opens pages');

    $second = $app->login('admin1');
    $age(13 * 3600);
    $page = $second->get('index.php');
    check($page->isLoginForm(), 'the idle session still opens pages');
    check(str_contains($page->body, 'scadut'), 'the sign-in page does not say the session expired');
});

// Browsers, like curl's cookie jar, keep cookies per host name and not per port,
// so two installations on one computer see each other's cookies.
test('access: signing in to another instance on the same host does not close this one', function (TestApp $app) {
    $browser = $app->login('admin1');
    $browser->server = 1;
    $browser->post('cf_login.php', array('username' => 'oper1', 'pwd' => TestApp::PASSWORD,
        'submit' => 'Login', 'camila_pwloginbox' => 'yes', 'lang' => 'it'));
    check(str_contains($browser->get('index.php')->body, 'oper 1'), 'the second instance did not let oper1 in');
    $browser->server = 0;
    $page = $browser->get('index.php');
    check(!$page->isLoginForm() && str_contains($page->body, 'admin 1'), 'the first instance lost its session');
    same(200, whoami_status($browser), 'the API of the first instance lost the session');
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

test('access: a sheet installed as "admin" is not in the menu of ordinary users', function (TestApp $app) {
    $root = dirname(__DIR__, 2);
    require_once "$root/vendor/autoload.php";
    $definition = "{$app->dir}/defs/xls/it/01_Rubrica.xlsx";
    $original = "$root/tests/fixture/01_Rubrica.xlsx";
    $install = function () use ($app, $root) {
        list($code, $output) = run_command(
            array(PHP_BINARY, "$root/tests/setup.php", 'defs', TestApp::PASSWORD), $app->dir);
        check($code === 0 && str_contains($output, 'setup done'), "installation failed: $output");
    };
    $level = fn () => (int) $app->value('SELECT level FROM ' . $app->table('camila_pages')
        . " WHERE url='cf_worktable1.php'");
    $inMenu = fn (string $user) => str_contains($app->login($user)->get('index.php')->body, 'cf_worktable1.php');

    check($inMenu('oper1'), 'the sheet without filter is missing from the menu');
    try {
        // the "visibility filter" cell of the configuration sheet, as the export writes it
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($original);
        $book->getSheet(1)->setCellValue('B26', 'admin');
        \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book, 'Xlsx')->save($definition);
        $install();

        same(1, $level(), 'the page of the sheet is not for administrators only');
        check($inMenu('admin1'), 'the administrator lost the sheet');
        check(!$inMenu('oper1'), 'an ordinary user still sees the sheet in the menu');
        // ordinary users still write these sheets through the API, within their visibility
        same(200, $app->visitor()->api('GET', 'records/rubrica', null, 'token-oper1')->status, 'API');
    } finally {
        copy($original, $definition);
        $install();
    }
    same(5, $level(), 'a sheet without filter is for everybody');
}, array());

test('access: a menu tab marked <admin> is for administrators only', function (TestApp $app) {
    // a plugin that is the home page of the application, with one tab for administrators
    $dir = "{$app->dir}/plugins/demo";
    mkdir("$dir/conf", 0700, true);
    is_dir("{$app->dir}/var/plugins") || mkdir("{$app->dir}/var/plugins", 0700, true);
    file_put_contents("$dir/conf/menu.xml", '<menu>'
        . '<tab><id>home</id><title>HOMETAB</title><url>?dashboard=home</url></tab>'
        . '<tab><id>setup</id><title>SETUPTAB</title><url>?dashboard=setup</url><pages>loader</pages><admin>true</admin></tab>'
        . '</menu>');
    file_put_contents("$dir/dashboards.inc.php",
        "<?php\n\$_camilaPluginDir = __DIR__;\nrequire_once(CAMILA_DIR . '/views/plugin_dashboards.inc.php');\n");
    foreach (array('home', 'setup', 'loader') as $id) {
        file_put_contents("$dir/dashboard-$id.inc.php",
            "<?php\n\$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, '<p>CONTENT-$id</p>'));\n");
    }
    file_put_contents("{$app->dir}/var/plugins/index.txt", 'demo');

    try {
        $admin = $app->login('admin1');
        check(str_contains($admin->get('index.php')->body, 'SETUPTAB'), 'the administrator lost the tab');
        foreach (array('setup', 'loader', 'demo--setup') as $id) {
            $body = $admin->get("index.php?dashboard=$id")->body;
            check(str_contains($body, 'CONTENT-'), "the administrator cannot open $id");
        }

        $operator = $app->login('oper1');
        $home = $operator->get('index.php')->body;
        check(str_contains($home, 'CONTENT-home') && str_contains($home, 'HOMETAB'), 'the home page is missing');
        check(!str_contains($home, 'SETUPTAB'), 'an ordinary user sees the tab');
        foreach (array('setup', 'loader', 'demo--setup', 'demo--loader') as $id) {
            $body = $operator->get("index.php?dashboard=$id")->body;
            check(!str_contains($body, 'CONTENT-') && !str_contains($body, 'SETUPTAB'), "an ordinary user opens $id");
        }
    } finally {
        unlink("{$app->dir}/var/plugins/index.txt");
    }
}, array());
