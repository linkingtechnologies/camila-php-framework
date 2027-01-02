<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The rows of one worktable, for one actor: only those the actor reaches, with the columns called as
   in the definition. A filter is "column,operator,value", as in the records API. */
final class Records
{
    const MAX_SIZE = 1000;

    private $database;
    private $catalogue;
    private $visibility;
    private $actor;
    private $id;
    private $table;
    private $columns;    // name => array('column' => of the table, 'type')
    private $can;
    private $uuid;

    /* Null when there is no such worktable, or it has no data table yet. $language: the one of the
       names (see Names); $uuid: rows are known by their uuid. */
    public static function open(Catalogue $catalogue, Visibility $visibility, string $language, int $id,
        Actor $actor, bool $uuid = false): ?self
    {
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
        $records->uuid = $uuid;

        $records->columns = array();
        $applied = false;
        foreach ($catalogue->liveColumns($id) as $row) {
            // a new column is not in the table yet
            if ($row['applied_to_database'] === 'n')
                continue;
            $applied = true;
            $records->columns[Names::apiName((string) $row['name'], $language)]
                = array('column' => $row['col_name'], 'type' => $row['type']);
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
        $id = (string) $id;
        if ($this->uuid && Rows::isUuid($id))
            $key = 'uuid';
        elseif (ctype_digit($id))
            $key = 'id';
        else
            return null;
        $values = array($id);
        $rows = $this->database->select($this->query($names) . $this->where(array("$key=?"), $values), $values);
        return $rows ? $this->record($rows[0], $names) : null;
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
            return $this->uuid ? 'uuid' : 'id';
        if ($name === 'id2' && $this->uuid)
            return 'id';
        if (!isset($this->columns[$name]))
            throw new InvalidQuery("unknown column: $name");
        return $this->columns[$name]['column'];
    }

    private function query(array $names): string
    {
        $selected = $this->uuid ? array('id', 'uuid') : array('id');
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
                . str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $value) . $like[$operator][1];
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
        if ($this->uuid)
            $record['uuid'] = $row['uuid'];
        foreach ($names as $name) {
            $column = $this->columns[$name];
            $record[$name] = self::value($row[$column['column']], Types::schemaType($column['type']));
        }
        return $this->uuid ? Rows::withUuidAsId(array($record), 'id')[0] : $record;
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
