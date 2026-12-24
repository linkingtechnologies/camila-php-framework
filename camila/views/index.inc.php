<?php
defined('CAMILA_APPLICATION_NAME') or die('No direct script access.');


/*if (CAMILA_ANON_LOGIN & !isset($_REQUEST['camila_autosuggest'])) {
   
    if ($dh2 = opendir('./lang/')) {
        while (($file2 = readdir($dh2)) !== false) {
            if (substr($file2, -9) == '.lang.php') {
                $url  = 'index.php?username=' . CAMILA_ANON_USER . '&pwd=' . CAMILA_ANON_PASS . '&js=enabled&camila_pwloginbox=yes&submit=yes&lang=' . substr($file2, 0, 2);
                $link = new CHAW_link(CAMILA_APPLICATION_NAME . ' (' . camila_get_translation('camila.lang.' . substr($file2, 0, 2)) . ', ' . camila_get_translation('camila.lang.' . substr($file2, 0, 2) . '.user.anon') . ')', $url);
                $_CAMILA['page']->add_link($link);
                
                $url  = 'index.php?username=' . CAMILA_ADMIN_USER . '&pwd=' . CAMILA_ADMIN_PASS . '&js=enabled&camila_pwloginbox=yes&submit=yes&lang=' . substr($file2, 0, 2);
                $link = new CHAW_link(CAMILA_APPLICATION_NAME . ' (' . camila_get_translation('camila.lang.' . substr($file2, 0, 2)) . ', ' . camila_get_translation('camila.lang.' . substr($file2, 0, 2) . '.user.admin') . ')', $url);
                $link->set_br(2);
                $_CAMILA['page']->add_link($link);
            }
        }
        closedir($dh2);
    }
}*/


// the dashboards of the plugins run administrative actions on plain links
if (isset($_REQUEST['dashboard']))
	camila_require_same_site();

if (!CAMILA_ANON_LOGIN & !isset($_REQUEST['camila_autosuggest'])) {
	if (is_file(CAMILA_VAR_ROOTDIR.'/plugins/index.txt') && file_exists('plugins/'.file_get_contents(CAMILA_VAR_ROOTDIR.'/plugins/index.txt').'/dashboards.inc.php')) {
		require_once('plugins/'.file_get_contents(CAMILA_VAR_ROOTDIR.'/plugins/index.txt').'/dashboards.inc.php');
	}
	else
	{
		$_CAMILA['page']->camila_export_enabled = false;
	}
}


// Table and column names cannot be bound as parameters: the autocomplete accepts
// only those of a sheet, or of an external table a sheet takes its suggestions from.
function camila_autosuggest_table_allowed($table)
{
    global $_CAMILA;
    if (!preg_match('/^\w+$/', $table))
        return false;
    if (preg_match('/^' . preg_quote(CAMILA_TABLE_WORKP, '/') . '\d+$/', $table))
        return true;
    // the users, files and other tables of the framework are never suggested
    if (stripos($table, 'camila') !== false)
        return false;
    return (int) $_CAMILA['db']->GetOne('select count(*) from ' . CAMILA_TABLE_WORKC . ' where autosuggest_wt_name=' . $_CAMILA['db']->qstr('[' . $table . ']')) > 0;
}

// Answers with no results, and stops, unless the table and every column exist.
function camila_autosuggest_check($table, array $columns)
{
    global $_CAMILA;
    $valid = camila_autosuggest_table_allowed($table);
    if ($valid) {
        $known = array_map('strtolower', array_values((array) $_CAMILA['db']->MetaColumnNames($table, true)));
        foreach ($columns as $column) {
            $valid = $valid && in_array(strtolower($column), $known, true);
        }
    }
    if (!$valid) {
        http_response_code(400);
        echo '{"results": []}';
        exit();
    }
}

// The condition that keeps users with a personal or group visibility on their rows.
function camila_autosuggest_visibility($table)
{
    global $_CAMILA;
    $type = $_CAMILA['user_visibility_type'];
    $file = CAMILA_WORKTABLES_DIR . '/' . $table . '.visibility.inc.php';
    if (($type != 'personal' && $type != 'group') || !preg_match('/(\d+)$/', $table, $matches) || !is_file($file))
        return '';
    $camila_vp = $camila_vg = [];
    require $file;
    $columns = $type == 'personal' ? $camila_vp : $camila_vg;
    if (!isset($columns[$matches[1]]))
        return '';
    return ' and ' . $columns[$matches[1]] . '=' . $_CAMILA['db']->qstr($type == 'personal' ? $_CAMILA['user'] : $_CAMILA['user_group']);
}

