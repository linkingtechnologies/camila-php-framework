<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The data tables of the worktables: one each, written from the definition. */
final class Tables
{
    // the columns every data table has, before those of the definition: name => type and size
    const SYSTEM_COLUMNS = array(
        'id' => array('I'), 'uuid' => array('C', '36'), 'created' => array('T'), 'created_by' => array('C', '50'),
        'created_by_name' => array('C', '50'), 'created_by_surname' => array('C', '50'),
        'created_src' => array('C', '30'), 'last_upd' => array('T'), 'last_upd_by' => array('C', '50'),
        'last_upd_by_name' => array('C', '50'), 'last_upd_by_surname' => array('C', '50'),
        'last_upd_src' => array('C', '30'), 'grp' => array('C', '20'), 'mod_num' => array('I'),
        'is_deleted' => array('C', '1'), 'cf_bool_is_selected' => array('C', '1'),
        'cf_bool_is_special' => array('C', '1'));
    // the ones that are 'n' when nothing is written
    private const NOT_SET = array('cf_bool_is_selected', 'cf_bool_is_special');
    private const INDEXED = 'uuid';

    private $database;
    private $schema;
    private $catalogue;
    private $lock;
    private $prefix;

    /* $prefix: the data table of the worktable 3 is called $prefix . '3'. */
    public function __construct(Database $database, Catalogue $catalogue, Lock $lock, string $prefix)
    {
        $this->database = $database;
        $this->schema = new Schema($database);
        $this->catalogue = $catalogue;
        $this->lock = $lock;
        $this->prefix = $prefix;
    }

    public function name($id): string
    {
        return $this->prefix . $id;
    }

    /* The tables of the database there are, data tables among them, in lower case. */
    public function existing(): array
    {
        return $this->schema->tableNames();
    }

    /* Runs $update while no other request updates the worktable. */
    public function oneAtATime($id, callable $update)
    {
        return $this->lock->run($this->name((int) $id), $update);
    }

    public function drop(string $table)
    {
        $this->schema->drop($table);
    }

    /* The column of the data table => the schema type it has now. Empty without a table. */
    public function physicalTypes($id): array
    {
        return $this->schema->columnTypes($this->name($id));
    }

    /* Creates or updates the data table from the definition, keeping the rows unless $rebuild.
       Returns 'existed', whether the table was already there, and 'failure', empty when the
       definition got into the table. */
    public function apply($id, bool $rebuild = false): array
    {
        return $this->oneAtATime($id, fn() => $this->database->byName(fn() => $this->write($id, $rebuild)));
    }

    private function write($id, bool $rebuild): array
    {
        $applied = $this->catalogue->appliedColumns($id);

        // the types the table has now: a removed column keeps its own
        $physical = $this->physicalTypes($id);
        if ($applied > 0 && !$rebuild)
            $this->checkTypes($id, $physical);

        $columns = $this->columns($id, $physical);
        $table = $this->name($id);
        $temp = 'temp_' . $table;
        $keep = !$rebuild && $applied > 0;

        // Where the type of a column cannot change, the table is written again only for that, or to
        // give it a column of the system it lacks: otherwise the new columns are added to it, and
        // its rows stay where they are. Elsewhere it is altered, and nothing is kept aside.
        $alter = $keep && $this->schema->canChangeTypes();
        $add = $copy = false;
        if ($keep && !$alter) {
            // A temporary table that still has rows is left by an update that failed,
            // and may be the only copy of the rows of the sheet: it is not dropped.
            $this->schema->stopIfRowsLeftIn($temp);
            $copy = $this->needsNewTable($id, $physical);
            $add = !$copy;
        }

        $failure = '';
        if ($add)
            $this->addColumns($id, $physical);
        elseif ($alter) {
            $this->emptyToNull($id, $physical);
            $failure = $this->schema->alter($table, $columns, self::INDEXED);
        } else {
            if ($copy) {
                // stopped halfway, the rows would be left in the temporary table
                set_time_limit(0);
                $this->emptyToNull($id, $physical);
                $this->schema->setAside($table, $temp, self::INDEXED);
            }
            $failure = $this->schema->create($table, $columns, self::INDEXED);
        }

        // ADOdb says "failed" for an index that is there already too, when it alters a table:
        // then the table itself says whether the definition got there.
        if ($add || $failure !== '') {
            if ($this->matches($id))
                $failure = '';
            elseif ($failure === '')
                $failure = "$table - the columns were not added";
        }
        if ($failure === '')
            $this->catalogue->markApplied($id);

        if ($copy)
            $this->schema->takeBack($temp, $table);

        return array('existed' => $applied > 0, 'failure' => $failure);
    }

