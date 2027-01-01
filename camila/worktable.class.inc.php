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

require_once(CAMILA_VENDOR_DIR . '/adodb/adodb-php/adodb.inc.php');

class CamilaWorkTable
{
    public $db;
	public $wtTable;
	public $wtColumn;
	const REMOVED_COLUMN = \LinkingTechnologies\Worktable\Column::REMOVED;
	
	private $oldFetchMode;
	// Columns by sheet id, for parseWorktableSqlStatement()
	private $columnsCache = [];

    function __construct()
    {
		$this->wtTable = CAMILA_TABLE_WORKT;
		$this->wtColumn = CAMILA_TABLE_WORKC;
    }

    function getWorktableSheetId($name)
    {
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);

		$query = 'SELECT id FROM ' . $this->wtTable . ' WHERE short_title=' . $this->db->qstr($name);
		$result = $this->db->Execute($query);
		$utable = $result->fields;

		$id = $utable['id'];

		$this->db->SetFetchMode($old);
		
		return $id;
    }

	// The name a sheet answers to in the API: lower case, no accents, spaces and dots as "-".
	function getSheetApiName($title, $lang='')
	{
		if ($lang=='')
			$lang = CAMILA_LANG;
		return \LinkingTechnologies\Worktable\Names::apiName((string) $title, $lang);
	}

	// Returns $title, followed by a number when another sheet already answers to it. Call it before
	// the title is saved: a sheet keeps the name it already has.
	function getUniqueSheetTitle($title, $id)
	{
		return \LinkingTechnologies\Worktable\Names::uniqueTitle(new \LinkingTechnologies\Worktable\Database($this->db), $this->wtTable, $title, $id, CAMILA_LANG);
	}

	function getWorktableSheets()
    {
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
		$query = 'SELECT id,short_title,tablename FROM ' . $this->wtTable;
		$result = $this->db->Execute($query);
		$this->db->SetFetchMode($old);
		return $result;
    }

	function getWorktableRawInfo($id)
    {
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
		$query = 'SELECT * FROM ' . $this->wtTable . ' WHERE Id = ' . $this->db->qstr($id);
		$result = $this->db->Execute($query);
		$this->db->SetFetchMode($old);
		return $result->fields;
    }

	function getWorktableColumns($name)
    {
		$id = $this->getWorktableSheetId($name);
		return $this->getWorktableColumnsById($id);
    }
	
	function getWorktableSheetColumnName($sheetId, $fieldName) {
		$col_name = '';
		$result2 = $this->getWorktableColumnsById($sheetId);
			while (!$result2->EOF) {
				$b = $result2->fields;
				if (strtolower($b['name']) == strtolower($fieldName)) {
					$col_name = $b['col_name'];
					break;
				}
				$result2->MoveNext();
			}
		return $col_name;
	}
	
	function getWorktableColumnsById($id)
    {
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);

		$query = 'SELECT name,col_name FROM ' . $this->wtColumn . ' WHERE wt_id=' . $id . ' AND is_deleted<>' . $this->db->qstr('y');
		$result = $this->db->Execute($query);

		$this->db->SetFetchMode($old);

		return $result;
    }

	function getWorktableColumnMapping($lang='')
    {
		if ($lang=='')
			$lang = CAMILA_LANG;
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
		$query = 'SELECT c.name,c.col_name,c.is_deleted,t.short_title,t.tablename FROM ' . $this->wtColumn . ' c INNER JOIN ' . $this->wtTable . ' t ON c.wt_id = t.id';
		$result = $this->db->Execute($query);
		$mapping = '';
		$tables = [];
		while (!$result->EOF) {
			$f = $result->fields;
			if (!in_array($f['tablename'], $tables)) {
				$tables[] = $f['tablename'];
				$mapping .= $f['tablename'] . '=' . $this->getSheetApiName($f['short_title'],$lang) . ',';
			}
			// a removed column stays in the table: under this name the API knows not to serve it,
			// and the name of its label is free for a new one
			$column = $f['is_deleted'] === 'y' ? self::REMOVED_COLUMN . $f['col_name']
				: $this->getSheetApiName($f['name'],$lang);
			$mapping .= $f['tablename'] . '.' . $f['col_name'] . '=' . $this->getSheetApiName($f['short_title'],$lang) . '.' . $column . ',';
			$result->MoveNext();
		}
		$this->db->SetFetchMode($old);
		return $mapping;
    }
	
	function countWorktableRecords($id)
    {
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
		$query = 'SELECT tablename FROM ' . $this->wtTable . ' WHERE id=' . $id;
		$result = $this->db->Execute($query);
		$a = $result->fields;
		
		$int = (int) filter_var(substr($a['tablename'],strpos($a['tablename'], '_')), FILTER_SANITIZE_NUMBER_INT);
		$tablename = CAMILA_TABLE_WORKP.$int;
		
		$query = 'SELECT id FROM ' . $tablename;
		$result2 = $this->db->Execute($query);
		$result3=$result2->RecordCount();
		$this->db->SetFetchMode($old);
		return $result3;
    }
	
	function replaceVars(string $template, array $vars): string {
		// Replace non-breaking spaces (common in HTML/WYSIWYG) with normal spaces
		$template = str_replace("\xC2\xA0", ' ', $template);

		// Normalize variable keys: trim and compress multiple spaces into one
		$normVars = [];
		foreach ($vars as $k => $v) {
			$normalizedKey = preg_replace('/\s+/u', ' ', trim((string)$k));
			$normVars[$normalizedKey] = $v;
		}

		// Replace all ${...} placeholders with matching values from $vars
		return preg_replace_callback('/\$\{([^}]+)\}/u', function ($m) use ($normVars) {
			// Clean up the placeholder key (remove extra spaces)
			$key = preg_replace('/\s+/u', ' ', trim($m[1]));

			// Return the variable value if found, otherwise leave the placeholder unchanged
			return array_key_exists($key, $normVars) ? (string)$normVars[$key] : $m[0];
		}, $template);
	}


	// Key under which a ${SHEET.COLUMN} reference is looked up: spaces
	// normalized as replaceVars() does, upper case as MiniTemplator does.
	private function filterColumnKey(string $ref): string {
		$ref = str_replace("\xC2\xA0", ' ', $ref);
		return strtoupper(preg_replace('/\s+/u', ' ', trim($ref)));
	}

	// Reads the additional filters a request may pass to a worktable query
	// (camila_worktable_add_filter, camila_worktable_add_child_filter_1..3).
	// They used to be pasted into the SQL as they came, which let any caller run
	// arbitrary SQL. Now each one must be exactly
	//     AND ${SHEET.COLUMN} = 'value'      (a quote inside value doubled)
	// and only the column reference and the value are kept: the SQL is rebuilt in
	// parseWorktableSqlStatement() from the column's physical name and the quoted
	// value. Anything else ends on the error page rather than being ignored, so a
	// report never comes out unfiltered when a filter was asked for.
	// Returns [placeholder => [column reference, value]].
	private function requestFilters(): array {
		$params = [
			'camila_worktable_add_filter' => camila_get_translation('camila.worktable.additional.filter'),
			'camila_worktable_add_child_filter_1' => camila_get_translation('camila.worktable.additional.child.filter').' 1',
			'camila_worktable_add_child_filter_2' => camila_get_translation('camila.worktable.additional.child.filter').' 2',
			'camila_worktable_add_child_filter_3' => camila_get_translation('camila.worktable.additional.child.filter').' 3',
		];
		$filters = [];
		foreach ($params as $param => $placeholder) {
			if (!isset($_REQUEST[$param]))
				continue;
			$raw = $_REQUEST[$param];
			if (is_string($raw) && trim($raw) === '')
				continue;
			if (!is_string($raw)
				|| !preg_match("/^\\s*AND\\s+\\$\\{([^{}]+)\\}\\s*=\\s*'((?:[^']|'')*)'\\s*$/iu", $raw, $m))
				camila_error_page(camila_get_translation('camila.pageforbidden'));
			$filters[$placeholder] = [$m[1], str_replace("''", "'", $m[2])];
		}
		return $filters;
	}

	function parseWorktableSqlStatement($sql, $prefix = true) {
		require_once (CAMILA_LIB_DIR . 'minitemplator/MiniTemplator.class.php');

		// Each requested filter's placeholder becomes a private template
		// variable, set below once the column is known to exist. replaceVars()
		// keeps its tolerant matching of the placeholder (spaces, NBSP); the value
		// is then inserted by MiniTemplator in a single pass, never re-parsed.
		$filters = $this->requestFilters();
		$filterVars = [];
		if ($filters) {
			$vars = [];
			$i = 0;
			foreach ($filters as $placeholder => $filter) {
				$i++;
				$vars[$placeholder] = '${camila filter ' . $i . '}';
				$filterVars['camila filter ' . $i] = $filter;
			}
			$sql = $this->replaceVars($sql, $vars);
		}
		$knownColumns = [];

		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);

		$sql2 = '';
		$ttemp = new MiniTemplator();
		$ttemp->setTemplateString($sql);

		$result = $this->getWorktableSheets();
		$myArray = [];
		while (!$result->EOF) {
			$a = $result->fields;
			$int = (int) filter_var(substr($a['tablename'],strpos($a['tablename'], '_')), FILTER_SANITIZE_NUMBER_INT);
			
			if (!isset($myArray[$int])) {
				$myArray[$int] = $a['short_title'];
			}
			
			$tablename = CAMILA_TABLE_WORKP.$int;
			$ttemp->setVariable($a['short_title'], $tablename, true);
			
			// A report parses one statement per box: read each sheet's columns once
			if (!isset($this->columnsCache[$a['id']])) {
				$rs = $this->getWorktableColumnsById($a['id']);
				for ($this->columnsCache[$a['id']] = []; !$rs->EOF; $rs->MoveNext())
					$this->columnsCache[$a['id']][] = $rs->fields;
			}
			foreach ($this->columnsCache[$a['id']] as $b) {
				$physical = $prefix ? $tablename.'.'.$b['col_name'] : $b['col_name'];
				$ttemp->setVariable($a['short_title'].'.'.$b['name'], $physical, true);
				$knownColumns[$this->filterColumnKey($a['short_title'].'.'.$b['name'])] = $physical;
			}
			$result->MoveNext();
		}
		$this->db->SetFetchMode($old);

		foreach ($filterVars as $var => [$columnRef, $value]) {
			$key = $this->filterColumnKey($columnRef);
			if (!isset($knownColumns[$key]))
				camila_error_page(camila_get_translation('camila.pageforbidden'));
			$ttemp->setVariable($var, ' AND ' . $knownColumns[$key] . ' = ' . $this->db->qstr($value), true);
		}

		/*foreach ($myArray as $k => $v) {
			require(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $k . '.hierarchy.inc.php');			
		}

		if (isset($camila_parent_id_query) && is_array($camila_parent_id_query)) {
			
			foreach ($myArray as $k => $v) {
				if (isset($camila_parent_id_query[$k]) && $camila_parent_id_query[$k] != '') {
					$ttemp->setVariable($v .'.query id padre',$camila_parent_id_query[$k],true);
				}
			}

		}*/
			
		// The record being edited supplies the default parent id. It goes into
		// the SQL text verbatim, so it is taken only from a signed camila_update
		// link and only when it is a plain integer id. ($rid was never defined
		// here, so the old fallback on $_REQUEST[$rid] could not apply.)
		if (isset($_REQUEST['camila_update']) && camila_token_valid($_REQUEST['camila_update'], $_REQUEST['camila_token'] ?? null)) {
			$u = unserialize(stripslashes($_REQUEST['camila_update']), ['allowed_classes' => false]);
			$id = is_array($u) ? (string) ($u['camilakey_id'] ?? '') : '';
			if ($id !== '' && ctype_digit($id)) {
				$ttemp->setVariable(camila_get_translation('camila.worktable.field.default.parentid'), $id, true);
			}
		}
		
		

		$ttemp->generateOutputToString($sql2);
		
		$table = $this->guessTableNameFromQuery($sql2);

		global $_CAMILA;
	
		if ($table != '') {
			if (str_starts_with($table, CAMILA_TABLE_WORKP)) {
				$worktableId = substr($table, strlen(CAMILA_TABLE_WORKP));
				if (is_numeric($worktableId)) {
					if (($_CAMILA['user_visibility_type'] ?? '') == 'personal' || ($_CAMILA['user_visibility_type'] ?? '') == 'group') {

						$addWhere = '';

						if ($_CAMILA['user_visibility_type'] == 'personal') {
							require(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $worktableId . '.visibility.inc.php');
							if (preg_match('/(\d+)$/', $worktableId, $matches)) {
								$wd = $matches[1];
								if (array_key_exists($wd, $camila_vp)) {
									$addWhere .= $camila_vp[$wd] . '=' . $_CAMILA['db']->qstr($_CAMILA['user']);
								}
							}	
						}

						if ($_CAMILA['user_visibility_type'] == 'group') {
							require(CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . $worktableId . '.visibility.inc.php');
							if (preg_match('/(\d+)$/', $worktableId, $matches)) {
								$wd = $matches[1];
								if (array_key_exists($wd, $camila_vg)) {
									$addWhere .= $camila_vg[$wd] . '=' . $_CAMILA['db']->qstr($_CAMILA['user_group']);
								}
							}
						}
						
						if ($addWhere != '') {
							$sql2 = $this->addWhereClauseSafely($sql2, $addWhere);
						}
					}
				}
			}
		}
		
		return $sql2;
	}


	function queryWorktableDatabase($sql, $prefix = true)
	{
		$old = $this->db->SetFetchMode(ADODB_FETCH_NUM);
		$query = $this->parseWorktableSqlStatement($sql, $prefix);
		
		$result = $this->db->Execute($query);
		$arr = array();
		while (!$result->EOF) {
			$a = $result->fields;
			$arr[$a[0]]=$a[1];
			$result->MoveNext();
		}
		$this->db->SetFetchMode($old);
		return $arr;
	}
	
	function guessTableNameFromQuery($sql)
	{
		// Normalize spaces and case
		$sql = preg_replace('/\s+/', ' ', strtolower(trim($sql)));

		// Match FROM followed by a table name (with or without alias)
		if (preg_match('/\bfrom\s+([a-zA-Z0-9_."]+)/', $sql, $matches)) {
			// Remove quotes or schema prefix if present
			$table = $matches[1];

			// If table is in format schema.table, take only the table
			if (strpos($table, '.') !== false) {
				$parts = explode('.', $table);
				$table = end($parts);
			}

			// Remove quotes if present
			return trim($table, '"');
		}

		return null; // Table not found
	}

	function startExecuteQuery($sql,$prefix = true,$fetchMode=ADODB_FETCH_NUM)
	{
		$this->oldFetchMode = $this->db->SetFetchMode($fetchMode);

		$query = $this->parseWorktableSqlStatement($sql, $prefix);

		//echo $query;

		$result = $this->db->Execute($query);
		return $result;
	}
	
	function endExecuteQuery()
	{
		$this->db->SetFetchMode($this->oldFetchMode);
	}

	function insertRow($worktableName, $lang, $fields, $values, $created_by='')
	{
		//camila_parse_default_expression
		global $_CAMILA;
		$now = $_CAMILA['db']->BindTimeStamp(date("Y-m-d H:i:s", time()));

		$fields2 = Array();
		$fields2[]='id';
		$fields2[]='created_by';
		$fields2[]='last_upd';
		$fields2[]='last_upd_by';
		$fields2[]='last_upd_src';
		$fields2[]='last_upd_by_surname';
		$fields2[]='last_upd_by_name';
		if (defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true) {
			$fields2[]='uuid';
		}

		$values[]=$_CAMILA['db']->GenID(CAMILA_APPLICATION_PREFIX.'worktableseq', 100000);
		if ($created_by != '')
			$values[]=$created_by;
		else
			$values[]=$_CAMILA['user'];
		$values[]=$now;
		if ($created_by != '')
			$values[]=$created_by;
		else
			$values[]=$_CAMILA['user'];
		$values[]='application';
		$values[]=$_CAMILA['user_surname'] ?? null;
		$values[]=$_CAMILA['user_name'] ?? null;
		
		if (defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true) {
			$values[]=camila_generate_uuid();
		}

		$query = 'INSERT INTO ${' . $worktableName . '} (';
		$count = 0;
		foreach($fields as $val) {
			if ($count>0)
				$query .= ',';
			$query .= '${'. $worktableName . '.' . $val .'}' ;
			$count++;
		}
		foreach($fields2 as $val) {
			$query .= ',' . $val;
		}
		$query .= ') VALUES (';
		$count = 0;
		foreach($values as $val) {
			if ($count>0)
				$query .= ',';
			// no value and an empty one are NULL, as the form and the API write them: MySQL refuses
			// an empty text as a number or a date
			$query .= $val === null || $val === '' ? 'NULL' : $this->db->qstr((string) $val);
			$count++;
		}
		$query .= ')';
		
		

		//echo $query;
		$result = $this->startExecuteQuery($query,false);

		return $result;
	}

	function getListBoxOptions($query) {
		$data = $this->queryWorktableDatabase($query);
		$opts = '-';
		foreach($data as $k=>$v){
			$opts.=','.$v.";".$k;
		}
		return $opts;
	}

	function insertSuggestionRecords($from,$to,$idsString,$overrides = null) {
		$r = false;
		global $_CAMILA;
		$fId = $this->getWorktableSheetId($from);
		$tId = $this->getWorktableSheetId($to);
		
		$fInfo = $this->getWorktableRawInfo($fId);
		$tInfo = $this->getWorktableRawInfo($tId);

		$qry = 'select sequence,col_name,autosuggest_wt_colname,field_options from ' . $this->wtColumn . ' where (autosuggest_wt_name IS NOT NULL and wt_id=' . $this->db->qstr($tId) . ' and is_deleted<>' . $this->db->qstr('y') . ')';
		//echo $qry;
		$result2 = $this->db->Execute($qry);

		$fields = Array();
		$values = Array();
		$predefaults = Array();
		$ovs = Array();
		if ($overrides != null) {
			foreach($overrides as $k => $v) {
				foreach($v as $k2 => $v2) {
					if (!in_array($k2, $ovs)) {
						$ovs[] = $k2;
					}
				}
			}
		}

		while (!$result2->EOF) {
			$b = $result2->fields;
			//echo $b['col_name'];
			//echo $b['autosuggest_wt_colname'];
			if ($b['autosuggest_wt_colname'] != '') {
				$fields[] = $b['col_name'];
				$values[] = $this->getWorktableSheetColumnName($fId, $b['autosuggest_wt_colname']);
				$predefaults[] = false;
			}
			$result2->MoveNext();
		}

		//$result2 = $this->db->Execute('select sequence,col_name,autosuggest_wt_colname,field_options,default_value from ' . $this->wtColumn . ' where (default_value IS NOT NULL and wt_id=' . $this->db->qstr($tId) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
		$result2 = $this->db->Execute('select sequence,col_name,autosuggest_wt_colname,field_options,default_value from ' . $this->wtColumn . ' where (wt_id=' . $this->db->qstr($tId) . ' and is_deleted<>' . $this->db->qstr('y') . ')');
		
		//$fields = Array();
		//$values = Array();
		//echo "Pre:";
		//print_r($fields);
		//print_r($ovs);
		while (!$result2->EOF) {
			$b = $result2->fields;
			//echo $b['default_value'];
			if ($b['default_value'] != '') {
				$fields[] = $b['col_name'];
				$values[] = $b['default_value'];
				$predefaults[] = true;
			}
			
			//? Check "&& !in_array($b['col_name'], $fields"
			if (in_array($b['col_name'], $ovs) && !in_array($b['col_name'], $fields)) {
				$fields[] = $b['col_name'];
				$values[] = '';
				$predefaults[] = false;
			}
			$result2->MoveNext();
		}
		//echo "Post:";
		//print_r($fields);
		//print_r($values);
		//print_r($overrides);

		$ids = explode(',', $idsString);

		foreach ($ids as $v) {
			//echo '::'.$v.'::';
			$r = $this->insertSuggestion($fInfo['tablename'], $tInfo['tablename'], $v, $fields, $values, $predefaults, $overrides);
		}
		
		return $r;

	}

	function insertSuggestion($fromTable, $toTable, $fromId, $fields, $values, $predefaults, $overrides)
	{
		$ovs = Array();
		if ($overrides != null) {
			foreach($overrides as $k => $v) {
				foreach($v as $k2 => $v2) {
					if (!in_array($k2, $ovs)) {
						$ovs[] = $k2;
					}
				}
			}
		}
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
		$newId = $this->db->GenID(CAMILA_APPLICATION_PREFIX.'worktableseq', 100000);
		$q = 'select * FROM ' . $fromTable . ' where id=' . $this->db->qstr($fromId);
		$result2 = $this->db->Execute($q);
		$b = $result2->fields;		
		foreach ($values as $k => $v) {
			if (!$predefaults[$k]) {
				$values[$k] = $b[$v];
			}
			else
				$values[$k] = camila_parse_default_expression($values[$k], $newId, true);
			
			$xxx = $fields[$k]; 
			
			if (in_array($xxx, $ovs)) {
				$values[$k] = $overrides[$fromId][$xxx];
			}
		}

		$now = $this->db->BindTimeStamp(date("Y-m-d H:i:s", time()));

		$fields2 = Array();
		$fields2[]='id';
		$fields2[]='created_by';
		$fields2[]='last_upd';
		$fields2[]='last_upd_by';
		$fields2[]='last_upd_src';
		$fields2[]='last_upd_by_surname';
		$fields2[]='last_upd_by_name';
		if (defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true) {
			$fields2[]='uuid';
		}

		$values[]=$newId;
		if ($created_by != '')
			$values[]=$created_by;
		else
			$values[]=$_CAMILA['user'];
		$values[]=$now;
		if ($created_by != '')
			$values[]=$created_by;
		else
			$values[]=$_CAMILA['user'];
		$values[]='application';
		$values[]=$_CAMILA['user_surname'];
		$values[]=$_CAMILA['user_name'];
		if (defined('CAMILA_APPLICATION_UUID_ENABLED') && CAMILA_APPLICATION_UUID_ENABLED === true) {
			$values[]=camila_generate_uuid();
		}
		

		$query = 'INSERT INTO '.$toTable.' (';
		$count = 0;
		foreach($fields as $val) {
			if ($count>0)
				$query .= ',';
			$query .= $val;
			$count++;
		}

		foreach($fields2 as $val) {
			if ($count>0)
				$query .= ',' . $val;
			else
				$query .= $val;
			$count++;
		}
		$query .= ') VALUES (';

		$count = 0;
		foreach($values as $val) {
			if ($count>0)
				$query .= ',';
			// no value and an empty one are NULL, as the form and the API write them: MySQL refuses
			// an empty text as a number or a date
			$query .= $val === null || $val === '' ? 'NULL' : $this->db->qstr((string) $val);
			$count++;
		}
		$query .= ')';

		$result = $this->startExecuteQuery($query,false);
		
		$this->db->SetFetchMode($old);

		return !($result === false);
	}
	
	function getWorktableRecordIdByKeyColumn($wtFrom, $column, $value)
    {
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);
		$rId = '';
		$sql = "Select Id FROM \${".$wtFrom."} WHERE \${".$wtFrom.".".$column."}=".$this->db->qstr($value);

		$result = $this->startExecuteQuery($sql);
		while (!$result->EOF) {
			$a = $result->fields;
			$rId = $a[0];
			$result->MoveNext();
		}
		$this->db->SetFetchMode($old);
		return $rId;
    }
	
	/* draft, not used yet */
	function updateWorktableRecord($wtTo, $id, $fields, $values)
    {
		$old = $this->db->SetFetchMode(ADODB_FETCH_ASSOC);

		$query = "UPDATE \${".$wtTo."} ";
		$count = 0;
		foreach($fields as $k => $val) {
			if ($count>0)
				$query .= ',';
			else
				$query = ' SET ';
			$query .= " \${".$wtTo.".".$val."} = " . $this->db->qstr($val);
			$count++;
		}
		
		$query .= " WHERE Id = " . $this->db->qstr($id);
		
		echo $query;
		
		$this->db->SetFetchMode($old);
		return $rId;
    }
	
	function addWhereClauseSafely($query, $newCondition)
	{
		// Clauses that must come after WHERE
		$clauses = [
			' group by',
			' having',
			' order by',
			' limit',
			' offset',
			' fetch first',
			' for update',
			' union',
			' intersect',
			' except'
		];

		// Normalize spaces for consistent matching
		$queryLower = strtolower($query);

		// Default insert position is end of query
		$insertPos = strlen($query);

		// Find the earliest clause after WHERE
		foreach ($clauses as $clause) {
			$pos = stripos($queryLower, $clause);
			if ($pos !== false && $pos < $insertPos) {
				$insertPos = $pos;
			}
		}

		// Split query
		$before = substr($query, 0, $insertPos);
		$after = substr($query, $insertPos);

		// Add WHERE or AND depending on existing WHERE
		if (stripos($before, ' where ') === false) {
			$before .= ' WHERE ' . $newCondition;
		} else {
			$before .= ' AND ' . $newCondition;
		}

		return $before . $after;
	}

}

?>