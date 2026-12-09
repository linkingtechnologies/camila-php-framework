<?php

/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2026 Umberto Bresciani

   Camila PHP Framework is free software; you can redistribute it and/or modify
   it under the terms of the GNU General Public License as published by
   the Free Software Foundation; either version 2 of the License, or
   (at your option) any later version.

   Camila PHP Framework is distributed in the hope that it will be useful,
   but WITHOUT ANY WARRANTY; without even the implied warranty of
   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
   GNU General Public License for more details.

   You should have received a copy of the GNU General Public License
   along with Camila PHP Framework; if not, write to the Free Software
   Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA */


require_once('camila.php');

require_once('autoloader.inc.php');

if (defined('CAMILA_AUTH_PASSWORD_HASHING') && (CAMILA_AUTH_PASSWORD_HASHING) && !function_exists('password_verify')){
	require_once(CAMILA_LIB_DIR . 'ircmaxell/password_compat/password.php');
}

$camilaAuth = new CamilaAuth();
$camilaAuth->db = $_CAMILA['db'];
$camilaAuth->userTable = CAMILA_TABLE_USERS;
$camilaAuth->authUserTable = CAMILA_AUTH_TABLE_USERS;
$camilaAuth->applicationName = CAMILA_APPLICATION_NAME;

  /**
   * Logs the user in on this session: the last part of the web login, once
   * every factor has passed. $table is the users row; $opts holds username,
   * lang, remember (bool) and redirect (an already sanitized URL, or null).
   * With a redirect it sends the please-wait page and exits.
   */
  if (!function_exists('camila_login_complete')) {
  function camila_login_complete(array $table, array $opts)
  {
      global $_CAMILA, $camilaAuth;

      $_CAMILA['user'] = $table['username'];
      $_CAMILA['user_id'] = $table['id'];
      $_CAMILA['user_level'] = $table['level'];
      $_CAMILA['user_group'] = $table['grp'];
      $_CAMILA['user_visibility_type'] = $table['visibility_type'];
      $_CAMILA['adm_user_group'] = ($_CAMILA['user_group'] == '' ? CAMILA_ADM_USER_GROUP : $_CAMILA['user_group']);
      $_CAMILA['user_surname'] = $table['surname'];
      $_CAMILA['user_name'] = $table['name'];
      $_CAMILA['user_preferences'] = unserialize($table['preferences'], ['allowed_classes' => false]);
      $_CAMILA['user_loggedin'] = 1;
      $_CAMILA['skin'] = CAMILA_DEFAULT_JS_SKIN;
      if ($_CAMILA['user_preferences']['c_sk'] != '')
          $_CAMILA['skin'] = $_CAMILA['user_preferences']['c_sk'];

      $_CAMILA['user_attrib_01'] = $table['attrib_01'];
      $_CAMILA['user_attrib_02'] = $table['attrib_02'];
      $_CAMILA['user_attrib_03'] = $table['attrib_03'];
      $_CAMILA['user_attrib_04'] = $table['attrib_04'];
      $_CAMILA['user_attrib_05'] = $table['attrib_05'];
      $_CAMILA['user_attrib_06'] = $table['attrib_06'];
      $_CAMILA['user_attrib_07'] = $table['attrib_07'];
      $_CAMILA['user_attrib_08'] = $table['attrib_08'];
      $_CAMILA['user_attrib_09'] = $table['attrib_09'];
      $_CAMILA['user_attrib_10'] = $table['attrib_10'];
      $_CAMILA['user_attrib_11'] = $table['attrib_11'];
      $_CAMILA['user_attrib_12'] = $table['attrib_12'];
      $_CAMILA['user_attrib_13'] = $table['attrib_13'];
      $_CAMILA['user_attrib_14'] = $table['attrib_14'];
      $_CAMILA['user_attrib_15'] = $table['attrib_15'];

      $send = $_CAMILA['db']->DBTimeStamp(time() + CAMILA_SESSION_DURATION);

      $result = $_CAMILA['db']->Execute('UPDATE '. CAMILA_TABLE_USERS . ' SET session_id=? WHERE session_id=?', Array('',session_id()));
      if ($result === false)
          camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());

      // New session id on every login: the id the browser had before
      // (possibly planted or sniffed) must not become an authenticated one.
      // The old id was unbound just above; the new one is bound below.
      $camilaAuth->regenerateSessionId();

      $query = 'UPDATE ' . CAMILA_TABLE_USERS . ' SET session_id=?, session_end='.$send.', output=?, lang=? WHERE id=?';

      $result = $_CAMILA['db']->Execute($query, Array(session_id(), $_CAMILA['output'], $_CAMILA['lang'], $table['id']) );
      if ($result === false)
          camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());

      // This cookie holds the session id itself: keep it out of reach of
      // page scripts and of cross-site requests, like the session cookie.
      $camila_sc_opts = array('expires' => time() + CAMILA_SESSION_DURATION, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax');
      if (!empty($opts['remember']))
          setcookie(camila_session_cookie_name(), session_id(), $camila_sc_opts);
      else
          setcookie(camila_session_cookie_name(), '', $camila_sc_opts);

      if (CAMILA_ANON_LOGIN)
          setcookie(camila_session_cookie_name() . '_username', $opts['username'], time() + CAMILA_SESSION_DURATION, "/", false);

      $camilaAuth->putUsernameIntoSession($opts['username'], $opts['lang']);

      // Audit: every session is created here (specs/auth/login-audit.md).
      CamilaLoginAudit::record(CamilaLoginAudit::LOGIN_OK, $opts['channel'] ?? 'web', (string) $table['username'], (int) $table['id'], (string) ($opts['method'] ?? 'password'));

      if ($opts['redirect'] !== null) {
          $_CAMILA['page'] = new CHAW_deck(camila_get_translation('camila.pleasewait'), HAW_ALIGN_CENTER);
          require(CAMILA_DIR . 'deck_settings.php');
          $_CAMILA['page']->use_simulator(CAMILA_CSS_DIR.'skin0.css');
          $text = new CHAW_text(camila_get_translation('camila.manualredirect'), HAW_TEXTFORMAT_ITALIC);
          $_CAMILA['page']->add_text($text);

          $camila_redirect_url = $opts['redirect'];
          $myLink = new CHAW_link(camila_get_translation('camila.clickhere'), $camila_redirect_url);
          $_CAMILA['page']->add_link($myLink);
          $_CAMILA['page']->set_redirection(0.1, $camila_redirect_url);
          $_CAMILA['page']->create_page();

          exit();
      }
  }
  }

  // Second factor of the web login (specs/auth/mfa/design.md).
  require_once(CAMILA_DIR . 'login_mfa.php');

