<?php
// Creates the database of the test application. Run by TestApp from inside the
// application folder, like the application's own cli.php.
// Arguments: folder with the worktable definitions, test password, plugins to install.

PHP_SAPI === 'cli' || exit;

require __DIR__ . '/lib/bootstrap.php';

global $_CAMILA;

$app = new CamilaApp();
$app->db = $_CAMILA['db'];
$app->lang = 'it';
$app->resetTables(CAMILA_TABLES_DIR);
// the fixture is in Italian: without this its "Sì" flags are not recognized
$_CAMILA['worktable_configurator_force_lang'] = 'it';
$app->resetWorkTables($argv[1]);
// each one as "cli.php init-plugin" does: the last one owns the home page
foreach (array_slice($argv, 3) as $plugin) {
    CamilaPlugins::install($_CAMILA['db'], 'it', $plugin);
}

// two known users: an administrator (level 1) and an ordinary one (level 5)
$hash = password_hash($argv[2], PASSWORD_BCRYPT);
foreach (array('admin1', 'oper1') as $user) {
    $_CAMILA['db']->Execute(
        'UPDATE ' . CAMILA_TABLE_USERS . ' SET password=?, token=?, session_id=NULL WHERE username=?',
        array($hash, 'token-' . $user, $user)
    );
}
echo "setup done\n";
