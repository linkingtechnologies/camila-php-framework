<?php
namespace splitbrain\phpcli;


define( 'XMLS_PREFIX_MAXLEN', 20);
require_once __DIR__ .'/../../vendor/adodb/adodb-php/adodb-xmlschema03.inc.php';
require __DIR__ . '/../../vendor/autoload.php';


use ZipArchive;
use CamilaApp;
use CamilaPlugins;

use lebedevsergey\ODT2XHTML\Helpers\FilesHelper;
use lebedevsergey\ODT2XHTML\ODT2XHTML;


/**
 * Class CLI
 *
 * Your commandline script should inherit from this class and implement the abstract methods.
 *
 * @author Andreas Gohr <andi@splitbrain.org>
 * @license MIT
 */
abstract class CLI extends Base
{
    /**
     * System is unusable.
     *
     * @param string $message
     * @param array $context
     *
     * @return void
     */
    public function emergency($message, array $context = array())
    {
        $this->log('emergency', $message, $context);
    }

    /**
     * Action must be taken immediately.
     *
     * Example: Entire website down, database unavailable, etc. This should
     * trigger the SMS alerts and wake you up.
     *
     * @param string $message
     * @param array $context
     */
    public function alert($message, array $context = array())
    {
        $this->log('alert', $message, $context);
    }

    /**
     * Critical conditions.
     *
     * Example: Application component unavailable, unexpected exception.
     *
     * @param string $message
     * @param array $context
     */
    public function critical($message, array $context = array())
    {
        $this->log('critical', $message, $context);
    }

    /**
     * Runtime errors that do not require immediate action but should typically
     * be logged and monitored.
     *
     * @param string $message
     * @param array $context
     */
    public function error($message, array $context = array())
    {
        $this->log('error', $message, $context);
    }

    /**
     * Exceptional occurrences that are not errors.
     *
     * Example: Use of deprecated APIs, poor use of an API, undesirable things
     * that are not necessarily wrong.
     *
     * @param string $message
     * @param array $context
     */
    public function warning($message, array $context = array())
    {
        $this->log('warning', $message, $context);
    }



    /**
     * Normal but significant events.
     *
     * @param string $message
     * @param array $context
     */
    public function notice($message, array $context = array())
    {
        $this->log('notice', $message, $context);
    }

    /**
     * Interesting events.
     *
     * Example: User logs in, SQL logs.
     *
     * @param string $message
     * @param array $context
     */
    public function info($message, array $context = array())
    {
        $this->log('info', $message, $context);
    }

    /**
     * Detailed debug information.
     *
     * @param string $message
     * @param array $context
     */
    public function debug($message, array $context = array())
    {
        $this->log('debug', $message, $context);
    }

    /**
     * @param string $level
     * @param string $message
     * @param array $context
     */
    public function log($level, $message, array $context = array())
    {
        $this->logMessage($level, $message, $context);
    }
	
	public function registerDefaultCommands(Options $options) {
		$options->registerCommand('exe-remote-cmd', 'Execute remote command');
		$options->registerArgument('url', 'Remote URL', true, 'exe-remote-cmd');
		$options->registerArgument('cmd', 'Command', true, 'exe-remote-cmd');
	}

	public function registerMasterCommands(Options $options) {
		$options->registerCommand('create-app', 'Create new App');
        $options->registerArgument('slug', 'App slug', true, 'create-app');
		$options->registerArgument('template', 'App template', true, 'create-app');
		$options->registerArgument('lang', 'App language', true, 'create-app');
		
		$options->registerCommand('execute-schema', 'Execute AXMLS schema');
		$options->registerArgument('dbplatform', '', true, 'execute-schema');
		$options->registerArgument('dbhost', '', true, 'execute-schema');
		$options->registerArgument('dbname', '', true, 'execute-schema');
		$options->registerArgument('dbuser', '', true, 'execute-schema');
		$options->registerArgument('dbpass', '', true, 'execute-schema');
		$options->registerArgument('xmlschema', '', true, 'execute-schema');
	}
	
	public function handleMasterCommands(Options $options) {
		error_reporting(E_ERROR | E_PARSE);
	    switch ($options->getCmd()) {
            case 'create-app':
				$this->createApp($options);
                break;
			case 'exe-remote-cmd':
				$this->executeRemoteCommand($options);
                break;
            case 'execute-schema':
				$this->executeSchema($options);
                break;
			default:
                $this->error('No known command was called, we show the default help instead:');
                echo $options->help();
                exit;
        }
	}
	
