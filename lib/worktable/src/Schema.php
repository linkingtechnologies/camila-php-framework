<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* Everything that is not the same on every database: reading the structure of a table and changing it.
   SQLite, GrugletDB and MySQL. A table is described by its columns, each an array with 'name',
   'type' (the letters of Types::schemaType) and, when there is one, 'size', 'key' (true for the
   primary key) and 'default'. */
final class Schema
{
    // GrugletDB stops a SELECT at 32 MiB, and keeps in memory everything a statement changes. Each
    // statement that changes rows also costs in proportion to the table: deletions, which select
    // nothing, take larger blocks.
    const ROW_BLOCK = 500;
    const DELETE_BLOCK = 2000;

    private $database;

    public function __construct(Database $database)
    {
        $this->database = $database;
    }

    private function isGruglet(): bool
    {
        return $this->database->connection->databaseType === 'grugletdb';
    }

    private function usesSqliteSql(): bool
    {
        return in_array($this->database->connection->databaseType, array('sqlite', 'sqlite3', 'grugletdb'));
    }

    /* Whether the type of a column can be changed where it is. Where it cannot, the table is written
       again from a copy of its rows. */
    public function canChangeTypes(): bool
    {
        return !$this->usesSqliteSql();
    }

    /* Whether a column of the type $type can hold an empty text, which is no number and no date. */
    public function mayHoldEmptyText(string $type): bool
    {
        return $this->usesSqliteSql() || $type === 'C' || $type === 'X';
    }

    /* The names of the tables of the database, in lower case. */
    public function tableNames(): array
    {
        return array_map('strtolower', (array) $this->database->connection->MetaTables('TABLES'));
    }

    private function hasTable(string $table): bool
    {
        return in_array(strtolower($table), $this->tableNames(), true);
    }

    /* Column => the schema type it has now (see Types). Empty without a table. */
    public function columnTypes(string $table): array
    {
        if (!$this->hasTable($table))
            return array();
        $types = array();
        foreach ((array) $this->database->connection->MetaColumns($table) as $column) {
            $type = strtoupper($column->type);
            if (str_contains($type, 'INT'))
                $family = 'I';
            elseif (preg_match('/DOUBLE|FLOAT|REAL|DEC|NUM/', $type))
                $family = 'F';
            elseif (preg_match('/DATETIME|TIMESTAMP/', $type))
                $family = 'T';
            elseif (str_contains($type, 'DATE'))
                $family = 'D';
            elseif (preg_match('/TEXT|CLOB/', $type))
                $family = 'X';
            else
                $family = 'C';
            $types[strtolower($column->name)] = $family;
        }
        return $types;
    }

    /* Conditions that take the rows of $table a block at a time on GrugletDB, all at once on the
       other databases. */
    public function rowBlocks(string $table, int $size = self::ROW_BLOCK): \Generator
    {
        if (!$this->isGruglet()) {
            yield '1=1';
            return;
        }
        $done = null;
        while (true) {
            $after = $done === null ? '' : " where id>$done";
            $last = $this->database->connection->GetOne("select max(id) from (select id from $table$after order by id limit "
                . $size . ') as block');
            if ($last === false)
                throw new StorageError($this->database->connection->ErrorMsg());
            if ((string) $last === '')
                return;
            $last = (int) $last;
            yield ($done === null ? '' : "id>$done and ") . "id<=$last";
            $done = $last;
        }
    }

    public function drop(string $table)
    {
        // on GrugletDB the rows go first, so that the drop does not run out of memory
        if ($this->isGruglet() && $this->hasTable($table)) {
            set_time_limit(0);
            foreach ($this->rowBlocks($table, self::DELETE_BLOCK) as $block)
                $this->database->execute("delete from $table where $block");
        }
        $this->database->execute('DROP TABLE IF EXISTS ' . $table);
    }

    /* Creates the table, without the rows of the one there may be, with an index on the column
       $indexed. Returns '', or what the database answered and the statements. */
    public function create(string $table, array $columns, string $indexed): string
    {
        // a large table must not be dropped in one statement
        if ($this->isGruglet() && $this->hasTable($table))
            $this->drop($table);
        $this->database->connection->Execute('DROP TABLE ' . $table);  // fails when there is none
        return $this->write($table, $columns, $indexed);
    }

    /* Changes the table to have these columns and no others, keeping its rows; creates it when it is
       not there. Only where canChangeTypes(). Returns as create(). */
    public function alter(string $table, array $columns, string $indexed): string
    {
        return $this->write($table, $columns, $indexed);
    }

