<?php
// Loads the framework in a script run from inside a test application, as cli.php does.

PHP_SAPI === 'cli' || exit;

require '../../vendor/autoload.php';
require_once '../../camila/autoloader.inc.php';
require '../../camila/config.inc.php';
require '../../camila/i18n.inc.php';
require '../../camila/camila_hawhaw.php';
require '../../camila/database.inc.php';
