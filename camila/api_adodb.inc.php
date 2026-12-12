<?php
/*  This File is part of Camila PHP Framework
    Copyright (C) 2006-2026 Umberto Bresciani

    Camila PHP Framework is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    Camila PHP Framework is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Camila PHP Framework. If not, see <http://www.gnu.org/licenses/>. */

/*  Lets the CRUD API (php-crud-api) talk to the database through ADOdb instead
    of PDO. Loaded only when CAMILA_API_DB_ADODB is true
    (camila/specs/api/adodb.md).

    php-crud-api expects a PDO object, so these two classes offer the part of
    PDO and PDOStatement it uses, on top of an ADOdb connection. Every statement
    goes through ADOConnection::Execute() with its parameters, and only drivers
    that really bind them are accepted. */

class CamilaApiAdodbPdo extends \Tqdev\PhpCrudApi\Database\LazyPdo
{
    private $camilaDsn;
    private $camilaUser;
    private $camilaPassword;
    private $camilaOptions;
    private $camilaCommands = array();
    private $db = null;
    private $transaction = false;

    public function __construct(string $dsn, $user = null, $password = null, array $options = array())
    {
        parent::__construct($dsn, $user, $password, $options);
        $this->camilaDsn = $dsn;
        $this->camilaUser = $user;
        $this->camilaPassword = $password;
        $this->camilaOptions = $options;
    }

    /* The connection is opened by the first statement, as LazyPdo does. */
    private function connection()
    {
        global $_CAMILA;
        if ($this->db !== null) {
            return $this->db;
        }

        $app = $_CAMILA['db'] ?? null;
        if (is_object($app) && $app->databaseType === 'grugletdb') {
            // PDO cannot open GrugletDB: use the application's own connection.
            $db = $app;
        } else {
            // SQLite, MySQL, PostgreSQL: ADOdb's "pdo" driver, on the DSN the
            // API already built. The native sqlite3 driver cannot bind.
            $db = ADONewConnection('pdo');
            $db->pdoParameters = $this->camilaOptions;
            if (!$db->Connect($this->camilaDsn, (string) $this->camilaUser, (string) $this->camilaPassword)) {
                throw new \PDOException($db->ErrorMsg());
            }
        }

        // Without this ADOdb would paste the values into the SQL text.
        if (empty($db->_bindInputArray)) {
            throw new \PDOException('This ADOdb driver does not bind parameters: ' . $db->databaseType);
        }

        foreach ($this->camilaCommands as $command) {
            $this->run($command, array(), $db);
        }
        $this->db = $db;
        return $db;
    }

    /* Runs one statement: array($rows, $affectedRows). */
    public function run(string $sql, array $parameters, $db = null): array
    {
        $db = $db ?? $this->connection();
        $oldMode = $db->SetFetchMode(ADODB_FETCH_ASSOC);
        try {
            $rs = $db->Execute($sql, $parameters ? array_values($parameters) : false);
            if ($rs === false) {
                throw new \PDOException($db->ErrorMsg(), (int) $db->ErrorNo());
            }
            $rows = array();
            if (is_object($rs)) {
                while (!$rs->EOF) {
                    $rows[] = $rs->fields;
                    $rs->MoveNext();
                }
                $rs->Close();
            }
            return array($rows, (int) $db->Affected_Rows());
        } catch (\PDOException $e) {
            throw $e;
        } catch (\Exception $e) {
            // The API recognises database errors only as PDOException.
            throw new \PDOException($e->getMessage(), 0, $e);
        } finally {
            $db->SetFetchMode($oldMode);
        }
    }

    /* The PDO object behind the ADOdb "pdo" driver, null for other drivers. */
    private function nativePdo(): ?\PDO
    {
        $connection = $this->connection()->_connectionID;
        return $connection instanceof \PDO ? $connection : null;
    }

    public function addInitCommand(string $command)
    {
        $this->camilaCommands[] = $command;
    }