    /* The columns of the data table, as Schema takes them. A removed column stays in the table,
       with the type it has. */
    private function columns($id, array $physical): array
    {
        $columns = array();
        foreach (self::SYSTEM_COLUMNS as $name => $column) {
            $columns[] = array('name' => $name, 'type' => $column[0], 'size' => $column[1] ?? '', 'key' => $name === 'id',
                'default' => in_array($name, self::NOT_SET, true) ? 'n' : null);
        }

        foreach ($this->catalogue->columns($id) as $column) {
            $current = $physical[strtolower((string) $column['col_name'])] ?? null;
            $type = $column['is_deleted'] === 'y' && $current !== null ? $current : Types::schemaType($column['type']);
            $columns[] = $this->column((string) $column['col_name'], $type);
        }

        return $columns;
    }

    private function column(string $name, string $type): array
    {
        return array('name' => $name, 'type' => $type, 'size' => $type === 'C' ? (string) Types::STRING_LENGTH : '');
    }

    // whether the table has every column of the definition, with its type
    private function matches($id): bool
    {
        $physical = $this->physicalTypes($id);
        foreach ($this->catalogue->liveColumns($id) as $column) {
            if (($physical[strtolower((string) $column['col_name'])] ?? null) !== Types::schemaType($column['type']))
                return false;
        }
        return $physical !== array();
    }

    // whether the table has to be written again, on SQLite and GrugletDB
    private function needsNewTable($id, array $physical): bool
    {
        if (array_diff(array_keys(self::SYSTEM_COLUMNS), array_keys($physical)))
            return true;
        foreach ($this->catalogue->liveColumns($id) as $column) {
            $current = $physical[strtolower((string) $column['col_name'])] ?? null;
            if ($current !== null && $current !== Types::schemaType($column['type']))
                return true;
        }
        return false;
    }

    /* Adds to the table the columns of the definition it does not have, the removed ones too, as
       a new table would have them. */
    private function addColumns($id, array $physical)
    {
        $missing = array();
        foreach ($this->catalogue->columns($id) as $column) {
            if (!isset($physical[strtolower((string) $column['col_name'])]))
                $missing[] = $this->column((string) $column['col_name'], Types::schemaType($column['type']));
        }
        $this->schema->addColumns($this->name($id), $missing);
    }

    /* A Conflict when a value of $column, a row of the definition, cannot become the type $type. */
    public function checkValues($id, array $column, array $physical, string $type)
    {
        $name = (string) $column['col_name'];
        $current = $physical[strtolower($name)] ?? null;
        $target = Types::schemaType($type);
        if ($current === null || $current === $target)
            return;
        $invalid = 0;
        foreach ($this->schema->rowBlocks($this->name($id)) as $block) {
            foreach ($this->database->each('select ' . $name . ' as v from ' . $this->name($id) . ' where ' . $block) as $row) {
                if (!Types::fits($row['v'], $target))
                    $invalid++;
            }
        }
        if ($invalid)
            throw new Conflict(Conflict::INVALID_VALUES, "$invalid rows have values that cannot be converted",
                array('column' => (int) $column['id'], 'label' => (string) $column['name'], 'invalidRows' => $invalid));
    }

    private function checkTypes($id, array $physical)
    {
        foreach ($this->catalogue->liveColumns($id) as $column)
            $this->checkValues($id, $column, $physical, (string) $column['type']);
    }

    /* An empty text becomes NULL in the columns that stop being text. */
    private function emptyToNull($id, array $physical)
    {
        foreach ($this->catalogue->liveColumns($id) as $column) {
            $name = (string) $column['col_name'];
            $current = $physical[strtolower($name)] ?? null;
            $target = Types::schemaType($column['type']);
            if ($current === null || $current === $target || $target === 'C' || $target === 'X')
                continue;
            if (!$this->schema->mayHoldEmptyText($current))
                continue;
            foreach ($this->schema->rowBlocks($this->name($id)) as $block)
                $this->database->execute('update ' . $this->name($id) . " set $name=NULL where $name='' and $block");
        }
    }
}
