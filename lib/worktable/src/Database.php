<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* What the package does with an ADOdb connection. */
final class Database
{
    // GrugletDB stops a SELECT at 32 MiB, and keeps in memory everything a statement changes. Each
    // statement that changes rows also costs in proportion to the table: deletions, which select
    // nothing, take larger blocks.
    const ROW_BLOCK = 500;
    const DELETE_BLOCK = 2000;

    public $connection;

    public function __construct($connection)
    {
        $this->connection = $connection;
    }

    public function rows(string $sql): array
    {
        $old = $this->connection->SetFetchMode(ADODB_FETCH_ASSOC);
        $rows = $this->connection->GetAll($sql);
        $this->connection->SetFetchMode($old);
        if ($rows === false)
            throw new StorageError($this->connection->ErrorMsg());
        return $rows;
    }

    public function execute(string $sql)
    {
        $result = $this->connection->Execute($sql);
        if (!$result)
            throw new StorageError($this->connection->ErrorMsg());
        return $result;
    }

    public function write(string $table, array $record, string $mode, string $where)
    {
        if (!$this->connection->AutoExecute($table, $record, $mode, $where))
            throw new StorageError($this->connection->ErrorMsg());
    }

    public function usesSqliteSql(): bool
    {
        return in_array($this->connection->databaseType, array('sqlite', 'sqlite3', 'grugletdb'));
    }

    private function hasTable(string $table): bool
    {
        return in_array(strtolower($table), array_map('strtolower', (array) $this->connection->MetaTables('TABLES')), true);
    }

    /* Conditions that take the rows of $table a block at a time on GrugletDB, all at once on the
       other databases. */
    public function rowBlocks(string $table, int $size = self::ROW_BLOCK): \Generator
    {
        if ($this->connection->databaseType !== 'grugletdb') {
            yield '1=1';
            return;
        }
        $done = null;
        while (true) {
            $after = $done === null ? '' : " where id>$done";
            $last = $this->connection->GetOne("select max(id) from (select id from $table$after order by id limit "
                . $size . ') as block');
            if ($last === false)
                throw new StorageError($this->connection->ErrorMsg());
            if ((string) $last === '')
                return;
            $last = (int) $last;
            yield ($done === null ? '' : "id>$done and ") . "id<=$last";
            $done = $last;
        }
    }

    public function dropTable(string $table)
    {
        // on GrugletDB the rows go first, so that the drop does not run out of memory
        if ($this->connection->databaseType === 'grugletdb' && $this->hasTable($table)) {
            set_time_limit(0);
            foreach ($this->rowBlocks($table, self::DELETE_BLOCK) as $block)
                $this->execute("delete from $table where $block");
        }
        $this->execute('DROP TABLE IF EXISTS ' . $table);
    }

    /* SQLite and GrugletDB only: a Conflict when the table exists and has rows. */
    public function stopIfRowsLeftIn(string $table)
    {
        $result = $this->connection->Execute("select count(*) as c from sqlite_master where type='table' and name="
            . $this->connection->qstr($table));
        if ($result !== false && intval($result->fields['c']) > 0)
            $result = $this->connection->Execute('select count(*) as c from ' . $table);
        if ($result === false)
            throw new StorageError($this->connection->ErrorMsg());
        if (intval($result->fields['c']) > 0)
            throw new Conflict(Conflict::ROWS_LEFT, "an earlier update failed, rows are left in $table", array('table' => $table));
    }

    /* Column => the schema type it has now (see Types). Empty without a table. */
    public function columnTypes(string $table): array
    {
        if (!$this->hasTable($table))
            return array();
        $types = array();
        foreach ((array) $this->connection->MetaColumns($table) as $column) {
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
}
