<?php
// Creates the database of the test application. Run by TestApp from inside the
// application folder, like the application's own cli.php.
// Arguments: folder with the worktable definitions, test password.

PHP_SAPI === 'cli' || exit;

require '../../vendor/autoload.php';
require_once '../../camila/autoloader.inc.php';
require '../../camila/config.inc.php';
require '../../camila/i18n.inc.php';
require '../../camila/camila_hawhaw.php';
require '../../camila/database.inc.php';

global $_CAMILA;

$app = new CamilaApp();
$app->db = $_CAMILA['db'];
$app->lang = 'it';
$app->resetTables(CAMILA_TABLES_DIR);
// the fixture is in Italian: without this its "Sì" flags are not recognized
$_CAMILA['worktable_configurator_force_lang'] = 'it';
$app->resetWorkTables($argv[1]);

// two known users: an administrator (level 1) and an ordinary one (level 5)
$hash = password_hash($argv[2], PASSWORD_BCRYPT);
foreach (array('admin1', 'oper1') as $user) {
    $_CAMILA['db']->Execute(
        'UPDATE ' . CAMILA_TABLE_USERS . ' SET password=?, token=?, session_id=NULL WHERE username=?',
        array($hash, 'token-' . $user, $user)
    );
}
echo "setup done\n";
