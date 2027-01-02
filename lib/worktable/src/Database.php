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
        // ADOdb's "pdo" driver says SQLite and MySQL have no transactions: they are those of its PDO
        $pdo = $db->databaseType === 'pdo' && $db->_connectionID instanceof \PDO ? $db->_connectionID : null;
        $nested = $pdo ? $pdo->inTransaction() : $db->transCnt > 0;
        if ($nested)
            $this->execute('SAVEPOINT worktable_rows');
        elseif (!($pdo ? $pdo->beginTransaction() : $db->BeginTrans()))
            throw new StorageError($db->ErrorMsg());
        try {
            $result = $work();
        } catch (\Throwable $e) {
            if ($nested) {
                $this->execute('ROLLBACK TO SAVEPOINT worktable_rows');
                $this->execute('RELEASE SAVEPOINT worktable_rows');
            } else {
                $pdo ? $pdo->rollBack() : $db->RollbackTrans();
            }
            throw $e;
        }
        if ($nested)
            $this->execute('RELEASE SAVEPOINT worktable_rows');
        elseif (!($pdo ? $pdo->commit() : $db->CommitTrans()))
            throw new StorageError($db->ErrorMsg());
        return $result;
    }

    /* The time now, as a row keeps it. Not as the driver formats it: ADOdb's "pdo" driver writes
       the hour out of 12, with AM or PM. */
    public function timestamp(): string
    {
        return date('Y-m-d H:i:s');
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

    /* The kind of database. ADOdb's "pdo" driver says only "pdo": the DSN tells. */
    private function kind(): string
    {
        $type = (string) $this->connection->databaseType;
        return $type === 'pdo' ? (string) $this->connection->dsnType : $type;
    }

    private function onSqlite(): bool
    {
        return in_array($this->kind(), array('sqlite', 'sqlite3'));
    }

    /* The next number of the counter $sequence, which starts from $first. The counter is the one of
       nextId(): same table, same first value. On SQLite the number has to come from the connection
       that writes the rows: inside its transaction any other finds the database locked. */
    public function nextNumber(string $sequence, int $first)
    {
        $db = $this->connection;
        if (!$this->onSqlite()) {
            if ($db->dataProvider !== 'mysql' && $this->kind() !== 'mysql')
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
        $this->execute('SAVEPOINT worktable_number');
        try {
            // Write first. A transaction that has already read the database gets "locked" at once
            // instead of waiting for another writer.
            $count = "UPDATE $sequence SET id = id + 1";
            if (!$this->onTable($count)) {
                // On a new database another request may be creating it right now: then its row is
                // there and must be the one counted.
                $this->execute("CREATE TABLE IF NOT EXISTS $sequence (id integer)");
                $this->execute($count);
            }
            if (!$db->Affected_Rows())
                $this->execute("INSERT INTO $sequence VALUES($first)");
            $number = (int) current($this->rows("SELECT id FROM $sequence")[0]);
            $this->execute('RELEASE SAVEPOINT worktable_number');
        } catch (\Exception $e) {
            $this->execute('ROLLBACK TO SAVEPOINT worktable_number');
            $this->execute('RELEASE SAVEPOINT worktable_number');
            throw $e;
        }
        return $number;
    }

    /* Runs $sql; false when its table is not there. */
    private function onTable(string $sql): bool
    {
        try {
            // the sqlite3 driver warns and answers false, the pdo driver may throw
            if (@$this->connection->Execute($sql))
                return true;
            $error = new StorageError($this->connection->ErrorMsg());
        } catch (\Exception $e) {
            $error = $e;
        }
        if (strpos($error->getMessage(), 'no such table') === false)
            throw $error;
        return false;
    }

    /* Moves the counter up to $number, a number given without it: a later nextNumber() would ask
       for one already taken. */
    public function raiseNumber(string $sequence, int $first, int $number)
    {
        // also creates the counter when it is missing
        $current = (int) $this->nextNumber($sequence, $first);
        if ($current >= $number)
            return;
        $db = $this->connection;
        $raise = "UPDATE $sequence SET id = $number WHERE id < $number";
        if ($this->onSqlite()) {
            $this->execute($raise);
        } elseif (method_exists($db, 'GenIDBlock')) {
            // GrugletDB: the counter is written only by the driver, on its own connection
            $db->GenIDBlock($sequence, $number - $current, $first);
        } elseif (str_contains($this->kind(), 'postgres') || $this->kind() === 'pgsql') {
            $db->Execute("SELECT setval('$sequence', GREATEST($number, last_value)) FROM $sequence");
        } else {
            $db->Execute($raise);
        }
    }

    /* The name of a table or of a column, as it is written in a statement. */
    public function name(string $name): string
    {
        $mark = in_array($this->kind(), array('mysql', 'mysqli')) ? '`' : '"';
        return $mark . str_replace($mark, $mark . $mark, $name) . $mark;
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
