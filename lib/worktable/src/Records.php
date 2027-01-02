<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The rows of one worktable, for one actor: only those the actor reaches, with the columns called as
   in the definition. A filter is "column,operator,value", as in the records API. What is written is
   checked against the definition, unless the caller switches the checks off. */
final class Records
{
    const MAX_SIZE = 1000;

    private $database;
    private $catalogue;
    private $visibility;
    private $actor;
    private $id;
    private $table;
    private $columns;    // name => its definition, 'column' of the table, 'query' of its list
    private $can;
    private $options;

    /* Null when there is no such worktable, or it has no data table yet. $language: the one of the
       names (see Names). $options:
         'uuid'     rows are known by their uuid
         'checks'   false writes the values as they are given (true)
         'default'  function(string $text): the value of a default written in a column
         'list'     function(string $query): the values of a list that is a query
         'counter'  array(sequence, first number) of the numbers of the rows */
    public static function open(Catalogue $catalogue, Visibility $visibility, string $language, int $id,
        Actor $actor, array $options = array()): ?self
    {
        $defaults = array('uuid' => false, 'checks' => true, 'default' => null, 'list' => null,
            'counter' => null);
        if ($unknown = array_diff_key($options, $defaults))
            throw new \InvalidArgumentException('unknown option: ' . implode(', ', array_keys($unknown)));
        $can = Permissions::of($catalogue, $id, $actor->administrator);
        if ($can === null)
            return null;
        $records = new self();
        $records->database = $catalogue->database();
        $records->catalogue = $catalogue;
        $records->visibility = $visibility;
        $records->actor = $actor;
        $records->id = $id;
        $records->table = (string) $catalogue->worktable($id)['tablename'];
        $records->can = $can;
        $records->options = $options + $defaults;
        // the numbers of all the worktables come from one counter, named like their tables
        if ($records->options['counter'] === null)
            $records->options['counter'] = array(preg_replace('/\d+\z/', '', $records->table) . 'seq', 100000);

        $records->columns = array();
        $applied = false;
        foreach ($catalogue->liveColumns($id) as $row) {
            // a new column is not in the table yet
            if ($row['applied_to_database'] === 'n')
                continue;
            $applied = true;
            $column = Column::definition($row, $language);
            // the whole text of the query: the options are split at its commas
            $list = trim((string) $row['listbox_options']);
            $records->columns[$column['name']] = $column + array('column' => $row['col_name'],
                'query' => str_ends_with($row['type'], '-listofvalues') && stripos($list, 'select ') === 0
                    ? $list : null);
        }
        if (!$applied && !in_array(strtolower($records->table), (new Schema($records->database))->tableNames(), true))
            return null;
        return $records;
    }

    private function __construct()
    {
    }

    /* What the actor may do: array('create', 'read', 'update', 'delete') => bool. */
    public function can(): array
    {
        return $this->can;
    }

    /* One row, by its number or its uuid; null when there is none the actor reaches. $columns: the
       names of those wanted, all of them by default. */
    public function get($id, ?array $columns = null): ?array
    {
        $names = $this->names($columns);
        $row = $this->row($id, $this->query($names));
        return $row ? $this->record($row, $names) : null;
    }

    /* How many times the row was changed, to give update(); null when the actor reaches no such row. */
    public function version($id): ?int
    {
        $row = $this->row($id, 'SELECT mod_num FROM ' . $this->table);
        return $row ? (int) $row['mod_num'] : null;
    }

    /* Writes a new row, the values keyed by the names of the columns, and returns its number. A replica
       keeps the number and the system columns it is sent; only an administrator writes one. */
    public function create(array $values, bool $replica = false): int
    {
        try {
            return $this->createMany(array($values), $replica)[0];
        } catch (InvalidRecord $e) {
            throw new InvalidRecord($e->errors);
        } catch (Conflict $e) {
            throw new Conflict($e->reason, $e->getMessage(), array_diff_key($e->details, array('row' => 0)));
        }
    }