//$useSmartMenus = true;
//$smartMenusTheme = 'sm-camila';

  function camila_ob_file_callback($buffer)
  {
    global $_CAMILA;
    if (!$_CAMILA['page']->camila_export_file_exists || $_REQUEST['camila_export_overwrite'] == 'y') {
        fwrite($_CAMILA['ob_file'],$buffer);
        fclose($_CAMILA['ob_file']);
    }
  }

  $camila_time_start = camila_microtime_float();
  $camila_auth_fail = false;

  if (function_exists('get_magic_quotes_gpc') && get_magic_quotes_gpc()) {
      camila_stripslashes_array($_GET);
      camila_stripslashes_array($_POST);
      camila_stripslashes_array($_REQUEST);
      camila_stripslashes_array($_COOKIE);
  }

  camila_utf8_encode_array($_GET);
  camila_utf8_encode_array($_POST);
  camila_utf8_encode_array($_REQUEST);
  camila_utf8_encode_array($_COOKIE);

  // The session id is never taken from the request: it used to be read
  // from $_REQUEST (query string included), an open door to session
  // fixation. It had no effect only because CamilaAuth already started
  // the session above; removed so that a reordering cannot reopen it.

  //session_set_cookie_params(3600);

  ini_set("magic_quotes_runtime", 0);
  //24/04/16:Disabled
  //$old_error_handler = set_error_handler('camila_error_handler');
  if (!isset($_REQUEST['camila_session_id']))  session_start();

  $_CAMILA['user_level'] = CAMILA_DEFAULT_USER_LEVEL;
  $_CAMILA['user_group'] = '';
  $_CAMILA['page_login'] = 0;
  $_CAMILA['javascript_enabled'] = 0;
  $_CAMILA['skin'] = 0;
  $_CAMILA['user_loggedin'] = 0;
  $_CAMILA['output'] = HAW_OUTPUT_AUTOMATIC;
  $_SERVER['HTTP_ACCEPT_LANGUAGE'];
  $_CAMILA['lang'] = substr($_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2);
  if ($_CAMILA['lang'] == '')
	  $_CAMILA['lang'] = 'it';


  if (isset($_REQUEST['output']) && $_REQUEST['output']!='') {
      $_CAMILA['output'] = $_REQUEST['output'];
  }

  if (isset($_REQUEST['lang']) && $_REQUEST['lang']!='') {
      $_CAMILA['lang'] = $_REQUEST['lang'];
  }
  
  if (!CAMILA_LOGIN_MLANG)
	  $_CAMILA['lang'] = CAMILA_LANG;

  if (isset($_REQUEST['openid_mode']) || (isset($_COOKIE['camila_js_enabled']) && $_COOKIE['camila_js_enabled'] == '1') || (isset($_REQUEST['js']) && $_REQUEST['js'] == 'enabled'))
      $_CAMILA['javascript_enabled'] = 1;


  // Code form of the second factor (login_mfa.php). On success it completes
  // the login, and the request then goes on as an authenticated one.
  if (isset($_POST['camila_mfa']))
      camila_mfa_handle_post();

  // tentativo di accesso
  // Login with a token in the URL (?camila_login_token=) is DISABLED (2026-12-09): the token
  // is a single static factor that ends up in server logs, browser history and Referer
  // headers, and nothing in the framework or the plugins uses it. Every use of the
  // parameter below is commented out, not just the entry point: left active, an extra
  // camila_login_token on a normal login attempt would skip the password check.
  // To re-enable, restore the five commented spots (search "camila_login_token").
  if (/* isset($_REQUEST['camila_login_token']) || */ isset($_REQUEST['openid_mode']) || (((isset($_REQUEST['camila_s'])) && (isset($_REQUEST['camila_n'])) && (isset($_REQUEST['camila_1'])) && (isset($_REQUEST['camila_2'])) && (isset($_REQUEST['camila_3']))) || (isset($_REQUEST['submit'])) && (isset($_REQUEST['camila_pwloginbox'])) && ($_REQUEST['camila_pwloginbox'] == 'yes'))) {

      $openid_username = '';

      if (isset($_REQUEST['openid_mode'])) {
          require CAMILA_DIR . 'openid_common.php';

          $consumer = getConsumer();

          // Complete the authentication process using the server's
          // response.
          $return_to = getReturnTo();
          $response = $consumer->complete($return_to);

          // Check the response status.
          if ($response->status == Auth_OpenID_CANCEL) {
              // This means the authentication was cancelled.
              $msg = 'Verification cancelled.';
          } else if ($response->status == Auth_OpenID_FAILURE) {
              // Authentication failed; display the error message.
              $msg = "OpenID authentication failed: " . $response->message;
          } else if ($response->status == Auth_OpenID_SUCCESS) {
              // This means the authentication succeeded
              $ax = new Auth_OpenID_AX_FetchResponse();
              $obj = $ax->fromSuccessResponse($response);
              $openid_username = $obj->data['http://axschema.org/contact/email'][0];
          }

      }

      if (isset($_REQUEST['p1']))
          $p1 = $_REQUEST['p1'];
      else
          $p1 = $_REQUEST['camila_1'];

      if (isset($_REQUEST['p2']))
          $p2 = $_REQUEST['p2'];
      else
          $p2 = $_REQUEST['camila_2'];

      if (isset($_REQUEST['p3']))
          $p3 = $_REQUEST['p3'];
      else
          $p3 = $_REQUEST['camila_3'];

      if (isset($_REQUEST['name']))
          $name = $_REQUEST['name'];
      else
          $name = $_REQUEST['camila_n'];

      if (isset($_REQUEST['surname']))
          $surname = $_REQUEST['surname'];
      else
          $surname = $_REQUEST['camila_s'];

      if ((isset($_REQUEST['js']) && $_REQUEST['js'] == 'enabled') || isset($_REQUEST['openid_mode']))
          $_CAMILA['javascript_enabled'] = '1';
      else
          $_CAMILA['javascript_enabled'] = '0';

      setcookie('camila_js_enabled', $_CAMILA['javascript_enabled'], time() + 3600 * 3600);

      $_CAMILA['db']->SetFetchMode(ADODB_FETCH_ASSOC);
      $attribs = 'attrib_01,attrib_02,attrib_03,attrib_04,attrib_05,attrib_06,attrib_07,attrib_08,attrib_09,attrib_10,attrib_11,attrib_12,attrib_13,attrib_14,attrib_15,';

	  $dbAuth = $camilaAuth->getAuthDatabaseConnection(CAMILA_AUTH_DSN);
	  $dbAuth->SetFetchMode(ADODB_FETCH_ASSOC);

      // Every request value is quoted with qstr(): these queries used to
      // concatenate it, which allowed SQL injection before login. username
      // is selected in every branch because the session identity is taken
      // from the matched row, never from the request.
      // if ($_REQUEST['camila_login_token'] != '')
      // {
      //     // users.token holds the token or, with CAMILA_AUTH_TOKEN_HASHING, its
      //     // hash: compare with both values.
      //     $camila_token_in = implode(',', array_map(function ($v) use ($dbAuth) { return $dbAuth->qstr($v); },
      //         camila_api_token_lookup_values((string) $_REQUEST['camila_login_token'])));
      //     $query = 'SELECT id, '.$attribs.'visibility_type, level, ' . CAMILA_TABLE_USERS . '.grp, username, surname, name, password, preferences, session_id, token FROM ' . CAMILA_TABLE_USERS . ' WHERE ' . ($camila_token_in === '' ? '1=0' : 'token IN (' . $camila_token_in . ')');
      // }
      if ($openid_username != '')
          $query = 'SELECT id, '.$attribs.'visibility_type, level, ' . CAMILA_TABLE_USERS . '.grp, username, surname, name, password, preferences, session_id FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(username)=UPPER(' . $dbAuth->qstr($openid_username) . ')';
      elseif (CAMILA_CHALLENGE_LOGIN)
          $query = 'SELECT id, '.$attribs.'visibility_type, level, ' . CAMILA_TABLE_USERS . '.grp, username, surname, name, password, preferences, session_id FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(name)=UPPER(' . $dbAuth->qstr($name) . ') AND UPPER(surname)=UPPER(' . $dbAuth->qstr($surname) . ')';
      else {
          if (CAMILA_USERNAME_LOGIN) {
			  $query = $camilaAuth->getAuthUserInfoSqlFromUsername($_REQUEST['username']);
          }
		  else
              $query = 'SELECT id, '.$attribs.' visibility_type, level, ' . CAMILA_TABLE_USERS . '.grp, username, name, surname, password, preferences, session_id FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(name)=UPPER(' . $dbAuth->qstr($_REQUEST['name']) . ') AND UPPER(surname)=UPPER(' . $dbAuth->qstr($_REQUEST['surname']) . ')';
      }
	  //echo $query;
	  //print_r($dbAuth);
	  $result = $dbAuth->Execute($query);	  

      if ($result === false)
          camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());

      $table = $result->fields;

      $c1 = '';
      $c2 = '';
      $c3 = '';
      camila_challenge_numbers($c1, $c2, $c3);

      $camila_login_ok = ( /* ($_REQUEST['camila_login_token'] != '' && $result->RecordCount() == 1 ) || */ ($openid_username!= '' && $result->RecordCount() == 1 ) || ((CAMILA_CHALLENGE_LOGIN && (substr($table['password'], $c1 - 1, 1) == $p1) && (substr($table['password'], $c2 - 1, 1) == $p2) && (substr($table['password'], $c3 - 1, 1) == $p3) || (CAMILA_USERNAME_LOGIN && !CAMILA_CHALLENGE_LOGIN && $camilaAuth->checkPasswords($_REQUEST['pwd'], $table['password']) && (strtoupper($table['username']) == strtoupper($_REQUEST['username']))) || (!CAMILA_USERNAME_LOGIN && !CAMILA_CHALLENGE_LOGIN && ($camilaAuth->checkPasswords($_REQUEST['pwd'], $table['password'])) && (strtoupper($table['name']) == strtoupper($_REQUEST['name'])) && (strtoupper($table['surname']) == strtoupper($_REQUEST['surname'])))  ) && $table['password'] != ''));

      // // A token that matched in clear is stored as its hash from now on.
      // if ($camila_login_ok && $_REQUEST['camila_login_token'] != '' && camila_api_token_hashing()
      // && !camila_api_token_is_hashed($table['token'] ?? '') && isset($table['id']))
      // $dbAuth->Execute('UPDATE ' . CAMILA_TABLE_USERS . ' SET token=? WHERE id=?', Array(camila_api_token_hash($_REQUEST['camila_login_token']), $table['id']));

      // The identity is the row that passed the check. It used to be read
      // from $_REQUEST['username'], so a token (or an injected query) that
      // matched any row logged in as whatever username the request named.
      $camila_login_username = $camila_login_ok ? (string) ($table['username'] ?? '') : '';

      // The matched user must also exist, exactly once, in the users table.
      $camila_login_row = false;
      if ($camila_login_ok && $camila_login_username !== '') {
          $result = $_CAMILA['db']->Execute($camilaAuth->getUserInfoSqlFromUsername($camila_login_username));
          if ($result !== false && $result->RecordCount() == 1)
              $camila_login_row = $result->fields;
      }

      if ($camila_login_row !== false) {

          $camila_login_opts = array(
              'username' => $camila_login_username,
              'lang'     => $_REQUEST['lang'] ?? '',
              'remember' => (isset($_REQUEST['remembersession']) && $_REQUEST['remembersession'] == 'yes'),
              'redirect' => isset($_REQUEST['camila_redirect']) ? camila_safe_redirect_url($_REQUEST['camila_redirect']) : null,
              'channel'  => isset($_REQUEST['openid_mode']) ? 'openid' : 'web',
              'method'   => isset($_REQUEST['openid_mode']) ? 'openid' : 'password',
          );

          if (camila_mfa_needed($camila_login_row)) {
              // A token in the URL is a single static factor: never enough
              // for a user who needs MFA (specs/auth/mfa/design.md §8).
              // if ($_REQUEST['camila_login_token'] != '')
              //     $camila_auth_fail = true;
              // else
                  camila_mfa_begin($camila_login_row, $camila_login_opts);
          } else {
              camila_login_complete($camila_login_row, $camila_login_opts);
          }
      }

      else {
          $camila_auth_fail = true;

          // Audit: what was typed (never the password) and why it was refused.
          $camila_fail_user = isset($_REQUEST['username']) ? (string) $_REQUEST['username']
              : trim((string) $name . ' ' . (string) $surname);
          if ($openid_username != '')
              $camila_fail_user = (string) $openid_username;
          if (isset($_REQUEST['openid_mode']) && $openid_username == '')
              $camila_fail_reason = 'openid_failed';
          elseif (!$camila_login_ok)
              $camila_fail_reason = ($result !== false && $result->RecordCount() > 0) ? 'bad_password' : 'unknown_user';
          else
              $camila_fail_reason = 'no_app_user';
          CamilaLoginAudit::record(CamilaLoginAudit::LOGIN_FAIL, isset($_REQUEST['openid_mode']) ? 'openid' : 'web', $camila_fail_user, null, $camila_fail_reason);
      }
  }


  /* User authentication */
  $_CAMILA['db']->SetFetchMode(ADODB_FETCH_ASSOC);

  if (CAMILA_ANON_LOGIN)
        $query = 'SELECT * FROM ' . CAMILA_TABLE_USERS . ' WHERE username= ' . $_CAMILA['db']->qstr($_COOKIE[CAMILA_APPLICATION_NAME . '_username']);
  else
  {
	$query = 'SELECT * FROM ' . CAMILA_TABLE_USERS . ' WHERE username IS NULL' ;

	$loggedUser = $camilaAuth->getUsernameFromSession();
	$sLang = $camilaAuth->getLangFromSession();

	if (CAMILA_LOGIN_MLANG && $sLang != '') {
		$_CAMILA['lang'] = $sLang;
	}

	if ($loggedUser != '') {
		$query = $camilaAuth->getUserInfoSqlFromUsername($loggedUser);
	}
  }
  
  //echo $query;
  $camilaAuth->getUserLevelFromUsername($camilaAuth->getUsernameFromSession());
  
  //echo $query;
  $result = $_CAMILA['db']->Execute($query);
  if ($result === false) {
	  
	  array_map('unlink', glob(CAMILA_TMP_DIR.'/*'));
	  $_CAMILA['page'] = new CHAW_deck('', HAW_ALIGN_LEFT);
	  //require(CAMILA_DIR . 'import.xls.inc.php');
	  camila_error_page('', camila_get_translation('camila.error.01'), $link);
  }

  $utable = $result->fields;
  $users = $result->RecordCount();

  // A logged-in session counts only while the user row is still bound to it.
  // users.session_id holds one session per user: it is written at login and
  // cleared by logout, by an MFA reset and by an admin password reset. The
  // API has always checked it (errors 1011/1012); PHP pages trusted the
  // username in the session alone, so a closed session stayed open here.
  // Not in anonymous-login mode, where the identity comes from a cookie.
  if (!CAMILA_ANON_LOGIN && $users == 1
      && (session_id() === '' || (string) ($utable['session_id'] ?? '') !== session_id())) {
      $camilaAuth->putUsernameIntoSession('');
      $_CAMILA['login_message'] = camila_get_translation('camila.login.sessionclosed');
      $utable = array();
      $users = 0;
  }

  //print_r($result);
  //echo $users;
  //echo $camilaAuth->getUserLevelFromUsername($camilaAuth->getUsernameFromSession());


  if ($users == 1) {
      $_CAMILA['output'] = $utable['output'];
	  $_CAMILA['output'] = HAW_OUTPUT_AUTOMATIC;
      /////////////$_CAMILA['lang'] = $utable['lang'];
      $_CAMILA['user'] = $utable['username'];
      $_CAMILA['user_id'] = $utable['id'];
      $_CAMILA['user_level'] = $utable['level'];
      $_CAMILA['user_group'] = $utable['grp'];
      $_CAMILA['user_visibility_type'] = $utable['visibility_type'];
      $_CAMILA['adm_user_group'] = ($_CAMILA['user_group'] == '' ? CAMILA_ADM_USER_GROUP : $_CAMILA['user_group']);
      $_CAMILA['user_surname'] = $utable['surname'];
      $_CAMILA['user_name'] = $utable['name'];
      $_CAMILA['user_preferences'] = unserialize($utable['preferences'], ['allowed_classes' => false]);
      //$_CAMILA['session_countdown'] = ceil($utable['seconds'] / 60);
      $_CAMILA['user_loggedin'] = 1;
      $_CAMILA['skin'] = CAMILA_DEFAULT_JS_SKIN;
      if ($_CAMILA['user_preferences']['c_sk'] != '')
          $_CAMILA['skin'] = $_CAMILA['user_preferences']['c_sk'];
      
      if ($_CAMILA['javascript_enabled'] == 1 && $_CAMILA['skin'] == 0)
          $_CAMILA['skin'] = CAMILA_DEFAULT_JS_SKIN;  

      $_CAMILA['user_attrib_01'] = $utable['attrib_01'];
      $_CAMILA['user_attrib_02'] = $utable['attrib_02'];
      $_CAMILA['user_attrib_03'] = $utable['attrib_03'];
      $_CAMILA['user_attrib_04'] = $utable['attrib_04'];
      $_CAMILA['user_attrib_05'] = $utable['attrib_05'];
      $_CAMILA['user_attrib_06'] = $utable['attrib_06'];
      $_CAMILA['user_attrib_07'] = $utable['attrib_07'];
      $_CAMILA['user_attrib_08'] = $utable['attrib_08'];
      $_CAMILA['user_attrib_09'] = $utable['attrib_09'];
      $_CAMILA['user_attrib_10'] = $utable['attrib_10'];
      $_CAMILA['user_attrib_11'] = $utable['attrib_11'];
      $_CAMILA['user_attrib_12'] = $utable['attrib_12'];
      $_CAMILA['user_attrib_13'] = $utable['attrib_13'];
      $_CAMILA['user_attrib_14'] = $utable['attrib_14'];
      $_CAMILA['user_attrib_15'] = $utable['attrib_15'];
  }
  else
  {
	  //echo "!!!";
  }

  /////////////////////
  camila_translation_init();

  $fmt = '';
  $f = Array();
  $m = camila_get_translation('camila.dateformat.monthpos');
  $d = camila_get_translation('camila.dateformat.daypos');
  $y = camila_get_translation('camila.dateformat.yearpos');
  $f[$m] = 'm';
  $f[$d] = 'd';
  $f[$y] = 'Y';
  ksort($f);
  reset($f);
  $count = 0;

  foreach ($f as $k => $v) {
	  $fmt.=$v;
      if ($count<2) {
          $fmt.=camila_get_translation('camila.dateformat.separator');
      }
	  $count++;
  }

  $_CAMILA['date_format'] = $fmt;

  if ($_REQUEST['camila_share_key'] != '')
      $skey = $_REQUEST['camila_share_key'];
  else
      $skey = '___camila___';


  // Quoted: camila_share_key comes from the request, and the script name
  // can carry request text too (PATH_INFO). Both were concatenated, which
  // allowed SQL injection on every page before login.
  $camila_q_level  = (int) $_CAMILA['user_level'];
  $camila_q_self   = $_CAMILA['db']->qstr(basename($_SERVER['PHP_SELF']));
  $camila_q_skey   = $_CAMILA['db']->qstr($skey);
  $camila_q_grp_ex = $_CAMILA['db']->qstr('%-' . $_CAMILA['user_group'] . '%');
  $camila_q_grp_in = $_CAMILA['db']->qstr('%' . $_CAMILA['user_group'] . '%');

  if ($_CAMILA['user_group'] != '')
      $query = 'SELECT share_key,url,active,visible,short_title,full_title,lang,label_order,title_attributes,title_color,title_boxcolor,level,filter,parent,login,dos_threshold,help FROM ' . CAMILA_TABLE_PAGES . ', ' . CAMILA_TABLE_PLANG .' WHERE (level>=' . $camila_q_level . ' OR url=' . $camila_q_self . ' ) AND (filter NOT LIKE ' . $camila_q_grp_ex . ") AND ((filter='' OR filter LIKE '%-%' OR filter LIKE " . $camila_q_grp_in . ') or (share_key = ' . $camila_q_skey . ") ) AND active='yes' AND (". CAMILA_TABLE_PAGES .".url = ".CAMILA_TABLE_PLANG.".page_url) AND lang=".$_CAMILA['db']->qstr($_CAMILA['lang'])." ORDER BY label_order";
  else
      $query = 'SELECT share_key,url,active,visible,short_title,full_title,label_order,title_attributes,title_color,title_boxcolor,level,filter,parent,login,dos_threshold,help FROM ' . CAMILA_TABLE_PAGES . ', ' . CAMILA_TABLE_PLANG .' WHERE (level>=' . $camila_q_level . ' OR url=' . $camila_q_self . " ) AND ((filter='' OR filter LIKE '%-%' OR filter LIKE " . $camila_q_grp_in . ') OR (share_key = ' . $camila_q_skey . ")) AND active='yes' AND (". CAMILA_TABLE_PAGES .".url = ".CAMILA_TABLE_PLANG.".page_url) AND lang=".$_CAMILA['db']->qstr($_CAMILA['lang'])." ORDER BY label_order";

  //echo $query;
  
  $ADODB_FETCH_MODE = ADODB_FETCH_ASSOC;
  $result = $_CAMILA['db']->Execute($query);
  if ($result === false)
      camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());

  global $camila_linkset;
  $camila_linkset = new CHAW_linkset();
  $_SERVER['PHP_SELF'] = basename($_SERVER['PHP_SELF']);
  $currentparent = basename($_SERVER['PHP_SELF']);
  $urlfound = false;

  $camila_parents = array();
  $camila_titles = array();
  $camila_visible = array();

  
  while (!$result->EOF) {
      $camila_visible[$result->fields['url']] = $result->fields['visible'];
      $camila_parents[$result->fields['url']] = $result->fields['parent'];
      $camila_titles[$result->fields['url']] = $result->fields['short_title'];
      $camila_menu_links[$result->fields['url']] = new CHAW_link($result->fields['short_title'], $result->fields['url']);
      $camila_menu_links[$result->fields['url']]->set_br(0);

      if ($result->fields['url'] == CAMILA_LOGIN_HOME)
          $_CAMILA['app_title'] = $result->fields['full_title'];

      if ($result->fields['parent'] != '')
          $currentparent = $result->fields['parent'];

      if ($_SERVER['QUERY_STRING'] != '')
          $url = $_SERVER['PHP_SELF'] . '?' . $_SERVER['QUERY_STRING'];
      else
          $url = $_SERVER['PHP_SELF'];
      $_t = explode('?', $result->fields['url']);

      if (( (strpos($url, $result->fields['url']) === 0) || (($_t[0]==$_SERVER['PHP_SELF']) && ( (strpos($url, 'camila_'.$_t[1]) !== false) || (isset($_REQUEST['camila_'.$_t[1]])        )   )) ) && (!isset($_CAMILA['page_url']) || strlen($result->fields['url']) > strlen($_CAMILA['page_url']))) {
          $urlfound = true;
          $currentfulltitleparent = $result->fields['full_title'];
          $_CAMILA['page_share_key'] = $result->fields['share_key'];
          $_CAMILA['page_parent'] = $result->fields['parent'];
          $_CAMILA['page_url'] = $result->fields['url'];
          $_CAMILA['page_login'] = $result->fields['login'];
          $_CAMILA['page_short_title'] = $result->fields['short_title'];
          $_CAMILA['page_full_title'] = $result->fields['full_title'];
          $_CAMILA['page_title_color'] = $result->fields['title_color'];
          $_CAMILA['page_title_boxcolor'] = $result->fields['title_boxcolor'];
          $_CAMILA['page_title_attributes'] = $result->fields['title_attributes'];
          $_CAMILA['page_dos_threshold'] = $result->fields['dos_threshold'];
      }

      $result->MoveNext();
  }

  // Access denied
  if (!$urlfound)
      camila_error_page(camila_get_translation('camila.pageforbidden'));

  if ($_CAMILA['page_dos_threshold'] > 0)
      include(CAMILA_DIR . 'header_dos_threshold.php');

  if (isset($_REQUEST['camila_txt'])) {
      ob_start();
  }

  if (isset($_REQUEST['camila_preferences'])) {
      include(CAMILA_DIR . 'preferences.inc.php');
  } elseif (isset($_REQUEST['camila_soap'])) {
      include(CAMILA_DIR . 'export/camila_soap.php');
      $_CAMILA['page'] = new CAMILA_SOAP_deck($_CAMILA['page_short_title']);
  } elseif (isset($_REQUEST['camila_json'])) {
      include(CAMILA_DIR . 'export/camila_json.php');
      $_CAMILA['page'] = new CAMILA_JSON_deck($_CAMILA['page_short_title']);
  } elseif (isset($_REQUEST['camila_hessian'])) {
      include(CAMILA_DIR . 'export/camila_hessian.php');
      $_CAMILA['page'] = new CAMILA_HESSIAN_deck($_CAMILA['page_short_title']);
  } elseif (isset($_REQUEST['camila_js'])) {
      include(CAMILA_DIR . 'export/camila_js.php');
      $_CAMILA['page'] = new CAMILA_JS_deck($_CAMILA['page_short_title']);
  } elseif (isset($_REQUEST['camila_pdf'])) {
      if ($_REQUEST['camila_pdf'] != '') {
          include(CAMILA_DIR . 'export/camila_pdf.php');
          $_CAMILA['page'] = new CAMILA_PDF_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);
      } else {
          include(CAMILA_DIR . 'export.php');
      }
  } elseif (isset($_REQUEST['camila_rtf'])) {
      if ($_REQUEST['camila_rtf'] != '') {
          include(CAMILA_DIR . 'export/camila_rtf.php');
          $_CAMILA['page'] = new CAMILA_RTF_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);
      } else {
          include(CAMILA_DIR . 'export.php');
      }
  } elseif (isset($_REQUEST['camila_csv'])) {
      if ($_REQUEST['camila_csv'] != '') {
          include(CAMILA_DIR . 'export/camila_csv.php');
          $_CAMILA['page'] = new CAMILA_CSV_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);
      } else {
          include(CAMILA_DIR . 'export.php');
      }
  } elseif (isset($_REQUEST['camila_xls'])) {
      if ($_REQUEST['camila_xls'] != '') {
          include(CAMILA_DIR . 'export/camila_xls.php');
          $_CAMILA['page'] = new CAMILA_XLS_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);

      } else {
          include(CAMILA_DIR . 'export.php');
      } 
  } elseif (isset($_REQUEST['camila_ods'])) {
      if ($_REQUEST['camila_ods'] != '') {
          include(CAMILA_DIR . 'export/camila_ods.php');
          $_CAMILA['page'] = new CAMILA_ODS_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);

      } else {
          include(CAMILA_DIR . 'export.php');
      } 
  } elseif (isset($_REQUEST['camila_xml2pdf'])) {
      if ($_REQUEST['camila_xml2pdf'] != '') {
          include(CAMILA_DIR . 'export/camila_xml2pdf.php');
          $_CAMILA['page'] = new CAMILA_XML2PDF_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);
      } else {
          $_CAMILA['page'] = new CHAW_deck(camila_get_translation('camila.export.options'), HAW_ALIGN_LEFT, HAW_OUTPUT_AUTOMATIC);
          include(CAMILA_DIR . 'export.inc.php');
      }
  } elseif (isset($_REQUEST['camila_print']) && $_REQUEST['camila_print'] == 'save') {
      include(CAMILA_DIR . 'export.php');
  } elseif (isset($_REQUEST['camila_inline'])) {
      include(CAMILA_DIR . 'export/camila_inline.php');
      $_CAMILA['page'] = new CAMILA_INLINE_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);
  } elseif (isset($_REQUEST['camila_bookmark'])) {
      if ($_REQUEST['camila_bookmark'] != '') {
          $_CAMILA['page'] = new CHAW_deck(camila_get_translation('camila.export.options'), HAW_ALIGN_LEFT, HAW_OUTPUT_AUTOMATIC);
          include(CAMILA_DIR . 'bookmark.inc.php');
      } 
  } elseif (isset($_REQUEST['camila_gva'])) {
      include(CAMILA_DIR . 'export/camila_gva.php');
      $_CAMILA['page'] = new CAMILA_GVA_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);  
  } elseif (isset($_REQUEST['camila_xml'])) {
      include(CAMILA_DIR . 'export/camila_xml.php');
      $_CAMILA['page'] = new CAMILA_XML_deck($_CAMILA['page_short_title'], HAW_ALIGN_CENTER, HAW_OUTPUT_AUTOMATIC);  
  } else {
      $_CAMILA['page'] = new CHAW_deck($_CAMILA['page_short_title'], HAW_ALIGN_LEFT, HAW_OUTPUT_AUTOMATIC);
  }

  if (session_id())
      $_CAMILA['page']->enable_session();

  $_CAMILA['page']->disable_cache();

  if ($_CAMILA['page']->camila_exporting() && isset($_REQUEST['camila_export_title']))
      $_CAMILA['page_full_title'] = $_REQUEST['camila_export_title'];

  require 'deck_settings.php';

  //Authentication required...
  if (($_CAMILA['page_login']) && (($users == 0) || ($camila_auth_fail)) && (($_CAMILA['page_share_key']!=$_REQUEST['camila_share_key']) || ($_REQUEST['camila_share_key']=='')) ) {

      $_CAMILA['page']->use_simulator(CAMILA_CSS_DIR.'skin0.css');

      $_CAMILA['auth_page']=true;

      $camila_mfa_p = camila_mfa_pending();
      if ($camila_mfa_p !== null) {
          // Password accepted, code still missing: the code form, not the password one.
          camila_mfa_render($camila_mfa_p);
          require_once(CAMILA_DIR.'footer.php');
          exit();
      }

      if (isset($_REQUEST['submit']))
          $_CAMILA['auth_failed']=true;

      $c1 = '';
      $c2 = '';
      $c3 = '';

      camila_challenge_numbers($c1, $c2, $c3);

      if (!isset($_COOKIE['camila_lbox']) || isset($_REQUEST['lbox']) || !CAMILA_CHALLENGE_LOGIN) {

          if ($_CAMILA['output'] == HAW_OUTPUT_AUTOMATIC && CAMILA_CHALLENGE_LOGIN) {
          if (!isset($_COOKIE['camila_lbox']))
                  $camila_link = new CHAW_link(camila_get_translation('camila.storepasswordonbrowser'), 'javascript:store()');
              else
                  $camila_link = new CHAW_link(camila_get_translation('camila.login.pwd'), 'login.php');
          
              $camila_link->set_br(0);
     
              $camila_linkset->add_link($camila_link);
          $_CAMILA['page']->add_linkset($camila_linkset);

          }
          /*if (CAMILA_CHALLENGE_LOGIN)
              $login_text = new CHAW_text(camila_get_translation('camila.login.num'), $_CAMILA['page_title_attributes']);
          else
              $login_text = new CHAW_text(camila_get_translation('camila.login.pwd'), $_CAMILA['page_title_attributes']);
          $login_text->set_color($_CAMILA['page_title_color'], $_CAMILA['page_title_boxcolor']);
          $login_text->set_br(2);
          
          $_CAMILA['page']->add_text($login_text);*/
          if (!CAMILA_ANON_LOGIN)
              include(CAMILA_DIR.'login_nojs.php');
          else
              include(CAMILA_DIR.'login_anon.php');

      }

      else {

          $camila_link = new CHAW_link(camila_get_translation('camila.login.num'), 'login.php?lbox=classic');
          $camila_link->set_br(0);

          $camila_linkset->add_link($camila_link);

          $camila_link = new CHAW_link(camila_get_translation('camila.resetpasswordonbrowser'), 'javascript:reset()');
          $camila_link->set_br(0);
          
          $camila_linkset->add_link($camila_link);
          
          $login_text = new CHAW_text(camila_get_translation('camila.login.pwd'), $_CAMILA['page_title_attributes']);
          $login_text->set_color($_CAMILA['page_title_color'], $_CAMILA['page_title_boxcolor']);
          $login_text->set_br(2);
          
          $_CAMILA['page']->add_linkset($camila_linkset);
          $_CAMILA['page']->add_text($login_text);
          
          $myLogin = new CHAW_getpwd($c1, $c2, $c3);
          $_CAMILA['page']->add_userdefined($myLogin);
      }

      require_once(CAMILA_DIR.'footer.php');

      exit();
  } else {
      if (!(isset($_REQUEST['camila_print']))) {
          if ($_CAMILA['user_preferences']['c_sk'] != '')
              $_CAMILA['skin'] = $_CAMILA['user_preferences']['c_sk'];
          if ($_CAMILA['javascript_enabled'] == 1 && $_CAMILA['skin'] == 0)
              $_CAMILA['skin'] = CAMILA_DEFAULT_JS_SKIN;
          $_CAMILA['page']->use_simulator(CAMILA_CSS_DIR.'skin' . $_CAMILA['skin'] . '.css?v='.date("mdy"));
      } else {
          $_CAMILA['page']->use_simulator(CAMILA_CSS_DIR.'print.css');
      }
  }

  $_isTotemUser = strncasecmp($_CAMILA['user'] ?? '', 'totem', 5) === 0;

  if (!$_CAMILA['page']->camila_exporting() && !isset($_REQUEST['camila_popup'])) {

      //if ($_CAMILA['page_url'] != CAMILA_HOME)
      //    $_CAMILA['page']->camila_collapsible_start('menu');

      $camila_currpage = $_CAMILA['page_url'];
      $camila_mcount = 0;
      $camila_menu_levels = array();

      while ($camila_currpage != '') {
          $camila_menu_levels[$camila_mcount] = $camila_currpage;
          $camila_currpage = $camila_parents[$camila_currpage];
          $camila_mcount++;
      }

      //  $camila_menu = new CHAW_menu($camila_parents, $camila_titles, $camila_visible);
      if (isset($_CAMILA['user_group']) && $_CAMILA['user_group'] != '')
          $query = "SELECT url,active,visible,label_order,full_title,short_title,parent,login FROM " . CAMILA_TABLE_PAGES . ",".CAMILA_TABLE_PLANG." WHERE level>=$_CAMILA[user_level] AND (filter NOT LIKE '%-" . $_CAMILA["user_group"] . "%')  AND (filter='' OR filter LIKE '%-%' OR filter='" . $_CAMILA["user_group"] . "' OR filter LIKE '%" . $_CAMILA["user_group"] . "%') AND visible='yes' AND active='yes' AND (". CAMILA_TABLE_PAGES .".url = ".CAMILA_TABLE_PLANG.".page_url) AND lang=".$_CAMILA['db']->qstr($_CAMILA['lang'])." ORDER by label_order";
      else
          $query = "SELECT url,active,visible,label_order,full_title,short_title,parent,login FROM " . CAMILA_TABLE_PAGES . ",".CAMILA_TABLE_PLANG." WHERE level>=$_CAMILA[user_level] AND visible='yes' AND active='yes' AND (". CAMILA_TABLE_PAGES .".url = ".CAMILA_TABLE_PLANG.".page_url) AND lang=".$_CAMILA['db']->qstr($_CAMILA['lang'])." ORDER by label_order";

      $ADODB_FETCH_MODE = ADODB_FETCH_ASSOC;
      $result = $_CAMILA['db']->Execute($query);
      if ($result === false)
          camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());

      global $camila_linkset_items;
      $camila_linkset_items = 0;

      $counter = 0;

      while (!$result->EOF) {
          $jarr[$counter] = $result->fields;
          $counter++;
          $camila_link = new CHAW_link($result->fields['short_title'], $result->fields['url']);
          $camila_link->set_br(0);
          //if ($_SERVER['PHP_SELF'] != $result->fields["url"])
          //echo basename($_SERVER['REQUEST_URI']);
          //echo $_CAMILA["page_url"]."/".$result->fields["parent"];
          if (in_array($_CAMILA['page_url'], $camila_parents))
              //if (strpos(basename($_SERVER['REQUEST_URI']),$result->fields["url"])!==0)
              if (($result->fields['parent'] == $_CAMILA['page_url']) || (($result->fields['parent'] == '') && ($_CAMILA['page_url'] == CAMILA_LOGIN_HOME || $_CAMILA['page_url'] == CAMILA_HOME)))
                  if ($result->fields['visible'] == 'yes' && $_CAMILA['page_parent'] != '') {
                      $camila_linkset->add_link($camila_link);
                      $camila_linkset_items++;
                  }
          if (!in_array($_CAMILA['page_url'], $camila_parents))
              //if (strpos(basename($_SERVER['REQUEST_URI']),$result->fields['url'])!==0)
              if (($result->fields['parent'] == $_CAMILA['page_parent']) || (($result->fields['parent'] == '') && ($_CAMILA['page_url'] == CAMILA_LOGIN_HOME || $_CAMILA['page_url'] == CAMILA_HOME)))
                  if ($result->fields['visible'] == 'yes' && $_CAMILA['page_parent'] != '') {
                      $camila_linkset->add_link($camila_link);
                      $camila_linkset_items++;
                  }
          $result->MoveNext();
      }

      //camila_utf8_decode_array($jarr);
	  

      if ($_CAMILA['user_loggedin'] == 1) {

		if (!$_isTotemUser) $_CAMILA['mainmenu'] = $jarr;

		$code .= "<script language=\"javascript\" src=\"".CAMILA_DIR."js/jquery/jquery.min.js?v=2025\"></script>\n";

		if (!defined('CAMILA_APPLICATION_UI_KIT') || (defined('CAMILA_APPLICATION_UI_KIT') && CAMILA_APPLICATION_UI_KIT == 'bootstrap3')) {
			$code .="<script src=\"".CAMILA_LIB_DIR."bootstrap/js/bootstrap.min.js\"></script>\n";
		}
		$code .="<script src=\"".CAMILA_DIR."js/jquery/jquery.poshytip.js\"></script>\n";
		$code .="<script src=\"".CAMILA_DIR."js/x-editable/jquery-editable-poshytip.min.js\"></script>\n";
		$code .="<link href=\"".CAMILA_DIR."css/x-editable/jquery-editable.css\" rel=\"stylesheet\">\n";

        $_CAMILA['page']->camila_add_js($code);
      }

      $camila_linkset_sep = new CHAW_text(' ' . CAMILA_LINKSET_SEPARATOR . ' ');
      $camila_linkset_sep->set_br(0);

      $camila_temp_text = new CHAW_text(camila_get_translation('camila.youarein'), HAW_TEXTFORMAT_SMALL | HAW_TEXTFORMAT_ITALIC);
      $camila_temp_text->set_br(0);

      $camila_menu_has_items = false;
      if (is_array($_CAMILA['mainmenu']) || is_object($_CAMILA['mainmenu'])) {
          foreach ($_CAMILA['mainmenu'] as $camila_mm_item) {
              if ($camila_mm_item['parent'] == '') {
                  $camila_menu_has_items = true;
                  break;
              }
          }
      }

      if ($_CAMILA['user_loggedin'] && $camila_menu_has_items) {
          $_CAMILA['page']->add_text($camila_temp_text);
          //$_CAMILA['page']->add_text($camila_linkset_sep);
          $camila_link = new CHAW_link(camila_get_translation('camila.homemenu'), CAMILA_HOME);
          $camila_link->set_br(0);
          $_CAMILA['page']->add_link($camila_link);
          $_CAMILA['page']->add_text($camila_linkset_sep);
      }

      //$camila_temp_text = new CHAW_text($camila_menu_links[$camila_menu_levels[$camila_mcount-1]]->label." ", HAW_TEXTFORMAT_SMALL | HAW_TEXTFORMAT_ITALIC);
      //$camila_temp_text->set_br(0);

      for ($camila_i = $camila_mcount - 1; $camila_i > 0; $camila_i--) {
          $_CAMILA['page']->add_link($camila_menu_links[$camila_menu_levels[$camila_i]]);
          $_CAMILA['page']->add_text($camila_linkset_sep);
      }

      $camila_temp_text = new CHAW_text($_CAMILA['page_short_title']);
      $camila_temp_text->set_br(0);
      $camila_temp_text2 = new CHAW_text('');
      $camila_temp_text2->set_br(2);

      if ($camila_mcount > 0 && basename($_SERVER['PHP_SELF']) != CAMILA_HOME) {
          $_CAMILA['page']->add_text($camila_temp_text);
      } else
          $_CAMILA['page']->add_text($camila_temp_text2);

      if ($camila_linkset_items > 0 && $camila_mcount > 0) {
          $camila_temp_text2 = new CHAW_text('');
		  $camila_temp_text2->set_br(2);
		  $_CAMILA['page']->add_text($camila_temp_text2);
		  $_CAMILA['page']->add_linkset($camila_linkset);
      }

      //if ($_CAMILA['page_url'] != CAMILA_HOME)
      //    $_CAMILA['page']->camila_collapsible_end();
  }


  //$text = new CHAW_text($_CAMILA['page_full_title'], $_CAMILA['page_title_attributes']);
  //$text->set_br(1);
  //$text->set_color($_CAMILA['page_title_color'], $_CAMILA['page_title_boxcolor']);
  //$_CAMILA['page']->add_text($text);