	public function registerAppCommands(Options $options) {
		$options->registerCommand('init-app', 'Create new App');
        $options->registerArgument('lang', 'App language', true, 'init-app');
		
		$options->registerCommand('install-plugin', 'Install plugin');
        $options->registerArgument('name', 'Plugin name', true, 'install-plugin');
		$options->registerArgument('lang', 'Plugin language', true, 'install-plugin');

		$options->registerCommand('init-plugin', 'Init plugin');
        $options->registerArgument('name', 'Plugin name', true, 'init-plugin');
		$options->registerArgument('lang', 'Plugin language', true, 'init-plugin');
		
		$options->registerCommand('set-config-var', 'Set config var');
        $options->registerArgument('name', 'Config var name', true, 'set-config-var');
		$options->registerArgument('value', 'Config var value', true, 'set-config-var');
		
		$options->registerCommand('show-plugin-info', 'Show plugin info');
        $options->registerArgument('name', 'Plugin name', true, 'show-plugin-info');
		
		$options->registerCommand('generate-plugin-docs', 'Generate plugin docs');
        $options->registerArgument('name', 'Plugin name', true, 'generate-plugin-docs');

		$options->registerCommand('mcp-oauth', 'OAuth for the MCP endpoint: enable, disable, status, revoke <username>');
		$options->registerArgument('action', 'enable | disable | status | revoke', true, 'mcp-oauth');
		$options->registerArgument('username', 'User whose MCP grants are revoked (revoke only)', false, 'mcp-oauth');

		$options->registerCommand('mfa', 'Multi-factor authentication: init, enable, disable, status [username], reset <username>');
		$options->registerArgument('action', 'init | enable | disable | status | reset', true, 'mfa');
		$options->registerArgument('username', 'User (status: optional, reset: required)', false, 'mfa');

		$options->registerCommand('api-tokens', 'API tokens (users.token) kept as hashes: status, hash, enable, disable');
		$options->registerArgument('action', 'status | hash | enable | disable', true, 'api-tokens');

		$options->registerCommand('login-audit', 'Login audit table: status, enable, disable, purge [days]');
		$options->registerArgument('action', 'status | enable | disable | purge', true, 'login-audit');
		$options->registerArgument('days', 'Keep this many days (purge only; default CAMILA_LOGIN_AUDIT_DAYS or 365)', false, 'login-audit');
	}
	
	public function handleAppCommands(Options $options) {
		switch ($options->getCmd()) {
            case 'init-app':
				$this->initApp($options);
                break;
			case 'install-plugin':
				$this->installPlugin($options);
                break;
			case 'init-plugin':
				$this->initPlugin($options);
                break;
			case 'set-config-var':
				$this->setConfigVar($options);
                break;
			case 'show-plugin-info':
				$this->showPluginInfo($options);
                break;
			case 'generate-plugin-docs':
				$this->generatePluginDocs($options);
                break;
			case 'mcp-oauth':
				$this->mcpOAuth($options);
                break;
			case 'mfa':
				$this->mfa($options);
                break;
			case 'api-tokens':
				$this->apiTokens($options);
                break;
			case 'login-audit':
				$this->loginAudit($options);
                break;
			case 'exe-remote-cmd':
				$this->executeRemoteCommand($options);
                break;
            default:
                $this->error('No known command was called, we show the default help instead:');
                echo $options->help();
                exit;
        }
	}

	public function executeRemoteCommand(Options $options) {
		$url = $options->getArgs()[0];
		$cmd = $options->getArgs()[1];
		$url = $url.'/cf_api.php/cli';
		$c = array('command' => $cmd);
		$content = json_encode($c);
		$curl = curl_init($url);
		curl_setopt($curl, CURLOPT_VERBOSE, false);
		curl_setopt($curl, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($curl, CURLOPT_HEADER, true);
		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_POST, true);
		curl_setopt($curl, CURLOPT_POSTFIELDS, $content);
		curl_setopt($curl, CURLOPT_HTTPHEADER, array('X-API-Key: ' . \CAMILA_CLI_REMOTE_KEY,'Content-Type: application/json')); 
		$response = curl_exec($curl);
		$status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
		if ($status != 201 && $status != 200) {
			die("Error: call to URL $url failed with status $status, response $response, curl_error " . curl_error($curl) . ", curl_errno " . curl_errno($curl));
		}

		curl_close($curl);
		echo $response;
		//$response = json_decode($json_response, true);
	}
	