    /* Several new rows, all written or none; returns their numbers. */
    public function createMany(array $rows, bool $replica = false): array
    {
        $this->allow('create', $replica);
        $prepared = array();
        foreach (array_values($rows) as $i => $values) {
            list($values, $system) = $this->split($values, $replica);
            try {
                if ($this->options['checks'])
                    $values = $this->checkedNew($values, $replica);
                else
                    $values = $this->known($values);
            } catch (InvalidRecord $e) {
                throw new InvalidRecord($e->errors, $i);
            }
            $prepared[] = array($values, $system);
        }

        // the numbers before the transaction: on MySQL a counter that is missing is created, which
        // would commit it
        list($sequence, $first) = $this->options['counter'];
        foreach ($prepared as $i => list($values, $system)) {
            if ($replica && isset($system['id'])) {
                $this->database->raiseNumber($sequence, $first, (int) $system['id']);
                continue;
            }
            $number = (int) $this->database->nextNumber($sequence, $first);
            if ($number < 1)
                throw new StorageError("no number from the counter $sequence");
            // a replica keeps only what it is sent
            $prepared[$i][1] = $replica ? array('id' => $number) + $system : Rows::inserted($number,
                $this->options['uuid'] ? Rows::newUuid() : null, $this->database->timestamp(),
                $this->actor->user, $this->actor->surname, $this->actor->name);
        }

        return $this->database->transaction(function () use ($prepared) {
            $numbers = array();
            foreach ($prepared as $i => list($values, $system)) {
                if ($this->options['checks']) {
                    $values = $this->numbered($values);
                    $this->checkInTable($values, null, $i);
                }
                $row = $system + $this->byColumn($values);
                $this->database->change('INSERT INTO ' . $this->table . ' (' . implode(', ', array_keys($row))
                    . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
                $numbers[] = (int) $system['id'];
            }
            return $numbers;
        });
    }

    /* Changes the values given of one row. False when the actor reaches no such row. $version: the one
       read before, to refuse the change of a row that was changed in the meantime. */
    public function update($id, array $values, ?int $version = null, bool $replica = false): bool
    {
        $this->allow('update', $replica);
        $current = $this->row($id, 'SELECT * FROM ' . $this->table);
        if ($current === null)
            return false;
        if ($version !== null && (int) $current['mod_num'] !== $version)
            throw new Conflict(Conflict::STALE, 'the row was changed in the meantime');

        list($values, $system) = $this->split($values, $replica);
        unset($system['id']);
        if ($this->options['checks']) {
            $values = $this->checkedChange($values, $current);
            $this->checkInTable($values, $current);
        } else {
            $values = $this->known($values);
        }
        $changes = $this->byColumn($values);
        if (!$changes && !$system)
            return true;

        $set = array();
        if (!$replica)
            $changes += Rows::updated($this->database->timestamp(), $this->actor->user, $this->actor->surname,
                $this->actor->name);
        $changes += $system;
        foreach (array_keys($changes) as $column)
            $set[] = "$column=?";
        if (!$replica)
            $set[] = 'mod_num=COALESCE(mod_num, 0) + 1';

        $bound = array_values($changes);
        $conditions = array('id=?');
        $bound[] = (int) $current['id'];
        if ($version !== null) {
            $conditions[] = 'COALESCE(mod_num, 0)=?';
            $bound[] = $version;
        }
        $written = $this->database->change('UPDATE ' . $this->table . ' SET ' . implode(', ', $set)
            . $this->where($conditions, $bound), $bound) > 0;
        if (!$written && $version !== null)
            throw new Conflict(Conflict::STALE, 'the row was changed in the meantime');
        if ($written && $replica) {
            // also for the copies made before the counter was moved, which only change rows
            list($sequence, $first) = $this->options['counter'];
            $this->database->raiseNumber($sequence, $first, (int) $current['id']);
        }
        return $written;
    }

    /* Removes one row. False when the actor reaches no such row. */
    public function delete($id): bool
    {
        $this->allow('delete');
        $key = $this->key($id);
        if ($key === null)
            return false;
        $values = array((string) $id);
        return $this->database->change('DELETE FROM ' . $this->table . $this->where(array("$key=?"), $values),
            $values) > 0;
    }

    /* The column of the table that holds $id, null when it cannot be the id of a row. */
    private function key($id): ?string
    {
        if ($this->options['uuid'] && Rows::isUuid((string) $id))
            return 'uuid';
        return ctype_digit((string) $id) ? 'id' : null;
    }

    /* What $query gives of the row $id, null when the actor reaches no such row. */
    private function row($id, string $query): ?array
    {
        $key = $this->key($id);
        if ($key === null)
            return null;
        $values = array((string) $id);
        return $this->database->select($query . $this->where(array("$key=?"), $values), $values)[0] ?? null;
    }

    private function allow(string $operation, bool $replica = false): void
    {
        if (!$this->can[$operation] || ($replica && !$this->actor->administrator))
            throw new Forbidden("the user may not $operation this row");
    }

    /* The values of the columns, and the system columns, which only a replica writes. Without one they
       stay with the others, as columns that are not there. */
    private function split(array $values, bool $replica): array
    {
        $system = $replica ? array_intersect_key($values, Tables::SYSTEM_COLUMNS) : array();
        if (isset($system['id']) && !ctype_digit((string) $system['id']))
            throw new InvalidRecord(array('id' => InvalidRecord::TYPE));
        return array(array_diff_key($values, $system), $system);
    }

    /* Without checks: the values of the columns that there are, as they are. */
    private function known(array $values): array
    {
        $values = array_intersect_key($values, $this->columns);
        $errors = array();
        foreach ($values as $name => $value) {
            if ($value !== null && !is_scalar($value))
                $errors[$name] = InvalidRecord::TYPE;
        }
        if ($errors)
            throw new InvalidRecord($errors);
        return $values;
    }

    private function rules(): Rules
    {
        return new Rules(array_values($this->columns), $this->options['default']);
    }

    private function checkedNew(array $values, bool $replica): array
    {
        $errors = $this->otherGroup($values, null);
        if (!$replica)
            $values = $this->owned($values);
        try {
            $values = $this->rules()->forCreate($values);
        } catch (InvalidRecord $e) {
            $errors = $e->errors + $errors;
        }
        if ($errors)
            throw new InvalidRecord($errors);
        return $values;
    }

    private function checkedChange(array $values, array $current): array
    {
        $errors = $this->otherGroup($values, $current);
        try {
            $values = $this->rules()->forUpdate($values, $this->actor->administrator);
        } catch (InvalidRecord $e) {
            $errors = $e->errors + $errors;
        }
        if ($errors)
            throw new InvalidRecord($errors);
        return $values;
    }

    /* The names of the columns that say whose a row is: 'group' and 'personal', '' where there is none. */
    private function owners(): array
    {
        $names = array();
        foreach ($this->visibility->columns($this->catalogue, $this->id) as $kind => $column) {
            $found = '';
            foreach ($this->columns as $name => $definition) {
                if ($column !== '' && $definition['column'] === $column)
                    $found = $name;
            }
            $names[$kind] = $found;
        }
        return $names;
    }

    /* A new row without a group or a person gets those of the actor, as in the forms: who sees the
       rows of a group is not written as their person. */
    private function owned(array $values): array
    {
        $owners = $this->owners();
        $given = array('group' => $this->actor->group,
            'personal' => $this->actor->visibility === 'group' ? '' : $this->actor->user);
        foreach ($given as $kind => $value) {
            $name = $owners[$kind];
            if ($name !== '' && $value !== '' && (string) ($values[$name] ?? '') === '')
                $values[$name] = $value;
        }
        return $values;
    }

    /* Only an administrator gives a row a group that is not their own. A row keeps the one it has. */
    private function otherGroup(array $values, ?array $current): array
    {
        $name = $this->owners()['group'];
        if ($this->actor->administrator || $name === '' || !array_key_exists($name, $values))
            return array();
        $value = is_scalar($values[$name]) ? (string) $values[$name] : '';
        if ($current === null)
            // without a value a new row gets the group of the actor
            $allowed = $value === '' || $value === $this->actor->group;
        else
            $allowed = $value === (string) $current[$this->columns[$name]['column']]
                || ($value !== '' && $value === $this->actor->group);
        return $allowed ? array() : array($name => InvalidRecord::GROUP);
    }

    private function numbered(array $values): array
    {
        foreach ($this->columns as $name => $column) {
            if ($column['type'] === 'autoincrement' && !isset($values[$name]))
                $values[$name] = $this->database->nextValue($this->table, $column['column']);
        }
        return $values;
    }

    /* The rules that need the database: lists that are queries, lookups and unique values. $current is
       the row that is changed, null for a new one, number $i of those written together. */
    private function checkInTable(array $values, ?array $current, int $i = 0): void
    {
        $errors = array();
        $taken = array();
        foreach ($values as $name => $value) {
            $column = $this->columns[$name];
            if ($value === null || $value === '')
                continue;
            // what the row has already is not asked again
            $same = $current !== null && (string) $current[$column['column']] === (string) $value;
            if (!$same && $column['query'] !== null) {
                if ($this->options['list'] === null)
                    $errors[$name] = InvalidRecord::UNCHECKED;
                elseif (!in_array((string) $value, array_map('strval', ($this->options['list'])($column['query'])), true))
                    $errors[$name] = InvalidRecord::OPTION;
            }
            if (!$same && $column['type'] === 'lookup' && !$this->lookedUp($column['fieldOptions'], $value))
                $errors[$name] = InvalidRecord::LOOKUP;
            if ($column['unique'] && $this->has($this->table, $column['column'], $value,
                $current === null ? null : (int) $current['id']))
                $taken[] = $name;
        }
        if ($errors)
            throw new InvalidRecord($errors, $current === null ? $i : null);
        if ($taken)
            throw new Conflict(Conflict::DUPLICATE, 'another row has the same value: ' . implode(', ', $taken),
                array('columns' => $taken) + ($current === null ? array('row' => $i) : array()));
    }

    private function lookedUp(string $options, $value): bool
    {
        $target = $this->catalogue->lookupTarget($options);
        return $target !== null && $target['column']['applied_to_database'] !== 'n'
            && $this->has((string) $target['worktable']['tablename'], $target['column']['col_name'], $value);
    }

    /* Whether a row of the table, other than number $but, has this value. Every row counts, not only
       those of the actor. */
    private function has(string $table, string $column, $value, ?int $but = null): bool
    {
        $values = array($value);
        $sql = "SELECT COUNT(*) AS n FROM $table WHERE $column=?";
        if ($but !== null) {
            $sql .= ' AND id<>?';
            $values[] = $but;
        }
        $rows = $this->database->select($sql, $values);
        return (int) current($rows[0]) > 0;
    }

    private function byColumn(array $values): array
    {
        $columns = array();
        foreach ($values as $name => $value)
            $columns[$this->columns[$name]['column']] = $value;
        return $columns;
    }

    /* The rows for which every filter is true, one page of them, and how many there are in all.
       $order: "column" or "column,desc"; the number of the row by default. */
    public function find(array $filters = array(), ?string $order = null, int $page = 1, int $size = 20,
        ?array $columns = null): array
    {
        $names = $this->names($columns);
        $values = array();
        $conditions = array();
        foreach ($filters as $filter) {
            if ((string) $filter !== '')
                $conditions[] = $this->condition((string) $filter, $values);
        }
        $order = $this->order($order);
        $where = $this->where($conditions, $values);
        $size = max(1, min($size, self::MAX_SIZE));

        $total = $this->database->select('SELECT COUNT(*) AS n FROM ' . $this->table . $where, $values);
        $rows = $this->database->select($this->query($names) . $where . $order, $values,
            $size, (max(1, $page) - 1) * $size);
        return array('records' => array_map(fn($row) => $this->record($row, $names), $rows),
            'total' => (int) current($total[0]));
    }

    private function names(?array $columns): array
    {
        if ($columns === null)
            return array_keys($this->columns);
        foreach ($columns as $name) {
            if ($name !== 'id' && !isset($this->columns[$name]))
                throw new InvalidQuery("unknown column: $name");
        }
        return array_values(array_diff($columns, array('id')));
    }

    /* The column of the table that a filter or an order names. */
    private function column(string $name): string
    {
        if ($name === 'id')
            return $this->options['uuid'] ? 'uuid' : 'id';
        if ($name === 'id2' && $this->options['uuid'])
            return 'id';
        if (!isset($this->columns[$name]))
            throw new InvalidQuery("unknown column: $name");
        return $this->columns[$name]['column'];
    }

    private function query(array $names): string
    {
        $selected = $this->options['uuid'] ? array('id', 'uuid') : array('id');
        foreach ($names as $name)
            $selected[] = $this->columns[$name]['column'];
        return 'SELECT ' . implode(', ', $selected) . ' FROM ' . $this->table;
    }

    /* The conditions and the rows of the actor. Each "?" has its value in $values, in order. */
    private function where(array $conditions, array &$values): string
    {
        $restriction = Rows::visibility($this->actor->visibility,
            $this->visibility->columns($this->catalogue, $this->id), $this->actor->user, $this->actor->group,
            function ($value) use (&$values) {
                $values[] = $value;
                return '?';
            });
        if ($restriction !== '')
            $conditions[] = $restriction;
        return $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    }

    private function condition(string $filter, array &$values): string
    {
        $parts = explode(',', $filter, 3);
        if (count($parts) < 2)
            throw new InvalidQuery("filter without operator: $filter");
        $column = $this->column($parts[0]);
        $operator = $parts[1];
        $value = $parts[2] ?? '';
        // "n" before an operator denies it
        $not = strlen($operator) > 2 && $operator[0] === 'n';
        if ($not)
            $operator = substr($operator, 1);

        $compare = array('eq' => '=', 'lt' => '<', 'le' => '<=', 'ge' => '>=', 'gt' => '>');
        $like = array('cs' => array('%', '%'), 'sw' => array('', '%'), 'ew' => array('%', ''));
        if (isset($compare[$operator])) {
            $sql = "$column {$compare[$operator]} ?";
            $values[] = $value;
        } elseif (isset($like[$operator])) {
            $sql = "$column LIKE ? ESCAPE '!'";
            $values[] = $like[$operator][0]
                . Rows::likeText($value) . $like[$operator][1];
        } elseif ($operator === 'in') {
            $list = explode(',', $value);
            $sql = "$column IN (" . implode(',', array_fill(0, count($list), '?')) . ')';
            array_push($values, ...$list);
        } elseif ($operator === 'bt') {
            $ends = explode(',', $value, 2);
            if (count($ends) === 2) {
                $sql = "($column >= ? AND $column <= ?)";
                array_push($values, ...$ends);
            } else {
                $sql = '1=0';
            }
        } elseif ($operator === 'is') {
            $sql = "$column IS NULL";
        } else {
            throw new InvalidQuery("unknown operator: {$parts[1]}");
        }
        return $not ? "NOT ($sql)" : $sql;
    }

    private function order(?string $order): string
    {
        if ($order === null || $order === '')
            return ' ORDER BY id';
        $parts = explode(',', $order, 2);
        $column = $this->column($parts[0]);
        $direction = stripos($parts[1] ?? '', 'desc') === 0 ? ' DESC' : ' ASC';
        // the number after it, so that pages do not overlap where values are the same
        return " ORDER BY $column$direction" . ($column === 'id' ? '' : ', id');
    }

    private function record(array $row, array $names): array
    {
        $record = array('id' => (int) $row['id']);
        if ($this->options['uuid'])
            $record['uuid'] = $row['uuid'];
        foreach ($names as $name) {
            $column = $this->columns[$name];
            $record[$name] = self::value($row[$column['column']], Types::schemaType($column['type']));
        }
        return $this->options['uuid'] ? Rows::withUuidAsId(array($record), 'id')[0] : $record;
    }

    /* A value of the type of its column, whatever the driver of the database gives. */
    private static function value($value, string $type)
    {
        if ($value === null)
            return null;
        // SQLite keeps a text in a number, as it is
        if ($type === 'I' && preg_match('/^-?\d+\z/', (string) $value))
            return (int) $value;
        if ($type === 'F' && is_numeric($value))
            return (float) $value;
        return (string) $value;
    }
}