if (isset($_REQUEST['camila_autosuggest'])) {
    header("Expires: Mon, 26 Jul 1997 05:00:00 GMT"); // Date in the past
    header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT"); // always modified
    header("Cache-Control: no-cache, must-revalidate"); // HTTP/1.1
    header("Pragma: no-cache"); // HTTP/1.0
    header("Content-Type: application/json");

	$likeOp = 'LIKE';
	if ($_CAMILA['db']->databaseType == 'postgres9') {
		$likeOp = 'ILIKE';
	}
	
    $table = (string) ($_REQUEST['table'] ?? '');
    $field = (string) ($_REQUEST['field'] ?? '');
    $idField = (string) ($_REQUEST['id'] ?? 'id');
    $input = (string) ($_REQUEST['input'] ?? '');
    $ifArr = array_filter(explode(',', (string) ($_REQUEST['infofields'] ?? '')), 'strlen');
    $pickfields = array_filter(explode(',', (string) ($_REQUEST['pickfields'] ?? '')), 'strlen');
    camila_autosuggest_check($table, array_merge(array($idField, $field), $pickfields));

    $query = 'select ' . $idField . ', ' . $field . ' as value';
    if ($pickfields)
        $query .= ',' . implode(',', $pickfields);

    $where = $field . ' ' . $likeOp . ' ' . $_CAMILA['db']->qstr('%' . $input . '%');
		//e.g. bar code
	if (ctype_digit($input)) {
		$where = $field . ' = ' . $_CAMILA['db']->qstr($input);
	}
 
    if (($_REQUEST['objectid'] ?? '') != '')
        $where = 'id=' . $_CAMILA['db']->qstr($_REQUEST['objectid']);
	
    $where .= camila_autosuggest_visibility($table);
	
	$maxResults = (isset($_REQUEST['src']) && $_REQUEST['src'] == 'modal') ? 100 : max(1, min(100, (int) ($_REQUEST['maxresults'] ?? 10)));
	
    $result = $_CAMILA['db']->SelectLimit($query . ' from ' . $table . ' where ' . $where, $maxResults);
	
	
    if ($result === false)
        camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());

    $count = 0;
    while (!$result->EOF) {
        $count++;
        
        $infof = '';
        foreach ($ifArr as $value) {
            $v = (string) ($result->fields[$value] ?? '');
            
            if (strlen($v) == 10 && preg_match("/^[0-9]{4}-[0-9]{2}-[0-9]{2}/", $v)) {
                $v                      = $_CAMILA['db']->UserDate($v, $_CAMILA['date_format']);
                $result->fields[$value] = $v;
            }
            $infof .= $v . ' ';
        }
        $result->fields['info'] = $infof;
        
        $fields[] = $result->fields;
        
        $result->MoveNext();
    }
    
    
    if ($count > 0) {
        //$json = new Services_JSON();
        camila_utf8_encode_array($fields);
        echo json_encode(Array(
            'results' => $fields
        ));
    } else {
        echo "{\"results\": [";
        echo "]}";
    }
    
    exit();
}

if (isset($_REQUEST['camila_autosuggest_filterbox'])) {
    header("Expires: Mon, 26 Jul 1997 05:00:00 GMT"); // Date in the past
    header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT"); // always modified
    header("Cache-Control: no-cache, must-revalidate"); // HTTP/1.1
    header("Pragma: no-cache"); // HTTP/1.0
    header("Content-Type: application/json");
    
	$likeOp = 'LIKE';
	if ($_CAMILA['db']->databaseType == 'postgres9') {
		$likeOp = 'ILIKE';
	}
	
    $table = (string) ($_REQUEST['table'] ?? '');
    $field = (string) ($_REQUEST['field'] ?? '');
    camila_autosuggest_check($table, array($field));
    $maxResults = (isset($_REQUEST['src']) && $_REQUEST['src'] == 'modal') ? 100 : max(1, min(100, (int) ($_REQUEST['maxresults'] ?? 10)));

    $query = 'select distinct ' . $field . ' as value';
    
    $where = $field . ' ' . $likeOp . ' ' . $_CAMILA['db']->qstr('%' . (string) ($_REQUEST['input'] ?? '') . '%')
        . camila_autosuggest_visibility($table);
    	$currMode = $_CAMILA['db']->SetFetchMode(ADODB_FETCH_ASSOC);
    $result = $_CAMILA['db']->SelectLimit($query . ' from ' . $table . ' where ' . $where, $maxResults);
    if ($result === false)
        camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());
    
    $count = 0;
    while (!$result->EOF) {
        $count++;
        
        $result->fields['id']   = $result->fields['value'];
        $result->fields['info'] = '';
        
        $fields[] = $result->fields;
        
        $result->MoveNext();
    }
    
	$_CAMILA['db']->SetFetchMode($currMode);
    
    if ($count > 0) {
        //$json = new Services_JSON();
        camila_utf8_encode_array($fields);
        echo json_encode(Array(
            'results' => $fields
        ));
    } else {
        echo "{\"results\": [";
        echo "]}";
    }
    
    exit();
}
?>