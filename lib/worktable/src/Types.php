<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The types a column can have. */
final class Types
{
    // in the order they are offered
    const ALL = array('string', 'string-listofvalues', 'date', 'datetime', 'integer', 'autoincrement', 'float',
        'integer-listofvalues', 'phonenumber', 'hyperlink', 'textarea', 'html-textarea', 'formula', 'query', 'lookup');

    // the longest value of a column that is not a long text
    const STRING_LENGTH = 250;

    // what a new column of a type gets when nothing else is said
    const MAXLENGTH = array('integer' => 5, 'string' => 255, 'date' => '10', 'hyperlink' => 250);
    const SIZE = array('integer' => 5, 'string' => 30, 'date' => 10, 'hyperlink' => 30, 'phonenumber' => 30,
        'autoincrement' => 5, 'formula' => 1, 'query' => 1);

    /* The type of the database column, as the ADOdb schema library writes it. */
    public static function schemaType($type): string
    {
        switch ($type) {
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

    /* Whether a column of the database type $schemaType can hold $value. */
    public static function fits($value, string $schemaType): bool
    {
        $value = (string) $value;
        if ($value === '' || $schemaType === 'X')
            return true;
        $date = fn($d) => preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        switch ($schemaType) {
            case 'I':
                return preg_match('/^[+-]?\d{1,10}\z/', $value) && $value >= -2147483648 && $value <= 2147483647;
            case 'F':
                return preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?\z/', $value) === 1;
            case 'D':
                return $date($value);
            case 'T':
                return preg_match('/^(\S+) ([01]\d|2[0-3]):[0-5]\d:[0-5]\d\z/', $value, $m) && $date($m[1]);
            default:
                return mb_strlen($value, 'UTF-8') <= self::STRING_LENGTH;
        }
    }
}
