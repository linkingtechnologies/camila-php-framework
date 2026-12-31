<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The data tables of the worktables: one each, written from the definition. */
final class Tables
{
    // the columns every data table has, before those of the definition
    const SYSTEM_COLUMNS = array('id', 'uuid', 'created', 'created_by', 'created_by_name', 'created_by_surname',
        'created_src', 'last_upd', 'last_upd_by', 'last_upd_by_name', 'last_upd_by_surname', 'last_upd_src',
        'grp', 'mod_num', 'is_deleted', 'cf_bool_is_selected', 'cf_bool_is_special');

    private $database;
    private $catalogue;
    private $lock;
    private $prefix;
    private $temporaryFolder;
    private $createTable;

    /* $prefix: the data table of the worktable 3 is called $prefix . '3'. $temporaryFolder: where the
       XML of a table is written before it is run. $createTable: runs such a file of the ADOdb schema
       library, as function (string $file, bool $drop): array('result' => 2 when every statement
       went through, 'sql' => string, 'statements' => string). */
    public function __construct(Database $database, Catalogue $catalogue, Lock $lock, string $prefix,
        string $temporaryFolder, callable $createTable)
    {
        $this->database = $database;
        $this->catalogue = $catalogue;
        $this->lock = $lock;
        $this->prefix = $prefix;
        $this->temporaryFolder = $temporaryFolder;
        $this->createTable = $createTable;
    }

    public function name($id): string
    {
        return $this->prefix . $id;
    }

    /* Runs $update while no other request updates the worktable. */
    public function oneAtATime($id, callable $update)
    {
        return $this->lock->run($this->name((int) $id), $update);
    }

    public function drop(string $table)
    {
        $this->database->dropTable($table);
    }

    /* The column of the data table => the schema type it has now. Empty without a table. */
    public function physicalTypes($id): array
    {
        return $this->database->columnTypes($this->name($id));
    }

    /* Creates or updates the data table from the definition, keeping the rows unless $rebuild.
       Returns 'existed', whether the table was already there, and 'failure', empty when the
       definition got into the table. */
    public function apply($id, bool $rebuild = false): array
    {
        return $this->oneAtATime($id, function () use ($id, $rebuild) {
            $old = $this->database->connection->SetFetchMode(ADODB_FETCH_ASSOC);
            try {
                return $this->write($id, $rebuild);
            } finally {
                $this->database->connection->SetFetchMode($old);
            }
        });
    }

    private function write($id, bool $rebuild): array
    {
        $connection = $this->database->connection;
        $sqlite = $this->database->usesSqliteSql();
        $applied = $this->catalogue->appliedColumns($id);

        // the types the table has now: a removed column keeps its own
        $physical = $this->physicalTypes($id);
        if ($applied > 0 && !$rebuild)
            $this->checkTypes($id, $physical);

        $schema = $this->schema($id, $physical);
        $table = $this->name($id);
        $temp = 'temp_' . $table;
        $keep = !$rebuild && $applied > 0;

        // SQLite and GrugletDB cannot change the type of a column. Only then, or to give a table
        // a column of the system it lacks, is it written again: otherwise the new columns are
        // added to it, and its rows stay where they are.
        $add = $copy = false;
        if ($keep && $sqlite) {
            // A temporary table that still has rows is left by an update that failed,
            // and may be the only copy of the rows of the sheet: it is not dropped.
            $this->database->stopIfRowsLeftIn($temp);
            $copy = $this->needsNewTable($id, $physical);
            $add = !$copy;
        }

        $filename = $this->temporaryFolder . '/' . $table . '.xml';
        if ($add) {
            $this->addColumns($id, $physical);
            $result = array('result' => 0, 'sql' => '', 'statements' => '');
        } else {
            if (file_put_contents($filename, $schema) === false)
                throw new StorageError("$filename was not written");

            // on the other databases the table is altered: nothing is kept aside
            if ($keep && !$sqlite)
                $this->emptyToNull($id, $physical);

            if ($copy) {
                // stopped halfway, the rows would be left in the temporary table
                set_time_limit(0);
                $this->emptyToNull($id, $physical);
                $this->database->execute('DROP TABLE IF EXISTS ' . $temp);
                if ($connection->databaseType === 'grugletdb') {
                    // a large table cannot be copied in one statement: it is renamed, which
                    // copies nothing, and its index goes with it
                    $this->database->execute("alter table $table rename to $temp");
                    $this->database->execute("DROP INDEX IF EXISTS {$table}_uuid");
                } else
                    $this->database->execute("create table $temp as select * from $table");
            } elseif ($rebuild && $connection->databaseType === 'grugletdb')
                $this->database->dropTable($table);

            $result = ($this->createTable)($filename, !($keep && !$sqlite));
            unlink($filename);
        }

        // The library says "failed" for an index that is there already too, when it alters a table:
        // then the table itself says whether the definition got there.
        $failure = '';
        if ($result['result'] == 2 || $this->matches($id))
            $this->catalogue->markApplied($id);
        else
            $failure = $filename . ' - KO - ' . $result['sql'] . ' - ' . $result['statements'];

        if ($copy) {
            $result = $this->database->execute('pragma table_info (' . $temp . ')');
            $columns = array();
            while (!$result->EOF) {
                $columns[] = $result->fields['name'];
                $result->MoveNext();
            }
            $columns = implode(',', $columns);
            foreach ($this->database->rowBlocks($temp) as $block)
                $this->database->execute("insert into $table($columns) select $columns from $temp where $block");
            $this->database->dropTable($temp);
        }

        return array('existed' => $applied > 0, 'failure' => $failure);
    }

