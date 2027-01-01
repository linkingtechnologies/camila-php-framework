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

    /* The next number of the sequence $name, which starts from $first. */
    public function nextId(string $name, int $first): int
    {
        return (int) $this->connection->GenID($name, $first);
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