	/*protected function createApp(Options $options) {
		$slug = $options->getArgs()[0];
		$template = $options->getArgs()[1];
		$lang = $options->getArgs()[2];
		if (is_dir('app/'.$slug)) {
			$this->error('Slug already in use!');
		} else {
			$zipFile = bin2hex(random_bytes(10)).'.zip';
			file_put_contents('app/'.$zipFile, file_get_contents('https://github.com/linkingtechnologies/camila-php-framework-app-template-'.$template.'/archive/refs/heads/main.zip'));
			$zip = new ZipArchive;
			if ($zip->open('app/'.$zipFile) === TRUE) {
				$zip->extractTo('app/');
				$zip->close();
				rename('app/camila-php-framework-app-template-'.$template.'-main', 'app/'.$slug);
				unlink('app/'.$zipFile);
				$this->success('App ' . $options->getArgs()[0] . ' created!');
				echo shell_exec('cd app && cd ' . $slug . ' && php cli.php init-app ' . $lang);
			} else {
				$this->error('Error extracting template zip file');
			}
		}
	}*/
	
	protected function createApp(Options $options) {
		$slug = $options->getArgs()[0];
		$template = $options->getArgs()[1];
		$lang = $options->getArgs()[2];
		if (is_dir('app/'.$slug)) {
			$this->error('Slug already in use!');
		} else {
			$zipFile = bin2hex(random_bytes(10)).'.zip';
			$templateSrc = 'https://github.com/linkingtechnologies/camila-php-framework-app-template-'.$template.'/archive/refs/heads/main.zip';

			/*$handle = fopen($templateSrc, "rb");
			$contents = fread($handle, filesize($templateSrc));
			fclose($handle);*/
			/*if (!file_get_contents($templateSrc)){
				echo ":-(";
			}*/
			if (file_put_contents('app/'.$zipFile, file_get_contents($templateSrc))) {
				$zip = new ZipArchive;
				if ($zip->open('app/'.$zipFile) === TRUE) {
					$zip->extractTo('app/');
					$zip->close();
					rename('app/camila-php-framework-app-template-'.$template.'-main', 'app/'.$slug);
					unlink('app/'.$zipFile);
					$this->success('App ' . $options->getArgs()[0] . ' created!');
					//echo shell_exec('cd app && cd ' . $slug . ' && php cli.php init-app ' . $lang);
				} else {
					$this->error('Error extracting template zip file');
				}
			} else {
					$this->error('Error downloading template zip file ' . $templateSrc);
				}
			
		}
	}
	
	protected function initApp(Options $options) {
		$lang = $options->getArgs()[0];

		$camilaApp = new CamilaApp();

		$db = NewADOConnection(CAMILA_DB_DSN);

		$camilaApp->db = $db;
		$camilaApp->lang = $lang;

		$camilaApp->resetTables(CAMILA_TABLES_DIR);	
	}
	
	protected function installPlugin(Options $options) {
		$name = $options->getArgs()[0];
		$lang = $options->getArgs()[1];
		if (is_dir('plugins/'.$name)) {
			$this->error('Plugin already in use!');
		} else {
			$zipFile = bin2hex(random_bytes(10)).'.zip';
			file_put_contents('plugins/'.$zipFile, file_get_contents('https://github.com/linkingtechnologies/camila-php-framework-app-plugin-'.$name.'/archive/refs/heads/main.zip'));
			$zip = new ZipArchive;
			if ($zip->open('plugins/'.$zipFile) === TRUE) {
				$zip->extractTo('plugins/');
				$zip->close();
				rename('plugins/camila-php-framework-app-plugin-'.$name.'-main', 'plugins/'.$name);
				unlink('plugins/'.$zipFile);
				$myfile = fopen('plugins/'.$name . '/conf/repo.json', 'w') or die("Unable to open file for repo info!");
				$txt = $this->getRepositoryInfo($name);
				fwrite($myfile, $txt);
				fclose($myfile);
				global $_CAMILA;
				//CamilaPlugins::install($_CAMILA['db'], $lang, $name);
				$this->success('Plugin ' . $options->getArgs()[0] . ' installed!');
			} else {
				$this->error('Error extracting template zip file');
			}
		}
	}

	protected function initPlugin(Options $options) {
		$name = $options->getArgs()[0];
		$lang = $options->getArgs()[1];
		if (!is_dir('plugins/'.$name)) {
			$this->error('Plugin ' . $name . ' not installed!');
		} else {
			global $_CAMILA;
			CamilaPlugins::install($_CAMILA['db'], $lang, $name);
			$this->success('Plugin ' . $options->getArgs()[0] . ' initialized!');
			CamilaPlugins::setRepositoryInformation($name);
		}
	}
	
