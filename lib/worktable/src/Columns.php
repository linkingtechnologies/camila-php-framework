<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The columns of the definition of one worktable. A change gets to the data table when the
   definition is applied. */
final class Columns
{
    private $worktables;
    private $catalogue;
    private $tables;
    private $language;
    private $id;

    /* $language: the one of the names (see Names). */
    public function __construct(Worktables $worktables, Catalogue $catalogue, Tables $tables, string $language, $id)
    {
        $this->worktables = $worktables;
        $this->catalogue = $catalogue;
        $this->tables = $tables;
        $this->language = $language;
        $this->id = $id;
    }

    /* Adds a column with the properties in $properties, by their names in the catalogue, unchecked.
       Returns its id. */
    public function insert(array $properties): int
    {
        $taken = array_keys(Tables::SYSTEM_COLUMNS);
        $sequence = 1;
        foreach ($this->catalogue->columns($this->id) as $row) {
            $taken[] = $row['col_name'];
            $sequence = max($sequence, (int) $row['sequence'] + 1);
        }

        $type = $properties['type'] ?? 'string';
        $name = $properties['name'];
        $record = $properties + array(
            'type' => $type, 'name_abbrev' => $name, 'readonly' => 'n', 'must_be_unique' => 'n', 'visible' => 'y',
            'required' => 'n', 'sequence' => $sequence, 'maxlength' => Types::MAXLENGTH[$type] ?? null,
            'size' => Types::SIZE[$type] ?? null, 'help' => '',
        );
        $record['wt_id'] = $this->id;
        $record['applied_to_database'] = 'n';
        $record['is_deleted'] = 'n';
        $record['orig_name'] = $name;
        $record['orig_type'] = $type;
        $record['col_name'] = Names::columnName((string) $name, $taken);
        return $this->catalogue->insertColumn($record);
    }

    /* Adds a column given as the API gives it; null when there is no such worktable. */
    public function add($body): ?array
    {
        if ($this->catalogue->worktable($this->id) === null)
            return null;
        Input::onlyKeys($body, Input::COLUMN_PROPERTIES, 'column');
        if (!array_key_exists('label', $body))
            throw new InvalidDefinition('label is required');
        $record = Input::columnRecord($body);
        $this->checkName($record['name'], null);
        $this->worktables->checkLookup($record['type'] ?? 'string', $record['field_options'] ?? '');
        return $this->entry($this->insert($record));
    }

    /* Changes the definition of a column; null when the worktable does not have it. */
    public function change(int $columnId, $body): ?array
    {
        $column = $this->row($columnId);
        if ($column === null)
            return null;
        Input::onlyKeys($body, Input::COLUMN_PROPERTIES, 'column');
        $record = Input::columnRecord($body);
        if (isset($record['name']))
            $this->checkName($record['name'], $columnId);
        if (isset($record['type']) || isset($record['field_options']))
            $this->worktables->checkLookup($record['type'] ?? $column['type'], $record['field_options'] ?? (string) $column['field_options']);
        // apply checks again: rows can be written in between
        if (isset($record['type']) && $column['applied_to_database'] !== 'n')
            $this->tables->checkValues($this->id, $column, $this->tables->physicalTypes($this->id), $record['type']);

        $before = Names::apiName((string) $column['name'], $this->language);
        $this->catalogue->updateColumn($columnId, $record);
        $this->catalogue->markChanged($columnId);
        $after = $this->entry($columnId);
        if ($after['name'] !== $before)
            $after['previousName'] = $before;
        return $after;
    }

    /* Takes a column out of the definition; its values stay in the table. Null when the worktable
       does not have it. */
    public function remove(int $columnId): ?array
    {
        $column = $this->row($columnId);
        if ($column === null)
            return null;
        $this->catalogue->deleteColumn($columnId);
        $this->catalogue->clearOrder($this->id, (string) $column['col_name']);
        return array('status' => 'ok', 'id' => $columnId);
    }

    private function row(int $columnId): ?array
    {
        return array_column($this->catalogue->liveColumns($this->id), null, 'id')[$columnId] ?? null;
    }

    private function entry(int $columnId): ?array
    {
        $definition = $this->worktables->get($this->id);
        return array_column($definition['columns'] ?? array(), null, 'id')[$columnId] ?? null;
    }

    private function checkName(string $label, ?int $columnId)
    {
        $taken = array();
        foreach ($this->catalogue->liveColumns($this->id) as $column) {
            if ((int) $column['id'] !== $columnId)
                $taken[] = Names::apiName((string) $column['name'], $this->language);
        }
        Input::columnName($label, $taken, $this->language);
    }
}
