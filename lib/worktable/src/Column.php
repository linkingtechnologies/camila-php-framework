<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

final class Column
{
    // the records API serves no column whose name starts like this
    const REMOVED = '_removed_';

    /* A column as the definition gives it: what entry() says, with what a form needs too. */
    public static function definition(array $row, string $language): array
    {
        return array('id' => (int) $row['id'], 'name' => Names::apiName((string) $row['name'], $language))
            + self::entry($row)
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

    /* What the API says of a column, from its row in the definition: GET /columns and
       GET /worktables/{id} use the same words. Empty properties are left out. */
    public static function entry(array $f): array
    {
        $flag = fn($v) => strtolower(trim((string) $v)) === 'y';
        $entry = array(
            'label'    => (string) $f['name'],
            'abbrev'   => (string) $f['name_abbrev'],
            'type'     => (string) $f['type'],
            'sequence' => $f['sequence'] === null || $f['sequence'] === '' ? null : (int) $f['sequence'],
            'required' => $flag($f['required']),
            'readonly' => $flag($f['readonly']),
            'unique'   => $flag($f['must_be_unique']),
            'visible'  => $flag($f['visible']),
        );

        $maxlength = trim((string) $f['maxlength']);
        if ($maxlength !== '') {
            $entry['maxlength'] = (int) $maxlength;
        }

        $default = (string) $f['default_value'];
        if ($default !== '') {
            $entry['default'] = $default;
        }

        // List of values, already split: that is what a dropdown needs. The comma has no
        // escape, so a value containing one is already split in the configuration itself.
        $options = trim((string) $f['listbox_options']);
        if ($options !== '') {
            $entry['options'] = array_values(array_filter(
                array_map('trim', explode(',', $options)),
                fn($v) => $v !== ''
            ));
        }
        return $entry;
    }
}