    /* Adds the columns to a table, which keeps its rows where they are. */
    public function addColumns(string $table, array $columns)
    {
        $dictionary = NewDataDictionary($this->database->connection);
        foreach ($columns as $column) {
            $size = (string) ($column['size'] ?? '');
            $field = $column['name'] . ' ' . $column['type'] . ($size === '' ? '' : "($size)");
            foreach ($dictionary->AddColumnSQL($table, $field) as $sql)
                $this->database->execute($sql);
        }
    }

    /* Puts the rows of $table in $copy, to write $table again. SQLite and GrugletDB only. */
    public function setAside(string $table, string $copy, string $indexed)
    {
        $this->database->execute('DROP TABLE IF EXISTS ' . $copy);
        if ($this->isGruglet()) {
            // a large table cannot be copied in one statement: it is renamed, which copies
            // nothing, and its index goes with it
            $this->database->execute("alter table $table rename to $copy");
            $this->database->execute("DROP INDEX IF EXISTS {$table}_$indexed");
        } else
            $this->database->execute("create table $copy as select * from $table");
    }

    /* Moves the rows of $copy, made by setAside(), into $table, and drops $copy. */
    public function takeBack(string $copy, string $table)
    {
        $columns = implode(',', array_column($this->database->rows('pragma table_info (' . $copy . ')'), 'name'));
        foreach ($this->rowBlocks($copy) as $block)
            $this->database->execute("insert into $table($columns) select $columns from $copy where $block");
        $this->drop($copy);
    }

    /* SQLite and GrugletDB only: a Conflict when the table exists and has rows. */
    public function stopIfRowsLeftIn(string $table)
    {
        $exists = $this->database->rows("select count(*) as c from sqlite_master where type='table' and name="
            . $this->database->quote($table));
        if (intval($exists[0]['c']) === 0)
            return;
        $rows = $this->database->rows('select count(*) as c from ' . $table);
        if (intval($rows[0]['c']) > 0)
            throw new Conflict(Conflict::ROWS_LEFT, "an earlier update failed, rows are left in $table", array('table' => $table));
    }

    private function write(string $table, array $columns, string $indexed): string
    {
        $connection = $this->database->connection;
        $dictionary = NewDataDictionary($connection);
        $statements = $this->statements($dictionary, $table, $columns, $indexed);
        if ($dictionary->ExecuteSQLArray($statements, false) == 2)
            return '';
        return "$table - " . $connection->ErrorMsg() . ' - ' . print_r($statements, true);
    }

    /* For a table that is already there, the statements and their order are those of the XML schema
       library of ADOdb (adodb-xmlschema03.inc.php, dbTable::create), which this replaces:
       ADOdb, https://adodb.org, BSD-3-Clause or LGPL-2.1-or-later.
       Copyright (C) 2004-2005 ars Cognita Inc., 2005-2013 John Lim, 2014 Damien Regad, Mark Newnham
       and the ADOdb community. */
    private function statements($dictionary, string $table, array $columns, string $indexed): array
    {
        // as the data dictionary of ADOdb takes them
        $fields = array();
        foreach ($columns as $column) {
            $fields[strtoupper($column['name'])] = array('NAME' => $column['name'], 'TYPE' => $column['type'],
                'SIZE' => (string) ($column['size'] ?? ''))
                + (empty($column['key']) ? array() : array('KEY' => 'KEY'))
                + (isset($column['default']) ? array('DEFAULT' => $column['default']) : array());
        }

        $statements = array();
        $current = array();
        $found = $dictionary->MetaTables('T', '', $table);
        if (is_array($found) && count($found) > 0 && $found[0] == $table) {
            // the indexes are made again, and the columns the definition does not have go
            foreach ($dictionary->MetaIndexes($table) ?: array() as $index => $details)
                $statements = array_merge($statements, $dictionary->DropIndexSQL($index, $table));
            $current = $dictionary->MetaColumns($table) ?: array();
            foreach ($current as $name => $column) {
                if (!isset($fields[$name]))
                    $statements = array_merge($statements, $dictionary->DropColumnSQL($table, $column->name));
            }
        }

        $statements = array_merge($statements, empty($current)
            ? $dictionary->CreateTableSQL($table, $fields, array())
            : $dictionary->ChangeTableSQL($table, $fields, array()));

        return array_merge($statements, $dictionary->CreateIndexSQL("{$table}_$indexed", $table,
            array(strtoupper($indexed) => $indexed), array()));
    }
}
