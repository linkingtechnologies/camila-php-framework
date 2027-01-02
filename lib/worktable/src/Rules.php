<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The rules the definition of a worktable puts on the values of a row. Nothing here reads a database:
   what needs one (unique, lookup, automatic numbers, lists taken from a query) is for who writes the
   row. Values are keyed by the name of the column in the definition. */
final class Rules
{
    private $columns;
    private $default;

    /* $columns: the 'columns' of Worktables::get(). $default turns the default written in a column
       into a value, '' for none; without it the text is the value. */
    public function __construct(array $columns, ?callable $default = null)
    {
        $this->columns = array_column($columns, null, 'name');
        $this->default = $default;
    }

    /* The values to write in a new row: defaults and forced case applied, empty numbers and dates
       as null. Throws InvalidRecord, which names every column that is wrong. */
    public function forCreate(array $values): array
    {
        foreach ($this->columns as $name => $column) {
            if (!array_key_exists($name, $values) && self::isGiven($column) && (string) $column['default'] !== '') {
                $value = $this->default ? ($this->default)($column['default']) : $column['default'];
                if ((string) $value !== '')
                    $values[$name] = $value;
            }
        }
        $errors = array();
        $values = $this->checked($values, $errors);
        foreach ($this->columns as $name => $column) {
            if ($column['required'] && !array_key_exists($name, $values) && self::isGiven($column))
                $errors[$name] = InvalidRecord::REQUIRED;
        }
        if ($errors)
            throw new InvalidRecord($errors);
        return $values;
    }

    /* The values to write in a row that is changed: only those given. A read only column is changed
       by an administrator only. */
    public function forUpdate(array $values, bool $administrator = false): array
    {
        $errors = array();
        $values = $this->checked($values, $errors);
        if (!$administrator) {
            foreach (array_keys($values) as $name) {
                if ($this->columns[$name]['readonly'] ?? false)
                    $errors[$name] = InvalidRecord::READ_ONLY;
            }
        }
        if ($errors)
            throw new InvalidRecord($errors);
        return $values;
    }

    /* Whether the value of the column comes from who writes the row. */
    private static function isGiven(array $column): bool
    {
        return !in_array($column['type'], array('formula', 'query', 'autoincrement'), true);
    }

    private function checked(array $values, array &$errors): array
    {
        foreach ($values as $name => $value) {
            $column = $this->columns[$name] ?? null;
            if ($column === null) {
                $errors[$name] = InvalidRecord::UNKNOWN;
            } elseif ($column['type'] === 'formula' || $column['type'] === 'query') {
                $errors[$name] = InvalidRecord::COMPUTED;
            } elseif ($value === null || $value === '') {
                if ($column['type'] === 'autoincrement')
                    unset($values[$name]);
                elseif ($column['required'])
                    $errors[$name] = InvalidRecord::REQUIRED;
                elseif (in_array(Types::schemaType($column['type']), array('I', 'F', 'D', 'T'), true))
                    $values[$name] = null;
            } elseif (!is_string($value) && !is_int($value) && !is_float($value)) {
                $errors[$name] = InvalidRecord::TYPE;
            } else {
                if (is_string($value) && $column['forceCase'] === 'upper')
                    $values[$name] = mb_strtoupper($value, 'UTF-8');
                elseif (is_string($value) && $column['forceCase'] === 'lower')
                    $values[$name] = mb_strtolower($value, 'UTF-8');
                if ($reason = self::wrong($column, (string) $values[$name]))
                    $errors[$name] = $reason;
            }
        }
        return $values;
    }

    /* Why $value, which is not empty, cannot be in the column; null when it can. */
    private static function wrong(array $column, string $value): ?string
    {
        $type = Types::schemaType($column['type']);
        // a text does not fit only when it is longer than a column holds
        if (!Types::fits($value, $type))
            return $type === 'C' ? InvalidRecord::TOO_LONG : InvalidRecord::TYPE;

        $max = (int) $column['maxlength'];
        if ($max > 0 && in_array($type, array('C', 'X', 'I'), true) && mb_strlen($value, 'UTF-8') > $max)
            return InvalidRecord::TOO_LONG;

        $options = $column['options'];
        // a list that is a query can be read only with the database
        if (str_ends_with($column['type'], '-listofvalues') && $options && stripos($options[0], 'select ') !== 0
            && !in_array($value, $options, true))
            return InvalidRecord::OPTION;
        return null;
    }
}
