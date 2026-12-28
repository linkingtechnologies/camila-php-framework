<?php
/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2025 Umberto Bresciani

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

class CamilaPlugins
{

	public static function getList($db) {
		$res = Array();
		$files = CamilaFileManagement::listDir(CAMILA_APP_PATH . '/plugins'); 
		sort($files, SORT_LOCALE_STRING);

		foreach($files as $file) {
			if ($file != '.' && $file != '..') {
				$arr['id'] = $file;
				$arr['status'] = self::getPluginStatus($db, $file);
				$res[] = $arr;
			}
		}
		return $res;
	}

	public static function getPluginStatus($db, $pluginId) {
		$old = $db->SetFetchMode(ADODB_FETCH_ASSOC);
		$query = 'SELECT status FROM ' . CAMILA_TABLE_PLUGINS . ' WHERE id = ' . $db->qstr($pluginId);
		$result = $db->Execute($query);
		$db->SetFetchMode($old);
		return $result->fields['status'] ?? null;
	}

	public static function getPluginType($db, $pluginId) {
		$old = $db->SetFetchMode(ADODB_FETCH_ASSOC);
		$query = 'SELECT type FROM ' . CAMILA_TABLE_PLUGINS . ' WHERE id = ' . $db->qstr($pluginId);
		$result = $db->Execute($query);
		$db->SetFetchMode($old);
		return $result->fields['type'];
	}
	
	/* Information about the repository of a plugin, as GitHub gave it when the plugin was
	   installed. Empty when it could not be read then. */
	public static function getRepositoryInformation($pluginId) {
		$file = CAMILA_APP_PATH . '/plugins/'.$pluginId.'/conf/repo.json';
		$info = is_file($file) ? json_decode(file_get_contents($file), true) : null;
		return is_array($info) ? $info : array();
	}

	public static function setRepositoryInformation($pluginId) {
		return self::saveRepositoryInformation(CAMILA_APP_PATH . '/plugins/'.$pluginId,
			self::fetchRepositoryInformation($pluginId));
	}

	/* Asks GitHub. Without authentication it allows few requests for each IP address, which
	   shared build machines often use up: set GITHUB_TOKEN there. */
	public static function fetchRepositoryInformation($pluginId) {
		$url = "https://api.github.com/repos/linkingtechnologies/camila-php-framework-app-plugin-".$pluginId;
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_USERAGENT, "PHP");
		$token = getenv('GITHUB_TOKEN');
		if ($token) {
			// the certificate is verified: the token must only reach GitHub
			curl_setopt($ch, CURLOPT_HTTPHEADER, array('Authorization: Bearer ' . $token));
		} else {
			// some PHP installations on Windows come without the list of authorities
			curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		}
		$result = curl_exec($ch);
		curl_close($ch);
		return $result;
	}

	/* Keeps only a real answer: an error, such as "API rate limit exceeded", is not saved. */
	public static function saveRepositoryInformation($pluginDir, $answer) {
		$info = is_string($answer) ? json_decode($answer, true) : null;
		if (empty($info['pushed_at'])) {
			return false;
		}
		file_put_contents($pluginDir . '/conf/repo.json', $answer);
		return true;
	}

	public static function install($db, $lang, $pluginId) {
		global $_CAMILA;
		$camilaApp = new CamilaApp();
		$camilaApp->db = $db;
		$camilaApp->lang = $lang;
		$_CAMILA['worktable_configurator_force_lang'] = $lang;
		$camilaApp->resetTables(CAMILA_APP_PATH . '/plugins/'.$pluginId.'/tables');
		$camilaApp->resetWorkTables(CAMILA_APP_PATH . '/plugins/'.$pluginId.'/tables');
		if (is_dir(CAMILA_APP_PATH . '/plugins/'.$pluginId.'/templates/images/'.$lang)) {
			CamilaFileManagement::copyFiles(CAMILA_APP_PATH . '/plugins/'.$pluginId.'/templates/images/'.$lang,CAMILA_TMPL_DIR.'/images/'.$lang,'',false);
		}
		require_once(__DIR__ . '/params.class.inc.php');
		CamilaParams::useDatabase($db);
		CamilaParams::install($pluginId, $lang);

		$record  = Array();
		$record['id'] = $pluginId;
        $record['status'] = 'active';

        $insertSQL = $camilaApp->db->AutoExecute(CAMILA_TABLE_PLUGINS, $record, 'INSERT');
		if (!$insertSQL) {
			camila_information_text(camila_get_translation('camila.worktable.db.error'));
        }
		
		//$pluginType = self::getPluginType($db, $pluginId);
		//if ($pluginType == 'index')
		//{
		$pluginType = 'index';
		$myfile = fopen(CAMILA_PLUGINS_DIR.'/'.$pluginType.'.txt', "w") or die("Unable to open file!");
		fwrite($myfile, $pluginId);
		fclose($myfile);
		//}
	}
}

?>