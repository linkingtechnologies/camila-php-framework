<?php
// Configuration of the throw-away application the tests run against.

date_default_timezone_set('Europe/Rome');
error_reporting(E_ALL);
ini_set('display_errors', 1);
// collected here and checked by the runner after each test
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/log/php-errors.log');

define('CAMILA_VAR_ROOTDIR', dirname(__FILE__));

// Switches a test turns on (written by TestApp::flags()).
if (is_file(CAMILA_VAR_ROOTDIR . '/flags.php')) {
    require CAMILA_VAR_ROOTDIR . '/flags.php';
}
// The database of this run (written by TestApp): sets $dsn, and what its driver needs.
require CAMILA_VAR_ROOTDIR . '/database.php';
foreach (array(
    'CAMILA_API_DB_ADODB' => false,
    'CAMILA_MFA_ENABLED' => false,
    'CAMILA_AUTH_TOKEN_HASHING' => false,
    'CAMILA_LOGIN_AUDIT' => false,
) as $name => $default) {
    defined($name) || define($name, $default);
}

define('CAMILA_APP_PATH', dirname(CAMILA_VAR_ROOTDIR));
define('CAMILA_APP_DIR', basename(dirname(CAMILA_VAR_ROOTDIR)));
define('CAMILA_PRIVATE_SERVER', true);
define('CAMILA_HOMEDIR', dirname(CAMILA_VAR_ROOTDIR));
define('CAMILA_HOMEURL', '');
define('CAMILA_HELPURL', '');

define('CAMILA_DB_DSN', $dsn);
define('CAMILA_AUTH_DSN', $dsn);
unset($dsn);

define('CAMILA_CLI_REMOTE_KEY', 'test-only');
define('CAMILA_APPLICATION_NAME', 'Camila tests');
define('CAMILA_APPLICATION_TITLE', 'Camila tests');
define('CAMILA_APPLICATION_GROUP', 'Camila');
define('CAMILA_APPLICATION_UI_KIT', 'bootstrap3');
define('CAMILA_LOGIN_MLANG', false);
define('CAMILA_UI_DEFAULT_BTN_SIZE', 'btn-sm');

define('CAMILA_LOG_DIR', CAMILA_VAR_ROOTDIR . '/log');
define('CAMILA_TMP_DIR', CAMILA_VAR_ROOTDIR . '/tmp');
define('CAMILA_VAR_DIR', CAMILA_VAR_ROOTDIR . '/counters');
define('CAMILA_NEWS_DIR', CAMILA_VAR_ROOTDIR . '/news');
define('CAMILA_TMPL_DIR', CAMILA_VAR_ROOTDIR . '/templates');
define('CAMILA_WORKTABLES_DIR', CAMILA_VAR_ROOTDIR . '/worktables');
define('CAMILA_PLUGINS_DIR', CAMILA_VAR_ROOTDIR . '/plugins');

define('CAMILA_LOG_LEVEL', 0);
define('CAMILA_MAIL_ON_AUTHENTICATION', '0');
define('CAMILA_MAIL_ON_DB_ERROR', '0');
define('CAMILA_MAIL_ON_ERROR', '0');
define('CAMILA_MAIL_HOST', 'mail.example.com');
define('CAMILA_MAIL_IS_SMTP', true);
define('CAMILA_MAIL_SMTP_AUTH', false);

define('CAMILA_ANON_LOGIN', false);
define('CAMILA_LOGIN_URL', 'cf_login.php');
define('CAMILA_LOGOUT_URL', 'cf_logout.php');
define('CAMILA_LOGIN_HOME', 'index.php');
define('CAMILA_HOME', 'index.php');
define('CAMILA_SPLASH_IMG', '');

define('CAMILA_FM_AJAXPLORER_ENABLED', true);
define('CAMILA_FM_EXTFS_ENABLED', false);
define('CAMILA_FM_ROOTDIR', CAMILA_VAR_ROOTDIR . '/files');
define('CAMILA_FM_PUBDIR', CAMILA_FM_ROOTDIR . '/public');
define('CAMILA_FM_PREFIX', 7);
define('CAMILA_FM_DEFAULT_FOLDER', 'Allegati');
define('CAMILA_FM_MAX_UPLOAD_SIZE', 20000000);
define('CAMILA_FM_EXPORT_SAVETO_DISABLED', true);
define('CAMILA_WORKTABLE_SPECIAL_ICON_ENABLED', true);
define('CAMILA_WORKTABLE_SELECTED_ICON_ENABLED', true);
define('CAMILA_WORKTABLE_IMPORT_ENABLED', true);

define('CAMILA_SHOW_ERRORS', false);
define('CAMILA_BAN_IP_SECS', 20);
define('CAMILA_ADMINISTRATOR_EMAIL', 'mail@example.com');
