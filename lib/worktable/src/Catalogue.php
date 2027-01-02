<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The definitions of the worktables, in the two tables of the catalogue (see schema/). */
final class Catalogue
{
    private $database;
    private $worktables;
    private $columns;
    private $columnIds;

    private static $columnOptions = array();
    private static $rowSettings = array();

    /* $columnIds: the sequence that numbers the columns. */
    public function __construct(Database $database, string $worktables, string $columns, string $columnIds)
    {
        $this->database = $database;
        $this->worktables = $worktables;
        $this->columns = $columns;
        $this->columnIds = $columnIds;
    }

    public function database(): Database
    {
        return $this->database;
    }

    private function is(string $field, $value): string
    {
        return "$field=" . $this->database->quote($value);
    }

    private function of($id): string
    {
        return $this->is('wt_id', $id);
    }

    /* Every worktable, or the one with $id. */
    public function worktables(?int $id = null): array
    {
        return $this->database->rows('select * from ' . $this->worktables
            . ($id === null ? '' : ' where ' . $this->is('id', $id)) . ' order by sequence, id');
    }

    public function worktable($id): ?array
    {
        return $this->database->rows('select * from ' . $this->worktables . ' where ' . $this->is('id', $id))[0] ?? null;
    }

    /* What Permissions needs of a worktable, null when there is none. It is asked for at every request
       on the rows, so it is read once per request: every write of a worktable forgets it. */
    public function rowSettings($id): ?array
    {
        $key = $this->worktables . ' ' . $id;
        if (!array_key_exists($key, self::$rowSettings)) {
            self::$rowSettings[$key] = $this->database->rows('select caninsert, canupdate, candelete from '
                . $this->worktables . ' where ' . $this->is('id', $id))[0] ?? null;
        }
        return self::$rowSettings[$key];
    }

    public function lastId(): int
    {
        $rows = $this->database->rows('select max(id) as id from ' . $this->worktables);
        return (int) ($rows[0]['id'] ?? 0);
    }

    public function insertWorktable(array $record)
    {
        $this->database->write($this->worktables, $record, 'INSERT', '');
        self::$rowSettings = array();
    }

    public function updateWorktable($id, array $record)
    {
        $this->database->write($this->worktables, $record, 'UPDATE', $this->is('id', $id));
        self::$rowSettings = array();
    }

    /* Gives the setting $field its value when none was chosen. */
    public function fillEmpty($id, string $field, string $value)
    {
        $this->database->write($this->worktables, array($field => $value), 'UPDATE', $this->is('id', $id)
            . " and ($field is null or $field='')");
        self::$rowSettings = array();
    }

    /* The rows are not ordered by $column any more, if they were. */
    public function clearOrder($id, string $column)
    {
        $this->database->write($this->worktables, array('order_field' => ''), 'UPDATE', $this->is('id', $id)
            . ' and ' . $this->is('order_field', $column));
    }

    public function removeWorktable($id)
    {
        $this->database->execute('delete from ' . $this->worktables . ' where ' . $this->is('id', $id));
        self::$rowSettings = array();
    }

    public function freeTitle($title, $id, string $language): string
    {
        return Names::uniqueTitle($this->database, $this->worktables, $title, $id, $language);
    }

    /* Every column of the worktable, the removed ones too. */
    public function columns($id): array
    {
        return $this->database->rows('select * from ' . $this->columns . ' where ' . $this->of($id) . ' order by sequence');
    }

    /* What Visibility needs of the columns, the removed ones too. It is asked for at every request
       on the rows, so it is read once per request: every write of a column forgets it. */
    public function columnOptions($id): array
    {
        $key = $this->columns . ' ' . $id;
        return self::$columnOptions[$key] ??= $this->database->rows(
            'select col_name, field_options, is_deleted, applied_to_database from ' . $this->columns
            . ' where ' . $this->of($id) . ' order by sequence, id');
    }

    public function liveColumns($id): array
    {
        return $this->database->rows('select * from ' . $this->columns . ' where ' . $this->of($id)
            . ' and is_deleted<>' . $this->database->quote('y') . ' order by sequence, id');
    }

    /* The worktable and the column that a lookup names with "Worktable(Column)", as their rows of the
       catalogue; null when there are none. */
    public function lookupTarget(string $options): ?array
    {
        if (!preg_match('/^(.+?)\s*\((.+)\)\s*\z/', $options, $m))
            return null;
        $same = fn($a, $b) => mb_strtolower((string) $a, 'UTF-8') === mb_strtolower(trim($b), 'UTF-8');
        foreach ($this->worktables() as $worktable) {
            if (!$same($worktable['short_title'], $m[1]))
                continue;
            foreach ($this->liveColumns($worktable['id']) as $column) {
                if ($same($column['name'], $m[2]))
                    return array('worktable' => $worktable, 'column' => $column);
            }
        }
        return null;
    }

    private function count($id, string $condition): int
    {
        $rows = $this->database->rows('select count(*) as c from ' . $this->columns . ' where (' . $this->of($id)
            . " and $condition)");
        return intval($rows[0]['c']);
    }

    /* How many columns have reached the data table. Removed ones count too: any applied column means
       the table already exists, with rows to keep, even when every column applied before has been
       removed. */
    public function appliedColumns($id): int
    {
        return $this->count($id, 'applied_to_database <> ' . $this->database->quote('n'));
    }

    /* How many columns changed since they were applied. */
    public function changedColumns($id): int
    {
        return $this->count($id, $this->is('applied_to_database', 'c'));
    }

    public function markApplied($id)
    {
        $this->database->write($this->columns, array('applied_to_database' => 'y'), 'UPDATE', $this->of($id));
        self::$columnOptions = array();
    }

    /* Returns the id given to the column. */
    public function insertColumn(array $record): int
    {
        $record['id'] = $this->database->nextId($this->columnIds, 10000);
        $this->database->write($this->columns, $record, 'INSERT', '');
        self::$columnOptions = array();
        return (int) $record['id'];
    }

    public function updateColumn($columnId, array $record)
    {
        $this->database->write($this->columns, $record, 'UPDATE', $this->is('id', $columnId));
        self::$columnOptions = array();
    }

    /* The definition of an existing column changed and is to be applied. Not "n", which says the
       column is new: a table whose columns are all new is created again, without rows. */
    public function markChanged($columnId)
    {
        $this->database->write($this->columns, array('applied_to_database' => 'c'), 'UPDATE', $this->is('id', $columnId)
            . ' and ' . $this->is('applied_to_database', 'y'));
        self::$columnOptions = array();
    }

    /* Takes a column out of a definition. Its values stay in the table. */
    public function deleteColumn($columnId)
    {
        $this->updateColumn($columnId, array('is_deleted' => 'y'));
        $this->markChanged($columnId);
    }

    /* Forgets every column of the worktable, the removed ones too. */
    public function removeColumns($id)
    {
        $this->database->execute('delete from ' . $this->columns . ' where ' . $this->of($id));
        self::$columnOptions = array();
    }
}
