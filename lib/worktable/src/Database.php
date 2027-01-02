<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* What the package does with an ADOdb connection. */
final class Database
{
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

    /* The rows of a query with values, one for each "?" of $sql; with $size, that many from $offset. */
    public function select(string $sql, array $values = array(), int $size = -1, int $offset = -1): array
    {
        $old = $this->connection->SetFetchMode(ADODB_FETCH_ASSOC);
        $result = $size < 0 ? $this->connection->Execute($sql, $values ?: false)
            : $this->connection->SelectLimit($sql, $size, $offset, $values ?: false);
        $this->connection->SetFetchMode($old);
        if ($result === false)
            throw new StorageError($this->connection->ErrorMsg());
        return $result->GetArray();
    }

    public function execute(string $sql)
    {
        $result = $this->connection->Execute($sql);
        if (!$result)
            throw new StorageError($this->connection->ErrorMsg());
        return $result;
    }

    /* Runs a statement with values, one for each "?" of $sql. Returns the number of rows it wrote. */
    public function change(string $sql, array $values = array()): int
    {
        if (!$this->connection->Execute($sql, $values ?: false))
            throw new StorageError($this->connection->ErrorMsg());
        return (int) $this->connection->Affected_Rows();
    }

    /* Runs $work so that what it writes stays all or not at all, inside a transaction of the caller
       too. */
    public function transaction(callable $work)
    {
        $db = $this->connection;
        $nested = $db->transCnt > 0;
        if ($nested)
            $this->execute('SAVEPOINT worktable_rows');
        elseif (!$db->BeginTrans())
            throw new StorageError($db->ErrorMsg());
        try {
            $result = $work();
        } catch (\Throwable $e) {
            if ($nested) {
                $this->execute('ROLLBACK TO SAVEPOINT worktable_rows');
                $this->execute('RELEASE SAVEPOINT worktable_rows');
            } else {
                $db->RollbackTrans();
            }
            throw $e;
        }
        if ($nested)
            $this->execute('RELEASE SAVEPOINT worktable_rows');
        elseif (!$db->CommitTrans())
            throw new StorageError($db->ErrorMsg());
        return $result;
    }

    /* The time now, as a row keeps it. */
    public function timestamp(): string
    {
        return $this->connection->BindTimeStamp(date('Y-m-d H:i:s'));
    }

    /* The highest value of a column and one: an automatic number. */
    public function nextValue(string $table, string $column): int
    {
        $rows = $this->rows("SELECT MAX($column) AS n FROM $table");
        return intval($rows[0]['n'] ?? 0) + 1;
    }

    public function write(string $table, array $record, string $mode, string $where)
    {
        if (!$this->connection->AutoExecute($table, $record, $mode, $where))
            throw new StorageError($this->connection->ErrorMsg());
    }

    /* The next number of the sequence $name, which starts from $first. */
    public function nextId(string $name, int $first): int
    {
        return (int) $this->connection->GenID($name, $first);
    }

    private function onSqlite(): bool
    {
        return in_array($this->connection->databaseType, array('sqlite', 'sqlite3'));
    }

    /* The next number of the counter $sequence, which starts from $first, for a caller that may write
       through a connection of its own, $writer. On SQLite the number then has to come from that one:
       inside a transaction of the caller the other finds the database locked, and GenID() returns
       false. The counter is the one of nextId(): same table, same first value. */
    public function nextNumber(string $sequence, int $first, ?\PDO $writer = null)
    {
        if (!$this->onSqlite() || $writer === null) {
            $db = $this->connection;
            if ($db->dataProvider !== 'mysql')
                return $db->GenID($sequence, $first);
            // On MySQL ADOdb creates a missing counter in several steps, and a request that finds
            // it half made gets id 0: one request at a time asks for an id.
            $lock = 'MD5(CONCAT(DATABASE(), ' . $db->qstr('/' . $sequence) . '))';
            $db->Execute("SELECT GET_LOCK($lock, 10)");
            try {
                return $db->GenID($sequence, $first);
            } finally {
                $db->Execute("SELECT RELEASE_LOCK($lock)");
            }
        }
        // A savepoint works both inside a transaction and on its own.
        $writer->exec('SAVEPOINT worktable_number');
        try {
            // Write first. A transaction that has already read the database gets "locked" at once
            // instead of waiting for another writer.
            try {
                $found = $this->send($writer, "UPDATE $sequence SET id = id + 1")->rowCount();
            } catch (\PDOException $e) {
                if (strpos($e->getMessage(), 'no such table') === false)
                    throw $e;
                // On a new database another request may be creating it right now: then its row is
                // there and must be the one counted.
                $this->send($writer, "CREATE TABLE IF NOT EXISTS $sequence (id integer)");
                $found = $this->send($writer, "UPDATE $sequence SET id = id + 1")->rowCount();
            }
            if (!$found)
                $this->send($writer, "INSERT INTO $sequence VALUES($first)");
            $number = (int) $this->send($writer, "SELECT id FROM $sequence")->fetchColumn(0);
            $writer->exec('RELEASE worktable_number');
        } catch (\Exception $e) {
            $writer->exec('ROLLBACK TO worktable_number');
            $writer->exec('RELEASE worktable_number');
            throw $e;
        }
        return $number;
    }

    /* Moves the counter up to $number, a number given without it: a later nextNumber() would ask
       for one already taken. */
    public function raiseNumber(string $sequence, int $first, int $number, ?\PDO $writer = null)
    {
        // also creates the counter when it is missing
        $current = (int) $this->nextNumber($sequence, $first, $writer);
        if ($current >= $number)
            return;
        $db = $this->connection;
        $raise = "UPDATE $sequence SET id = $number WHERE id < $number";
        if ($this->onSqlite() && $writer !== null) {
            $this->send($writer, $raise);
        } elseif (method_exists($db, 'GenIDBlock')) {
            // GrugletDB: the counter is written only by the driver, on its own connection
            $db->GenIDBlock($sequence, $number - $current, $first);
        } elseif (str_contains((string) $db->databaseType, 'postgres')) {
            $db->Execute("SELECT setval('$sequence', GREATEST($number, last_value)) FROM $sequence");
        } else {
            $db->Execute($raise);
        }
    }

    private function send(\PDO $writer, string $sql): \PDOStatement
    {
        $statement = $writer->prepare($sql);
        $statement->execute(array());
        return $statement;
    }

    public function quote($value): string
    {
        return $this->connection->qstr($value);
    }

    /* The rows of a query one at a time, for those that would not fit in memory together. */
    public function each(string $sql): \Generator
    {
        $old = $this->connection->SetFetchMode(ADODB_FETCH_ASSOC);
        $result = $this->connection->Execute($sql);
        $this->connection->SetFetchMode($old);
        if ($result === false)
            throw new StorageError($this->connection->ErrorMsg());
        while (!$result->EOF) {
            yield $result->fields;
            $result->MoveNext();
        }
    }

    /* Runs $work while the connection gives rows with the names of their columns. */
    public function byName(callable $work)
    {
        $old = $this->connection->SetFetchMode(ADODB_FETCH_ASSOC);
        try {
            return $work();
        } finally {
            $this->connection->SetFetchMode($old);
        }
    }
}