if (!$_isTotemUser && !$_CAMILA['page']->camila_exporting())
{
  $query = 'select * from ' . CAMILA_APPLICATION_PREFIX.'camila_bookmarks where base_url='.$_CAMILA['db']->qstr(basename($_SERVER['PHP_SELF'])) . ' and lang=' . $_CAMILA['db']->qstr($_CAMILA['lang']) . ' order by sequence';
  $result = $_CAMILA['db']->Execute($query);
  if ($result === false)
      camila_error_page(camila_get_translation('camila.sqlerror') . ' ' . $_CAMILA['db']->ErrorMsg());
  $bookmark_count = 0;

  $camila_linkset_sep = new CHAW_text(' ' . camila_get_translation('camila.export.separator') . ' ');
  $camila_linkset_sep->set_br(0);


  while (!$result->EOF) {

      if ($bookmark_count >0)
          $_CAMILA['page']->add_text($camila_linkset_sep);
	  else
	  {
		  //div
		  $myDivOpen = new HAW_raw(HAW_HTML, '<div class="bmbox">');
		  $_CAMILA['page']->add_raw($myDivOpen);
		  //$text = new CHAW_text('');
		  //$text->set_br(1);
		  //$_CAMILA['page']->add_text($text);
	  }

      $camila_link = new CHAW_link($result->fields['title'], $result->fields['url']);
      $camila_link->set_css_class('btn btn-sm btn-default');
	  $camila_link->set_br(0);
      $_CAMILA['page']->add_link($camila_link);

      $bookmark_count++;
      $result->MoveNext();
  }

  if ($bookmark_count == 0)
  {
  }
  else
  {
	  $myDivOpen = new HAW_raw(HAW_HTML, '</div>');
	  $_CAMILA['page']->add_raw($myDivOpen);
  }
}
  $code = '<script>document.title="' . CAMILA_APPLICATION_NAME . ' - ' . str_replace("'", "\'", $_CAMILA['page_full_title']) . '"</script>';
  $js = new CHAW_js($code);
  $_CAMILA['page']->add_userdefined($js);

require('../../camila/views/cf_worktable_rebuild.inc.php');

 
?>