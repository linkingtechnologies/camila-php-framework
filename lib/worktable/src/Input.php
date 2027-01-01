<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* Checks what is given for a definition, by the names the API gives its properties. */
final class Input
{
    const COLUMN_PROPERTIES = array('label', 'abbrev', 'type', 'sequence', 'options', 'size', 'maxlength',
        'required', 'readonly', 'visible', 'unique', 'default', 'forceCase', 'fieldOptions', 'help', 'autosuggest');

    public static function text($value, string $name, int $max, bool $required = false): string
    {
        if (!is_string($value))
            throw new InvalidDefinition("$name must be a text");
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $max)
            throw new InvalidDefinition("$name is longer than $max characters");
        if ($required && $value === '')
            throw new InvalidDefinition("$name is required");
        return $value;
    }

    public static function onlyKeys($given, array $allowed, string $name)
    {
        if (!is_array($given) || !$given)
            throw new InvalidDefinition("$name: nothing to change");
        if ($unknown = array_diff(array_keys($given), $allowed))
            throw new InvalidDefinition("$name: unknown " . implode(', ', $unknown));
    }

    /* The properties of a column => the columns of the catalogue. */
    public static function columnRecord(array $body): array
    {
        $record = array();
        $texts = array('abbrev' => array('name_abbrev', 40), 'default' => array('default_value', 100),
            'fieldOptions' => array('field_options', 500), 'help' => array('help', 1000));
        $flags = array('required' => 'required', 'readonly' => 'readonly', 'visible' => 'visible', 'unique' => 'must_be_unique');
        foreach ($body as $key => $value) {
            if ($key === 'label') {
                $record['name'] = self::text($value, 'label', 40, true);
            } elseif (isset($texts[$key])) {
                $record[$texts[$key][0]] = self::text($value, $key, $texts[$key][1]);
            } elseif (isset($flags[$key])) {
                if (!is_bool($value))
                    throw new InvalidDefinition("$key must be true or false");
                $record[$flags[$key]] = $value ? 'y' : 'n';
            } elseif ($key === 'type') {
                if (!in_array($value, Types::ALL, true))
                    throw new InvalidDefinition('type is not one of GET /worktable-field-types');
                $record['type'] = $value;
            } elseif ($key === 'sequence' || $key === 'size' || $key === 'maxlength') {
                if (!($value === null && $key !== 'sequence') && (!is_int($value) || $value < 1 || $value > 99999))
                    throw new InvalidDefinition("$key must be a number from 1 to 99999");
                $record[$key] = $value;
            } elseif ($key === 'forceCase') {
                if (!in_array($value, array('no', 'upper', 'lower'), true))
                    throw new InvalidDefinition('forceCase must be no, upper or lower');
                $record['force_case'] = $value;
            } elseif ($key === 'options') {
                if (!is_array($value))
                    throw new InvalidDefinition('options must be a list of texts');
                $options = array();
                foreach ($value as $option) {
                    $option = self::text($option, 'options', 255, true);
                    if (str_contains($option, ','))
                        throw new InvalidDefinition('an option cannot contain a comma');
                    $options[] = $option;
                }
                $record['listbox_options'] = self::text(implode(',', $options), 'options', 9999);
            } elseif ($key === 'autosuggest') {
                self::onlyKeys($value, array('worktable', 'column'), 'autosuggest');
                if (array_key_exists('worktable', $value))
                    $record['autosuggest_wt_name'] = self::text($value['worktable'], 'autosuggest', 100);
                if (array_key_exists('column', $value))
                    $record['autosuggest_wt_colname'] = self::text($value['column'], 'autosuggest', 100);
            }
        }
        self::separators($record);
        return $record;
    }

    // these characters separate the names in the mappings of the API and of the pages
    public static function separators(array $record)
    {
        foreach (array('name' => 'label', 'name_abbrev' => 'abbrev') as $field => $key) {
            if (isset($record[$field]) && preg_match('/[,=#\\\\]/', (string) $record[$field]))
                throw new InvalidDefinition("$key cannot contain , = # or a backslash");
        }
    }

    /* A label of a column must give a name the records API can serve, and not one of $taken.
       Returns it. */
    public static function columnName(string $label, array $taken, string $language): string
    {
        $name = Names::apiName($label, $language);
        if ($name === '')
            throw new InvalidDefinition('label gives no name to the API');
        if (in_array($name, array_keys(Tables::SYSTEM_COLUMNS), true))
            throw new Conflict(Conflict::SYSTEM_NAME, 'label is the name of a system column');
        if (in_array($name, $taken, true))
            throw new Conflict(Conflict::NAME_TAKEN, 'another column has this name');
        return $name;
    }

    public static function worktableLabel($value, string $language): string
    {
        $label = self::text($value, 'label', 50, true);
        if (Names::apiName($label, $language) === '')
            throw new InvalidDefinition('label gives no name to the API');
        return $label;
    }
}
