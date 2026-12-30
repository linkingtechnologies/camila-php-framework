<?php
/*  This File is part of Camila PHP Framework
    Copyright (C) 2006-2026 Umberto Bresciani

    Camila PHP Framework is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    Camila PHP Framework is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Camila PHP Framework. If not, see <http://www.gnu.org/licenses/>. */

require_once CAMILA_VENDOR_DIR . 'autoload.php';

use \ForceUTF8\Encoding;

/* A change the data of a worktable does not allow; $details says where. */
class CamilaWorktableConflict extends DomainException
{
    public $details;

    function __construct(string $message, array $details)
    {
        parent::__construct($message);
        $this->details = $details;
    }
}

/* The classic page saved a column: the definition differs from what was applied. */
function camila_configurator_db_onupdate_field($lform)
{
    global $_CAMILA;

    $configurator = new configurator();
    $configurator->db = $_CAMILA['db'];
    $configurator->mark_changed($lform->fields['id']->value);
    return camila_db_onupdate_message($lform);
}

function camila_configurator_worktable_description_db_onupdate($lform)
{
    global $_CAMILA;

    $configurator = new configurator();
    $configurator->db = $_CAMILA['db'];
    try {
        $configurator->name_category_in_worktables($lform->fields['page_url']->value, $lform->fields['short_title']->value);
    } catch (RuntimeException $e) {
        camila_information_text(camila_get_translation('camila.worktable.db.error'));
    }

    return true;
}



// Level of the page of a sheet, from its "visibility filter": "admin" keeps it out of the menu of ordinary users.
function camila_worktable_page_level($filter)
{
    return trim((string) $filter) === 'admin' ? 1 : 5;
}

// A free title for the sheet $id, when a person chooses one. Definitions imported by the installation
// and by plugins keep theirs: their pages and formulas look for them.
function camila_worktable_unique_title($db, $title, $id)
{
    $worktable     = new CamilaWorkTable();
    $worktable->db = $db;
    return $worktable->getUniqueSheetTitle($title, $id);
}

function camila_configurator_worktable_title_db_onupdate($lform)
{
    global $_CAMILA;

    // the form saves its fields after this function
    $lform->fields['short_title']->value = camila_worktable_unique_title($_CAMILA['db'], $lform->fields['short_title']->value, $lform->fields['id']->value);

    $configurator = new configurator();
    $configurator->db = $_CAMILA['db'];
    try {
        $configurator->publish_in_menu($lform->fields['id']->value, $lform->fields['short_title']->value,
            $lform->fields['full_title']->value, $lform->fields['filter']->value, $lform->fields['sequence']->value,
            $configurator->category_page($lform->fields['category']->value, $_CAMILA['lang']), $_CAMILA['lang']);
    } catch (RuntimeException $e) {
        camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $e->getMessage());
    }

    return true;
}


function camila_configurator_reconfig(&$field, &$row, $fields)
{
    global $_CAMILA;
    $myLink = new CHAW_link(camila_get_translation('camila.worktable.reconfig'), 'cf_worktable_wizard_step2.php?camila_custom=' . $field->value);
    $myLink->set_css_class('button is-primary is-small');
	$myLink->set_br(0);
    $row->add_column($myLink);
}


function camila_configurator_delete(&$field, &$row, $fields)
{
    global $_CAMILA;
    $myLink = new CHAW_link(camila_get_translation('camila.worktable.delete'), 'cf_worktable_admin.php?camila_custom=' . $field->value . '&camila_worktable_op=delete');
    $myLink->set_css_class('button is-danger is-small');
	$myLink->set_br(0);
    $row->add_column($myLink);
}


function camila_configurator_db_ondelete_field($lform)
{
    global $_CAMILA;

    $configurator = new configurator();
    $configurator->db = $_CAMILA['db'];
    try {
        $configurator->remove_column($_REQUEST[CAMILA_TABLE_WORKC . '_id']);
    } catch (RuntimeException $e) {
        camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $e->getMessage());
    }

	$myText = new CHAW_text('');
	$_CAMILA['page']->add_text($myText);

    camila_information_text(camila_get_translation('camila.form.data.deleted'));
    // false: the definition stays, marked above. Removed, the table rebuilt on SQLite would
    // lack a column that its copy has, and every row of the sheet would be left out.
    return false;
}


function camila_configurator_import(&$field, &$row, $fields)
{
    global $_CAMILA;
    $myLink = new CHAW_link(camila_get_translation('camila.worktable.import'), 'cf_worktable_wizard_step4.php?camila_custom=' . $field->value);
	$myLink->set_css_class('button is-small');
    $myLink->set_br(0);
    $row->add_column($myLink);
}


function camila_configurator_rebuild(&$field, &$row, $fields)
{
    global $_CAMILA;
    $myLink = new CHAW_link(camila_get_translation('camila.worktable.rebuild'), 'cf_worktable_admin.php?camila_custom=' . $field->value . '&camila_worktable_op=rebuild');
	$myLink->set_css_class('button is-danger is-small');
    $myLink->set_br(0);
    $row->add_column($myLink);
}


function camila_configurator_templates(&$field, &$row, $fields)
{
    global $_CAMILA;
    $myLink = new CHAW_link(camila_get_translation('camila.worktable.showtemplatefields'), 'cf_worktable_admin.php?camila_custom=' . $field->value . '&camila_worktable_op=showtemplatefields');
    $myLink->set_br(0);
    $row->add_column($myLink);
}


function camila_configurator_template_fieldname_form(&$field, &$row, $fields)
{
    global $_CAMILA;
    $myText = new CHAW_text('${worktable' . $fields['wt_id']->value . '_' . $field->value . '}');
    $myText->set_br(0);
    $row->add_column($myText);
}


function camila_configurator_template_fieldname_table(&$field, &$row, $fields)
{
    global $_CAMILA;
    $myText = new CHAW_text('${' . $field->value . '}');
    $myText->set_br(0);
    $row->add_column($myText);
}


// A number written with a comma for the decimals, "1,5" or "1.234,5", as the database takes it;
// any other value as it is. A point alone is left to mean the decimals: "45.123" may be a latitude
function camila_import_number($value)
{
    if (is_string($value) && camila_get_translation('camila.decimal.separator') == ','
        && preg_match('/^\s*[+-]?(\d+|\d{1,3}(\.\d{3})+),\d+\s*$/', $value))
        return str_replace(array('.', ','), array('', '.'), trim($value));
    return $value;
}

#[\AllowDynamicProperties]
class configurator
{
    var $i18n = null;
    
    var $default_maxlength = Array('integer' => 5, 'string' => 255, 'date' => '10', 'hyperlink' => 250);
    var $default_size = Array('integer' => 5, 'string' => 30, 'date' => 10, 'hyperlink' => 30, 'phonenumber' => 30, 'autoincrement' => 5, 'formula' => 1, 'query' => 1);
    var $column_size = Array('C' => 250);
    
    var $fields = Array();
    var $requires = Array();
    var $boundsheets = Array();
    var $interactive = true;
    var $db;
    var $menuitems_script;
    
    //thanks to http://drupal.org/node/141051
    var $sql_reserved_words = Array('A', 'ABORT', 'ABS', 'ABSOLUTE', 'ACCESS', 'ACTION', 'ADA', 'ADD', 'ADMIN', 'AFTER', 'AGGREGATE', 'ALIAS', 'ALL', 'ALLOCATE', 'ALSO', 'ALTER', 'ALWAYS', 'ANALYSE', 'ANALYZE', 'AND', 'ANY', 'ARE', 'ARRAY', 'AS', 'ASC', 'ASENSITIVE', 'ASSERTION', 'ASSIGNMENT', 'ASYMMETRIC', 'AT', 'ATOMIC', 'ATTRIBUTE', 'ATTRIBUTES', 'AUDIT', 'AUTHORIZATION', 'AUTO_INCREMENT', 'AVG', 'AVG_ROW_LENGTH', 'BACKUP', 'BACKWARD', 'BEFORE', 'BEGIN', 'BERNOULLI', 'BETWEEN', 'BIGINT', 'BINARY', 'BIT', 'BIT_LENGTH', 'BITVAR', 'BLOB', 'BOOL', 'BOOLEAN', 'BOTH', 'BREADTH', 'BREAK', 'BROWSE', 'BULK', 'BY', 'C', 'CACHE', 'CALL', 'CALLED', 'CARDINALITY', 'CASCADE', 'CASCADED', 'CASE', 'CAST', 'CATALOG', 'CATALOG_NAME', 'CEIL', 'CEILING', 'CHAIN', 'CHANGE', 'CHAR', 'CHAR_LENGTH', 'CHARACTER', 'CHARACTER_LENGTH', 'CHARACTER_SET_CATALOG', 'CHARACTER_SET_NAME', 'CHARACTER_SET_SCHEMA', 'CHARACTERISTICS', 'CHARACTERS', 'CHECK', 'CHECKED', 'CHECKPOINT', 'CHECKSUM', 'CLASS', 'CLASS_ORIGIN', 'CLOB', 'CLOSE', 'CLUSTER', 'CLUSTERED', 'COALESCE', 'COBOL', 'COLLATE', 'COLLATION', 'COLLATION_CATALOG', 'COLLATION_NAME', 'COLLATION_SCHEMA', 'COLLECT', 'COLUMN', 'COLUMN_NAME', 'COLUMNS', 'COMMAND_FUNCTION', 'COMMAND_FUNCTION_CODE', 'COMMENT', 'COMMIT', 'COMMITTED', 'COMPLETION', 'COMPRESS', 'COMPUTE', 'CONDITION', 'CONDITION_NUMBER', 'CONNECT', 'CONNECTION', 'CONNECTION_NAME', 'CONSTRAINT', 'CONSTRAINT_CATALOG', 'CONSTRAINT_NAME', 'CONSTRAINT_SCHEMA', 'CONSTRAINTS', 'CONSTRUCTOR', 'CONTAINS', 'CONTAINSTABLE', 'CONTINUE', 'CONVERSION', 'CONVERT', 'COPY', 'CORR', 'CORRESPONDING', 'COUNT', 'COVAR_POP', 'COVAR_SAMP', 'CREATE', 'CREATEDB', 'CREATEROLE', 'CREATEUSER', 'CROSS', 'CSV', 'CUBE', 'CUME_DIST', 'CURRENT', 'CURRENT_DATE', 'CURRENT_DEFAULT_TRANSFORM_GROUP', 'CURRENT_PATH', 'CURRENT_ROLE', 'CURRENT_TIME', 'CURRENT_TIMESTAMP', 'CURRENT_TRANSFORM_GROUP_FOR_TYPE', 'CURRENT_USER', 'CURSOR', 'CURSOR_NAME', 'CYCLE', 'DATA', 'DATABASE', 'DATABASES', 'DATE', 'DATETIME', 'DATETIME_INTERVAL_CODE', 'DATETIME_INTERVAL_PRECISION', 'DAY', 'DAY_HOUR', 'DAY_MICROSECOND', 'DAY_MINUTE', 'DAY_SECOND', 'DAYOFMONTH', 'DAYOFWEEK', 'DAYOFYEAR', 'DBCC', 'DEALLOCATE', 'DEC', 'DECIMAL', 'DECLARE', 'DEFAULT', 'DEFAULTS', 'DEFERRABLE', 'DEFERRED', 'DEFINED', 'DEFINER', 'DEGREE', 'DELAY_KEY_WRITE', 'DELAYED', 'DELETE', 'DELIMITER', 'DELIMITERS', 'DENSE_RANK', 'DENY', 'DEPTH', 'DEREF', 'DERIVED', 'DESC', 'DESCRIBE', 'DESCRIPTOR', 'DESTROY', 'DESTRUCTOR', 'DETERMINISTIC', 'DIAGNOSTICS', 'DICTIONARY', 'DISABLE', 'DISCONNECT', 'DISK', 'DISPATCH', 'DISTINCT', 'DISTINCTROW', 'DISTRIBUTED', 'DIV', 'DO', 'DOMAIN', 'DOUBLE', 'DROP', 'DUAL', 'DUMMY', 'DUMP', 'DYNAMIC', 'DYNAMIC_FUNCTION', 'DYNAMIC_FUNCTION_CODE', 'EACH', 'ELEMENT', 'ELSE', 'ELSEIF', 'ENABLE', 'ENCLOSED', 'ENCODING', 'ENCRYPTED', 'END', 'END-EXEC', 'ENUM', 'EQUALS', 'ERRLVL', 'ESCAPE', 'ESCAPED', 'EVERY', 'EXCEPT', 'EXCEPTION', 'EXCLUDE', 'EXCLUDING', 'EXCLUSIVE', 'EXEC', 'EXECUTE', 'EXISTING', 'EXISTS', 'EXIT', 'EXP', 'EXPLAIN', 'EXTERNAL', 'EXTRACT', 'FALSE', 'FETCH', 'FIELDS', 'FILE', 'FILLFACTOR', 'FILTER', 'FINAL', 'FIRST', 'FLOAT', 'FLOAT4', 'FLOAT8', 'FLOOR', 'FLUSH', 'FOLLOWING', 'FOR', 'FORCE', 'FOREIGN', 'FORTRAN', 'FORWARD', 'FOUND', 'FREE', 'FREETEXT', 'FREETEXTTABLE', 'FREEZE', 'FROM', 'FULL', 'FULLTEXT', 'FUNCTION', 'FUSION', 'G', 'GENERAL', 'GENERATED', 'GET', 'GLOBAL', 'GO', 'GOTO', 'GRANT', 'GRANTED', 'GRANTS', 'GREATEST', 'GROUP', 'GROUPING', 'HANDLER', 'HAVING', 'HEADER', 'HEAP', 'HIERARCHY', 'HIGH_PRIORITY', 'HOLD', 'HOLDLOCK', 'HOST', 'HOSTS', 'HOUR', 'HOUR_MICROSECOND', 'HOUR_MINUTE', 'HOUR_SECOND', 'IDENTIFIED', 'IDENTITY', 'IDENTITY_INSERT', 'IDENTITYCOL', 'IF', 'IGNORE', 'ILIKE', 'IMMEDIATE', 'IMMUTABLE', 'IMPLEMENTATION', 'IMPLICIT', 'IN', 'INCLUDE', 'INCLUDING', 'INCREMENT', 'INDEX', 'INDICATOR', 'INFILE', 'INFIX', 'INHERIT', 'INHERITS', 'INITIAL', 'INITIALIZE', 'INITIALLY', 'INNER', 'INOUT', 'INPUT', 'INSENSITIVE', 'INSERT', 'INSERT_ID', 'INSTANCE', 'INSTANTIABLE', 'INSTEAD', 'INT', 'INT1', 'INT2', 'INT3', 'INT4', 'INT8', 'INTEGER', 'INTERSECT', 'INTERSECTION', 'INTERVAL', 'INTO', 'INVOKER', 'IS', 'ISAM', 'ISNULL', 'ISOLATION', 'ITERATE', 'JOIN', 'K', 'KEY', 'KEY_MEMBER', 'KEY_TYPE', 'KEYS', 'KILL', 'LANCOMPILER', 'LANGUAGE', 'LARGE', 'LAST', 'LAST_INSERT_ID', 'LATERAL', 'LEADING', 'LEAST', 'LEAVE', 'LEFT', 'LENGTH', 'LESS', 'LEVEL', 'LIKE', 'LIMIT', 'LINENO', 'LINES', 'LISTEN', 'LN', 'LOAD', 'LOCAL', 'LOCALTIME', 'LOCALTIMESTAMP', 'LOCATION', 'LOCATOR', 'LOCK', 'LOGIN', 'LOGS', 'LONG', 'LONGBLOB', 'LONGTEXT', 'LOOP', 'LOW_PRIORITY', 'LOWER', 'M', 'MAP', 'MATCH', 'MATCHED', 'MAX', 'MAX_ROWS', 'MAXEXTENTS', 'MAXVALUE', 'MEDIUMBLOB', 'MEDIUMINT', 'MEDIUMTEXT', 'MEMBER', 'MERGE', 'MESSAGE_LENGTH', 'MESSAGE_OCTET_LENGTH', 'MESSAGE_TEXT', 'METHOD', 'MIDDLEINT', 'MIN', 'MIN_ROWS', 'MINUS', 'MINUTE', 'MINUTE_MICROSECOND', 'MINUTE_SECOND', 'MINVALUE', 'MLSLABEL', 'MOD', 'MODE', 'MODIFIES', 'MODIFY', 'MODULE', 'MONTH', 'MONTHNAME', 'MORE', 'MOVE', 'MULTISET', 'MUMPS', 'MYISAM', 'NAME', 'NAMES', 'NATIONAL', 'NATURAL', 'NCHAR', 'NCLOB', 'NESTING', 'NEW', 'NEXT', 'NO', 'NO_WRITE_TO_BINLOG', 'NOAUDIT', 'NOCHECK', 'NOCOMPRESS', 'NOCREATEDB', 'NOCREATEROLE', 'NOCREATEUSER', 'NOINHERIT', 'NOLOGIN', 'NONCLUSTERED', 'NONE', 'NORMALIZE', 'NORMALIZED', 'NOSUPERUSER', 'NOT', 'NOTHING', 'NOTIFY', 'NOTNULL', 'NOWAIT', 'NULL', 'NULLABLE', 'NULLIF', 'NULLS', 'NUMBER', 'NUMERIC', 'OBJECT', 'OCTET_LENGTH', 'OCTETS', 'OF', 'OFF', 'OFFLINE', 'OFFSET', 'OFFSETS', 'OIDS', 'OLD', 'ON', 'ONLINE', 'ONLY', 'OPEN', 'OPENDATASOURCE', 'OPENQUERY', 'OPENROWSET', 'OPENXML', 'OPERATION', 'OPERATOR', 'OPTIMIZE', 'OPTION', 'OPTIONALLY', 'OPTIONS', 'OR', 'ORDER', 'ORDERING', 'ORDINALITY', 'OTHERS', 'OUT', 'OUTER', 'OUTFILE', 'OUTPUT', 'OVER', 'OVERLAPS', 'OVERLAY', 'OVERRIDING', 'OWNER', 'PACK_KEYS', 'PAD', 'PARAMETER', 'PARAMETER_MODE', 'PARAMETER_NAME', 'PARAMETER_ORDINAL_POSITION', 'PARAMETER_SPECIFIC_CATALOG', 'PARAMETER_SPECIFIC_NAME', 'PARAMETER_SPECIFIC_SCHEMA', 'PARAMETERS', 'PARTIAL', 'PARTITION', 'PASCAL', 'PASSWORD', 'PATH', 'PCTFREE', 'PERCENT', 'PERCENT_RANK', 'PERCENTILE_CONT', 'PERCENTILE_DISC', 'PLACING', 'PLAN', 'PLI', 'POSITION', 'POSTFIX', 'POWER', 'PRECEDING', 'PRECISION', 'PREFIX', 'PREORDER', 'PREPARE', 'PREPARED', 'PRESERVE', 'PRIMARY', 'PRINT', 'PRIOR', 'PRIVILEGES', 'PROC', 'PROCEDURAL', 'PROCEDURE', 'PROCESS', 'PROCESSLIST', 'PUBLIC', 'PURGE', 'QUOTE', 'RAID0', 'RAISERROR', 'RANGE', 'RANK', 'RAW', 'READ', 'READS', 'READTEXT', 'REAL', 'RECHECK', 'RECONFIGURE', 'RECURSIVE', 'REF', 'REFERENCES', 'REFERENCING', 'REGEXP', 'REGR_AVGX', 'REGR_AVGY', 'REGR_COUNT', 'REGR_INTERCEPT', 'REGR_R2', 'REGR_SLOPE', 'REGR_SXX', 'REGR_SXY', 'REGR_SYY', 'REINDEX', 'RELATIVE', 'RELEASE', 'RELOAD', 'RENAME', 'REPEAT', 'REPEATABLE', 'REPLACE', 'REPLICATION', 'REQUIRE', 'RESET', 'RESIGNAL', 'RESOURCE', 'RESTART', 'RESTORE', 'RESTRICT', 'RESULT', 'RETURN', 'RETURNED_CARDINALITY', 'RETURNED_LENGTH', 'RETURNED_OCTET_LENGTH', 'RETURNED_SQLSTATE', 'RETURNS', 'REVOKE', 'RIGHT', 'RLIKE', 'ROLE', 'ROLLBACK', 'ROLLUP', 'ROUTINE', 'ROUTINE_CATALOG', 'ROUTINE_NAME', 'ROUTINE_SCHEMA', 'ROW', 'ROW_COUNT', 'ROW_NUMBER', 'ROWCOUNT', 'ROWGUIDCOL', 'ROWID', 'ROWNUM', 'ROWS', 'RULE', 'SAVE', 'SAVEPOINT', 'SCALE', 'SCHEMA', 'SCHEMA_NAME', 'SCHEMAS', 'SCOPE', 'SCOPE_CATALOG', 'SCOPE_NAME', 'SCOPE_SCHEMA', 'SCROLL', 'SEARCH', 'SECOND', 'SECOND_MICROSECOND', 'SECTION', 'SECURITY', 'SELECT', 'SELF', 'SENSITIVE', 'SEPARATOR', 'SEQUENCE', 'SERIALIZABLE', 'SERVER_NAME', 'SESSION', 'SESSION_USER', 'SET', 'SETOF', 'SETS', 'SETUSER', 'SHARE', 'SHOW', 'SHUTDOWN', 'SIGNAL', 'SIMILAR', 'SIMPLE', 'SIZE', 'SMALLINT', 'SOME', 'SONAME', 'SOURCE', 'SPACE', 'SPATIAL', 'SPECIFIC', 'SPECIFIC_NAME', 'SPECIFICTYPE', 'SQL', 'SQL_BIG_RESULT', 'SQL_BIG_SELECTS', 'SQL_BIG_TABLES', 'SQL_CALC_FOUND_ROWS', 'SQL_LOG_OFF', 'SQL_LOG_UPDATE', 'SQL_LOW_PRIORITY_UPDATES', 'SQL_SELECT_LIMIT', 'SQL_SMALL_RESULT', 'SQL_WARNINGS', 'SQLCA', 'SQLCODE', 'SQLERROR', 'SQLEXCEPTION', 'SQLSTATE', 'SQLWARNING', 'SQRT', 'SSL', 'STABLE', 'START', 'STARTING', 'STATE', 'STATEMENT', 'STATIC', 'STATISTICS', 'STATUS', 'STDDEV_POP', 'STDDEV_SAMP', 'STDIN', 'STDOUT', 'STORAGE', 'STRAIGHT_JOIN', 'STRICT', 'STRING', 'STRUCTURE', 'STYLE', 'SUBCLASS_ORIGIN', 'SUBLIST', 'SUBMULTISET', 'SUBSTRING', 'SUCCESSFUL', 'SUM', 'SUPERUSER', 'SYMMETRIC', 'SYNONYM', 'SYSDATE', 'SYSID', 'SYSTEM', 'SYSTEM_USER', 'TABLE', 'TABLE_NAME', 'TABLES', 'TABLESAMPLE', 'TABLESPACE', 'TEMP', 'TEMPLATE', 'TEMPORARY', 'TERMINATE', 'TERMINATED', 'TEXT', 'TEXTSIZE', 'THAN', 'THEN', 'TIES', 'TIME', 'TIMESTAMP', 'TIMEZONE_HOUR', 'TIMEZONE_MINUTE', 'TINYBLOB', 'TINYINT', 'TINYTEXT', 'TO', 'TOAST', 'TOP', 'TOP_LEVEL_COUNT', 'TRAILING', 'TRAN', 'TRANSACTION', 'TRANSACTION_ACTIVE', 'TRANSACTIONS_COMMITTED', 'TRANSACTIONS_ROLLED_BACK', 'TRANSFORM', 'TRANSFORMS', 'TRANSLATE', 'TRANSLATION', 'TREAT', 'TRIGGER', 'TRIGGER_CATALOG', 'TRIGGER_NAME', 'TRIGGER_SCHEMA', 'TRIM', 'TRUE', 'TRUNCATE', 'TRUSTED', 'TSEQUAL', 'TYPE', 'UESCAPE', 'UID', 'UNBOUNDED', 'UNCOMMITTED', 'UNDER', 'UNDO', 'UNENCRYPTED', 'UNION', 'UNIQUE', 'UNKNOWN', 'UNLISTEN', 'UNLOCK', 'UNNAMED', 'UNNEST', 'UNSIGNED', 'UNTIL', 'UPDATE', 'UPDATETEXT', 'UPPER', 'USAGE', 'USE', 'USER', 'USER_DEFINED_TYPE_CATALOG', 'USER_DEFINED_TYPE_CODE', 'USER_DEFINED_TYPE_NAME', 'USER_DEFINED_TYPE_SCHEMA', 'USING', 'UTC_DATE', 'UTC_TIME', 'UTC_TIMESTAMP', 'VACUUM', 'VALID', 'VALIDATE', 'VALIDATOR', 'VALUE', 'VALUES', 'VAR_POP', 'VAR_SAMP', 'VARBINARY', 'VARCHAR', 'VARCHAR2', 'VARCHARACTER', 'VARIABLE', 'VARIABLES', 'VARYING', 'VERBOSE', 'VIEW', 'VOLATILE', 'WAITFOR', 'WHEN', 'WHENEVER', 'WHERE', 'WHILE', 'WIDTH_BUCKET', 'WINDOW', 'WITH', 'WITHIN', 'WITHOUT', 'WORK', 'WRITE', 'WRITETEXT', 'X509', 'XOR', 'YEAR', 'YEAR_MONTH', 'ZEROFILL', 'ZONE', 'created', 'created_by', 'created_src', 'created_by_surname', 'created_by_name', 'last_upd', 'last_upd_by', 'last_upd_src', 'grp', 'last_upd_by_name', 'last_upd_by_surname', 'mod_num', 'is_deleted', 'info', 'cf_bool_is_selected', 'cf_bool_is_special', 'share_key', 'share_canupdate', 'share_caninsert', 'share_candelete', 'token');
    
    
    
