<?php
PHP_SAPI === 'cli' || exit;

// Too many wrong passwords stop further attempts for a while (specs/auth/login-throttle.md).

/* Logs in from a new browser: true when the user is in. */
function web_login_works(TestApp $app, string $user, string $password = TestApp::PASSWORD): bool
{
    return !$app->login($user, $password)->get('index.php')->isLoginForm();
}

/* The minutes pass: the failures recorded so far get older. */
function age_login_failures(TestApp $app, int $seconds): void
{
    $app->sql('UPDATE ' . $app->table('camila_login_throttle') . " SET last_fail = last_fail - $seconds");
}

test('login: ten wrong passwords lock that user for a quarter of an hour', function (TestApp $app) {
    for ($i = 0; $i < 9; $i++) {
        web_login_works($app, 'admin1', "wrong$i");
    }
    check(web_login_works($app, 'admin1'), 'locked after nine wrong passwords');

    // the right password cleared the count; the name counts in any case
    for ($i = 0; $i < 10; $i++) {
        web_login_works($app, $i % 2 ? 'ADMIN1' : 'admin1', "wrong$i");
    }
    $page = $app->login('admin1');
    check($page->get('index.php')->isLoginForm(), 'the right password was accepted after ten wrong ones');
    $answer = $app->visitor()->post('cf_login.php', array('username' => 'admin1', 'pwd' => TestApp::PASSWORD,
        'submit' => 'Login', 'camila_pwloginbox' => 'yes', 'lang' => 'it'));
    check(str_contains($answer->body, 'Troppi tentativi'), 'the page does not say why');
    check(web_login_works($app, 'oper1'), 'another user was locked too');

    $api = $app->visitor()->api('POST', 'login', array('username' => 'admin1', 'password' => TestApp::PASSWORD));
    check($api->status >= 400, 'the API accepted a locked user');

    age_login_failures($app, 901);
    check(web_login_works($app, 'admin1'), 'still locked after a quarter of an hour');
});

test('login: the API locks too, and many names from one address are stopped', function (TestApp $app) {
    $visitor = $app->visitor();
    $login = fn(string $user, string $password) => $visitor->api('POST', 'login', array('username' => $user, 'password' => $password));
    same(200, $login('oper1', TestApp::PASSWORD)->status, 'the API login does not work');
    for ($i = 0; $i < 10; $i++) {
        $login('oper1', "wrong$i");
    }
    check($login('oper1', TestApp::PASSWORD)->status >= 400, 'the API accepted the password after ten wrong ones');
    check(!web_login_works($app, 'oper1'), 'the web accepted the user the API had locked');

    for ($i = 0; $i < 40; $i++) {
        $login("nobody$i", 'wrong');
    }
    check($login('admin1', TestApp::PASSWORD)->status >= 400, 'fifty failures from one address did not stop it');
    age_login_failures($app, 901);
    same(200, $login('admin1', TestApp::PASSWORD)->status, 'still locked after a quarter of an hour');
});
