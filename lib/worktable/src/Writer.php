<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2027 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* What every write of a row of a data table does, whoever asks for it: the columns the system writes,
   the number of a new row and the statement. Records asks it with the checks of the definition in
   front; an application that has rules of its own asks it with the columns of the table. Which rows
   may be written is for the caller: the condition of update() and delete(). */
final class Writer
{
    private $database;
    private $table;
    private $numbers;
    private $sequence;
    private $first;
    private $uuid;

    /* $table: its name. $options:
         'uuid'     a new row gets one
         'counter'  array(sequence, first number) of the numbers of the rows
         'numbers'  the Database the numbers come from, when it is not $database */
    public function __construct(Database $database, string $table, array $options = array())
    {
        $this->database = $database;
        $this->table = $table;
        $this->numbers = $options['numbers'] ?? $database;
        $this->uuid = !empty($options['uuid']);
        // the numbers of all the worktables come from one counter, named like their tables
        list($this->sequence, $this->first) = $options['counter']
            ?? array(preg_replace('/\d+\z/', '', $table) . 'seq', 100000);
    }

    /* The next number of a row. */
    public function number(): int
    {
        $number = (int) $this->numbers->nextNumber($this->sequence, $this->first);
        if ($number < 1)
            throw new StorageError("no number from the counter {$this->sequence}");
        return $number;
    }

    /* Moves the counter up to the number of a row that was given without it. */
    public function raise(int $number): void
    {
        $this->numbers->raiseNumber($this->sequence, $this->first, $number);
    }

    /* The system columns of a new row, with the number it gets. $user, $surname, $name: who writes. */
    public function newRow($user, $surname, $name): array
    {
        return Rows::inserted($this->number(), $this->uuid ? Rows::newUuid() : null,
            $this->database->timestamp(), $user, $surname, $name);
    }

    /* The system columns of a changed row. */
    public function changedRow($user, $surname, $name): array
    {
        return Rows::updated($this->database->timestamp(), $user, $surname, $name);
    }

    /* $values and $system: column of the table => value. */
    public function insert(array $values, array $system = array()): void
    {
        $columns = array_merge(array_keys($values), array_keys($system));
        $this->database->change('INSERT INTO ' . $this->database->name($this->table) . ' ('
            . implode(',', array_map(array($this->database, 'name'), $columns)) . ') VALUES ('
            . implode(',', array_fill(0, count($columns), '?')) . ')',
            array_values(array_replace($values, $system)));
    }

    /* Returns how many rows were written. $where: SQL from " WHERE", with a "?" for each of $bound.
       With system columns the change is also counted, in mod_num. */
    public function update(array $values, array $system, string $where, array $bound = array()): int
    {
        $set = array();
        foreach (array_merge(array_keys($values), array_keys($system)) as $column)
            $set[] = $this->database->name($column) . '=?';
        if ($system) {
            $counted = $this->database->name('mod_num');
            $set[] = "$counted=COALESCE($counted, 0) + 1";
        }
        return $this->database->change('UPDATE ' . $this->database->name($this->table) . ' SET '
            . implode(',', $set) . $where,
            array_merge(array_values(array_replace($values, $system)), $bound));
    }

    /* Returns how many rows were removed. */
    public function delete(string $where, array $bound = array()): int
    {
        return $this->database->change('DELETE FROM ' . $this->database->name($this->table) . $where, $bound);
    }
}
