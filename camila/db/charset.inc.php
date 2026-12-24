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

// Characters of 4 bytes, most emoji among them, and MySQL. The application's connections
// use utf8mb4. A database still in utf8mb3 cannot hold those characters and would refuse
// the whole row: there they are replaced with "[emoji]" before being saved.
// Other databases are left alone.

/* For every new ADOdb connection of the application. */
function camila_db_prepare($db)
{
    if (is_object($db) && $db->dataProvider === 'mysql') {
        $db->SetCharSet('utf8mb4');
        $db->fnExecute = 'camila_db_filter_statement';
    }
}

/* ADOdb calls it before each statement; returning nothing lets the statement run. */
function camila_db_filter_statement($db, &$sql, &$inputarr)
{
    if (is_string($sql)) {
        $sql = camila_db_storable($db, $sql);
    }
    if (is_array($inputarr)) {
        $inputarr = camila_db_storable($db, $inputarr);
    }
}

/* A value, or an array of values, as the database is able to keep it. */
function camila_db_storable($db, $value)
{
    if (is_array($value)) {
        return array_map(fn($item) => camila_db_storable($db, $item), $value);
    }
    // consecutive ones, with what joins them into one symbol, make one mark
    $fourBytes = '/(?:[\x{10000}-\x{10FFFF}][\x{200D}\x{FE0F}]*)+/u';
    if (!is_string($value) || preg_match($fourBytes, $value) !== 1 || !camila_db_is_utf8mb3($db)) {
        return $value;
    }
    return preg_replace($fourBytes, '[emoji]', $value);
}

/* Asked only when there is something to replace, and once per request. */
function camila_db_is_utf8mb3($db): bool
{
    static $answer = null;
    if ($db->dataProvider !== 'mysql') {
        return false;
    }
    if ($answer === null) {
        $answer = (bool) $db->GetOne("SELECT COUNT(*) FROM information_schema.COLUMNS"
            . " WHERE TABLE_SCHEMA = DATABASE() AND CHARACTER_SET_NAME IN ('utf8', 'utf8mb3')");
    }
    return $answer;
}
