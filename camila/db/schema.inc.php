<?php

/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2022 Umberto Bresciani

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

define( 'XMLS_PREFIX_MAXLEN', 20);
require_once(__DIR__ . '/adodb-xmlschema03.inc.php');


function create_table($schemaFile, $prefix, $db, $drop=true) {
    $result = Array();
    $schema = new adoSchema($db);
    $schema->setPrefix($prefix);

    $sql = $schema->ParseSchema($schemaFile);

    $dbTable = $schema->obj;
    $adoDB = $schema->db;

	//2017
	$stmt = 'DROP TABLE ' . $dbTable->name;

    $dropresult = true;

    if ($drop) {
        $ok = $db->Execute($stmt);

        if (!$ok)
            $dropresult = false;

        $schema = new adoSchema($db);
        $schema->setPrefix($prefix);
        $sql = $schema->ParseSchema($schemaFile);
		
		//print_r($sql);

    }

    $result = $schema->ExecuteSchema($sql);
	
    ob_start();
    $sql_r = ob_get_contents();

    ob_end_clean();

    return Array('result' => $result, 'sql' => $sql_r, 'statements' => print_r($sql,true));

}

/* The XML files of the tables in $tablesDir. Those of the framework go with the ones of the
   catalogue of the worktables, which are with its package. */
function camila_table_schema_files(string $tablesDir): array
{
    $dirs = array($tablesDir);
    if (realpath($tablesDir) === realpath(__DIR__ . '/../tables'))
        $dirs[] = __DIR__ . '/../../lib/worktable/schema';
    $files = array();
    foreach ($dirs as $dir) {
        foreach (is_dir($dir) ? scandir($dir) : array() as $file) {
            if (substr($file, -3) == 'xml')
                $files[] = rtrim($dir, '/\\') . '/' . $file;
        }
    }
    return $files;
}