    function translation_init()
    {
		global $_CAMILA;
		if ($_CAMILA['worktable_configurator_force_lang'] != '') {
			$this->i18n = new M2Translator($_CAMILA['worktable_configurator_force_lang'], CAMILA_DIR . 'lang/');
		} else {
			$this->i18n = new M2Translator($_REQUEST['lang'], CAMILA_DIR . 'lang/');
		}
    }
    
    
    function camila_get_translation($string)
    {
        if ($this->interactive)
            return camila_get_translation($string);
        
        if (!is_object($this->i18n))
            $this->translation_init();
        
        if ($this->i18n->get($string) != '*' . $string . '*')
            return $this->i18n->get($string);
        else
            return '';
    }
	
	function camila_information_text($text)
	{
		if (function_exists('camila_information_text'))
			camila_information_text($text);
		else
			echo $text;
	}
    
    
    function camila_get_translation_array($options_string)
    {
        $arr1 = explode(',', $this->camila_get_translation($options_string));
        
        $tr = Array();
        foreach ($arr1 as $name => $value) {
            $arr2         = explode(';', $value);
            $tr[$arr2[0]] = $arr2[1];
        }
        
        return $tr;
    }
    
    
    function start_wizard($source = 'xls')
    {
        global $_CAMILA;

        if ($_REQUEST['configurator_step'] == '2' && (($_REQUEST['configurator_wtname'] != '' && $_REQUEST['configurator_wtdesc'] != '') || $_REQUEST['configurator_filename'] != '')) {
            $this->xls_read();
        } else {
            $form               = new phpform('configurator');
            $form->submitbutton = camila_get_translation('camila.worktable.xls.submit');
            $form->drawrules    = false;
            new form_hidden($form, 'step', '1');
            new form_hidden($form, 'sheet', '1');
            new form_hidden($form, 'wtname', camila_get_translation('camila.worktable.name.predefault'));
            new form_hidden($form, 'wtdesc', camila_get_translation('camila.worktable.desc.predefault'));
            new form_filebox($form, 'file', camila_get_translation('camila.worktable.xls.choose'), 50, CAMILA_TMP_DIR, $this->camila_get_max_filesize());
            
            $fp = $form->process();
            
            if (isset($form->fields['file']->value))
                $file = $form->fields['file']->value[0];
            else
                $file = $_REQUEST['configurator_filename'];
            
            if ($file != '' || $_REQUEST['camila_noxlsfile'] == 'y') {
                if (!($_REQUEST['camila_noxlsfile'] == 'y')) {
					$myText = new CHAW_text('');
					$_CAMILA['page']->add_text($myText);

                    $sheets = $this->xls_count_sheets(CAMILA_TMP_DIR . '/' . $file);
                    
                    $sheet_list = '';
                    for ($i = 0; $i < $sheets; $i++) {
                        if ($i > 0)
                            $sheet_list .= ',';
                        $sheet_list .= ($i + 1) . ';' . ($i + 1) . ' - ' . $this->boundsheets[$i]['name'];
                    }
                    $myText = new CHAW_text(camila_get_translation('camila.wizard.choosesheetnum'));
                    $myText->set_br(2);
                    $_CAMILA['page']->add_text($myText);
                } else {
					$myText = new CHAW_text('');
					$_CAMILA['page']->add_text($myText);
                    $myText = new CHAW_text(camila_get_translation('camila.wizard.choosedescandtitle'));
                    $myText->set_br(2);
                    $_CAMILA['page']->add_text($myText);
                }
	
                $form2               = new phpform('configurator');
                $form2->submitbutton = camila_get_translation('camila.wizard.next');
                $form2->drawrules    = false;
                
                if (!($_REQUEST['camila_noxlsfile'] == 'y'))
				{
                    new form_static_listbox($form2, 'sheet', camila_get_translation('camila.worktable.xls.sheetnum'), $sheet_list);
				}
                else {
                    new form_textbox($form2, 'wtname', camila_get_translation('camila.worktable.name'), true, 20, 20);
                    new form_textbox($form2, 'wtdesc', camila_get_translation('camila.worktable.desc'), true, 20, 30);
                }
                new form_hidden($form2, 'step', '2');
                new form_hidden($form2, 'filename', $file);
				
				if (isset($form2->fields['sheet'])) {
					$form2->fields['sheet']->set_br(2);
				}

                $form2->process();
                $form2->fields['step']->value = 2;
                $form2->draw();
            } else {
				$myText = new CHAW_text('');
				$_CAMILA['page']->add_text($myText);

                $myText = new CHAW_text(camila_get_translation('camila.wizard.choosexlsfile'));
                $myText->set_br(2);
                $_CAMILA['page']->add_text($myText);

                $form->draw();
                $myText = new CHAW_text(camila_get_translation('camila.wizard.or'));
                $myText->set_br(0);
                $_CAMILA['page']->add_text($myText);

                $myLink = new CHAW_link(camila_get_translation('camila.wizard.skip'), $_SERVER['PHP_SELF'] . '?camila_noxlsfile=y');
                $myLink->set_br(2);
                $_CAMILA['page']->add_link($myLink);
            }
        }
    }
    
    
    function xls_count_sheets($file)
    {
		require_once(CAMILA_DIR . 'datagrid/php-excel-reader/excel_reader_wrapper.php');
        
        $data              = new Spreadsheet_Excel_Reader($file);
        $this->boundsheets = $data->boundsheets;
        return count($data->sheets);
        
    }
    
    
    function xls_read($sequence = -1)
    {
        global $_CAMILA;

        if ($this->interactive) {
            $filename = $_REQUEST['configurator_filename'];
            $sheetnum = $_REQUEST['configurator_sheet'] - 1;
            $name     = $_REQUEST['configurator_wtname'];
            $desc     = $_REQUEST['configurator_wtdesc'];
            $this->db = $_CAMILA['db'];
        } else {
            $filename = $this->filename;
            $sheetnum = $this->sheetnum;
            $name     = 'name';
            $desc     = 'desc';
        }
        
        try {
            $id = $this->insert_worktable((string) $filename, $sheetnum, (string) $name, (string) $desc, $sequence);
            if ($filename != '') {
                // a definition installed by the program always has its configuration sheet
                $sheet = $this->read_spreadsheet($this->interactive ? CAMILA_TMP_DIR . '/' . $filename : $filename,
                    $sheetnum, !$this->interactive);
                $lang = ($_CAMILA['worktable_configurator_force_lang'] ?? '') != ''
                    ? $_CAMILA['worktable_configurator_force_lang'] : (string) ($_REQUEST['lang'] ?? '');
                if (!$this->write_spreadsheet($id, $sheet, $lang)) {
                    $this->camila_information_text($this->camila_get_translation('camila.worktable.db.error'));
                } elseif ($this->interactive) {
                    $myText = new CHAW_text('');
                    $_CAMILA['page']->add_text($myText);
                    camila_information_text(camila_get_translation('camila.worktable.xls.successful'));
                }
            }
        } catch (DomainException $e) {
            $this->creation_failed($this->camila_get_translation('camila.worktable.toomany'));
            return 0;
        } catch (RuntimeException $e) {
            $this->creation_failed($this->camila_get_translation('camila.worktable.db.error') . ' ' . $e->getMessage());
            return 0;
        }

        if ($this->interactive) {
            $form3               = new phpform('camila', 'cf_worktable_wizard_step2.php', HAW_METHOD_GET);
            $form3->submitbutton = camila_get_translation('camila.wizard.next');
            $form3->drawrules    = false;
            new form_hidden($form3, 'custom', $id);
            $form3->process();
            $form3->draw();
        }

        return $id;
    }


    private function creation_failed(string $message)
    {
        if (function_exists('camila_error_page'))
            camila_error_page($message);
        else
            echo $message;
    }

    // There is a page for this many worktables: cf_worktable1.php ... cf_worktable99.php
    private const MAX_WORKTABLES = 99;

    /* A new worktable without columns, not applied. Returns its id. */
    private function insert_worktable(string $filename, $sheetnum, string $title, string $description, $sequence): int
    {
        $last = $this->definition_rows('select max(id) as id from ' . CAMILA_TABLE_WORKT);
        $id = (int) ($last[0]['id'] ?? 0) + 1;
        if ($id > self::MAX_WORKTABLES)
            throw new DomainException('there are no pages for more than ' . self::MAX_WORKTABLES . ' worktables');
        $this->write(CAMILA_TABLE_WORKT, array(
            'id' => $id,
            'parent_id' => 0,
            'status' => 'd',
            'active' => 'n',
            'filename' => basename($filename),
            'sheetnum' => $sheetnum,
            'scriptname' => 'cf_worktable' . $id . '.php',
            'short_title' => $this->interactive ? camila_worktable_unique_title($this->db, $title, $id) : $title,
            'full_title' => $description,
            'tablename' => CAMILA_TABLE_WORKP . $id,
            'sequence' => $sequence > 0 ? $sequence : $id,
        ), 'INSERT', '');
        // older versions left the removed columns of a deleted sheet: they are not of this one
        $this->db->Execute('delete from ' . CAMILA_TABLE_WORKC . ' where wt_id=' . $this->db->qstr($id));
        return $id;
    }

    /* What a spreadsheet says about a new worktable: its columns, from the names in the first row
       of the sheet or from the configuration sheet that follows it, and in that case its settings
       and bookmarks too. $configured takes for granted that the configuration sheet is there.
       Writes nothing. */
    private function read_spreadsheet(string $path, $sheetnum, bool $configured): array
    {
        require_once(CAMILA_DIR . 'datagrid/php-excel-reader/excel_reader_wrapper.php');
        $data = new Spreadsheet_Excel_Reader($path);
        $utf8 = fn($value) => \ForceUTF8\Encoding::toUTF8($value);

        $cols = array();
        $types = array();
        for ($i = 1; $data->val(1, $i, $sheetnum) != ''; $i++) {
            $cols[$i - 1] = $data->val(1, $i, $sheetnum);
            $types[$i - 1] = $data->columnType($i, $sheetnum);
        }

        $sheet = array('columns' => array(), 'settings' => null, 'bookmarks' => array());

        if (!$configured && !($sheetnum + 2 <= count($data->sheets) && $this->is_configuration_sheet($data, $sheetnum + 1))) {
            $count = 1;
            foreach ($cols as $key => $value) {
                $type = in_array($types[$key], array('date', 'hyperlink')) ? $types[$key]
                    : ($types[$key] == 'number' ? 'integer' : 'string');
                $name = $utf8(preg_replace("/[\n\r]/", ' ', $value));
                $sheet['columns'][] = array('field' => $value, 'record' => array(
                    'orig_name' => preg_replace("/[\n\r]/", "", $value),
                    'orig_type' => $types[$key],
                    'type' => $type,
                    'name' => $name,
                    'name_abbrev' => $name,
                    'readonly' => 'n',
                    'must_be_unique' => 'n',
                    'visible' => 'y',
                    'required' => 'n',
                    'sequence' => $count++,
                    'maxlength' => $this->default_maxlength[$type],
                    'size' => $this->default_size[$type] ?? null,
                ));
            }
            return $sheet;
        }

        $options = function ($name) {
            return $this->interactive ? camila_get_translation_array($name) : $this->camila_get_translation_array($name);
        };
        $yesNoArr     = $options('camila.worktable.options.noyes');
        $fieldTypeArr = $options('camila.worktable.options.fieldtype');
        $forceArr     = $options('camila.worktable.options.force');
        $orderDirArr  = $options('camila.worktable.options.order.dir');

        // one column of the configuration sheet for each column of the sheet
        $configuration = $sheetnum + 1;
        for ($i = 0; $i < count($cols); $i++) {
            $cell = array();
            for ($row = 1; $row <= 16; $row++)
                $cell[$row] = $utf8($data->val($row, 2 + $i, $configuration));
            $type = array_search($cell[4], $fieldTypeArr);
            $sheet['columns'][] = array('field' => $cell[1], 'record' => array(
                'type'                   => $type,
                'listbox_options'        => $cell[5],
                'name'                   => preg_replace("/[\n\r]/", ' ', $cell[1]),
                'name_abbrev'            => $cell[3],
                'readonly'               => array_search($cell[9], $yesNoArr),
                'must_be_unique'         => array_search($cell[12], $yesNoArr),
                'visible'                => array_search($cell[10], $yesNoArr),
                'required'               => array_search($cell[7], $yesNoArr),
                'sequence'               => $cell[2],
                'maxlength'              => $cell[6],
                'size'                   => $this->default_size[$type] ?? null,
                'force_case'             => array_search($cell[11], $forceArr),
                'default_value'          => $cell[8],
                'field_options'          => $cell[13],
                'autosuggest_wt_name'    => $cell[14],
                'autosuggest_wt_colname' => $cell[15],
                'help'                   => $cell[16],
            ));
        }

        $setting = array();
        for ($row = 18; $row <= 26; $row++)
            $setting[$row] = $utf8($data->val($row, 2, $configuration));
        $sheet['settings'] = array(
            'short_title' => $setting[18],
            'full_title'  => $setting[19],
            'order_name'  => $setting[20],
            'order_dir'   => array_search($setting[21], $orderDirArr),
            'canupdate'   => array_search($setting[22], $yesNoArr),
            'caninsert'   => array_search($setting[23], $yesNoArr),
            'candelete'   => array_search($setting[24], $yesNoArr),
            'category'    => $setting[25],
            'filter'      => $setting[26],
        );

        for ($row = 18; $data->val($row, 3, $configuration) != ''; $row++) {
            $sheet['bookmarks'][] = array('title' => $utf8($data->val($row, 3, $configuration)),
                'url' => $utf8($data->val($row, 4, $configuration)));
        }
        return $sheet;
    }

    /* Writes what read_spreadsheet() found into the worktable $id. False when something was not
       written: the rest is. */
    private function write_spreadsheet($id, array $sheet, string $lang): bool
    {
        $success = true;
        $this->fields = self::SYSTEM_COLUMNS;
        $names = array();
        foreach ($sheet['columns'] as $column) {
            $record = $column['record'];
            $record['id'] = $this->db->GenID(CAMILA_APPLICATION_PREFIX . 'worktablecolseq', 10000);
            $record['wt_id'] = $id;
            $record['applied_to_database'] = 'n';
            $record['is_deleted'] = 'n';
            $record['col_name'] = $this->get_field_name($column['field']);
            if (!$this->db->AutoExecute(CAMILA_TABLE_WORKC, $record, 'INSERT'))
                $success = false;
            $names[$record['col_name']] = $record['name'];
        }

        if ($sheet['settings'] !== null) {
            $record = $sheet['settings'];
            $record['order_field'] = array_search($record['order_name'], $names);
            unset($record['order_name']);
            if ($this->interactive)
                $record['short_title'] = camila_worktable_unique_title($this->db, $record['short_title'], $id);
            if (!$this->db->AutoExecute(CAMILA_TABLE_WORKT, $record, 'UPDATE', 'id=' . $this->db->qstr($id)))
                $success = false;
        }

        foreach ($sheet['bookmarks'] as $i => $bookmark) {
            $page = 'cf_worktable' . $id . '.php';
            $url = $bookmark['url'];
            if ($url == '')
                $url = $page;
            elseif (!str_starts_with($url, 'index.php'))
                $url = $page . '?filter=' . urlencode($url);
            if (!$this->db->AutoExecute(CAMILA_APPLICATION_PREFIX . 'camila_bookmarks', array(
                'id' => $this->db->GenID(CAMILA_APPLICATION_PREFIX . 'bookmarkseq', 10000),
                'title' => $bookmark['title'],
                'base_url' => $page,
                'url' => $url,
                'lang' => $lang,
                'sequence' => $i + 1,
            ), 'INSERT'))
                $success = false;
        }
        return $success;
    }

    /* Removes a worktable with its data table. False when there is none with $id. */
    public function delete_worktable($id): bool
    {
        return $this->one_update_at_a_time($id, fn() => $this->drop_worktable($id));
    }

