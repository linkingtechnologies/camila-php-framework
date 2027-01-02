<?php
/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: GPL-3.0-or-later */

use LinkingTechnologies\Worktable\Catalogue;
use LinkingTechnologies\Worktable\Database;
use LinkingTechnologies\Worktable\Visibility;

/* Which columns of the data tables of this application say whose a row is. The rule is the
   worktable package's; here are the words of the languages and the catalogue. */
class CamilaVisibility
{
    private static $rules = null;

    /* The words that mark a column, those of the language of the application first. */
    public static function rules(): Visibility
    {
        if (self::$rules === null) {
            $languages = array(defined('CAMILA_LANG') ? CAMILA_LANG : 'it');
            foreach (glob(CAMILA_DIR . 'lang/*.lang.php') as $file)
                $languages[] = basename($file, '.lang.php');
            $words = array('group' => array(), 'personal' => array());
            foreach (array_unique($languages) as $language) {
                $i18n = new M2Translator($language, CAMILA_DIR . 'lang/');
                foreach (array_keys($words) as $type) {
                    $key = "camila.worktable.field.{$type}visibilityfield";
                    $word = $i18n->get($key);
                    $words[$type][] = $word == "*$key*" ? '' : $word;
                }
            }
            self::$rules = new Visibility($words);
        }
        return self::$rules;
    }

    /* The columns of the data table $table, by kind of visibility: '' where there is none, and for
       a table that is not of a worktable. */
    public static function columns(string $table): array
    {
        $id = self::worktableId($table);
        if ($id === null)
            return array('group' => '', 'personal' => '');
        return self::rules()->columns(self::catalogue(), $id);
    }

    /* The worktable whose data table this is, null for any other table. */
    public static function worktableId(string $table): ?int
    {
        return preg_match('/^' . preg_quote(CAMILA_TABLE_WORKP, '/') . '(\d+)$/', $table, $matches)
            ? (int) $matches[1] : null;
    }

    /* The catalogue of the worktables of this application. */
    public static function catalogue(): Catalogue
    {
        global $_CAMILA;
        return new Catalogue(new Database($_CAMILA['db']), CAMILA_TABLE_WORKT, CAMILA_TABLE_WORKC,
            CAMILA_APPLICATION_PREFIX . 'worktablecolseq');
    }
}