	protected function showPluginInfo(Options $options) {
		$name = $options->getArgs()[0];
		$this->info($this->getRepositoryInfo($name));
	}

	protected function setConfigVar(Options $options) {
		$name = $options->getArgs()[0];
		$value = $options->getArgs()[1];
		
		$reading = fopen('var/1270014001.inc.php', 'r');
		$writing = fopen('var/1270014001.inc.php.tmp', 'w');
		$replaced = false;

		while (!feof($reading)) {
			$line = fgets($reading);
			if (stristr($line, $name) && stristr($line, 'define')) {
				$line = "define('".$name."', '".$value."');\r\n";
				$replaced = true;
				$this->success('Var ' . $name . ' set to ' . $value);
			}
			fputs($writing, $line);
		}
		fclose($reading);
		fclose($writing);
		// might as well not overwrite the file if we didn't replace anything
		if ($replaced) 
		{
			rename('var/1270014001.inc.php', 'var/1270014001.inc.php.old');
			rename('var/1270014001.inc.php.tmp', 'var/1270014001.inc.php');
			unlink('var/1270014001.inc.php.old');
		} else {
			$this->error('Var ' . $name . ' not found!');
			unlink('var/1270014001.inc.php.tmp');
		}
	}
	
	/**
	 * OAuth for cf_api.php/mcp (camila/specs/mcp/oauth/design.md §4.1).
	 * enable writes the discovery file of this app, which is also the switch;
	 * disable removes it; status checks both; revoke ends a user's grants.
	 */
	protected function mcpOAuth(Options $options) {
		require_once(__DIR__ . '/../api/cf_oauth.inc.php');
		$args = $options->getArgs();
		$action = $args[0] ?? '';
		$file = \CamilaOAuth::discoveryFile();
		$dir = dirname($file);
		$htaccess = $dir . '/.htaccess';

		switch ($action) {
			case 'enable':
				if (!\CamilaOAuth::isConfigured()) {
					$this->error('CAMILA_MCP_OAUTH_RESOURCE is missing or invalid: it must be https://<host>/<path>/cf_api.php/mcp (http only on localhost).');
					return;
				}
				if (!\CamilaOAuth::ensureTables()) {
					$this->error('Cannot create the OAuth tables.');
					return;
				}
				if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
					$this->error('Cannot create ' . $dir);
					return;
				}
				// Atomic replace: a request never reads a half-written document.
				$tmp = $file . '.tmp';
				if (file_put_contents($tmp, \CamilaOAuth::discoveryDocument()) === false || !rename($tmp, $file)) {
					@unlink($tmp);
					$this->error('Cannot write ' . $file);
					return;
				}
				// Apache only: the file has no extension. nginx needs its own
				// location block (see the design document).
				file_put_contents($htaccess, "<Files \"openid-configuration\">\n    ForceType application/json\n</Files>\n");
				$this->success('OAuth enabled. Discovery: ' . \CamilaOAuth::issuer() . '/.well-known/openid-configuration');
				$this->info('MCP server URL for Claude: ' . \CamilaOAuth::resource());
				return;

			case 'disable':
				@unlink($file);
				@unlink($htaccess);
				$this->success('OAuth disabled: cf_api.php/mcp and cf_api.php/oauth/* now answer 404. Existing tokens are kept but unusable.');
				return;

			case 'status':
				$this->info('CAMILA_MCP_OAUTH_RESOURCE: ' . (defined('CAMILA_MCP_OAUTH_RESOURCE') ? CAMILA_MCP_OAUTH_RESOURCE : '(not defined)'));
				$this->info('Configured: ' . (\CamilaOAuth::isConfigured() ? 'yes' : 'no'));
				$exists = is_file($file);
				$this->info('Discovery file: ' . ($exists ? 'present' : 'absent') . ' (' . $file . ')');
				if ($exists && \CamilaOAuth::isConfigured()) {
					$this->info('Discovery file up to date: ' . (file_get_contents($file) === \CamilaOAuth::discoveryDocument() ? 'yes' : 'no, run mcp-oauth enable again'));
				}
				global $_CAMILA;
				$tables = array_map('strtolower', $_CAMILA['db']->MetaTables('TABLES') ?: []);
				foreach (\CamilaOAuth::TABLES as $t) {
					$this->info('Table ' . $t . ': ' . (in_array(strtolower(\CamilaOAuth::table($t)), $tables, true) ? 'present' : 'absent'));
				}
				$this->info('Enabled: ' . (\CamilaOAuth::isEnabled() ? 'yes' : 'no'));
				return;

			case 'revoke':
				$username = $args[1] ?? '';
				if ($username === '' || !\CamilaOAuth::ensureTables()) {
					$this->error('Usage: mcp-oauth revoke <username>');
					return;
				}
				$u = \CamilaOAuth::fetchRow('SELECT id FROM ' . CAMILA_TABLE_USERS . ' WHERE lower(username) = ?', [strtolower($username)]);
				if ($u === null) {
					$this->error('User ' . $username . ' not found.');
					return;
				}
				global $_CAMILA;
				$db = $_CAMILA['db'];
				$now = \CamilaOAuth::now();
				$G = \CamilaOAuth::table('camila_oauth_grants');
				$db->Execute('UPDATE ' . \CamilaOAuth::table('camila_oauth_tokens') . ' SET revoked_at = ? WHERE revoked_at IS NULL AND grant_id IN (SELECT id FROM ' . $G . ' WHERE user_id = ?)', [$now, (int) $u['id']]);
				$db->Execute('UPDATE ' . $G . ' SET revoked_at = ? WHERE revoked_at IS NULL AND user_id = ?', [$now, (int) $u['id']]);
				$this->success('Revoked ' . (int) $db->Affected_Rows() . ' grant(s) of ' . $username . '.');
				return;

			default:
				$this->error('Usage: mcp-oauth enable | disable | status | revoke <username>');
		}
	}

	/**
	 * Login audit (camila/specs/auth/login-audit.md): who logged in, who failed.
	 */
	protected function loginAudit(Options $options) {
		require_once(__DIR__ . '/../login_audit.class.inc.php');
		$args = $options->getArgs();
		$action = $args[0] ?? '';

		switch ($action) {
			case 'enable':
			case 'disable':
				$on = $action === 'enable';
				if ($on && !\CamilaLoginAudit::ensureTable()) {
					$this->error('Cannot create the table ' . \CamilaLoginAudit::table() . ': audit not enabled.');
					return;
				}
				$err = $this->writeConfigDefine('CAMILA_LOGIN_AUDIT', $on);
				if ($err !== null) {
					$this->error($err);
					return;
				}
				$this->success('CAMILA_LOGIN_AUDIT set to ' . ($on ? 'true' : 'false') . ' in ' . $this->appConfigFile() . '. Applies from the next request.');
				if ($on) {
					$this->info('Rows are kept ' . \CamilaLoginAudit::retentionDays() . ' days (CAMILA_LOGIN_AUDIT_DAYS). Read them in the users page, "Accessi".');
				} else {
					$this->info('Existing rows stay in ' . \CamilaLoginAudit::table() . '; "login-audit purge 1" removes all but the last day.');
				}
				return;

			case 'status':
				$this->info('CAMILA_LOGIN_AUDIT is ' . (\CamilaLoginAudit::isEnabled() ? 'on' : 'off') . '; retention ' . \CamilaLoginAudit::retentionDays() . ' days.');
				global $_CAMILA;
				$has = in_array(strtolower(\CamilaLoginAudit::table()), array_map('strtolower', (array) $_CAMILA['db']->MetaTables('TABLES')), true);
				if (!$has) {
					$this->info('Table ' . \CamilaLoginAudit::table() . ' does not exist yet.');
					return;
				}
				\CamilaLoginAudit::ensureTable();
				$n = \CamilaLoginAudit::count();
				$this->info($n . ' rows in ' . \CamilaLoginAudit::table() . '.');
				if ($n > 0) {
					$rs = $_CAMILA['db']->Execute('SELECT MIN(ts), MAX(ts) FROM ' . \CamilaLoginAudit::table());
					if ($rs && !$rs->EOF) {
						$v = array_values($rs->fields);
						$this->info('From ' . $v[0] . ' to ' . $v[1] . ' (UTC).');
					}
				}
				return;

			case 'purge':
				$days = isset($args[1]) ? (int) $args[1] : \CamilaLoginAudit::retentionDays();
				if ($days < 1) {
					$this->error('Usage: login-audit purge [days], days >= 1');
					return;
				}
				$n = \CamilaLoginAudit::purge($days);
				if ($n === null) {
					$this->error('Cannot purge ' . \CamilaLoginAudit::table() . '.');
					return;
				}
				$this->success($n . ' rows older than ' . $days . ' days removed.');
				return;

			default:
				$this->error('Usage: login-audit status | enable | disable | purge [days]');
		}
	}

	/**
	 * API tokens kept as hashes (camila/specs/auth/token-hashing.md).
	 * enable/disable only set CAMILA_AUTH_TOKEN_HASHING; tokens in clear keep
	 * working and are hashed when first used. "hash" does all of them now.
	 */
	protected function apiTokens(Options $options) {
		global $_CAMILA;
		require_once(__DIR__ . '/../api_token.inc.php');
		$action = $options->getArgs()[0] ?? '';

		switch ($action) {
			case 'enable':
			case 'disable':
				$on = $action === 'enable';
				$err = $this->writeConfigDefine('CAMILA_AUTH_TOKEN_HASHING', $on);
				if ($err !== null) {
					$this->error($err);
					return;
				}
				$this->success('CAMILA_AUTH_TOKEN_HASHING set to ' . ($on ? 'true' : 'false') . ' in ' . $this->appConfigFile() . '. Applies from the next request.');
				if ($on) {
					$this->info('Tokens in clear keep working and are hashed when first used; run "api-tokens hash" to hash them all now.');
					$this->info('Every application that shares this authentication database must run this version first: older ones compare the token in clear.');
				} else {
					$this->info('Tokens already hashed cannot be turned back: those users need a new token.');
				}
				return;

			case 'status':
			case 'hash':
				break;

			default:
				$this->error('Usage: api-tokens status | hash | enable | disable');
				return;
		}

		// Only the application's users table. With a separate authentication store
		// (CAMILA_AUTH_DSN) its own copy is not touched: tokens there migrate when used.
		$stores = [['application', $_CAMILA['db'], CAMILA_TABLE_USERS]];

		$this->info('CAMILA_AUTH_TOKEN_HASHING is ' . (camila_api_token_hashing() ? 'on' : 'off') . '.');
		foreach ($stores as [$label, $db, $tableName]) {
			$db->SetFetchMode(ADODB_FETCH_ASSOC);
			$rs = $db->Execute('SELECT id, token FROM ' . $tableName . " WHERE token IS NOT NULL AND token <> ''");
			if ($rs === false) {
				$this->error('Cannot read ' . $tableName . ' (' . $label . '): ' . $db->ErrorMsg());
				continue;
			}
			$hashed = 0;
			$plain = [];
			while (!$rs->EOF) {
				if (camila_api_token_is_hashed($rs->fields['token']))
					$hashed++;
				else
					$plain[] = [$rs->fields['id'], $rs->fields['token']];
				$rs->MoveNext();
			}
			$line = $label . ' store (' . $tableName . '): ' . $hashed . ' hashed, ' . count($plain) . ' in clear.';
			if ($action === 'status') {
				$this->info($line);
				continue;
			}
			$done = 0;
			foreach ($plain as [$id, $token]) {
				if ($db->Execute('UPDATE ' . $tableName . ' SET token = ? WHERE id = ?', [camila_api_token_hash($token), $id]) !== false)
					$done++;
			}
			$this->success($label . ' store (' . $tableName . '): ' . $done . ' of ' . count($plain) . ' tokens hashed.');
		}
		if ($action === 'hash' && !camila_api_token_hashing())
			$this->info('Hashing is off: new tokens are still stored in clear, and a hashed token is not accepted. Run "api-tokens enable".');
	}

	/**
	 * Multi-factor authentication (camila/specs/auth/mfa/design.md §7).
	 */
	protected function mfa(Options $options) {
		require_once(__DIR__ . '/../mfa.class.inc.php');
		$args = $options->getArgs();
		$action = $args[0] ?? '';
		$username = $args[1] ?? '';

		switch ($action) {
			case 'init':
				if (!\CamilaMfa::initKey()) {
					$this->error('Cannot create the key file ' . \CamilaMfa::keyFile());
					return;
				}
				if (!\CamilaMfa::ensureTable()) {
					$this->error('Cannot create the MFA table.');
					return;
				}
				if (!\CamilaMfa::ensurePage()) {
					$this->error('Cannot register the page ' . \CamilaMfa::PAGE . ' in the pages table.');
					return;
				}
				$this->success('Key file, table and page ready (' . \CamilaMfa::keyFile() . ').');
				$this->info('Back up the key file with the app: without it every user must enroll again.');
				return;

			case 'enable':
			case 'disable':
				$on = $action === 'enable';
				if ($on && (!\CamilaMfa::initKey() || !\CamilaMfa::ensureTable() || !\CamilaMfa::ensurePage())) {
					$this->error('Cannot create the key file, the MFA table or the page entry: MFA not enabled.');
					return;
				}
				$err = $this->writeConfigDefine('CAMILA_MFA_ENABLED', $on);
				if ($err !== null) {
					$this->error($err);
					return;
				}
				$this->success('CAMILA_MFA_ENABLED set to ' . ($on ? 'true' : 'false') . ' in ' . $this->appConfigFile() . '. Applies from the next request.');
				if ($on) {
					$this->info('Required groups: ' . implode(', ', \CamilaMfa::requiredGroups()) . ' (CAMILA_MFA_REQUIRED_GROUPS).');
				}
				return;

			case 'status':
				$this->mfaStatus($username);
				return;

			case 'reset':
				if ($username === '') {
					$this->error('Usage: mfa reset <username>');
					return;
				}
				$u = \CamilaMfa::fetchRow('SELECT id, username FROM ' . CAMILA_TABLE_USERS . ' WHERE lower(username) = ?', [strtolower($username)]);
				if ($u === null) {
					$this->error('User ' . $username . ' not found.');
					return;
				}
				\CamilaMfa::reset((int) $u['id']);
				$this->success('MFA removed for ' . $u['username'] . ' and session closed. If MFA is required for their group, they enroll again at the next login.');
				return;

			default:
				$this->error('Usage: mfa init | enable | disable | status [username] | reset <username>');
		}
	}

	protected function mfaStatus(string $username) {
		$cfg = @file_get_contents($this->appConfigFile());
		$inFile = ($cfg !== false && preg_match("/^\\s*define\\(\\s*['\"]CAMILA_MFA_ENABLED['\"]\\s*,\\s*(true|false|1|0)\\s*\\)/mi", $cfg, $m))
			? strtolower($m[1]) : '(not set)';
		$this->info('CAMILA_MFA_ENABLED in config: ' . $inFile);
		$this->info('Required groups: ' . implode(', ', \CamilaMfa::requiredGroups()));
		$this->info('Window: ±' . \CamilaMfa::window() . ' step(s) of ' . \CamilaMfa::PERIOD . ' s');
		$this->info('Key file: ' . (\CamilaMfa::hasKey() ? 'present' : 'absent') . ' (' . \CamilaMfa::keyFile() . ')');
		$this->info('Server time: ' . gmdate('Y-m-d H:i:s') . ' UTC, ' . date('Y-m-d H:i:s T') . ' local');
		if (!\CamilaMfa::ensureTable()) {
			$this->error('MFA table missing and cannot be created.');
			return;
		}
		global $_CAMILA;
		$T = \CamilaMfa::table();
		$U = CAMILA_TABLE_USERS;
		if ($username !== '') {
			$u = \CamilaMfa::fetchRow('SELECT id, username, grp FROM ' . $U . ' WHERE lower(username) = ?', [strtolower($username)]);
			if ($u === null) {
				$this->error('User ' . $username . ' not found.');
				return;
			}
			$r = \CamilaMfa::getRow((int) $u['id']);
			$this->info('User ' . $u['username'] . ' (group ' . ($u['grp'] === '' ? '(admin)' : $u['grp']) . '): MFA '
				. (\CamilaMfa::isRequired($u) ? 'required' : 'optional') . ', '
				. ($r && !\CamilaMfa::isEmpty($r['enabled_at']) ? 'enrolled since ' . $r['enabled_at'] . ' UTC' : 'not enrolled'));
			if ($r) {
				$this->info('  recovery codes left: ' . \CamilaMfa::recoveryLeft((int) $u['id'])
					. ', failed attempts: ' . (int) $r['failed_count'] . ', locks so far: ' . (int) $r['lock_count']
					. ', locked until: ' . (\CamilaMfa::isEmpty($r['locked_until']) ? '-' : $r['locked_until'] . ' UTC')
					. ', last used: ' . (\CamilaMfa::isEmpty($r['last_used']) ? '-' : $r['last_used'] . ' UTC'));
				if (\CamilaMfa::decryptSecret((string) $r['secret_enc'], (int) $u['id']) === null) {
					$this->error('  the stored secret does not decrypt with the current key file');
				}
			}
			return;
		}
		$rs = $_CAMILA['db']->Execute('SELECT u.username, m.enabled_at, m.locked_until, m.lock_count FROM ' . $T . ' m LEFT JOIN ' . $U . ' u ON u.id = m.user_id ORDER BY u.username');
		$n = 0;
		while ($rs && !$rs->EOF) {
			$f = $rs->fields;
			$n++;
			$lock = \CamilaMfa::parseTime($f['locked_until']);
			$this->info('  ' . ($f['username'] ?? '(deleted user)') . ': since ' . $f['enabled_at'] . ' UTC'
				. ($lock !== false && $lock > time() ? ', LOCKED until ' . $f['locked_until'] . ' UTC' : '')
				. ((int) $f['lock_count'] > 0 ? ', locks: ' . (int) $f['lock_count'] : ''));
			$rs->MoveNext();
		}
		if ($rs) {
			if (isset($rs->_queryID) && $rs->_queryID instanceof \SQLite3Result) $rs->_queryID->finalize();
			$rs->Close();
		}
		$this->info('Enrolled users: ' . $n);
	}

	/** The active app config: var-<hash>/1270014001.inc.php after a vardir rotation. */
	protected function appConfigFile(): string {
		return rtrim(CAMILA_VAR_ROOTDIR, '/\\') . '/1270014001.inc.php';
	}

	/**
	 * Sets define('NAME', true|false) in the app config: replaces the line that
	 * defines exactly NAME, or adds one. Atomic (temp file + rename). Returns an
	 * error message or null.
	 */
	protected function writeConfigDefine(string $name, bool $value) {
		$file = $this->appConfigFile();
		$src = @file_get_contents($file);
		if ($src === false) {
			return 'Cannot read ' . $file;
		}
		$nl = strpos($src, "\r\n") !== false ? "\r\n" : "\n";
		$line = "define('" . $name . "', " . ($value ? 'true' : 'false') . ');';
		$re = '/^[ \t]*define\(\s*[\'"]' . preg_quote($name, '/') . '[\'"]\s*,[^\r\n]*$/m';
		$count = preg_match_all($re, $src);
		if ($count > 1) {
			return $name . ' is defined more than once in ' . $file . ': fix it by hand.';
		}
		if ($count === 1) {
			$out = preg_replace($re, $line, $src, 1);
		} elseif (preg_match('/\?>\s*$/', $src)) {
			$out = preg_replace('/\?>\s*$/', $line . $nl . '?>' . $nl, $src, 1);
		} else {
			$out = rtrim($src) . $nl . $line . $nl;
		}
		$tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
		if (file_put_contents($tmp, $out) === false) {
			return 'Cannot write ' . $tmp;
		}
		if (!@rename($tmp, $file)) {
			@unlink($tmp);
			return 'Cannot replace ' . $file;
		}
		return null;
	}

	protected function executeSchema(Options $options) {
		$dbPlatform = $options->getArgs()[0];
		$dbHost = $options->getArgs()[1];
		$dbName = $options->getArgs()[2];
		$dbUser = $options->getArgs()[3];
		$dbPass = $options->getArgs()[4];
		$xmlSchema = $options->getArgs()[5];
		
		$db = \ADONewConnection($dbPlatform);
		$db->debug = true;
		$db->connect($dbHost, $dbUser, $dbPass, $dbName);
		if ($db->isConnected()) {
			$this->info("Connected!");
			$schema = new \adoSchema($db);
			$sql = $schema->parseSchemaFile($xmlSchema);
			$this->debug(print_r($sql,true));
			//$schema->printSQL('TEXT');
			$result = $schema->executeSchema();
			$this->info("Result code: " . $result);
			
		} else {
			$this->error("Not connected!");
		}


	}

	protected function getRepositoryInfo($name) {
		$url = "https://api.github.com/repos/linkingtechnologies/camila-php-framework-app-plugin-".$name;
		$ch = curl_init();				
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_USERAGENT, "PHP");
		//curl_setopt($ch, CURLOPT_VERBOSE, 1);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		$result=curl_exec($ch);
		curl_close($ch);
		return $result;
	}
	
	protected function generatePluginDocs(Options $options) {
		$name = $options->getArgs()[0];
		$lang = $options->getArgs()[1];

		$ODTFIleName = 'manual.odt';
		$ODTFilePath = 'plugins/'.$name .'/docs/'.$lang.'/'.$ODTFIleName;
		$ODTHTMLPath = 'plugins/'.$name .'/docs/'.$lang.'/html/';

		FilesHelper::deleteDirRecursive($ODTHTMLPath); // delete previous HTML
		(new ODT2XHTML)->convert($ODTFilePath, $ODTHTMLPath, true);
		
		$this->info('HTML files generated');

	}

}