    /* The XML of the data table. A removed column stays in it, with the type it has. */
    private function schema($id, array $physical): string
    {
        $table = $this->name($id);
        $schema = "<?xml version=\"1.0\"?>\n<schema version=\"0.3\">\n<table name=\"$table\">\n"
            . "<field name=\"id\" type=\"I\">\n<KEY/>\n</field>\n"
            . "<field name=\"uuid\" type=\"C\" size=\"36\" />\n"
            . "<field name=\"created\" type=\"T\"/>\n"
            . "<field name=\"created_by\" type=\"C\" size=\"50\"/>\n"
            . "<field name=\"created_by_name\" type=\"C\" size=\"50\"/>\n"
            . "<field name=\"created_by_surname\" type=\"C\" size=\"50\"/>\n"
            . "<field name=\"created_src\" type=\"C\" size=\"30\"/>\n"
            . "<field name=\"last_upd\" type=\"T\"/>\n"
            . "<field name=\"last_upd_by\" type=\"C\" size=\"50\"/>\n"
            . "<field name=\"last_upd_by_name\" type=\"C\" size=\"50\"/>\n"
            . "<field name=\"last_upd_by_surname\" type=\"C\" size=\"50\"/>\n"
            . "<field name=\"last_upd_src\" type=\"C\" size=\"30\"/>\n"
            . "<field name=\"grp\" type=\"C\" size=\"20\"/>\n"
            . "<field name=\"mod_num\" type=\"I\"/>\n"
            . "<field name=\"is_deleted\" type=\"C\" size=\"1\"/>\n"
            . "<field name=\"cf_bool_is_selected\" type=\"C\" size=\"1\"><DEFAULT value=\"n\"/>\n</field>\n"
            . "<field name=\"cf_bool_is_special\" type=\"C\" size=\"1\"><DEFAULT value=\"n\"/>\n</field>\n";

        foreach ($this->catalogue->columns($id) as $column) {
            $current = $physical[strtolower((string) $column['col_name'])] ?? null;
            $type = $column['is_deleted'] === 'y' && $current !== null ? $current : Types::schemaType($column['type']);
            $schema .= "<field name=\"" . $column['col_name'] . "\" type=\"$type\""
                . ($type == 'C' ? " size=\"" . Types::STRING_LENGTH . "\"" : '') . "></field>\n";
        }

        return $schema . "<index name=\"{$table}_uuid\"><col>uuid</col></index></table>\n</schema>\n";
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
        if (array_diff(self::SYSTEM_COLUMNS, array_keys($physical)))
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
        $dictionary = NewDataDictionary($this->database->connection);
        foreach ($this->catalogue->columns($id) as $column) {
            if (isset($physical[strtolower((string) $column['col_name'])]))
                continue;
            $type = Types::schemaType($column['type']);
            $field = $column['col_name'] . ' ' . $type . ($type === 'C' ? '(' . Types::STRING_LENGTH . ')' : '');
            foreach ($dictionary->AddColumnSQL($this->name($id), $field) as $sql)
                $this->database->execute($sql);
        }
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
        foreach ($this->database->rowBlocks($this->name($id)) as $block) {
            $old = $this->database->connection->SetFetchMode(ADODB_FETCH_ASSOC);
            $result = $this->database->connection->Execute('select ' . $name . ' as v from ' . $this->name($id) . ' where ' . $block);
            $this->database->connection->SetFetchMode($old);
            if ($result === false)
                throw new StorageError($this->database->connection->ErrorMsg());
            while (!$result->EOF) {
                if (!Types::fits($result->fields['v'], $target))
                    $invalid++;
                $result->MoveNext();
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
            if (!$this->database->usesSqliteSql() && $current !== 'C' && $current !== 'X')
                continue;
            foreach ($this->database->rowBlocks($this->name($id)) as $block)
                $this->database->execute('update ' . $this->name($id) . " set $name=NULL where $name='' and $block");
        }
    }
}