    private function drop_worktable($id): bool
    {
        $rows = $this->definition_rows('select tablename, scriptname from ' . CAMILA_TABLE_WORKT . ' where id=' . $this->db->qstr($id));
        if (!$rows)
            return false;
        $table = (string) $rows[0]['tablename'] ?: CAMILA_TABLE_WORKP . (int) $id;
        $page = $rows[0]['scriptname'];

        // The table first: when it cannot be dropped, the definition stays. With it goes the copy
        // that a failed update may have left, which the next worktable with this id would trip on.
        foreach (array($table, 'temp_' . $table) as $name)
            $this->drop_table($name);
        $this->execute('delete from ' . CAMILA_APPLICATION_PREFIX . 'camila_bookmarks where base_url=' . $this->db->qstr($page));
        // removed columns too: the next worktable can get the same id
        $this->execute('delete from ' . CAMILA_TABLE_WORKC . ' where wt_id=' . $this->db->qstr($id));
        $this->execute('delete from ' . CAMILA_TABLE_WORKT . ' where id=' . $this->db->qstr($id));

        // the page of the menu goes back to what the installation puts there
        $this->write(CAMILA_TABLE_PAGES, array('active' => 'no', 'visible' => 'no', 'parent' => '', 'level' => 5,
            'label_order' => (int) $id), 'UPDATE', 'url=' . $this->db->qstr($page));
        $this->write(CAMILA_TABLE_PLANG, array('short_title' => $page, 'full_title' => $page), 'UPDATE',
            'page_url=' . $this->db->qstr($page));
        $this->hide_unused_categories();

        foreach (array('', '.visibility', '.hierarchy', '.access') as $part) {
            $script = CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . (int) $id . $part . '.inc.php';
            if (is_file($script) && !unlink($script))
                throw new RuntimeException("$script was not deleted");
        }
        return true;
    }

    private function execute(string $sql)
    {
        if (!$this->db->Execute($sql))
            throw new RuntimeException($this->db->ErrorMsg());
    }

