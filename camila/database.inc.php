<?php

require(CAMILA_VENDOR_DIR.'adodb/adodb-php/adodb.inc.php');
require_once(__DIR__ . '/db/charset.inc.php');

ob_start();

//$_CAMILA['db'] = NewADOConnection(CAMILA_DB_DRIVER);
$_CAMILA['db'] = NewADOConnection(CAMILA_DB_DSN);
$_CAMILA['db_error'] = strip_tags(ob_get_contents());

//$_CAMILA['db']->Execute("SET CHARACTER SET 'utf8'");

ob_end_clean();

// SQLite refuses at once while another connection is writing: wait up to 10 s.
if (is_object($_CAMILA['db']) && $_CAMILA['db']->_connectionID instanceof SQLite3)
	$_CAMILA['db']->_connectionID->busyTimeout(10000);

if (is_object($_CAMILA['db'])) {
	if ($_CAMILA['db']->dataProvider === 'mysql')
		camila_db_prepare($_CAMILA['db']);
	else
		$_CAMILA['db']->Execute("set names 'utf8'");
}

//print_r($_CAMILA['db']);
//  if (!@$_CAMILA['db']->Connect(CAMILA_DB_HOST, CAMILA_DB_USER, CAMILA_DB_PASS, CAMILA_DB_NAME))
//      camila_error_page($_CAMILA['db']->ErrorMsg());


?>