    public function reconstruct(string $dsn, $user = null, $password = null, array $options = array()): bool
    {
        $this->camilaDsn = $dsn;
        $this->camilaUser = $user;
        $this->camilaPassword = $password;
        $this->camilaOptions = $options;
        $this->camilaCommands = array();
        $connected = $this->db !== null;
        $this->db = null;
        return $connected;
    }

    #[\ReturnTypeWillChange]
    public function prepare($statement, $options = array())
    {
        $this->connection();
        return new CamilaApiAdodbStatement($this, $statement);
    }

    public function query($query, $fetchMode = null, ...$fetchModeArgs): \PDOStatement
    {
        $statement = $this->prepare($query);
        $statement->execute();
        return $statement;
    }

    public function exec($query): int
    {
        return $this->run($query, array())[1];
    }

    /* Transactions: ADOdb's "pdo" driver declares that MySQL has none and its
       BeginTrans() then does nothing, so they are started on the PDO object. */
    public function beginTransaction(): bool
    {
        $pdo = $this->nativePdo();
        $ok = $pdo ? $pdo->beginTransaction() : $this->connection()->BeginTrans();
        if (!$ok) {
            throw new \PDOException('Could not start a transaction: ' . $this->connection()->ErrorMsg());
        }
        return $this->transaction = true;
    }

    public function commit(): bool
    {
        $pdo = $this->nativePdo();
        $this->transaction = false;
        if (!($pdo ? $pdo->commit() : $this->connection()->CommitTrans())) {
            throw new \PDOException('Commit failed: ' . $this->connection()->ErrorMsg());
        }
        return true;
    }

    public function rollBack(): bool
    {
        $pdo = $this->nativePdo();
        $this->transaction = false;
        return (bool) ($pdo ? $pdo->rollBack() : $this->connection()->RollbackTrans());
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function quote($string, $parameter_type = \PDO::PARAM_STR): string
    {
        $pdo = $this->nativePdo();
        return $pdo ? $pdo->quote($string, $parameter_type) : $this->connection()->qstr($string);
    }

    public function lastInsertId($name = null): string
    {
        return (string) $this->connection()->Insert_ID();
    }

    public function setAttribute($attribute, $value): bool
    {
        $pdo = $this->db !== null ? $this->nativePdo() : null;
        if ($pdo) {
            return $pdo->setAttribute($attribute, $value);
        }
        $this->camilaOptions[$attribute] = $value;
        return true;
    }

    public function getAttribute($attribute): mixed
    {
        $pdo = $this->nativePdo();
        return $pdo ? $pdo->getAttribute($attribute) : null;
    }

    #[\ReturnTypeWillChange]
    public function errorCode()
    {
        return (string) $this->connection()->ErrorNo();
    }

    public function errorInfo(): array
    {
        $db = $this->connection();
        return array((string) $db->ErrorNo(), $db->ErrorNo(), $db->ErrorMsg());
    }
}

/* Rows are read in full by execute() and handed out as associative arrays, the
   only fetch mode the API configures. */
class CamilaApiAdodbStatement extends \PDOStatement
{
    private $connection;
    private $sql;
    private $rows = array();
    private $affected = 0;
    private $next = 0;

    public function __construct(CamilaApiAdodbPdo $connection, string $sql)
    {
        $this->connection = $connection;
        $this->sql = $sql;
    }

    public function execute(?array $params = null): bool
    {
        list($this->rows, $this->affected) = $this->connection->run($this->sql, $params ?? array());
        $this->next = 0;
        return true;
    }

    public function fetch(int $mode = 0, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[$this->next++] ?? false;
    }

    public function fetchAll(int $mode = 0, mixed ...$args): array
    {
        $rest = array_slice($this->rows, $this->next);
        $this->next = count($this->rows);
        return $rest;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->fetch();
        return $row === false ? false : (array_values($row)[$column] ?? null);
    }

    public function rowCount(): int
    {
        return $this->affected;
    }

    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->fetchAll());
    }
}