    function configure_columns($id, $returl = '')
    {
        global $_CAMILA;
        
        if ($this->interactive) {
            $this->db = $_CAMILA['db'];
        }
        
        if (($_REQUEST['camila_addfield'] ?? '') == 'y') {
            try {
                $this->add_column($id, array('name' => camila_get_translation('camila.worktable.field.newfieldtitle')));
            } catch (RuntimeException $e) {
                camila_information_text(camila_get_translation('camila.worktable.db.error'));
            }
        }
        
        if (!isset($_REQUEST['camila_delete']) && $id != '') {
			//$myText = new CHAW_text('');
			//$_CAMILA['page']->add_text($myText);
            $myText = new CHAW_text(camila_get_translation('camila.wizard.configurecolumns'));
			$myText->set_br(2);
            $_CAMILA['page']->add_text($myText);
        }
        
        if (!camila_form_in_update_mode(CAMILA_TABLE_WORKC)) {
            
            $resultTable = $_CAMILA['db']->Execute('select * from ' . CAMILA_TABLE_WORKT . ' where id=' . $_CAMILA['db']->qstr($id));
            if ($resultTable === false)
                camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());
            
            $form = new phpform('camila', 'cf_worktable_wizard_step3.php', HAW_METHOD_GET);
            $form->submitbutton = camila_get_translation('camila.wizard.next');
            
            $form->drawrules = false;
            new form_hidden($form, 'custom', $id);
            if ($returl != '')
                new form_hidden($form, 'returl', $returl);

            $query = 'select * from ' . CAMILA_TABLE_WORKC . ' where (wt_id=' . $_CAMILA['db']->qstr($id) . ' and is_deleted<>' . $_CAMILA['db']->qstr('y') . ')';
            
            new form_textbox($form, 'short_title', camila_get_translation('camila.worktable.name'), false, 20, 20);
            new form_textbox($form, 'full_title', camila_get_translation('camila.worktable.desc'), false, 20, 30);
            new form_sql_listbox($form, 'order_field', camila_get_translation('camila.worktable.order.by'), $query, 'col_name', 'name');
            new form_static_listbox($form, 'order_dir', camila_get_translation('camila.worktable.order.dir'), camila_get_translation('camila.worktable.options.order.dir'));
            new form_static_listbox($form, 'canupdate', camila_get_translation('camila.worktable.canupdate'), camila_get_translation('camila.worktable.options.yesno'));
            new form_static_listbox($form, 'caninsert', camila_get_translation('camila.worktable.caninsert'), camila_get_translation('camila.worktable.options.yesno'));
            new form_static_listbox($form, 'candelete', camila_get_translation('camila.worktable.candelete'), camila_get_translation('camila.worktable.options.yesno'));
            
            $candelete   = 'y';
            $canupdate   = 'y';
            $caninsert   = 'y';
            $order_dir   = 'asc';
            $short_title = camila_get_translation('camila.worktable.name.predefault');
            $full_title  = camila_get_translation('camila.worktable.desc.predefault');
            
            if ($resultTable->fields['candelete'] != '')
                $candelete = $resultTable->fields['candelete'];
            
            if ($resultTable->fields['canupdate'] != '')
                $canupdate = $resultTable->fields['canupdate'];
            
            if ($resultTable->fields['caninsert'] != '')
                $caninsert = $resultTable->fields['caninsert'];
            
            if ($resultTable->fields['order_field'] != '')
                $order_field = $resultTable->fields['order_field'];
            
            if ($resultTable->fields['order_dir'] != '')
                $order_dir = $resultTable->fields['order_dir'];
            
            if ($resultTable->fields['short_title'] != '')
                $short_title = $resultTable->fields['short_title'];
            
            if ($resultTable->fields['full_title'] != '')
                $full_title = $resultTable->fields['full_title'];
            
            $form->fields['short_title']->value = $short_title;
            $form->fields['full_title']->value  = $full_title;
            $form->fields['candelete']->value   = $candelete;
            $form->fields['canupdate']->value   = $canupdate;
            $form->fields['caninsert']->value   = $caninsert;
            $form->fields['order_field']->value = $order_field;
            $form->fields['order_dir']->value   = $order_dir;
            
            $form->process();
			
			//$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, '<div class="box">'));
            $form->draw();
			$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, '</div>'));

        }
        
        $dbform                         = new dbform(CAMILA_TABLE_WORKC, 'id', 'sequence,name,name_abbrev,type,listbox_options,maxlength,required,readonly,must_be_unique,default_value,field_options,autosuggest_wt_name,autosuggest_wt_colname', 'sequence', 'asc', '(wt_id=' . $_CAMILA['db']->qstr($id) . ' and is_deleted<>' . $_CAMILA['db']->qstr('y') . ')', true, false, true, false, false);
        $dbform->mapping                = camila_get_translation('camila.worktable.mapping.worktable');
        $dbform->drawheadersubmitbutton = true;
        
        new form_hidden($dbform, 'id');
        new form_hidden($dbform, 'wt_id', $id);
        
        new form_integer($dbform, 'sequence', camila_get_translation('camila.worktable.field.sequence'), true);
        new form_textbox($dbform, 'name', camila_get_translation('camila.worktable.field.name'), true, 40, 40);
        new form_textbox($dbform, 'name_abbrev', camila_get_translation('camila.worktable.field.name.abbrev'), false, 20, 20);
        new form_static_listbox($dbform, 'type', camila_get_translation('camila.worktable.field.type'), camila_get_translation('camila.worktable.options.fieldtype'));
        new form_textbox($dbform, 'listbox_options', camila_get_translation('camila.worktable.field.listofvalues'), false, 50, 9999);
        new form_integer($dbform, 'size', camila_get_translation('camila.worktable.field.size'), false);
        new form_integer($dbform, 'maxlength', camila_get_translation('camila.worktable.field.maxlength'), false);
        new form_static_listbox($dbform, 'required', camila_get_translation('camila.worktable.field.required'), camila_get_translation('camila.worktable.options.yesno'));
        new form_textbox($dbform, 'default_value', camila_get_translation('camila.worktable.field.defaultval'), false, 20, 100);
        new form_static_listbox($dbform, 'readonly', camila_get_translation('camila.worktable.field.readonly'), camila_get_translation('camila.worktable.options.yesno'));
        new form_static_listbox($dbform, 'visible', camila_get_translation('camila.worktable.field.visible'), camila_get_translation('camila.worktable.options.yesno'));
        new form_static_listbox($dbform, 'force_case', camila_get_translation('camila.worktable.field.force'), camila_get_translation('camila.worktable.options.force'));
        new form_static_listbox($dbform, 'must_be_unique', camila_get_translation('camila.worktable.field.unique'), camila_get_translation('camila.worktable.options.noyes'));
        new form_textbox($dbform, 'field_options', camila_get_translation('camila.worktable.field.options'), false, 50, 250);
        new form_textbox($dbform, 'autosuggest_wt_name', camila_get_translation('camila.worktable.field.autosuggestwtname'), false, 40, 40);
        new form_textbox($dbform, 'autosuggest_wt_colname', camila_get_translation('camila.worktable.field.autosuggestwtcolname'), false, 40, 40);
		new form_textarea($dbform, 'help', camila_get_translation('camila.worktable.field.help'), false, 10, 80, 1000);
		
        $dbform->ondelete = 'camila_configurator_db_ondelete_field';
        $dbform->onupdate = 'camila_configurator_db_onupdate_field';
        
        $dbform->formupdatelinktext = camila_get_translation('camila.worktable.field.formupdatelinktext');
        
        $dbform->process();
        $dbform->draw();
        
        if ($id != '') {
            $myLink = new CHAW_link(camila_get_translation('camila.worktable.field.addnew'), 'cf_worktable_wizard_step2.php?camila_custom=' . $id . '&camila_addfield=y');
			$myLink->set_css_class('button is-small');
            $myLink->set_br(2);
            $_CAMILA['page']->add_link($myLink);
        }
        
        
    }
    
    
    /* SQLite, and GrugletDB, which has its semantics: the table of a sheet is updated by copy. */
    function uses_sqlite_sql()
    {
        return in_array($this->db->databaseType, array('sqlite', 'sqlite3', 'grugletdb'));
    }

    /* SQLite and GrugletDB only: stops with an error page when the table exists and has rows. */
    function stop_if_rows_left_in($table)
    {
        $result = $this->db->Execute("select count(*) as c from sqlite_master where type='table' and name=" . $this->db->qstr($table));
        if ($result !== false && intval($result->fields['c']) > 0)
            $result = $this->db->Execute('select count(*) as c from ' . $table);
        if ($result === false)
            throw new RuntimeException($this->db->ErrorMsg());
        if (intval($result->fields['c']) > 0)
            throw new DomainException($this->camila_get_translation('camila.worktable.rowsleft') . ' ' . $table);
    }

    // A caller that configures many sheets in a row sets it to false and calls
    // create_all_scripts() at the end: otherwise every sheet writes the scripts of all the others.
    public $create_other_scripts = true;

    // For scripts written outside the last step of the configuration, when a column may be
    // defined and not yet in the table.
    public $scripts_of_applied_columns_only = false;

    // Writes the scripts of every sheet. The pages of a sheet depend on the other sheets,
    // for instance on those with a lookup to it.
    static function create_all_scripts($db)
    {
        $currMode = $db->SetFetchMode(ADODB_FETCH_ASSOC);
        $sheets = $db->GetAll('select id from ' . CAMILA_TABLE_WORKT);
        if ($sheets === false)
            camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $db->ErrorMsg());
        foreach ($sheets as $sheet) {
            $configurator = new configurator();
            $configurator->interactive = false;
            $configurator->db = $db;
            $configurator->create_script_from_template($sheet['id']);
        }
        $db->SetFetchMode($currMode);
    }

    // what the schema library answered when the last apply() did not get the definition into the table
    private $schema_failure = '';

    // Whether the table has every column of the definition, with its type.
    private function table_matches($id): bool
    {
        $physical = $this->physical_types($id);
        foreach ($this->live_columns($id) as $column) {
            if (($physical[strtolower((string) $column['col_name'])] ?? null) !== $this->schema_type($column['type']))
                return false;
        }
        return $physical !== array();
    }

    // GrugletDB stops a SELECT at 32 MiB, and keeps in memory everything a statement changes. Each
    // statement that changes rows also costs in proportion to the table: deletions, which select
    // nothing, take larger blocks.
    private const ROW_BLOCK = 500;
    private const DELETE_BLOCK = 2000;

    /* Conditions that take the rows of $table a block at a time on GrugletDB, all at once on the
       other databases. */
    private function row_blocks(string $table, int $size = self::ROW_BLOCK): Generator
    {
        if ($this->db->databaseType !== 'grugletdb') {
            yield '1=1';
            return;
        }
        $done = null;
        while (true) {
            $after = $done === null ? '' : " where id>$done";
            $last = $this->db->GetOne("select max(id) from (select id from $table$after order by id limit "
                . $size . ') as block');
            if ($last === false)
                throw new RuntimeException($this->db->ErrorMsg());
            if ((string) $last === '')
                return;
            $last = (int) $last;
            yield ($done === null ? '' : "id>$done and ") . "id<=$last";
            $done = $last;
        }
    }

    private function drop_table(string $table)
    {
        // on GrugletDB the rows go first, so that the drop does not run out of memory
        if ($this->db->databaseType === 'grugletdb'
            && in_array(strtolower($table), array_map('strtolower', (array) $this->db->MetaTables('TABLES')), true)) {
            set_time_limit(0);
            foreach ($this->row_blocks($table, self::DELETE_BLOCK) as $block)
                $this->execute("delete from $table where $block");
        }
        $this->execute('DROP TABLE IF EXISTS ' . $table);
    }

    // whether the table of a worktable has to be written again, on SQLite and GrugletDB
    private function needs_new_table($id, array $physical): bool
    {
        if (array_diff(self::SYSTEM_COLUMNS, array_keys($physical)))
            return true;
        foreach ($this->live_columns($id) as $column) {
            $current = $physical[strtolower((string) $column['col_name'])] ?? null;
            if ($current !== null && $current !== $this->schema_type($column['type']))
                return true;
        }
        return false;
    }

    /* Adds to the table the columns of the definition it does not have, the removed ones too, as
       a new table would have them. */
    private function add_columns($id, array $physical)
    {
        $dictionary = NewDataDictionary($this->db);
        $columns = $this->definition_rows('select col_name, type from ' . CAMILA_TABLE_WORKC
            . ' where wt_id=' . $this->db->qstr($id) . ' order by sequence');
        foreach ($columns as $column) {
            if (isset($physical[strtolower((string) $column['col_name'])]))
                continue;
            $type = $this->schema_type($column['type']);
            $field = $column['col_name'] . ' ' . $type . ($type === 'C' ? '(' . $this->column_size['C'] . ')' : '');
            foreach ($dictionary->AddColumnSQL(CAMILA_TABLE_WORKP . $id, $field) as $sql)
                $this->execute($sql);
        }
    }

    /* Creates or updates the data table from the definition, keeping the rows unless $rebuild, and
       writes the scripts. Says whether the table was already there. Draws nothing. */
    public function apply($id, bool $rebuild = false): bool
    {
        return $this->one_update_at_a_time($id, fn() => $this->update_table($id, $rebuild));
    }

    // the worktables this request is updating: one update may go through another
    private static $updating = array();

    /* Runs $update while no other request updates the worktable: two at once would take each
       other's temporary copy of the rows. The second one is refused, it does not wait. */
    public function one_update_at_a_time($id, callable $update)
    {
        $id = (int) $id;
        if (isset(self::$updating[$id]))
            return $update();
        // not in the temporary folder, which the classic pages empty; the system releases the
        // lock of a request that dies
        $lock = fopen(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $id . '.lock', 'c');
        if ($lock === false)
            throw new RuntimeException('the lock file of the worktable cannot be opened');
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new DomainException($this->camila_get_translation('camila.worktable.busy'));
        }
        self::$updating[$id] = true;
        try {
            return $update();
        } finally {
            unset(self::$updating[$id]);
            fclose($lock);
        }
    }

    private function update_table($id, bool $rebuild): bool
    {
        global $_CAMILA;

        $currMode = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
        $resultTable = $this->db->Execute('select * from ' . CAMILA_TABLE_WORKT . ' where id=' . $this->db->qstr($id));
        if ($resultTable === false)
            throw new RuntimeException($this->db->ErrorMsg());

        // Removed columns count too: any applied column means the table already exists, with rows
        // to keep, even when every column applied before has been removed.
        $result = $this->db->Execute('select count(*) as c from ' . CAMILA_TABLE_WORKC . ' where (wt_id=' . $this->db->qstr($id) . ' and applied_to_database <> ' . $this->db->qstr('n') . ')');
        if ($result === false)
            throw new RuntimeException($this->db->ErrorMsg());

        $colsApplied = intval($result->fields['c']);
        
        // the types the table has now: a removed column keeps its own
        $physical = $this->physical_types($id);
        if ($colsApplied > 0 && !$rebuild)
            $this->check_types($id, $physical);

        require_once(CAMILA_DIR . 'db/schema.inc.php');

        $schema = "<?xml version=\"1.0\"?>\n";
        $schema .= "<schema version=\"0.3\">\n";
        $schema .= "<table name=\"" . CAMILA_TABLE_WORKP . "$id\">\n";
        $schema .= "<field name=\"id\" type=\"I\">\n";
		$schema .= "<KEY/>\n";
        $schema .= "</field>\n";		
		$schema .= "<field name=\"uuid\" type=\"C\" size=\"36\" />\n";
        $schema .= "<field name=\"created\" type=\"T\"/>\n";
        $schema .= "<field name=\"created_by\" type=\"C\" size=\"50\"/>\n";
        $schema .= "<field name=\"created_by_name\" type=\"C\" size=\"50\"/>\n";
        $schema .= "<field name=\"created_by_surname\" type=\"C\" size=\"50\"/>\n";
        $schema .= "<field name=\"created_src\" type=\"C\" size=\"30\"/>\n";
        $schema .= "<field name=\"last_upd\" type=\"T\"/>\n";
        $schema .= "<field name=\"last_upd_by\" type=\"C\" size=\"50\"/>\n";
        $schema .= "<field name=\"last_upd_by_name\" type=\"C\" size=\"50\"/>\n";
        $schema .= "<field name=\"last_upd_by_surname\" type=\"C\" size=\"50\"/>\n";
        $schema .= "<field name=\"last_upd_src\" type=\"C\" size=\"30\"/>\n";
        $schema .= "<field name=\"grp\" type=\"C\" size=\"20\"/>\n";
        $schema .= "<field name=\"mod_num\" type=\"I\"/>\n";
        $schema .= "<field name=\"is_deleted\" type=\"C\" size=\"1\"/>\n";
        $schema .= "<field name=\"cf_bool_is_selected\" type=\"C\" size=\"1\"><DEFAULT value=\"n\"/>
</field>\n";
        $schema .= "<field name=\"cf_bool_is_special\" type=\"C\" size=\"1\"><DEFAULT value=\"n\"/>
</field>\n";
        
        //if ($this->db->databaseType == 'sqlite' || $rebuild)
        $result = $this->db->Execute('select * from ' . CAMILA_TABLE_WORKC . ' where wt_id=' . $this->db->qstr($id) . ' order by sequence');
        //else
        //    $result = $this->db->Execute('select * from ' . CAMILA_TABLE_WORKC . ' where wt_id='.$this->db->qstr($id) . ' and applied_to_database = ' . $this->db->qstr('n') . ' order by sequence');
        
        if ($result === false)
            throw new RuntimeException($this->db->ErrorMsg());
        
        while (!$result->EOF) {
            $column = $result->fields;
            $type = $physical[strtolower((string) $column['col_name'])] ?? null;
            if ($column['is_deleted'] === 'y' && $type !== null)
                $column['type'] = array('I' => 'integer', 'F' => 'float', 'D' => 'date', 'T' => 'datetime',
                    'X' => 'textarea', 'C' => 'string')[$type];
            $schema .= $this->get_xml_schema_tag($column);
            $result->MoveNext();
        }
        
		$schema .= "<index name=\"".CAMILA_TABLE_WORKP.$id."_uuid\"><col>uuid</col></index>";
        $schema .= "</table>\n";
        $schema .= "</schema>\n";
		
		//echo $schema;
        
        $table = CAMILA_TABLE_WORKP . $id;
        $temp = 'temp_' . $table;
        $keep = !$rebuild && $colsApplied > 0;

        // SQLite and GrugletDB cannot change the type of a column. Only then, or to give a table
        // a column of the system it lacks, is it written again: otherwise the new columns are
        // added to it, and its rows stay where they are.
        $add = $copy = false;
        if ($keep && $this->uses_sqlite_sql()) {
            // A temporary table that still has rows is left by an update that failed,
            // and may be the only copy of the rows of the sheet: it is not dropped.
            $this->stop_if_rows_left_in($temp);
            $copy = $this->needs_new_table($id, $physical);
            $add = !$copy;
        }

        $filename = CAMILA_TMP_DIR . '/' . $table . '.xml';
        if ($add) {
            $this->add_columns($id, $physical);
            $result = array('result' => 0, 'sql' => '', 'statements' => '');
        } else {
            $f = fopen($filename, 'w');
            fwrite($f, $schema);
            fclose($f);

            // on the other databases the table is altered: nothing is kept aside
            if ($keep && !$this->uses_sqlite_sql())
                $this->empty_to_null($id, $physical);

            if ($copy) {
                // stopped halfway, the rows would be left in the temporary table
                set_time_limit(0);
                $this->empty_to_null($id, $physical);
                $this->execute('DROP TABLE IF EXISTS ' . $temp);
                if ($this->db->databaseType === 'grugletdb') {
                    // a large table cannot be copied in one statement: it is renamed, which
                    // copies nothing, and its index goes with it
                    $this->execute("alter table $table rename to $temp");
                    $this->execute("DROP INDEX IF EXISTS {$table}_uuid");
                } else
                    $this->execute("create table $temp as select * from $table");
            } elseif ($rebuild && $this->db->databaseType === 'grugletdb')
                $this->drop_table($table);

            $result = create_table($filename, '', $this->db, ($keep && !$this->uses_sqlite_sql()) ? false : true);
            unlink($filename);
        }
        
        // The library says "failed" for an index that is there already too, when it alters a table:
        // then the table itself says whether the definition got there.
        $this->schema_failure = '';
        if ($result['result'] == 2 || $this->table_matches($id)) {
            $record                        = Array();
            $record['applied_to_database'] = 'y';
            $updateSQL                     = $this->db->AutoExecute(CAMILA_TABLE_WORKC, $record, 'UPDATE', 'wt_id=' . $this->db->qstr($id));
            if (!$updateSQL)
                throw new RuntimeException($this->db->ErrorMsg());
        } else
            $this->schema_failure = $filename . ' - KO - ' . $result['sql'] . ' - ' . $result['statements'];
        
        
        if ($copy) {
            $sql    = 'pragma table_info (temp_' . CAMILA_TABLE_WORKP . $id . ')';
            $result = $this->db->Execute($sql);
            if ($result === false)
                throw new RuntimeException($this->db->ErrorMsg());
            $cols = '';
            while (!$result->EOF) {
                $cols .= ',' . $result->fields['name'];
                $result->MoveNext();
            }
            
            $cols = substr($cols, 1);
            
            foreach ($this->row_blocks($temp) as $block)
                $this->execute("insert into $table($cols) select $cols from $temp where $block");
            $this->drop_table($temp);
        }
        //}
        
        $success3 = $this->create_script_from_template($id);
        
        // The scripts of the others too, since they may look this one up. Not of one never applied,
        // which would show in the menu, and without the columns not applied yet.
        if ($this->create_other_scripts) {
            $tables = array_map('strtolower', (array) $this->db->MetaTables('TABLES'));
            $others = $this->definition_rows('select id, tablename from ' . CAMILA_TABLE_WORKT . ' where id<>' . $this->db->qstr($id));
            $this->scripts_of_applied_columns_only = true;
            try {
                foreach ($others as $other) {
                    if (in_array(strtolower((string) $other['tablename']), $tables, true))
                        $this->create_script_from_template($other['id']);
                }
            } finally {
                $this->scripts_of_applied_columns_only = false;
            }
        }

        $record                = Array();
        $record['short_title'] = $resultTable->fields['short_title'];
        $record['full_title']  = $resultTable->fields['full_title'];
        
        $updateSQL = $this->db->AutoExecute(CAMILA_TABLE_PLANG, $record, 'UPDATE', 'page_url=' . $this->db->qstr($resultTable->fields['scriptname']) . ' and lang=' . $this->db->qstr($_CAMILA['lang'] ?? ''));
        
        if (!$updateSQL) {
            $this->camila_information_text($this->camila_get_translation('camila.worktable.db.error'));
        }
        
        $this->db->SetFetchMode($currMode);
        return $colsApplied > 0;
    }

    function configure_table($id, $rebuild = false, $returl = '')
    {
        
        global $_CAMILA;
        
        if ($this->interactive) {
            $this->db = $_CAMILA['db'];
        }
		
		$currMode = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
        
        if (($_REQUEST['camila_phpform_sent'] ?? 0) == 1 && !isset($_REQUEST['camila_worktable_op'])) {
            $record                = Array();
            $record['order_field'] = $_REQUEST['camila_order_field'];
            $record['order_dir']   = $_REQUEST['camila_order_dir'];
            $record['canupdate']   = $_REQUEST['camila_canupdate'];
            $record['caninsert']   = $_REQUEST['camila_caninsert'];
            $record['candelete']   = $_REQUEST['camila_candelete'];
            if ($_REQUEST['camila_short_title'] != '')
                $record['short_title'] = camila_worktable_unique_title($this->db, $_REQUEST['camila_short_title'], $id);
            if ($_REQUEST['camila_full_title'] != '')
                $record['full_title'] = $_REQUEST['camila_full_title'];
            
            $updateSQL = $this->db->AutoExecute(CAMILA_TABLE_WORKT, $record, 'UPDATE', 'id=' . $this->db->qstr($id));
            if (!$updateSQL) {
                camila_information_text(camila_get_translation('camila.worktable.db.error'));
            }
        }
        
        $colsApplied = 0;
        try {
            $colsApplied = $this->apply($id, $rebuild) ? 1 : 0;
        } catch (CamilaWorktableConflict $e) {
            camila_error_page($this->camila_get_translation('camila.worktable.invalidvalues') . ' '
                . $e->details['label'] . ' (' . $e->details['invalidRows'] . ')');
            return;
        } catch (DomainException $e) {
            camila_error_page($e->getMessage());
            return;
        } catch (RuntimeException $e) {
            camila_error_page($this->camila_get_translation('camila.sqlerror') . ' ' . $e->getMessage());
            return;
        }
        echo $this->schema_failure;
		$this->camila_delete_files(CAMILA_TMP_DIR);
		
        if ($this->interactive) {
			$myText = new CHAW_text('');
			$_CAMILA['page']->add_text($myText);
			
            $myText = new CHAW_text(camila_get_translation('camila.wizard.configurationapplied'));
			$myText->set_br(2);
            $_CAMILA['page']->add_text($myText);
            
            if ($returl != '')
                $form3 = new phpform('camila', $returl, HAW_METHOD_GET);
            elseif ($colsApplied > 0)
                $form3 = new phpform('camila', 'cf_worktable_admin.php', HAW_METHOD_GET);
            else
                $form3 = new phpform('camila', 'cf_worktable_wizard_step4.php', HAW_METHOD_GET);
            
            $form3->submitbutton = camila_get_translation('camila.wizard.next');
            $form3->drawrules    = false;
            new form_hidden($form3, 'custom', $id);
            
            $form3->process();
            $form3->draw();
        }
		
		$this->db->SetFetchMode($currMode);
        
    }
    
    function create_script_from_template($id)
    {
        $script = '';
        
        global $_CAMILA;
        
		$currMode = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
		
        $this->menuitems_script = '';
        $this->formulas         = 'Array(';
        $this->queries          = 'Array(';

        $resultTable = $this->db->Execute('select * from ' . CAMILA_TABLE_WORKT . ' where id=' . $this->db->qstr($id));
		
        if ($resultTable === false)
            camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
        
        $applied = $this->scripts_of_applied_columns_only
            ? ' and (applied_to_database is null or applied_to_database<>' . $this->db->qstr('n') . ')' : '';
        $result = $this->db->Execute('select * from ' . CAMILA_TABLE_WORKC . ' where (wt_id=' . $this->db->qstr($id) . ' and is_deleted<>' . $this->db->qstr('y') . $applied . ') order by sequence');
        if ($result === false)
            camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());

        $t = new MiniTemplator;
        $t->readTemplateFromFile(CAMILA_DIR . 'templates/worktable.inc.php');
		
		$t->setVariable('wt_short_title', $this->escape($resultTable->fields['short_title']));
		$t->setVariable('wt_full_title', $this->escape($resultTable->fields['full_title']));
        
        $report_fields = 'id,';

		$visibility_script = "\$camila_vg=[];\n\$camila_vp=[];\n";
		$access_script = "\$camila_access_c=[];\$camila_access_r=[];\$camila_access_u=[];\$camila_access_d=[];";
		$hierarchy_script = "if (!isset(\$camila_parent_id_query)) \$camila_parent_id_query=[];\nif (!isset(\$camila_child_worktable_name)) \$camila_child_worktable_name=[];\n";

        if (CAMILA_WORKTABLE_SPECIAL_ICON_ENABLED)
            $report_fields .= 'cf_bool_is_special,';
        
        if (CAMILA_WORKTABLE_SELECTED_ICON_ENABLED)
            $report_fields .= 'cf_bool_is_selected,';
        
        $default_fields = 'cf_bool_is_special,cf_bool_is_selected,';
        $mapping        = $this->camila_get_translation('camila.worktable.sysfields.mapping') . '#';
        $mappingAbbrev  = $this->camila_get_translation('camila.worktable.sysfields.mapping') . '#';
        $order_field    = $resultTable->fields['order_field'];
        $order_dir      = $resultTable->fields['order_dir'];
        $canupdate      = $resultTable->fields['canupdate'] == 'y' ? 'true' : 'false';
        $caninsert      = $resultTable->fields['caninsert'] == 'y' ? 'true' : 'false';
        $candelete      = $resultTable->fields['candelete'] == 'y' ? 'true' : 'false';
		$forceReadonly = ($canupdate == 'false') ? true : false;
        $rcount         = 0;
        $vcount         = 0;
        $fcount         = 0;
        $qcount         = 0;
		$groupvisibilityfield = '';
		$personalvisibilityfield = 'created_by';
		$recordReadOnlyIfNotNullFields = [];

		$access_script .= "\n\$camila_access_c[$id]=(\$_CAMILA['adm_user_group'] == CAMILA_ADM_USER_GROUP) ? true : ".($caninsert == 'true' ? 'true' : 'false').";";
		$access_script .= "\n\$camila_access_r[$id]=true;";
		$access_script .= "\n\$camila_access_u[$id]=(\$_CAMILA['adm_user_group'] == CAMILA_ADM_USER_GROUP) ? true : ".($canupdate == 'true' ? 'true' : 'false').";";
		$access_script .= "\n\$camila_access_d[$id]=(\$_CAMILA['adm_user_group'] == CAMILA_ADM_USER_GROUP) ? true : ".($candelete == 'true' ? 'true' : 'false').";";

        while (!$result->EOF) {
            if ($vcount > 0)
                $default_fields .= ',';

            if ($rcount > 0) {
                $report_fields .= ',';
                $mapping .= '#';
                $mappingAbbrev .= '#';
            } else {
                if ($order_field == '')
                    $order_field = $result->fields['col_name'];
            }

            if ($result->fields['type'] != 'formula' && $result->fields['type'] != 'query')
                $report_fields .= $result->fields['col_name'];
            else if ($result->fields['type'] == 'query') {
                $report_fields .= $result->fields['col_name'] . ' as cf_query_' . $result->fields['col_name'];
                if ($qcount > 0)
                    $this->queries .= ',';
   
                $this->queries .= '\'' . 'cf_query_' . $result->fields['col_name'] . '\'=>\'' . $result->fields['field_options'] . '\'';
                $qcount++;
                
            } else {
                $report_fields .= $result->fields['col_name'] . ' as cf_formula_' . $result->fields['col_name'];
                if ($fcount > 0)
                    $this->formulas .= ',';
                
                $this->formulas .= '\'' . 'cf_formula_' . $result->fields['col_name'] . '\'=>\'' . $result->fields['field_options'] . '\'';
                $fcount++;                
            }

            if ($result->fields['visible'] == 'y') {
                
                if ($result->fields['type'] != 'formula' && $result->fields['type'] != 'query')
                    $default_fields .= $result->fields['col_name'];
                else if ($result->fields['type'] == 'query')
                    $default_fields .= $result->fields['col_name'] . ' as cf_query_' . $result->fields['col_name'];
                else
                    $default_fields .= $result->fields['col_name'] . ' as cf_formula_' . $result->fields['col_name'];
                
                $vcount++;
            }
            
            if ($result->fields['type'] != 'formula' && $result->fields['type'] != 'query') {
                $mappingAbbrev .= $result->fields['col_name'] . '=' . $this->escape($result->fields['name_abbrev']);
                $mapping .= $result->fields['col_name'] . '=' . $this->escape($result->fields['name']);
            } else if ($result->fields['type'] == 'query') {
                $mappingAbbrev .= 'cf_query_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name_abbrev']);
                $mappingAbbrev .= '#' . $result->fields['col_name'] . ' as cf_query_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name_abbrev']);
                
                $mapping .= 'cf_formula_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name']);
                $mapping .= '#' . $result->fields['col_name'] . 'as cf_query_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name']);
                
            } else {
                $mappingAbbrev .= 'cf_formula_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name_abbrev']);
                $mappingAbbrev .= '#' . $result->fields['col_name'] . ' as cf_formula_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name_abbrev']);
                
                $mapping .= 'cf_formula_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name']);
                $mapping .= '#' . $result->fields['col_name'] . 'as cf_formula_' . $result->fields['col_name'] . '=' . $this->escape($result->fields['name']);
            }
			
			if ($result->fields['type'] == 'lookup') {

			}
            
            $rcount++;
            $t->setVariable('form_element', $this->get_form_element($result->fields, CAMILA_TABLE_WORKP . $id, $forceReadonly,$t,$hierarchy_script));

			if (stripos($result->fields['field_options'] ?? '', $this->camila_get_translation('camila.worktable.field.groupvisibilityfield')) !== false) {
				$groupvisibilityfield = $result->fields['col_name'];
				$visibility_script .= "\$camila_vg['".$id."']='".$groupvisibilityfield."';\n";
			}

			/*if (stripos(strtolower($result->fields['field_options'] ?? ''), $this->camila_get_translation('camila.worktable.field.groupvisibilityfield')) !== false) {
				$groupvisibilityfield = $result->fields['col_name'];
			}*/
			
			if (stripos(strtolower($result->fields['field_options'] ?? ''), $this->camila_get_translation('camila.worktable.field.recordreadonlifnotnullfields')) !== false) {
				$recordReadOnlyIfNotNullFields[] = $result->fields['col_name'];
			}

            $t->addBlock('element');
            
            $result->MoveNext();
        }
		
		//handling lookups
		$resultL = $this->db->Execute('select wt_id,col_name,field_options from ' . CAMILA_TABLE_WORKC . ' where (type=' . $this->db->qstr('lookup') . ' and is_deleted<>' . $this->db->qstr('y') . ')');
		if ($resultL === false)
			camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());

		$wtIds = [];
		$wtCols = [];
		$wtcCols = [];
		$hasParent = false;

		while (!$resultL->EOF) {
			$wtName = trim(strpos($s = $resultL->fields['field_options'], '(') !== false ? substr($s, 0, strpos($s, '(')) : $s);
			if ($resultTable->fields['id'] == $resultL->fields['wt_id']) {
				$hasParent = true;
			}
			
			if ($resultTable->fields['short_title'] == $wtName) {
				$wtIds[] = $resultL->fields['wt_id'];
				$c = trim(substr($resultL->fields['field_options'], strpos($resultL->fields['field_options'], '(') + 1, strpos($resultL->fields['field_options'], ')') - strpos($resultL->fields['field_options'], '(') - 1));
				$resultC = $this->db->Execute('select col_name from ' . CAMILA_TABLE_WORKC . ' where (LOWER(name)=' . $this->db->qstr(strtolower($c)) . ' and wt_id=' . $this->db->qstr($resultTable->fields['id']) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
                if ($resultC === false)
                    camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
                else
                    $wtCols[$resultL->fields['wt_id']] = $resultC->fields['col_name'];
				$wtcCols[$resultL->fields['wt_id']] = $resultL->fields['col_name'];
			}
			$resultL->MoveNext();
		}
		

		if (!empty($wtIds)) {
			$tables = "";
			$parentButtons = '';

			$t->setVariable('is_parent', 'true');
			$ids = implode(',', array_fill(0, count($wtIds), '?'));
			$resultL2 = $this->db->Execute('select id,short_title from ' . CAMILA_TABLE_WORKT . ' where id IN (' . $ids . ')', $wtIds);
			if ($resultL2 === false)
				camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
			
			while (!$resultL2->EOF) {
				
				$html = "<div class='pt-5'></div>";
				$parentButtons .= "\$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, \"".$html."\"));";
				
				$resultF = $this->db->Execute('select col_name,name_abbrev from ' . CAMILA_TABLE_WORKC . ' where (wt_id=' . $this->db->qstr($resultL2->fields['id']) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
				if ($resultF === false)
					camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());

				$fieldNames = [];
				$cMapping = '';
				while (!$resultF->EOF) {
					if ($resultF->fields['col_name'] != $wtcCols[$resultL2->fields['id']]) {
						$fieldNames[] = $resultF->fields['col_name'];
						$cMapping .= $resultF->fields['col_name']. '=' . $resultF->fields['name_abbrev'] . '#';
					}
					$resultF->MoveNext();
				}

				$stmt = "select id,".implode(', ', $fieldNames)." from ".CAMILA_TABLE_WORKP.$resultL2->fields['id'];
				$tables="\$dbtable = new dbtable('".$stmt."',\$filter,'','','','".$resultL2->fields['short_title']."','".$resultL2->fields['id']."');";
				$tables.="\$dbtable->mapping='".addslashes($cMapping)."';";
				$tables.="\$dbtable->lookupChildColumn='".$wtcCols[$resultL2->fields['id']]."';";
				$tables.="\$dbtable->lookupParentColumn='". $wtCols[$resultL2->fields['id']] ."';";
				$tables.="\$dbtable->lookupParentId=\$form->fields['id']->value;";
				$tables.="\$dbtable->lookupParentTable='".CAMILA_TABLE_WORKP . $id ."';";
				
				$pSqlId = 'SELECT '. $wtCols[$resultL2->fields['id']] .' FROM ' .CAMILA_TABLE_WORKP . $id . ' WHERE ' . $wtCols[$resultL2->fields['id']] . ' = ';
				$hierarchy_script .= "if (!isset(\$camila_parent_id_query['".$resultL2->fields['id']."']))\$camila_parent_id_query['".$resultL2->fields['id']."']='".$pSqlId."';\n";
				//$hierarchy_script .= "\$camila_child_worktable_name['".$resultL2->fields['id']."']='".$resultL2->fields['short_title']."';\n";
				
				
				
				$tables.="\$dbtable->process();";
				$tables.="\$dbtable->draw();";
				
				$parentButtons .= $tables;

				$html = "<div class='buttons pt-5'>";
				$parentButtons .= "\$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, \"".$html."\"));";

				$u = 'cf_worktable'.$resultL2->fields['id'].'.php?camila_update=new';
				$l = camila_get_translation('camila.report.insertnew');
				$f = $wtCols[$resultL2->fields['id']];
				$html1="<a href='$u";
				$html2="' class='button is-info is-primary is-small'>$l</a>";
				$parentButtons .= "\$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, \"".$html1."\".'&pt=".$resultTable->fields['id']."&cf=".$wtcCols[$resultL2->fields['id']]."&pf='.urlencode('".$wtCols[$resultL2->fields['id']]."').'&pid='.\$form->fields['id']->value.\"".$html2."\"));";
				
				$html = '</div>';
				$parentButtons .= "\$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, \"".$html."\"));";
				
				$resultL2->MoveNext();
			}
			$t->setVariable('form_parent_buttons_script', $parentButtons);
		} else {
			$t->setVariable('is_parent', 'false');
		}
		
		if ($hasParent) {
			$t->setVariable('has_parent', 'true');
		} else {
			$t->setVariable('has_parent', 'false');
		}
		

		if (!empty($recordReadOnlyIfNotNullFields)) {
			$formString = '$form->recordReadOnlyIfNotNullFields = Array('. "'" . implode("', '", $recordReadOnlyIfNotNullFields) . "');";
			$t->setVariable('form_readonly_record_script', $formString);
			
			$reportString = '$report->recordReadOnlyIfNotNullFields = Array('. "'" . implode("', '", $recordReadOnlyIfNotNullFields) . "');";
			$t->setVariable('report_readonly_record_script', $reportString);
		}
			
			$reportFunctionsScript = '';
			$formValidationScript = '';
			$pDir = CAMILA_APP_PATH . '/plugins/';
			$pdh  = opendir($pDir);
			while (false !== ($dir = readdir($pdh))) {
				$tDir = $pDir. $dir . '/worktable/';
				if ($dir != '.' && $dir != '..' && is_dir($tDir)) {
					$dh2  = opendir($tDir);
					while (false !== ($filename = readdir($dh2))) {
						if  ($filename == 'report.functions.inc.php')
						{
							$scriptPath = $tDir . '/' . $filename;
							$reportFunctionsScript .= file_get_contents($scriptPath) . "\n";
						}
						if  ($filename == 'dbform.validations.inc.php')
						{
							$scriptPath = $tDir . '/' . $filename;
							$formValidationScript .= file_get_contents($scriptPath) . "\n";
						}
					}
				}
			}
			
			if ($reportFunctionsScript != '')
				$t->setVariable('report_functions_script', $reportFunctionsScript);
			
			if ($formValidationScript != '')
				$t->setVariable('form_validation_script', $formValidationScript);


        $report_fields .= ',created,created_by,created_by_surname,created_by_name,last_upd,last_upd_by,last_upd_by_surname,last_upd_by_name,mod_num';
		if (defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true) {
			$report_fields .= ', uuid';
		}

        foreach ($this->requires as $value) {
            $t->setVariable('form_require', $value);
            $t->addBlock('require');
        }

        $result = $this->db->Execute('select distinct autosuggest_wt_name from ' . CAMILA_TABLE_WORKC . ' where (wt_id=' . $this->db->qstr($id) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
        if ($result === false)
            camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
        
        while (!$result->EOF) {
            
            $tablename = $result->fields['autosuggest_wt_name'];
            
            if ($tablename != '') {
                $result2 = $this->db->Execute('select id, tablename from ' . CAMILA_TABLE_WORKT . ' where short_title=' . $this->db->qstr($tablename));
                if ($result2 === false)
                    camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());

                $extid    = $result2->fields['id'] ?? null;
				//echo 'select id, tablename from ' . CAMILA_TABLE_WORKT . ' where short_title=' . $this->db->qstr($tablename).$extid;
                $table    = $result2->fields['tablename'] ?? null;
                $exttable = false;

                if (substr($tablename, 0, 1) == '[') {
                    $exttable = true;
                    $table    = substr($tablename, 1, -1);
					//2017 PostgreSQL
					$extid = '-1';
                }

                $result2 = $this->db->Execute('select sequence,col_name,autosuggest_wt_colname,field_options from ' . CAMILA_TABLE_WORKC . ' where (autosuggest_wt_name=' . $this->db->qstr($tablename) . ' and wt_id=' . $this->db->qstr($id) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
                if ($result2 === false)
                    camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
                
                while (!$result2->EOF) {
                    
                    $field       = $result2->fields['col_name'];
                    $sequence    = $result2->fields['sequence'];
                    $suggcolname = $result2->fields['autosuggest_wt_colname'];
					//2017
					$fieldOptions = $result2->fields['field_options'];

                    //search for col_names
                    $result3 = $this->db->Execute('select col_name from ' . CAMILA_TABLE_WORKC . ' where (name=' . $this->db->qstr((string) $suggcolname) . ' and wt_id=' . $this->db->qstr((string) $extid) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
                    if ($result3 === false)
                        camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
                    
                    $col_name = $result3->fields['col_name'] ?? null;
                    
                    if ($exttable)
                        $col_name = $suggcolname;
                    
                    $suggfield  = $col_name;
                    $infofields = '';
                    $destfields = '';
                    
                    $query1 = 'select col_name, autosuggest_wt_colname from ' . CAMILA_TABLE_WORKC . ' where (autosuggest_wt_name=' . $this->db->qstr($tablename) . ' and autosuggest_wt_colname <>' . $this->db->qstr((string) $suggcolname) . ' and wt_id=' . $this->db->qstr($id) . ' and is_deleted<>' . $this->db->qstr('y') . ' and sequence >= ' . $sequence . ' ) order by sequence';
                    $query2 = 'select col_name, autosuggest_wt_colname from ' . CAMILA_TABLE_WORKC . ' where (autosuggest_wt_name=' . $this->db->qstr($tablename) . ' and autosuggest_wt_colname <>' . $this->db->qstr((string) $suggcolname) . ' and wt_id=' . $this->db->qstr($id) . ' and is_deleted<>' . $this->db->qstr('y') . ' and sequence < ' . $sequence . ' ) order by sequence';
                    
                    $result4 = $this->db->Execute($query1);
                    if ($result4 === false)
                        camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
                    
                    while (!$result4->EOF) {                        
                        $suggcolname = $result4->fields['autosuggest_wt_colname'];
                        $result3     = $this->db->Execute('select col_name from ' . CAMILA_TABLE_WORKC . ' where (name=' . $this->db->qstr((string) $suggcolname) . ' and wt_id=' . $this->db->qstr((string) $extid) . ' and (is_deleted<>' . $this->db->qstr('y') . ' or is_deleted is null))');
                        if ($result3 === false)
                            camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
                        
                        $col_name      = $result3->fields['col_name'] ?? null;
                        $dest_col_name = $result4->fields['col_name'];
                        
                        if ($dest_col_name != '')
                            $destfields .= ',' . $dest_col_name;

                        if ($col_name != '')
                            $infofields .= ',' . $col_name;

                        if ($exttable)
                            $infofields .= ',' . $suggcolname;

                        $result4->MoveNext();
                    }
                    
                    $result4 = $this->db->Execute($query2);
                    if ($result4 === false)
                        camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
                    
                    while (!$result4->EOF) {
                        
                        $suggcolname = $result4->fields['autosuggest_wt_colname'];
                        $result3     = $this->db->Execute('select col_name from ' . CAMILA_TABLE_WORKC . ' where (name=' . $this->db->qstr((string) $suggcolname) . ' and wt_id=' . $this->db->qstr((string) $extid) . ' and (is_deleted<>' . $this->db->qstr('y') . ' or is_deleted is null))');
                        if ($result3 === false)
                            camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
                        
                        $col_name      = $result3->fields['col_name'] ?? null;
                        $dest_col_name = $result4->fields['col_name'];
                        
                        if ($dest_col_name != '')
                            $destfields .= ',' . $dest_col_name;
                        
                        if ($col_name != '')
                            $infofields .= ',' . $col_name;
                        
                        if ($exttable)
                            $infofields .= ',' . $suggcolname;
                        
                        $result4->MoveNext();
                    }
					//2017
					if (stripos(strtolower($fieldOptions), $this->camila_get_translation('camila.worktable.field.hideautosuggest')) !== false) {
						
					}
					else
					{
						$script .= "if (isset(\$form->fields['$field']))\n";
						$script .= "{\n";
						$script .= "\$form->fields['$field']->autosuggest_table = '" . $table . "';\n";
						$script .= "\$form->fields['$field']->autosuggest_field = '" . $suggfield . "';\n";
						$script .= "\$form->fields['$field']->autosuggest_idfield = '" . 'id' . "';\n";
						$script .= "\$form->fields['$field']->autosuggest_infofields = '" . substr($infofields, 1) . "';\n";
						$script .= "\$form->fields['$field']->autosuggest_pickfields = '" . substr($infofields, 1) . "';\n";
						$script .= "\$form->fields['$field']->autosuggest_destfields = '" . substr($destfields, 1) . "';\n";
						$script .= "}\n";
					}
                    
                    $result2->MoveNext();
                }
                
            }
            
            $result->MoveNext();
        }
        
        $this->formulas .= ');';
        $this->queries .= ');';
        
        $t->setVariable('menuitems_script', $this->menuitems_script);
        $t->setVariable('formulas', $this->formulas);
        $t->setVariable('queries', $this->queries);
        $t->setVariable('autosuggest_script', $script);
        $t->setVariable('table', CAMILA_TABLE_WORKP . $id);
		$t->setVariable('table_prefix', CAMILA_TABLE_WORKP);
        $t->setVariable('report_fields', $report_fields);
        $t->setVariable('default_fields', $default_fields);
        $t->setVariable('mapping', $mapping);
        $t->setVariable('mapping_abbrev', $mappingAbbrev);
        $t->setVariable('order_field', $order_field);
        $t->setVariable('order_dir', $order_dir);
        $t->setVariable('canupdate', $canupdate);
        $t->setVariable('caninsert', $caninsert);
        $t->setVariable('candelete', $candelete);

		$t->setVariable('group_visibility_field', $groupvisibilityfield);
		$t->setVariable('personal_visibility_field', $personalvisibilityfield);

        $t->generateOutputToString($output);
        //$t->generateOutputToFile(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $id . '.inc.php');
        
        //$trans = new Latin1UTF8();
        
        $fh = fopen(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $id . '.inc.php', 'wb');
        //fix me... fixUtf8?
		fwrite($fh, \ForceUTF8\Encoding::toUTF8($output));
        //fclose($fh);
		
		$t2 = new MiniTemplator;
        $t2->readTemplateFromFile(CAMILA_DIR . 'templates/visibility.inc.php');
		$t2->setVariable('visibility_script', $visibility_script);
		$output2 = '';
		$t2->generateOutputToString($output2);
        $fh = fopen(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $id . '.visibility.inc.php', 'wb');
		fwrite($fh, \ForceUTF8\Encoding::toUTF8($output2));

		$t3 = new MiniTemplator;
        $t3->readTemplateFromFile(CAMILA_DIR . 'templates/hierarchy.inc.php');
		$t3->setVariable('hierarchy_script', $hierarchy_script);
		$output3 = '';
		$t3->generateOutputToString($output3);
        $fh = fopen(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $id . '.hierarchy.inc.php', 'wb');
		fwrite($fh, \ForceUTF8\Encoding::toUTF8($output3));
		
		$t4 = new MiniTemplator;
        $t4->readTemplateFromFile(CAMILA_DIR . 'templates/access.inc.php');
		$t4->setVariable('access_script', $access_script);
		$output4 = '';
		$t4->generateOutputToString($output4);
        $fh = fopen(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $id . '.access.inc.php', 'wb');
		fwrite($fh, \ForceUTF8\Encoding::toUTF8($output4));

		if (function_exists('opcache_reset'))
			opcache_reset();
        
        $record            = Array();
        $record['visible'] = 'yes';
        $record['active']  = 'yes';
        // also here, so that installing from a spreadsheet and rebuilding apply the filter
        $record['level']   = camila_worktable_page_level($resultTable->fields['filter']);
        
        $success3  = true;
        $updateSQL = $this->db->AutoExecute(CAMILA_TABLE_PAGES, $record, 'UPDATE', 'url=' . $this->db->qstr($resultTable->fields['scriptname']));
        if (!$updateSQL) {
			if (function_exists('camila_information_text'))
				camila_information_text(camila_get_translation('camila.worktable.db.error'));
			else
				echo($this->camila_get_translation('camila.worktable.db.error'));
            $success3 = false;
        }
        
		$this->db->SetFetchMode($currMode);
        return $success3;
    }
    
    
    /* The type of the database column of a field type, as the XML schema writes it. */
    function schema_type($fieldType)
    {
        switch ($fieldType) {
            case 'integer':
            case 'integer-listofvalues':
            case 'autoincrement':
                return 'I';
            case 'date':
                return 'D';
            case 'datetime':
                return 'T';
            case 'textarea':
            case 'html-textarea':
                return 'X';
            case 'float':
                return 'F';
            default:
                return 'C';
        }
    }

    function get_xml_schema_tag($rs)
    {
        
        $tag = "<field name=\"" . $rs['col_name'] . "\"";
        
        $type = $this->schema_type($rs['type']);
        $tag .= " type=\"$type\"" . ($type == 'C' ? " size=\"" . $this->column_size['C'] . "\"" : '') . '>';
        
        $tag .= "</field>\n";
        
        return $tag;
        
    }
    
    
    function get_form_element($rs,$table,$forceReadonly, $t, &$hierarchy_script)
    {
        //new form_static_listbox($form2, 'sheet', camila_get_translation('camila.worktable.xls.sheetnum'), $sheet_list);
        $required   = $rs['required'] == 'y' ? 'true' : 'false';
        $field      = $rs['col_name'];
        $name       = $this->escape($rs['name']);
        $size       = $rs['size'];
        $maxlength  = $rs['maxlength'];
        $options    = $this->escape($rs['listbox_options']);
        $validation = '';
        $forcecase  = $rs['force_case'];
        $unique     = $rs['must_be_unique'];
		$help		= $rs['help'];
		$visible	= $rs['visible'];
		$fOptions	= $rs['field_options'];

        if ($forcecase == 'upper')
            $validation = 'uppercase';
        
        if ($forcecase == 'lower')
            $validation = 'lowercase';
   
        if ($unique == 'y') {
            if ($validation != '')
                $validation .= ',';
            $validation .= 'unique';
        }
        
        if ($size == '')
            $size = $this->default_size[$rs['type']] ?? null;
		
		if ($size == '')
            $size = $this->default_size['string'];
		
		$visibleCheckStart = '';
		$visibleCheckEnd = '';

		if ($visible == 'n') {
			$visibleCheckStart = "if (\$_CAMILA['adm_user_group'] == CAMILA_ADM_USER_GROUP) {\n";
			$visibleCheckEnd = "};";
		}
        
        switch ($rs['type']) {
            case 'autoincrement':
                //$this->add_require('integer');
                $script = "new form_integer(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
                $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->defaultvalue = worktable_get_next_autoincrement_value('" . CAMILA_TABLE_WORKP . $rs['wt_id'] . "','$field');";
                
                break;
            
            case 'integer':
                //$this->add_require('integer');
                $script = "new form_integer(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
                break;
			
			case 'float':
                //$this->add_require('decimal');
                $script = "new form_decimal(\$form, '$field', '$name', $required, 5, 2, '$validation');";
                break;
            
            case 'date':
                //$this->add_require('date');
                $script = "new form_date(\$form, '$field', '$name', $required, '$validation');";
                //$this->menuitems_script .= "\$jarr=Array();\n";
                //$this->menuitems_script .= "\$jarr['url'] = \"javascript:camila_inline_update_selected('" . $field . "','')\";\n";
                //$this->menuitems_script .= "\$jarr['visible'] = 'yes';\n";
                //$this->menuitems_script .= "\$jarr['short_title'] = 'MODIFICA " . $name . "...';\n";
                //$this->menuitems_script .= "\$jarr['parent'] = 'index.php';\n";
                //$this->menuitems_script .= "\$report->menuitems[]=\$jarr;\n";
                break;
            
            case 'datetime':
                //$this->add_require('datetime');
                $script = "new form_datetime(\$form, '$field', '$name', $required, '$validation');";
                $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->hslots = 60;";
                break;
            
            case 'string-listofvalues':
            case 'integer-listofvalues':
				global $_CAMILA;
				$script = "\$options='".$options."';";
				if (stripos($options, 'select ') === 0) {				
					$script.= "\$camilaWT  = new CamilaWorkTable();
					\$camilaWT->db = \$_CAMILA['db'];
					\$options = str_replace('\${".camila_get_translation('camila.worktable.field.default.parentid')."}', worktable_get_parentid(\$wt_id,\$lookupParentColumn, \$lookupParentTable, \$lookupChildColumn), \$options);					
					\$result = \$camilaWT->startExecuteQuery(\$options);
					\$vals = [];
					while (!\$result->EOF) {
						\$vals[] =	\$result->fields[0];
						\$result->MoveNext();
					}
					\$result = \$camilaWT->endExecuteQuery(\$options);
					\$options = implode(',', \$vals);";
				}			
                $script .= "new form_static_listbox(\$form, '$field', '$name', \$options, $required, '$validation');";                
                break;
            
            case 'phonenumber';
                $script = "new form_phonenumber(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
                break;
            
            case 'textarea';
				$script = $visibleCheckStart;
                $script .= "new form_textarea(\$form, '$field', '$name', $required, 10, 80, $maxlength, '$validation');";
				$script .= $visibleCheckEnd;
                break;
			
			case 'html-textarea';				
				//$this->add_require('tinymce_textarea');
				//$toolbar = "menubar:false, plugins: 'code link image table preview',toolbar: 'undo redo | styleselect | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link unlink | image | table | preview | code'";
                //$script = "new form_tinymce_textarea(\$form, '$field', '$name', $required, \"selector: 'textarea[name=$table"."_"."$field]', $toolbar\", 10, 80, $maxlength, '$validation');";
                //FIX ME: Replacement for tinymce needed!
				$script = "new form_textarea(\$form, '$field', '$name', $required, 10, 80, $maxlength, '$validation');";
				break;

            case 'hyperlink';
                $script = "new form_weblink(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
                break;
            
            case 'formula';
                $script = "new form_textbox(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
                break;
            
            case 'query';
                $script = "new form_textbox(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
                break;
			
			case 'lookup';
                $script = "new form_textbox(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
				
				$pSqlId = '';

				$wtName = trim(strpos($s = $fOptions, '(') !== false ? substr($s, 0, strpos($s, '(')) : $s);
				$wcName = trim(substr($fOptions, strpos($fOptions, '(') + 1, strpos($fOptions, ')') - strpos($fOptions, '(') - 1));				
				
				$pTable = $this->db->Execute('select id,tablename from ' . CAMILA_TABLE_WORKT . ' where LOWER(short_title)=' . $this->db->qstr(strtolower($wtName)));
				if ($pTable === false)
					camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
				else {
					$t->setVariable('lookup_parent_table', $pTable->fields['tablename']);

					$pColumn = $this->db->Execute('select col_name from ' . CAMILA_TABLE_WORKC . ' where (LOWER(name)=' . $this->db->qstr(strtolower($wcName)) . ' and wt_id=' . $this->db->qstr($pTable->fields['id']) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
					if ($pColumn === false)
						camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $this->db->ErrorMsg());
					else {
						$t->setVariable('lookup_parent_column', $pColumn->fields['col_name']);
					}
					
					$t->setVariable('lookup_child_column', $field);
				}

				$pSqlId = 'SELECT '. $pColumn->fields['col_name'] . ' FROM ' . $pTable->fields['tablename'] . ' WHERE ' . $pColumn->fields['col_name'] . ' = ';
				
				$hierarchy_script .= "if (!isset(\$camila_parent_id_query['".$rs['wt_id']."'])) \$camila_parent_id_query['".$rs['wt_id']."']='".$pSqlId."';\n";
				
				/**/

				break;
            
            default:
				$script = $visibleCheckStart;
                $script .= "new form_textbox(\$form, '$field', '$name', $required, $size, $maxlength, '$validation');";
                $script .= $visibleCheckEnd;      
        }
        
        
        if ($rs['type'] == 'formula' || $rs['type'] == 'query') {
            $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->updatable = false;";
            
        } else {

        if ($rs['readonly'] == 'y' || $forceReadonly)
                $script .= "\nif (\$_CAMILA['adm_user_group'] != CAMILA_ADM_USER_GROUP && isset(\$form->fields['$field'])) \$form->fields['$field']->updatable = false;";
        }

		if ($help != '') {
			$script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->help = '".$this->escape($help)."';";
		}
    
        if ($rs['default_value'] == $this->camila_get_translation('camila.date.today'))
            $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->defaultvalue = date('Y-m-d');";
        elseif ($rs['default_value'] == $this->camila_get_translation('camila.time.now'))
            $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->defaultvalue = date('Y-m-d H:i:s');";
        elseif ($rs['default_value'] == $this->camila_get_translation('camila.worktable.field.default.lastval')) {
            $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->defaultvalue = worktable_get_last_value_from_file('" . $this->escape($rs['name']) . "');";
            $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->write_value_to_file = worktable_get_safe_temp_filename('" . $this->escape($rs['name']) . "');";
        } elseif ($rs['default_value'] != '')
            $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->defaultvalue = worktable_parse_default_expression('" . $this->escape($rs['default_value']) . "', \$form);";
        
        $script .= "\n";
        
        if (strpos(strtolower($rs['field_options'] ?? ''), $this->camila_get_translation('camila.worktable.field.autofocus')) !== false) {
            $script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->autofocus = true;";
        }
		
		//2017
		if (stripos(strtolower($rs['field_options'] ?? ''), $this->camila_get_translation('camila.worktable.field.groupvisibilityfield')) !== false) {
			$script .= "\nif (isset(\$form->fields['$field'])) \$form->fields['$field']->defaultvalue = \$_CAMILA['user_group'];";
			$script .= "\nif (\$_CAMILA['adm_user_group'] != CAMILA_ADM_USER_GROUP && isset(\$form->fields['$field'])) \$form->fields['$field']->updatable = false;";
		}

		if (stripos(strtolower($rs['field_options'] ?? ''), $this->camila_get_translation('camila.worktable.field.personalvisibilityfield')) !== false) {
			$script .= "\nif (isset(\$form->fields['$field']) && \$_CAMILA['user_visibility_type'] != 'group') \$form->fields['$field']->defaultvalue = \$_CAMILA['user'];";
			$script .= "\nif (\$_CAMILA['adm_user_group'] != CAMILA_ADM_USER_GROUP && \$_CAMILA['user_visibility_type'] != 'group' && isset(\$form->fields['$field'])) \$form->fields['$field']->updatable = false;";
		}

        return $script;        
    }
    
    
    // The columns every data table has, whatever its definition.
    private const SYSTEM_COLUMNS = array('id', 'uuid', 'created', 'created_by', 'created_by_name', 'created_by_surname',
        'created_src', 'last_upd', 'last_upd_by', 'last_upd_by_name', 'last_upd_by_surname', 'last_upd_src', 'grp',
        'mod_num', 'is_deleted', 'cf_bool_is_selected', 'cf_bool_is_special');

    /* Adds a column to a definition, with the properties in $properties by their database names.
       It gets to the table when the definition is applied. Returns its id. */
    public function add_column($id, array $properties): int
    {
        $this->fields = self::SYSTEM_COLUMNS;
        $sequence = 1;
        foreach ($this->definition_rows('select col_name, sequence from ' . CAMILA_TABLE_WORKC . ' where wt_id=' . $this->db->qstr($id)) as $row) {
            $this->fields[] = $row['col_name'];
            $sequence = max($sequence, (int) $row['sequence'] + 1);
        }

        $type = $properties['type'] ?? 'string';
        $name = $properties['name'];
        $record = $properties + array(
            'type' => $type, 'name_abbrev' => $name, 'readonly' => 'n', 'must_be_unique' => 'n', 'visible' => 'y',
            'required' => 'n', 'sequence' => $sequence, 'maxlength' => $this->default_maxlength[$type] ?? null,
            'size' => $this->default_size[$type] ?? null, 'help' => '',
        );
        $record['id'] = $this->db->GenID(CAMILA_APPLICATION_PREFIX . 'worktablecolseq', 10000);
        $record['wt_id'] = $id;
        $record['applied_to_database'] = 'n';
        $record['is_deleted'] = 'n';
        $record['orig_name'] = $name;
        $record['orig_type'] = $type;
        $record['col_name'] = $this->get_field_name($name);
        if (!$this->db->AutoExecute(CAMILA_TABLE_WORKC, $record, 'INSERT'))
            throw new RuntimeException($this->db->ErrorMsg());
        return (int) $record['id'];
    }

    /* The definition of an existing column changed and is to be applied. Not "n", which says the
       column is new: a table whose columns are all new is created again, without rows. */
    public function mark_changed($columnId)
    {
        $this->write(CAMILA_TABLE_WORKC, array('applied_to_database' => 'c'), 'UPDATE', 'id=' . $this->db->qstr($columnId)
            . ' and applied_to_database=' . $this->db->qstr('y'));
    }

    /* Takes a column out of a definition. Its values stay in the table. */
    public function remove_column($columnId)
    {
        $this->write(CAMILA_TABLE_WORKC, array('is_deleted' => 'y'), 'UPDATE', 'id=' . $this->db->qstr($columnId));
        $this->mark_changed($columnId);
    }

    /* The column of the data table => the schema type it has now. Empty without a table. */
    private function physical_types($id): array
    {
        $table = CAMILA_TABLE_WORKP . $id;
        if (!in_array(strtolower($table), array_map('strtolower', (array) $this->db->MetaTables('TABLES')), true))
            return array();
        $types = array();
        foreach ((array) $this->db->MetaColumns($table) as $column) {
            $type = strtoupper($column->type);
            if (str_contains($type, 'INT'))
                $family = 'I';
            elseif (preg_match('/DOUBLE|FLOAT|REAL|DEC|NUM/', $type))
                $family = 'F';
            elseif (preg_match('/DATETIME|TIMESTAMP/', $type))
                $family = 'T';
            elseif (str_contains($type, 'DATE'))
                $family = 'D';
            elseif (preg_match('/TEXT|CLOB/', $type))
                $family = 'X';
            else
                $family = 'C';
            $types[strtolower($column->name)] = $family;
        }
        return $types;
    }

    private function value_fits($value, string $type): bool
    {
        $value = (string) $value;
        if ($value === '' || $type === 'X')
            return true;
        $date = fn($d) => preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        switch ($type) {
            case 'I':
                return preg_match('/^[+-]?\d{1,10}\z/', $value) && $value >= -2147483648 && $value <= 2147483647;
            case 'F':
                return preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?\z/', $value) === 1;
            case 'D':
                return $date($value);
            case 'T':
                return preg_match('/^(\S+) ([01]\d|2[0-3]):[0-5]\d:[0-5]\d\z/', $value, $m) && $date($m[1]);
            default:
                return mb_strlen($value, 'UTF-8') <= $this->column_size['C'];
        }
    }

    /* Stops when a value of $column, a row of the definition, cannot become the type $type. */
    private function check_values($id, array $column, array $physical, string $type)
    {
        $name = (string) $column['col_name'];
        $current = $physical[strtolower($name)] ?? null;
        $target = $this->schema_type($type);
        if ($current === null || $current === $target)
            return;
        $invalid = 0;
        foreach ($this->row_blocks(CAMILA_TABLE_WORKP . $id) as $block) {
            $old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
            $result = $this->db->Execute('select ' . $name . ' as v from ' . CAMILA_TABLE_WORKP . $id . ' where ' . $block);
            $this->db->SetFetchMode($old);
            if ($result === false)
                throw new RuntimeException($this->db->ErrorMsg());
            while (!$result->EOF) {
                if (!$this->value_fits($result->fields['v'], $target))
                    $invalid++;
                $result->MoveNext();
            }
        }
        if ($invalid)
            throw new CamilaWorktableConflict("$invalid rows have values that cannot be converted",
                array('column' => (int) $column['id'], 'label' => (string) $column['name'], 'invalidRows' => $invalid));
    }

    private function check_types($id, array $physical)
    {
        foreach ($this->live_columns($id) as $column)
            $this->check_values($id, $column, $physical, (string) $column['type']);
    }

    /* An empty text becomes NULL in the columns that stop being text. */
    private function empty_to_null($id, array $physical)
    {
        foreach ($this->live_columns($id) as $column) {
            $name = (string) $column['col_name'];
            $current = $physical[strtolower($name)] ?? null;
            $target = $this->schema_type($column['type']);
            if ($current === null || $current === $target || $target === 'C' || $target === 'X')
                continue;
            if (!$this->uses_sqlite_sql() && $current !== 'C' && $current !== 'X')
                continue;
            foreach ($this->row_blocks(CAMILA_TABLE_WORKP . $id) as $block)
                $this->execute('update ' . CAMILA_TABLE_WORKP . $id . " set $name=NULL where $name='' and $block");
        }
    }

    /* The properties of a column as the API names them => the columns of the definition. */
    private function column_record(array $body): array
    {
        $record = array();
        $texts = array('abbrev' => array('name_abbrev', 40), 'default' => array('default_value', 100),
            'fieldOptions' => array('field_options', 500), 'help' => array('help', 1000));
        $flags = array('required' => 'required', 'readonly' => 'readonly', 'visible' => 'visible', 'unique' => 'must_be_unique');
        foreach ($body as $key => $value) {
            if ($key === 'label') {
                $record['name'] = $this->text_value($value, 'label', 40, true);
            } elseif (isset($texts[$key])) {
                $record[$texts[$key][0]] = $this->text_value($value, $key, $texts[$key][1]);
            } elseif (isset($flags[$key])) {
                if (!is_bool($value))
                    throw new InvalidArgumentException("$key must be true or false");
                $record[$flags[$key]] = $value ? 'y' : 'n';
            } elseif ($key === 'type') {
                if (!in_array($value, array_column($this->fieldTypes(), 'type'), true))
                    throw new InvalidArgumentException('type is not one of GET /worktable-field-types');
                $record['type'] = $value;
            } elseif ($key === 'sequence' || $key === 'size' || $key === 'maxlength') {
                if (!($value === null && $key !== 'sequence') && (!is_int($value) || $value < 1 || $value > 99999))
                    throw new InvalidArgumentException("$key must be a number from 1 to 99999");
                $record[$key] = $value;
            } elseif ($key === 'forceCase') {
                if (!in_array($value, array('no', 'upper', 'lower'), true))
                    throw new InvalidArgumentException('forceCase must be no, upper or lower');
                $record['force_case'] = $value;
            } elseif ($key === 'options') {
                if (!is_array($value))
                    throw new InvalidArgumentException('options must be a list of texts');
                $options = array();
                foreach ($value as $option) {
                    $option = $this->text_value($option, 'options', 255, true);
                    if (str_contains($option, ','))
                        throw new InvalidArgumentException('an option cannot contain a comma');
                    $options[] = $option;
                }
                $record['listbox_options'] = $this->text_value(implode(',', $options), 'options', 9999);
            } elseif ($key === 'autosuggest') {
                $this->only_keys($value, array('worktable', 'column'), 'autosuggest');
                if (array_key_exists('worktable', $value))
                    $record['autosuggest_wt_name'] = $this->text_value($value['worktable'], 'autosuggest', 100);
                if (array_key_exists('column', $value))
                    $record['autosuggest_wt_colname'] = $this->text_value($value['column'], 'autosuggest', 100);
            }
        }
        $this->check_separators($record);
        return $record;
    }

    // these characters separate the names in the mappings of the API and of the classic pages
    private function check_separators(array $record)
    {
        foreach (array('name' => 'label', 'name_abbrev' => 'abbrev') as $field => $key) {
            if (isset($record[$field]) && preg_match('/[,=#\\\\]/', (string) $record[$field]))
                throw new InvalidArgumentException("$key cannot contain , = # or a backslash");
        }
    }

    private const COLUMN_PROPERTIES = array('label', 'abbrev', 'type', 'sequence', 'options', 'size', 'maxlength',
        'required', 'readonly', 'visible', 'unique', 'default', 'forceCase', 'fieldOptions', 'help', 'autosuggest');

    private function check_column_name($id, string $label, ?int $columnId)
    {
        $names = new CamilaWorkTable();
        $taken = array();
        foreach ($this->live_columns($id) as $column) {
            if ((int) $column['id'] !== $columnId)
                $taken[] = $names->getSheetApiName($column['name']);
        }
        $this->check_column_label($label, $taken);
    }

    /* A label must give a name the records API can serve, and not one of $taken. Returns it. */
    private function check_column_label(string $label, array $taken): string
    {
        $names = new CamilaWorkTable();
        $name = $names->getSheetApiName($label);
        if ($name === '')
            throw new InvalidArgumentException('label gives no name to the API');
        if (in_array($name, self::SYSTEM_COLUMNS, true))
            throw new DomainException('label is the name of a system column');
        if (in_array($name, $taken, true))
            throw new DomainException('another column has this name');
        return $name;
    }

    /* A card lookup says where it takes its values: "Worktable(Column)". */
    private function check_lookup(string $type, string $options)
    {
        if ($type !== 'lookup')
            return;
        if (preg_match('/^(.+?)\s*\((.+)\)\s*\z/', $options, $m)) {
            foreach ($this->definition_rows('select id, short_title from ' . CAMILA_TABLE_WORKT) as $sheet) {
                if (mb_strtolower($sheet['short_title'], 'UTF-8') !== mb_strtolower(trim($m[1]), 'UTF-8'))
                    continue;
                foreach ($this->live_columns($sheet['id']) as $column) {
                    if (mb_strtolower($column['name'], 'UTF-8') === mb_strtolower(trim($m[2]), 'UTF-8'))
                        return;
                }
            }
        }
        throw new InvalidArgumentException('a lookup needs fieldOptions "Worktable(Column)" of an existing column');
    }

    private function column_definition(int $id, int $columnId): ?array
    {
        $definition = $this->worktableDefinition($id);
        return array_column($definition['columns'] ?? array(), null, 'id')[$columnId] ?? null;
    }

    /* Adds a column to a worktable; null when there is no worktable with $id. */
    public function addColumn(int $id, $body): ?array
    {
        if (!$this->worktableList($id))
            return null;
        $this->only_keys($body, self::COLUMN_PROPERTIES, 'column');
        if (!array_key_exists('label', $body))
            throw new InvalidArgumentException('label is required');
        $record = $this->column_record($body);
        $this->check_column_name($id, $record['name'], null);
        $this->check_lookup($record['type'] ?? 'string', $record['field_options'] ?? '');
        return $this->column_definition($id, $this->add_column($id, $record));
    }

    private function column_row(int $id, int $columnId): ?array
    {
        return array_column($this->live_columns($id), null, 'id')[$columnId] ?? null;
    }

    /* Changes the definition of a column; null when the worktable does not have it. */
    public function updateColumn(int $id, int $columnId, $body): ?array
    {
        $column = $this->column_row($id, $columnId);
        if ($column === null)
            return null;
        $this->only_keys($body, self::COLUMN_PROPERTIES, 'column');
        $record = $this->column_record($body);
        if (isset($record['name']))
            $this->check_column_name($id, $record['name'], $columnId);
        if (isset($record['type']) || isset($record['field_options']))
            $this->check_lookup($record['type'] ?? $column['type'], $record['field_options'] ?? (string) $column['field_options']);
        // apply checks again: rows can be written in between
        if (isset($record['type']) && $column['applied_to_database'] !== 'n')
            $this->check_values($id, $column, $this->physical_types($id), $record['type']);

        $names = new CamilaWorkTable();
        $before = $names->getSheetApiName($column['name']);
        $this->write(CAMILA_TABLE_WORKC, $record, 'UPDATE', 'id=' . $this->db->qstr($columnId));
        $this->mark_changed($columnId);
        $after = $this->column_definition($id, $columnId);
        if ($after['name'] !== $before)
            $after['previousName'] = $before;
        return $after;
    }

    public function removeColumn(int $id, int $columnId): ?array
    {
        $column = $this->column_row($id, $columnId);
        if ($column === null)
            return null;
        $this->remove_column($columnId);
        $this->write(CAMILA_TABLE_WORKT, array('order_field' => ''), 'UPDATE', 'id=' . $this->db->qstr($id)
            . ' and order_field=' . $this->db->qstr($column['col_name']));
        return array('status' => 'ok', 'id' => $columnId);
    }

    /* Applies the definition of a worktable; null when there is none with $id. */
    public function applyWorktable(int $id, string $lang): ?array
    {
        $definition = $this->worktableDefinition($id);
        if ($definition === null)
            return null;
        if (!$definition['columns'])
            throw new DomainException('the worktable has no columns');
        if (!$definition['exists']) {
            // what the last step of the wizard proposes, written where the scripts read it
            foreach (array('caninsert' => 'y', 'canupdate' => 'y', 'candelete' => 'y', 'order_dir' => 'asc') as $field => $value) {
                $this->write(CAMILA_TABLE_WORKT, array($field => $value), 'UPDATE', 'id=' . $this->db->qstr($id)
                    . " and ($field is null or $field='')");
            }
            $this->publish_in_menu($id, $definition['label'], $definition['description'], $definition['visibilityFilter'],
                $definition['sequence'], $definition['category'] === null ? '' : 'cf_app.php?cat' . $definition['category'], $lang);
        }
        $this->apply($id);
        if ($this->schema_failure !== '')
            throw new RuntimeException($this->schema_failure);
        return $this->worktableDefinition($id);
    }

    // What follows reads and writes the definitions for the API (specs/api/worktables/design.md)
    // and for the classic pages: no page, no request global, errors as exceptions.

    private function write($table, array $record, string $mode, string $where)
    {
        if (!$this->db->AutoExecute($table, $record, $mode, $where))
            throw new RuntimeException($this->db->ErrorMsg());
    }

    /* The menu page of the category called $name, or '' when there is none. */
    public function category_page($name, $lang): string
    {
        if (trim((string) $name) === '')
            return '';
        $rows = $this->definition_rows('select page_url from ' . CAMILA_TABLE_PLANG . ' where short_title=' . $this->db->qstr($name)
            . ' and page_url LIKE ' . $this->db->qstr('cf_app.php?cat%') . ' and lang=' . $this->db->qstr($lang));
        return $rows ? $rows[0]['page_url'] : '';
    }

    /* The page of each worktable => the category page the menu shows it under. */
    private function menu_parents(): array
    {
        return array_column($this->definition_rows('select url, parent from ' . CAMILA_TABLE_PAGES
            . ' where url LIKE ' . $this->db->qstr('cf_worktable%')), 'parent', 'url');
    }

    /* Writes into the menu what the settings of a worktable say: the titles of its page, its
       position, who sees it and its category. A category with no worktable is hidden. */
    public function publish_in_menu($id, $title, $description, $filter, $sequence, string $categoryPage, $lang)
    {
        $rows = $this->definition_rows('select scriptname from ' . CAMILA_TABLE_WORKT . ' where id=' . $this->db->qstr($id));
        if (!$rows)
            return;
        $scriptname = $rows[0]['scriptname'];

        $titles = array('full_title' => (string) $description);
        if ((string) $title !== '')
            $titles['short_title'] = (string) $title;
        $this->write(CAMILA_TABLE_PLANG, $titles, 'UPDATE', 'page_url=' . $this->db->qstr($scriptname)
            . ' and lang=' . $this->db->qstr($lang));

        $page = array('level' => camila_worktable_page_level($filter), 'parent' => $categoryPage);
        if ((string) $sequence !== '')
            $page['label_order'] = $sequence;
        $this->write(CAMILA_TABLE_PAGES, $page, 'UPDATE', 'url=' . $this->db->qstr($scriptname));
        $this->write(CAMILA_TABLE_WORKT, array('category_scriptname' => $categoryPage), 'UPDATE', 'id=' . $this->db->qstr($id));
        if ($categoryPage !== '')
            $this->write(CAMILA_TABLE_PAGES, array('visible' => 'yes'), 'UPDATE', 'url=' . $this->db->qstr($categoryPage));

        $this->hide_unused_categories();
    }

    /* A category with no worktable is hidden. */
    private function hide_unused_categories()
    {
        // asked of the menu: an import places a worktable there without writing it in its settings
        $parents = $this->menu_parents();
        $used = array();
        foreach ($this->definition_rows('select scriptname from ' . CAMILA_TABLE_WORKT) as $row) {
            if ((string) ($parents[$row['scriptname']] ?? '') !== '')
                $used[] = $this->db->qstr($parents[$row['scriptname']]);
        }
        $hidden = $this->db->Execute('update ' . CAMILA_TABLE_PAGES . ' set visible=' . $this->db->qstr('no')
            . ' where url LIKE ' . $this->db->qstr('cf_app.php?cat%')
            . ($used ? ' and url NOT IN (' . implode(',', array_unique($used)) . ')' : ''));
        if ($hidden === false)
            throw new RuntimeException($this->db->ErrorMsg());
    }

    /* The settings of the worktables under a category carry its name. */
    public function name_category_in_worktables($categoryPage, $name)
    {
        foreach ($this->menu_parents() as $url => $parent) {
            if ($parent === $categoryPage)
                $this->write(CAMILA_TABLE_WORKT, array('category' => $name), 'UPDATE', 'scriptname=' . $this->db->qstr($url));
        }
    }

    private function text_value($value, string $name, int $max, bool $required = false): string
    {
        if (!is_string($value))
            throw new InvalidArgumentException("$name must be a text");
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $max)
            throw new InvalidArgumentException("$name is longer than $max characters");
        if ($required && $value === '')
            throw new InvalidArgumentException("$name is required");
        return $value;
    }

    private function only_keys($given, array $allowed, string $name)
    {
        if (!is_array($given) || !$given)
            throw new InvalidArgumentException("$name: nothing to change");
        if ($unknown = array_diff(array_keys($given), $allowed))
            throw new InvalidArgumentException("$name: unknown " . implode(', ', $unknown));
    }

    private function worktable_label($value): string
    {
        $label = $this->text_value($value, 'label', 50, true);
        if ((new CamilaWorkTable())->getSheetApiName($label) === '')
            throw new InvalidArgumentException('label gives no name to the API');
        return $label;
    }

    private function category_label($number, string $lang): string
    {
        $names = array_column($this->categoryList($lang), 'label', 'number');
        if (!is_int($number) || !isset($names[$number]))
            throw new InvalidArgumentException('category must be the number of a category, or null');
        return (string) $names[$number];
    }

    /* A new worktable from a list of columns; applied unless "apply" is false. */
    public function createWorktable($body, string $lang): array
    {
        if (!is_array($body) || !$body)
            throw new InvalidArgumentException('a worktable is given as a JSON object, or as a file');
        $this->only_keys($body, array('label', 'description', 'category', 'columns', 'apply'), 'worktable');
        $label = $this->worktable_label($body['label'] ?? null);
        $description = $this->text_value($body['description'] ?? '', 'description', 50);
        $apply = $body['apply'] ?? true;
        if (!is_bool($apply))
            throw new InvalidArgumentException('apply must be true or false');
        $category = $body['category'] ?? null;
        if ($category !== null)
            $this->category_label($category, $lang);
        $columns = $body['columns'] ?? array();
        if (!is_array($columns) || $columns !== array_values($columns))
            throw new InvalidArgumentException('columns must be a list');

        // everything is checked before anything is written
        $records = array();
        $taken = array();
        foreach ($columns as $column) {
            $this->only_keys($column, self::COLUMN_PROPERTIES, 'column');
            if (!array_key_exists('label', $column))
                throw new InvalidArgumentException('column: label is required');
            $record = $this->column_record($column);
            $taken[] = $this->check_column_label($record['name'], $taken);
            $this->check_lookup($record['type'] ?? 'string', $record['field_options'] ?? '');
            $records[] = $record;
        }
        if ($apply && !$records)
            throw new InvalidArgumentException('columns are needed, unless apply is false');

        $id = $this->insert_worktable('', 0, $label, $description, 0);
        return $this->finish_worktable($id, function () use ($id, $records) {
            foreach ($records as $record)
                $this->add_column($id, $record);
        }, $description, $category, $apply, $lang);
    }

    /* A new worktable from a spreadsheet: the columns, and what its configuration sheet says, but no
       rows. $path is the file, $filename its name, $fields what came with it. */
    public function createWorktableFromSpreadsheet(string $path, string $filename, array $fields, string $lang): array
    {
        if ($fields)
            $this->only_keys($fields, array('sheet', 'label', 'description', 'apply'), 'worktable');
        if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), array('xls', 'xlsx'), true))
            throw new InvalidArgumentException('only .xlsx and .xls files are supported');
        $sheetnum = $fields['sheet'] ?? '0';
        if (!preg_match('/^\d{1,3}\z/', (string) (is_scalar($sheetnum) ? $sheetnum : '')))
            throw new InvalidArgumentException('sheet must be a number, from 0');
        $flags = array('true' => true, '1' => true, 'false' => false, '0' => false);
        $apply = $fields['apply'] ?? 'true';
        if (!is_scalar($apply) || !isset($flags[var_export($apply, true) === 'false' ? 'false' : (string) $apply]))
            throw new InvalidArgumentException('apply must be true or false');
        $apply = $flags[$apply === false ? 'false' : (string) $apply];

        try {
            $sheet = $this->read_spreadsheet($path, (int) $sheetnum, false);
        } catch (Throwable $e) {
            error_log('worktables API: ' . $e->getMessage());
            throw new InvalidArgumentException('the file cannot be read as a spreadsheet');
        }
        if (!$sheet['columns'])
            throw new InvalidArgumentException('the sheet has no column names in its first row');

        $types = array_column($this->fieldTypes(), 'type');
        $taken = array();
        foreach ($sheet['columns'] as $i => $column) {
            $record = $column['record'];
            $where = 'column ' . ($i + 1);
            try {
                $this->text_value((string) $record['name'], 'label', 40, true);
                $this->text_value((string) $record['name_abbrev'], 'abbrev', 40);
                $this->check_separators($record);
                if (!in_array($record['type'], $types, true))
                    throw new InvalidArgumentException('unknown type');
                $name = $this->check_column_label($record['name'], $taken);
                // a configuration sheet is taken as the installation takes it, two columns of a name too
                if ($sheet['settings'] === null)
                    $taken[] = $name;
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("$where: " . $e->getMessage());
            } catch (DomainException $e) {
                throw new DomainException("$where: " . $e->getMessage());
            }
        }

        $settings = $sheet['settings'] ?? array();
        $label = $this->worktable_label($fields['label'] ?? $settings['short_title'] ?? null);
        $description = $this->text_value($fields['description'] ?? $settings['full_title'] ?? '', 'description', 50);
        // a category of that name; an installation would also rename a free one, this does not
        $page = $this->category_page($settings['category'] ?? '', $lang);
        $category = $page === '' ? null : (int) substr($page, strlen('cf_app.php?cat'));

        $id = $this->insert_worktable($filename, (int) $sheetnum, $label, $description, 0);
        return $this->finish_worktable($id, function () use ($id, $sheet, $label, $description, $lang) {
            if (!$this->write_spreadsheet($id, $sheet, $lang))
                throw new RuntimeException($this->db->ErrorMsg());
            // what was asked for comes before what the configuration sheet says
            $this->write(CAMILA_TABLE_WORKT, array('short_title' => camila_worktable_unique_title($this->db, $label, $id),
                'full_title' => $description), 'UPDATE', 'id=' . $this->db->qstr($id));
        }, $description, $category, $apply, $lang);
    }

    /* Fills a worktable just created and puts it in the menu. When a step fails, it goes. */
    private function finish_worktable(int $id, callable $fill, string $description, ?int $category, bool $apply, string $lang): array
    {
        try {
            $fill();
            $definition = $this->updateWorktable($id, array('description' => $description, 'category' => $category), $lang);
            return $apply ? $this->applyWorktable($id, $lang) : $definition;
        } catch (Throwable $e) {
            try {
                $this->delete_worktable($id);
            } catch (RuntimeException $left) {
                error_log('worktables API: ' . $left->getMessage());
            }
            throw $e;
        }
    }

    /* Deletes a worktable with all its rows; null when there is none with $id. */
    public function deleteWorktable(int $id): ?array
    {
        return $this->delete_worktable($id) ? array('status' => 'ok', 'id' => $id) : null;
    }

    /* Deletes every row and creates the data table again from the definition; null when there is
       no worktable with $id. */
    public function emptyWorktable(int $id): ?array
    {
        $definition = $this->worktableDefinition($id);
        if ($definition === null)
            return null;
        if (!$definition['exists'])
            throw new DomainException('the worktable has never been applied');
        $this->apply($id, true);
        if ($this->schema_failure !== '')
            throw new RuntimeException($this->schema_failure);
        return $this->worktableDefinition($id);
    }

    /* Changes the settings of a worktable, never its data table: everything is checked before
       anything is written. Returns its definition, or null when there is none with $id. */
    public function updateWorktable(int $id, $changes, string $lang): ?array
    {
        $before = $this->worktableDefinition($id);
        if ($before === null)
            return null;
        $this->only_keys($changes, array('label', 'description', 'category', 'sequence', 'visibilityFilter', 'order', 'can'), 'worktable');

        $record = array();
        if (array_key_exists('label', $changes)) {
            $label = $this->worktable_label($changes['label']);
            // another worktable answering to the same name: this one gets a number
            $record['short_title'] = camila_worktable_unique_title($this->db, $label, $id);
            if (mb_strlen($record['short_title'], 'UTF-8') > 50)
                throw new DomainException('the label is taken, and too long to add a number');
        }
        if (array_key_exists('description', $changes))
            $record['full_title'] = $this->text_value($changes['description'], 'description', 50);
        if (array_key_exists('sequence', $changes)) {
            if (!is_int($changes['sequence']) || $changes['sequence'] < 1 || $changes['sequence'] > 999)
                throw new InvalidArgumentException('sequence must be a number from 1 to 999');
            $record['sequence'] = $changes['sequence'];
        }
        if (array_key_exists('visibilityFilter', $changes))
            $record['filter'] = $this->text_value($changes['visibilityFilter'], 'visibilityFilter', 250);

        $categoryPage = $before['category'] === null ? '' : 'cf_app.php?cat' . $before['category'];
        if (array_key_exists('category', $changes)) {
            $number = $changes['category'];
            $categoryPage = '';
            $record['category'] = '';
            if ($number !== null) {
                $record['category'] = $this->category_label($number, $lang);
                $categoryPage = 'cf_app.php?cat' . $number;
            }
        }

        if (array_key_exists('order', $changes)) {
            $order = $changes['order'];
            $record['order_field'] = '';
            $record['order_dir'] = 'asc';
            if ($order !== null) {
                $this->only_keys($order, array('column', 'direction'), 'order');
                $record['order_dir'] = $order['direction'] ?? 'asc';
                if ($record['order_dir'] !== 'asc' && $record['order_dir'] !== 'desc')
                    throw new InvalidArgumentException('order: direction must be asc or desc');
                foreach ($this->live_columns($id) as $column) {
                    if ((int) $column['id'] !== ($order['column'] ?? null))
                        continue;
                    if ($before['exists'] && $column['applied_to_database'] === 'n')
                        throw new DomainException('order: the column is not applied yet');
                    $record['order_field'] = $column['col_name'];
                }
                if ($record['order_field'] === '')
                    throw new InvalidArgumentException('order: column must be the id of a column of this worktable');
            }
        }

        if (array_key_exists('can', $changes)) {
            $fields = array('create' => 'caninsert', 'update' => 'canupdate', 'delete' => 'candelete');
            $this->only_keys($changes['can'], array_keys($fields), 'can');
            foreach ($changes['can'] as $action => $allowed) {
                if (!is_bool($allowed))
                    throw new InvalidArgumentException("can: $action must be true or false");
                $record[$fields[$action]] = $allowed ? 'y' : 'n';
            }
        }

        $this->write(CAMILA_TABLE_WORKT, $record, 'UPDATE', 'id=' . $this->db->qstr($id));
        if (array_intersect_key($changes, array_flip(array('label', 'description', 'category', 'sequence', 'visibilityFilter'))))
            $this->publish_in_menu($id, $record['short_title'] ?? $before['label'], $record['full_title'] ?? $before['description'],
                $record['filter'] ?? $before['visibilityFilter'], $record['sequence'] ?? $before['sequence'], $categoryPage, $lang);

        // The API reads permissions, and the classic pages everything, from the scripts of the
        // worktable. A column not applied yet is left out: the table does not have it.
        if ($before['exists'] && array_intersect_key($changes, array_flip(array('label', 'description', 'order', 'can')))) {
            $this->scripts_of_applied_columns_only = true;
            try {
                if (!$this->create_script_from_template($id))
                    throw new RuntimeException('the scripts of the worktable were not written');
            } finally {
                $this->scripts_of_applied_columns_only = false;
            }
        }

        $after = $this->worktableDefinition($id);
        if ($after['name'] !== $before['name'])
            $after['previousName'] = $before['name'];
        return $after;
    }

    /* Renames a category, in the language $lang. Null when there is none with $number. */
    public function updateCategory(int $number, $changes, string $lang): ?array
    {
        $categories = array_column($this->categoryList($lang), null, 'number');
        if (!isset($categories[$number]))
            return null;
        $this->only_keys($changes, array('label', 'description'), 'category');

        $record = array();
        if (array_key_exists('label', $changes)) {
            $record['short_title'] = $this->text_value($changes['label'], 'label', 50, true);
            // the classic page offers the categories in a list separated by commas
            if (str_contains($record['short_title'], ','))
                throw new InvalidArgumentException('label cannot contain a comma');
            foreach ($categories as $other) {
                if ($other['number'] !== $number && mb_strtolower($other['label'], 'UTF-8') === mb_strtolower($record['short_title'], 'UTF-8'))
                    throw new DomainException('another category has this label');
            }
        }
        if (array_key_exists('description', $changes))
            $record['full_title'] = $this->text_value($changes['description'], 'description', 50);

        $page = 'cf_app.php?cat' . $number;
        $this->write(CAMILA_TABLE_PLANG, $record, 'UPDATE', 'page_url=' . $this->db->qstr($page) . ' and lang=' . $this->db->qstr($lang));
        if (isset($record['short_title']))
            $this->name_category_in_worktables($page, $record['short_title']);

        return array_column($this->categoryList($lang), null, 'number')[$number];
    }

    private function definition_rows(string $sql): array
    {
        $old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
        $rows = $this->db->GetAll($sql);
        $this->db->SetFetchMode($old);
        if ($rows === false)
            throw new RuntimeException($this->db->ErrorMsg());
        return $rows;
    }

    private function live_columns($id): array
    {
        return $this->definition_rows('select * from ' . CAMILA_TABLE_WORKC . ' where wt_id=' . $this->db->qstr($id)
            . ' and is_deleted<>' . $this->db->qstr('y') . ' order by sequence, id');
    }

    /* The worktables, those never applied included; only one with $id. */
    public function worktableList(?int $id = null): array
    {
        $names = new CamilaWorkTable();
        $tables = array_map('strtolower', (array) $this->db->MetaTables('TABLES'));
        $list = array();
        // where the menu shows each worktable: imports set it there only
        $parents = $this->menu_parents();
        $rows = $this->definition_rows('select * from ' . CAMILA_TABLE_WORKT
            . ($id === null ? '' : ' where id=' . $this->db->qstr($id)) . ' order by sequence, id');
        foreach ($rows as $row) {
            $columns = $this->live_columns($row['id']);
            $exists = in_array(strtolower((string) $row['tablename']), $tables, true);
            // new columns, and changes to the others, removals included
            $changed = $this->definition_rows('select count(*) as c from ' . CAMILA_TABLE_WORKC . ' where wt_id='
                . $this->db->qstr($row['id']) . ' and applied_to_database=' . $this->db->qstr('c'));
            $pending = !$exists || in_array('n', array_column($columns, 'applied_to_database'), true) || $changed[0]['c'] > 0;

            $order = null;
            foreach ($columns as $column) {
                if ($column['col_name'] === $row['order_field'])
                    $order = array('column' => (int) $column['id'], 'direction' => $row['order_dir'] === 'desc' ? 'desc' : 'asc');
            }

            // not chosen yet: the last step of the wizard proposes yes
            $can = fn($value) => $value === 'y' || (!$exists && (string) $value === '');

            $list[] = array(
                'id' => (int) $row['id'],
                'name' => $names->getSheetApiName($row['short_title']),
                'label' => (string) $row['short_title'],
                'description' => (string) $row['full_title'],
                'category' => preg_match('/^cf_app\.php\?cat([1-9])$/', (string) ($parents[$row['scriptname']] ?? ''), $m)
                    ? (int) $m[1] : null,
                'sequence' => (int) $row['sequence'],
                'visibilityFilter' => (string) $row['filter'],
                'order' => $order,
                'can' => array('create' => $can($row['caninsert']), 'update' => $can($row['canupdate']),
                    'delete' => $can($row['candelete'])),
                'exists' => $exists,
                'pending' => $pending,
            );
        }
        return $list;
    }

    /* One worktable with its columns as they are defined, or null when there is none. */
    public function worktableDefinition(int $id): ?array
    {
        $list = $this->worktableList($id);
        if (!$list)
            return null;

        $names = new CamilaWorkTable();
        $columns = array();
        foreach ($this->live_columns($id) as $row) {
            $columns[] = array('id' => (int) $row['id'], 'name' => $names->getSheetApiName($row['name']))
                + CamilaWorkTable::columnEntry($row)
                + array(
                    'maxlength' => null,
                    'default' => '',
                    'options' => array(),
                    'size' => (string) $row['size'] === '' ? null : (int) $row['size'],
                    'forceCase' => (string) $row['force_case'] ?: 'no',
                    'fieldOptions' => (string) $row['field_options'],
                    'help' => (string) $row['help'],
                    'autosuggest' => array('worktable' => (string) $row['autosuggest_wt_name'],
                        'column' => (string) $row['autosuggest_wt_colname']),
                    'applied' => $row['applied_to_database'] === 'y',
                );
        }
        return $list[0] + array('columns' => $columns);
    }

    /* The types a column can have, with their labels and the type of the database column. */
    public function fieldTypes(): array
    {
        // the schema types, by the names GET /columns gives them
        $names = array('I' => 'integer', 'F' => 'double', 'D' => 'date', 'T' => 'timestamp', 'X' => 'clob',
            'C' => 'varchar');
        $types = array();
        foreach ($this->camila_get_translation_array('camila.worktable.options.fieldtype') as $type => $label) {
            $types[] = array('type' => $type, 'label' => $label, 'dbType' => $names[$this->schema_type($type)]);
        }
        return $types;
    }

    /* The nine categories of the menu, with their names in $lang. */
    public function categoryList(string $lang): array
    {
        $rows = $this->definition_rows('select page_url, short_title, full_title from ' . CAMILA_TABLE_PLANG
            . ' where page_url LIKE ' . $this->db->qstr('cf_app.php?cat%') . ' and lang=' . $this->db->qstr($lang)
            . ' order by page_url');
        $categories = array();
        foreach ($rows as $row) {
            $categories[] = array('number' => (int) substr($row['page_url'], strlen('cf_app.php?cat')),
                'label' => (string) $row['short_title'], 'description' => (string) $row['full_title']);
        }
        return $categories;
    }


    function admin()
    {
        
        if (camila_form_in_update_mode(CAMILA_TABLE_WORKT)) {
            
            require_once(CAMILA_DIR . 'datagrid/db_form.class.php');
            global $_CAMILA;
            
            $options = ' ,';
            $query   = 'select short_title from ' . CAMILA_TABLE_PLANG . ' where page_url LIKE ' . $_CAMILA['db']->qstr('cf_app.php?cat%') . ' and lang=' . $_CAMILA['db']->qstr($_CAMILA['lang']) . ' order by page_url';
            $result  = $_CAMILA['db']->Execute($query);
            if ($result === false)
                camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());
            
            while (!$result->EOF) {
                $options .= ',' . $result->fields['short_title'];
                $result->MoveNext();
            }
            
            require_once(CAMILA_DIR . 'datagrid/db_form.class.php');
            require_once(CAMILA_DIR . 'datagrid/elements/form/hidden.php');
            require_once(CAMILA_DIR . 'datagrid/elements/form/textbox.php');
            require_once(CAMILA_DIR . 'datagrid/elements/form/integer.php');
            require_once(CAMILA_DIR . 'datagrid/elements/form/static_listbox.php');
            
            $dbform = new dbform(CAMILA_TABLE_WORKT, 'id');
            
            new form_hidden($dbform, 'id');
            new form_integer($dbform, 'sequence', camila_get_translation('camila.worktable.field.sequence'), true, 3);
            new form_textbox($dbform, 'short_title', camila_get_translation('camila.worktable.name'), true, 20);
            new form_textbox($dbform, 'full_title', camila_get_translation('camila.worktable.desc'), true, 40, 40);
            new form_static_listbox($dbform, 'category', camila_get_translation('camila.worktable.category'), $options);
            new form_textbox($dbform, 'filter', camila_get_translation('camila.worktable.visibility.filter'), false, 40, 250);
            //new form_textbox($dbform, 'share_key', camila_get_translation('camila.worktable.share.key'), false, 40, 40);
            //new form_static_listbox($dbform, 'share_caninsert', camila_get_translation('camila.worktable.share.caninsert'), camila_get_translation('camila.worktable.options.noyes'));
            //new form_static_listbox($dbform, 'share_canupdate', camila_get_translation('camila.worktable.share.canupdate'), camila_get_translation('camila.worktable.options.noyes'));
            //new form_static_listbox($dbform, 'share_candelete', camila_get_translation('camila.worktable.share.candelete'), camila_get_translation('camila.worktable.options.noyes'));

			$dbform->formupdatelinktext = camila_get_translation('camila.worktable.field.formupdatelinktext');
            $dbform->onupdate           = 'camila_configurator_worktable_title_db_onupdate';
            
            $dbform->process();
            $dbform->draw();
            
        } else {
            
            require(CAMILA_DIR . 'datagrid/report.class.php');
            
            $report_fields            = 'id as camila_worktable_reconfig,id as camila_worktable_import,sequence,short_title,full_title,category,id as camila_worktable_rebuild,id as camila_worktable_delete';//,share_key,share_caninsert,share_canupdate,share_candelete';
            $default_fields           = $report_fields;
            $mapping                  = camila_get_translation('camila.worktable.mapping.worktable.admin');
            $stmt                     = 'select ' . $report_fields . ' from ' . CAMILA_TABLE_WORKT;
            $report                   = new report($stmt, '', 'sequence', 'asc', $mapping, null, 'id', '', '', false, false);
            $report->additional_links = Array(
                camila_get_translation('camila.report.insertnew') => 'cf_worktable_wizard.php'
            );
            
            $report->process();
            $report->fields['camila_worktable_reconfig']->onprint = 'camila_configurator_reconfig';
            $report->fields['camila_worktable_reconfig']->dummy   = true;
            
            $report->fields['camila_worktable_import']->onprint = 'camila_configurator_import';
            $report->fields['camila_worktable_import']->dummy   = true;
            
            $report->fields['camila_worktable_rebuild']->onprint = 'camila_configurator_rebuild';
            $report->fields['camila_worktable_rebuild']->dummy   = true;
            
            $report->fields['camila_worktable_delete']->onprint = 'camila_configurator_delete';
            $report->fields['camila_worktable_delete']->dummy   = true;
            
            //$report->fields['camila_worktable_templates']->onprint = camila_configurator_templates;
            //$report->fields['camila_worktable_templates']->dummy = true;
            
            $report->draw();
            
        }
    }
    
    
    function admin_categories()
    {
        
        global $_CAMILA;
        require_once(CAMILA_DIR . 'datagrid/db_form.class.php');
        require_once(CAMILA_DIR . 'datagrid/elements/form/hidden.php');
        require_once(CAMILA_DIR . 'datagrid/elements/form/textbox.php');
        require_once(CAMILA_DIR . 'datagrid/elements/form/integer.php');
        
        $dbform = new dbform(CAMILA_TABLE_PLANG, 'page_url', 'short_title,full_title', 'page_url', 'asc', 'page_url LIKE ' . $_CAMILA['db']->qstr('cf_app.php?cat%') . ' and lang=' . $_CAMILA['db']->qstr($_CAMILA['lang']));
        
        new form_hidden($dbform, 'page_url');
        new form_textbox($dbform, 'short_title', camila_get_translation('camila.worktable.name'), true, 20);
        new form_textbox($dbform, 'full_title', camila_get_translation('camila.worktable.desc'), true, 40, 20);
        
        $dbform->mapping  = camila_get_translation('camila.worktable.categories.mapping');
        $dbform->onupdate = 'camila_configurator_worktable_description_db_onupdate';
        
        $dbform->process();
        $dbform->draw();
        
    }
    
    
    function xls_import($id, $returl = '')
    {
        global $_CAMILA;
   
        $form3 = new phpform('camilastep4', 'cf_worktable_wizard_step4.php');
        $form3->drawrules = false;
        new form_hidden($form3, 'custom', $id);

		new form_hidden($form3, 'iw_filename', $_REQUEST['camila_iwfilepath']);
		new form_hidden($form3, 'iw_sheetnum', 0);		
		$form3->submitbutton = camila_get_translation('camila.wizard.next');
		if (isset($_REQUEST['camila_iwfilepath'])) {
			$myText = new CHAW_text('');
			$_CAMILA['page']->add_text($myText);
			$myText = new CHAW_text(camila_get_translation('camila.wizard.examplefiletoimport').': ' . basename($_REQUEST['camila_iwfilepath']));
			$_CAMILA['page']->add_text($myText);
		} else {
			new form_filebox($form3, 'filename', camila_get_translation('camila.worktable.xls.choose'), 50, CAMILA_TMP_DIR, $this->camila_get_max_filesize());
		}

		$max = 10;
		if (isset($_REQUEST['camila_iwfilepath'])) {
			$max = 1;
		}
		$sheet_list = '';
		for ($i = 0; $i < $max; $i++) {
			if ($i > 0)
				$sheet_list .= ',';
			$sheet_list .= ($i) . ';' . ($i + 1);
		}			
		new form_static_listbox($form3, 'sheetnum', camila_get_translation('camila.worktable.xls.sheetnum'), $sheet_list);
		$form3->fields['sheetnum']->set_br(2);
        
        if ($returl != '')
            new form_hidden($form3, 'returl', $_REQUEST['camila_returl']);
					
        $success = true;
        
        if ($form3->process()) {
			$exampleFilename = false;
			$filename = '';

			if (isset($form3->fields['iw_filename']) && $form3->fields['iw_filename']->value != '') {
				$exampleFilename = true;
				$filename = $form3->fields['iw_filename']->value;
			} else {
				$filename = $form3->fields['filename']->value[0];
			}
			$filenamePath = $exampleFilename ? camila_import_example_path($filename) : (CAMILA_TMP_DIR . '/' .$filename);
			// An example file outside the plugins folder ("../") is refused.
			if ($filenamePath === false)
				camila_error_page(camila_get_translation('camila.pageforbidden'));

			if (!file_exists($filenamePath)) {				
				echo "File does not exist: ". $filename;
			}
            $sheetnum = $form3->fields['sheetnum']->value;

            $result = $_CAMILA['db']->Execute('select short_title, scriptname, tablename, filename, sheetnum from ' . CAMILA_TABLE_WORKT . ' where id=' . $_CAMILA['db']->qstr($id));
            if ($result === false)
                camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());

            $table           = $result->fields['tablename'];
            $worktablename   = $result->fields['short_title'];
            $worktablescript = $result->fields['scriptname'];
            
            if ($filename == '' && $result->fields['filename'] != '') {
                $filename = $result->fields['filename'];
                $sheetnum = $result->fields['sheetnum'];
				$filenamePath = CAMILA_TMP_DIR . '/' .$filename;
            }

            if ($filename != '') {
                $importResult = $this->importXlsData($id, $filenamePath, $filename, (int) $sheetnum);
                $successCount = $importResult['imported'];
                $failCount    = $importResult['failed'];

            }
			
			$myText = new CHAW_text('');
			$_CAMILA['page']->add_text($myText);

            camila_information_text(camila_get_translation('camila.worktable.db.importedrows') . ': ' . $successCount);
            camila_information_text(camila_get_translation('camila.worktable.db.skippedrows') . ': ' . $failCount);
            
			if (!$exampleFilename)
				@unlink(CAMILA_TMP_DIR . '/' . $filename);
            
        } else {
            $result = $_CAMILA['db']->Execute('select tablename, filename, sheetnum from ' . CAMILA_TABLE_WORKT . ' where id=' . $_CAMILA['db']->qstr($id));
            if ($result === false)
                camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());
            
            $filename = $result->fields['filename'];
            
            //            if ($filename != '') {
            //888
			
			$myText = new CHAW_text('');
			$_CAMILA['page']->add_text($myText);

			
			if (isset($_REQUEST['camila_iwfilepath'])) {
			} else {
				$myText = new CHAW_text(camila_get_translation('camila.wizard.choosefileforimport'));
				$_CAMILA['page']->add_text($myText);
			}
            $form3->draw();
            $success = false;

            //	    }
        }
        
        if ($success) {
            if ($worktablename != '') {
				$myText = new CHAW_text('');
				$_CAMILA['page']->add_text($myText);
                $myLink = new CHAW_link($worktablename, $worktablescript);
                $myLink->set_br(0);
                $_CAMILA['page']->add_link($myLink);
                
                $myText = new CHAW_text(' - ' . camila_get_translation('camila.worktable.db.importok'));
                $_CAMILA['page']->add_text($myText);
            } else {
				$myText = new CHAW_text('');
				$_CAMILA['page']->add_text($myText);
                $myText = new CHAW_text(camila_get_translation('camila.wizard.configurationapplied'));
                $_CAMILA['page']->add_text($myText);
				
				/////
				$this->camila_delete_files(CAMILA_TMP_DIR);
            }
            
        }
        
    }
    
    
    public function importXlsData(string $worktableId, string $filenamePath, string $originalFilename, int $sheetnum = 0): array
    {
        global $_CAMILA;

        require_once(CAMILA_DIR . 'datagrid/php-excel-reader/excel_reader_wrapper.php');

        $wtResult = $_CAMILA['db']->Execute(
            'select tablename from ' . CAMILA_TABLE_WORKT . ' where id=' . $_CAMILA['db']->qstr($worktableId)
        );
        if ($wtResult === false || $wtResult->RecordCount() === 0)
            return ['imported' => 0, 'failed' => 0, 'total' => 0, 'error' => 'worktable not found'];
        $table = $wtResult->fields['tablename'];

        $colResult = $_CAMILA['db']->Execute(
            'select * from ' . CAMILA_TABLE_WORKC .
            ' where (wt_id=' . $_CAMILA['db']->qstr($worktableId) .
            ' and is_deleted<>' . $_CAMILA['db']->qstr('y') . ') order by sequence'
        );
        if ($colResult === false)
            return ['imported' => 0, 'failed' => 0, 'total' => 0, 'error' => 'failed to load columns'];

        $fields = []; $types = []; $defVals = []; $forceCase = []; $orig_types = []; $fieldMapping = [];
        $count = 0;
        while (!$colResult->EOF) {
            $colName                = $colResult->fields['col_name'];
            $name                   = mb_strtoupper(\ForceUTF8\Encoding::toUTF8($colResult->fields['name']), 'UTF-8');
            $fieldMapping[$colName] = \ForceUTF8\Encoding::toUTF8($name);
            $fields[$count]         = $colName;
            $types[$count]          = $colResult->fields['type'];
            $orig_types[$count]     = $colResult->fields['orig_type'];
            $defVals[$count]        = $colResult->fields['default_value'];
            $forceCase[$count]      = $colResult->fields['force_case'];
            $count++;
            $colResult->MoveNext();
        }

        $data      = new Spreadsheet_Excel_Reader($filenamePath);

        $excelColNames = [];
        $i = 0;
        while ($data->val(1, $i + 1, $sheetnum) != '') {
            $excelColNames[$i] = mb_strtoupper(\ForceUTF8\Encoding::toUTF8($data->val(1, $i + 1, $sheetnum)), 'UTF-8');
            $i++;
        }

        $successCount  = 0;
        $failCount     = 0;
        $totalRowCount = $data->rowcount($sheetnum);

        // Where the driver can, reserve the ids in one block before the transaction: asking
        // for them one by one costs a commit per row on GrugletDB.
        $sequence = CAMILA_APPLICATION_PREFIX . 'worktableseq';
        $nextId   = null;
        if ($totalRowCount > 1 && method_exists($_CAMILA['db'], 'GenIDBlock'))
            $nextId = $_CAMILA['db']->GenIDBlock($sequence, $totalRowCount - 1, 100000) ?: null;

        // Rows inserted since the last commit: they count as failed if the commit fails.
        $pending = 0;
        $commit  = function () use (&$pending, &$successCount, &$failCount) {
            global $_CAMILA;
            if (!$_CAMILA['db']->commitTrans()) {
                $_CAMILA['db']->rollbackTrans();
                $successCount -= $pending;
                $failCount    += $pending;
            }
            $pending = 0;
        };

        $_CAMILA['db']->beginTrans();
        for ($i = 2; $i <= $totalRowCount; $i++) {

            $record   = [];
            $emptyrow = true;

            reset($fields);
            foreach ($fields as $k => $v) {
                $k2 = array_search($fieldMapping[$v], $excelColNames);
                if ($k2 !== false) {
                    $excelColName     = mb_strtoupper(\ForceUTF8\Encoding::toUTF8($data->value(1, $k2 + 1, $sheetnum)), 'UTF-8');
                    $worktableColName = array_search($excelColName, $fieldMapping);
                    $worktableColName = $v;

                    if ($worktableColName != '') {
                        if ($types[$k] == 'date' && $data->val($i, $k2 + 1, $sheetnum) != '') {
                            $value = $data->val($i, $k2 + 1, $sheetnum);
                            if (substr_count($value, '/') === 2) {
                                $mm   = substr($value, (int) camila_get_translation('camila.dateformat.monthpos'), 2);
                                $dd   = substr($value, (int) camila_get_translation('camila.dateformat.daypos'), 2);
                                $yyyy = substr($value, (int) camila_get_translation('camila.dateformat.yearpos'), 4);
                                $record[$worktableColName] = $_CAMILA['db']->BindDate($yyyy . '-' . $mm . '-' . $dd);
                            } else {
                                $dt = $data->excelToDateTimeObject($value);
                                $record[$worktableColName] = $_CAMILA['db']->BindDate($dt->format('Y-m-d'));
                            }
                        } elseif ($types[$k] == 'hyperlink' && $data->hyperlink($i, $k2 + 1, $sheetnum) != '') {
                            $record[$worktableColName] = $data->hyperlink($i, $k2 + 1, $sheetnum);
                        } elseif ($types[$k] == 'datetime' && $data->value($i, $k2 + 1, $sheetnum) != '' && strlen($data->value($i, $k2 + 1, $sheetnum)) == 19) {
                            $value = $data->value($i, $k2 + 1, $sheetnum);
                            $mm   = substr($value, (int) camila_get_translation('camila.dateformat.monthpos'), 2);
                            $dd   = substr($value, (int) camila_get_translation('camila.dateformat.daypos'), 2);
                            $yyyy = substr($value, (int) camila_get_translation('camila.dateformat.yearpos'), 4);
                            $h    = substr($value, 11, 2);
                            $m    = substr($value, 14, 2);
                            $s    = substr($value, 17, 2);
                            $record[$worktableColName] = $_CAMILA['db']->BindTimeStamp($yyyy . '-' . $mm . '-' . $dd . ' ' . $h . ':' . $m . ':' . $s);
                        } elseif ($types[$k] == 'datetime' && $data->value($i, $k2 + 1, $sheetnum) != '' && is_numeric($data->value($i, $k2 + 1, $sheetnum))) {
                            $numValue = $data->value($i, $k2 + 1, $sheetnum);
                            $record[$worktableColName] = $_CAMILA['db']->BindTimeStamp(gmdate("Y-m-d H:i:s", ($numValue - 25569) * 86400));
                        } else {
                            $record[$worktableColName] = $data->text($i, $k2 + 1, $sheetnum);
                        }

                        if ($types[$k] == 'float')
                            $record[$worktableColName] = camila_import_number($record[$worktableColName]);

                        if ($defVals[$k] != '' && $record[$worktableColName] == '')
                            $record[$worktableColName] = camila_parse_default_expression($defVals[$k], '_camila_seq_num_', true);

                        if ($record[$worktableColName] != '') {
                            if ($forceCase[$k] == 'upper')
                                $record[$worktableColName] = mb_strtoupper($record[$worktableColName], 'UTF-8');
                            if ($forceCase[$k] == 'lower')
                                $record[$worktableColName] = mb_strtolower($record[$worktableColName], 'UTF-8');
                            $emptyrow = false;
                        }
                    }
                } else {
                    if ($defVals[$k] != '')
                        $record[$fields[$k]] = camila_parse_default_expression($defVals[$k], '_camila_seq_num_', true);
                }
            }

            if (!$emptyrow) {
                // an empty cell is not written, so it stays NULL as with the form and the API:
                // given an empty number, the database library writes 0
                $record = array_filter($record, function ($v) { return $v !== '' && $v !== null; });
                $now   = $_CAMILA['db']->BindTimeStamp(gmdate("Y-m-d H:i:s", time()));
                $rowId = $nextId !== null ? $nextId++ : $_CAMILA['db']->GenID($sequence, 100000);

                foreach ($record as $k => $v)
                    $record[$k] = str_replace('_camila_seq_num_', $rowId, $v);

                $record['id'] = $rowId;

                if (defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true)
                    $record['uuid'] = camila_generate_uuid();

                $record['created']             = $now;
                $record['created_by']          = $_CAMILA['user'] ?? null;
                $record['created_src']         = 'import';
                $record['created_by_surname']  = $_CAMILA['user_surname'] ?? null;
                $record['created_by_name']     = $_CAMILA['user_name'] ?? null;
                $record['last_upd']            = $now;
                $record['last_upd_by']         = $_CAMILA['user'] ?? null;
                $record['last_upd_src']        = 'import';
                $record['last_upd_by_surname'] = $_CAMILA['user_surname'] ?? null;
                $record['last_upd_by_name']    = $_CAMILA['user_name'] ?? null;
                $record['mod_num']             = 0;

                $insertSQL = $_CAMILA['db']->AutoExecute($table, $record, 'INSERT');
                if (!$insertSQL) {
                    $failCount++;
                } else {
                    $successCount++;
                    $pending++;
                }
            }

            if ($i % 200 == 0) {
                $commit();
                $_CAMILA['db']->beginTrans();
            }
        }

        $commit();

        return ['imported' => $successCount, 'failed' => $failCount, 'total' => max(0, $totalRowCount - 1)];
    }


    function get_field_name($name)
    {
        $fieldname = preg_replace('/[^a-z]/', '', strtolower($name));
        
        if ($fieldname == '')
            $fieldname = 'field';
        
        $origfieldname = $fieldname;
        
        if (!$this->check_fieldname($fieldname)) {
            $i = 0;
            do {
                $i++;
                $fieldname = $origfieldname . $i;
            } while (!$this->check_fieldname($fieldname));
            
        }
        
        $this->fields[] = $fieldname;
        
        return $fieldname;
    }
    
    
    function check_fieldname($field)
    {
        
        if (in_array(strtoupper($field), $this->sql_reserved_words) || in_array($field, $this->fields))
            return false;
        else
            return true;
    }
    
    
    /*function add_require($require)
    {
        
        if (!in_array($require, $this->requires))
            $this->requires[] = $require;
    }*/
    
    
    function escape($string)
    {
        // for a string between single quotes of the generated scripts
        return addcslashes($string ?? '', "'\\");
    }
	
	function ends_with($string, $endString)
	{
		$len = strlen($endString);
		if ($len == 0) {
			return true;
		}
		return (substr($string, -$len) === $endString);
	}
    
    
    function is_configuration_sheet($data, $sheetnum)
    {
        $confCell = \ForceUTF8\Encoding::toUTF8($data->val(17, 1, $sheetnum));
        $text     = camila_get_translation('camila.worktable.configuration');
        //if (!isUTF8($text))
        $text = \ForceUTF8\Encoding::toUTF8($text);
        
        return ($confCell == $text);
    }
    
    
    function operation($id, $operation, $returl)
    {
        global $_CAMILA;
        $success = false;
        
        if ($operation == 'delete') {
            require_once(CAMILA_DIR . 'datagrid/form.class.php');
            require_once(CAMILA_DIR . 'datagrid/elements/form/hidden.php');
            
            $form3 = new phpform('camila', 'cf_worktable_admin.php');
            $form3->submitbutton = camila_get_translation('camila.worktable.delete');
            $form3->drawrules    = false;
            new form_hidden($form3, 'custom', $id);
            new form_hidden($form3, 'worktable_op', $operation);
            if ($returl != '')
                new form_hidden($form3, 'returl', $returl);
            
            if ($form3->process()) {
                $this->db = $_CAMILA['db'];
                try {
                    $this->delete_worktable($id);
                } catch (DomainException $e) {
                    camila_error_page($e->getMessage());
                } catch (RuntimeException $e) {
                    camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $e->getMessage());
                }
            } else {
				$myText = new CHAW_text('');
                $myText->set_br(1);
                $_CAMILA['page']->add_text($myText);

                camila_information_text(camila_get_translation('camila.worktable.delete.areyousure'));
                
                $result = $_CAMILA['db']->Execute('select short_title from ' . CAMILA_TABLE_WORKT . ' where id=' . $_CAMILA['db']->qstr($id));
                if ($result === false)
                    camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());
                
                $name = $result->fields['short_title'];
                
                $myText = new CHAW_text($name, HAW_TEXTFORMAT_BOLD);
                $myText->set_br(2);
                $_CAMILA['page']->add_text($myText);
                $form3->draw();
                $success = false;
            }
        } elseif ($operation == 'rebuild') {
            require_once(CAMILA_DIR . 'datagrid/form.class.php');
            require_once(CAMILA_DIR . 'datagrid/elements/form/hidden.php');
            
            $form3 = new phpform('camila', 'cf_worktable_admin.php');
            $form3->submitbutton = camila_get_translation('camila.worktable.delete');
            $form3->drawrules    = false;
            new form_hidden($form3, 'custom', $id);
            new form_hidden($form3, 'worktable_op', $operation);
            if ($returl != '')
                new form_hidden($form3, 'returl', $returl);
            
            
            if ($form3->process()) {
                
                $this->configure_table($id, true, $returl);
                
            } else {
				$myText = new CHAW_text('');
                $myText->set_br(1);
                $_CAMILA['page']->add_text($myText);
                camila_error_text(camila_get_translation('camila.worktable.rebuild.areyousure'));
                
                $result = $_CAMILA['db']->Execute('select short_title from ' . CAMILA_TABLE_WORKT . ' where id=' . $_CAMILA['db']->qstr($id));
                if ($result === false)
                    camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());
              
                $name = $result->fields['short_title'];
                
                $myText = new CHAW_text($name, HAW_TEXTFORMAT_BOLD);
                $myText->set_br(2);
                $_CAMILA['page']->add_text($myText);
                $form3->draw();
                $success = false;
            }
        } elseif ($operation == 'showtemplatefields') {
            $stmt = "select wt_id,name,name_abbrev,col_name as colname_form, col_name as colname_table from " . CAMILA_TABLE_WORKC . ' where (wt_id=' . $_CAMILA['db']->qstr($id) . ' and is_deleted<>' . $_CAMILA['db']->qstr('y') . ') order by name';
            
            require_once(CAMILA_DIR . 'datagrid/report.class.php');
            $report          = new report($stmt);
            $report->mapping = camila_get_translation('camila.worktable.mapping.worktable');
            
            $report->process();

            $report->fields['colname_form']->onprint   = 'camila_configurator_template_fieldname_form';
            $report->fields['colname_form']->dummy     = true;
            $report->fields['colname_form']->orderable = false;
            
            $report->fields['colname_table']->onprint   = 'camila_configurator_template_fieldname_table';
            $report->fields['colname_table']->dummy     = true;
            $report->fields['colname_table']->orderable = false;
            
            $report->fields['wt_id']->print = false;
            
            $report->fields['name']->orderable        = false;
            $report->fields['name_abbrev']->orderable = false;
            
            $report->drawfilterbox     = false;
            $report->drawnavigationbox = false;
            $report->draw();
        }
        
        if ($success) {
			$myText = new CHAW_text('');
			$_CAMILA['page']->add_text($myText);
            $myText = new CHAW_text(camila_get_translation('camila.worktable.db.importok'));
            $_CAMILA['page']->add_text($myText);
        }
    }
	
	function camila_delete_files($directory) {

    if( !$dirhandle = @opendir($directory) )
        return;

        while( false !== ($filename = readdir($dirhandle)) ) {
            if( $filename != '.' && $filename != '..' ) {
                $filename = $directory. '/'. $filename;

                if (!unlink($filename))
                    echo 'Error deleting ' . $filename;
        }
    }
	}

	
	function camila_get_max_filesize() {
		$value = ini_get('upload_max_filesize');
		if ( is_numeric( $value ) ) {
			return $value;
		} else {
			$value_length = strlen($value);
			$qty = substr( $value, 0, $value_length - 1 );
			$unit = strtolower( substr( $value, $value_length - 1 ) );
			switch ( $unit ) {
				case 'k':
					$qty *= 1024;
					break;
				case 'm':
					$qty *= 1048576;
					break;
				case 'g':
					$qty *= 1073741824;
					break;
			}			
			return $qty;
		}
	}	
    
}

?>
