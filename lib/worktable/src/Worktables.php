<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The worktables: their definitions, and through Tables their data tables. A definition is given
   and returned as the arrays the API uses. */
final class Worktables
{
    private $catalogue;
    private $tables;
    private $host;
    private $language;
    private $max;

    /* $language: the one of the names (see Names); $max: the largest id of a worktable. The
       $language of the methods is the one of the categories and of what the host shows. */
    public function __construct(Catalogue $catalogue, Tables $tables, Host $host, string $language, int $max)
    {
        $this->catalogue = $catalogue;
        $this->tables = $tables;
        $this->host = $host;
        $this->language = $language;
        $this->max = $max;
    }

    public function columns($id): Columns
    {
        return new Columns($this, $this->catalogue, $this->tables, $this->language, $id);
    }

    /* The worktables, those never applied included; only one with $id. */
    public function all(?int $id = null): array
    {
        $tables = $this->tables->existing();
        $rows = $this->catalogue->worktables($id);
        $categories = $this->host->categories($rows);
        $list = array();
        foreach ($rows as $row) {
            $columns = $this->catalogue->liveColumns($row['id']);
            $exists = in_array(strtolower((string) $row['tablename']), $tables, true);
            // new columns, and changes to the others, removals included
            $pending = !$exists || in_array('n', array_column($columns, 'applied_to_database'), true)
                || $this->catalogue->changedColumns($row['id']) > 0;

            $order = null;
            foreach ($columns as $column) {
                if ($column['col_name'] === $row['order_field'])
                    $order = array('column' => (int) $column['id'], 'direction' => $row['order_dir'] === 'desc' ? 'desc' : 'asc');
            }

            // not chosen yet: applying a new worktable gives them all
            $can = fn($value) => $value === 'y' || (!$exists && (string) $value === '');

            $list[] = array(
                'id' => (int) $row['id'],
                'name' => Names::apiName((string) $row['short_title'], $this->language),
                'label' => (string) $row['short_title'],
                'description' => (string) $row['full_title'],
                'category' => $categories[$row['id']] ?? null,
                'sequence' => (int) $row['sequence'],
                'visibilityFilter' => (string) $row['filter'],
                'order' => $order,
                'can' => array('create' => $can($row['caninsert']), 'update' => $can($row['canupdate']),
                    'delete' => $can($row['candelete'])),
                'exists' => $exists,
                'pending' => $pending,
            );
        }
        return $list;
    }

    /* One worktable with its columns as they are defined, or null when there is none. */
    public function get(int $id): ?array
    {
        $list = $this->all($id);
        if (!$list)
            return null;

        $columns = array();
        foreach ($this->catalogue->liveColumns($id) as $row) {
            $columns[] = array('id' => (int) $row['id'], 'name' => Names::apiName((string) $row['name'], $this->language))
                + Column::entry($row)
                + array(
                    'maxlength' => null,
                    'default' => '',
                    'options' => array(),
                    'size' => (string) $row['size'] === '' ? null : (int) $row['size'],
                    'forceCase' => (string) $row['force_case'] ?: 'no',
                    'fieldOptions' => (string) $row['field_options'],
                    'help' => (string) $row['help'],
                    'autosuggest' => array('worktable' => (string) $row['autosuggest_wt_name'],
                        'column' => (string) $row['autosuggest_wt_colname']),
                    'applied' => $row['applied_to_database'] === 'y',
                );
        }
        return $list[0] + array('columns' => $columns);
    }

    /* A new worktable without columns, not applied. Returns its id. With $freeTitle a number is
       added to a title another one has. $own: columns of the host, over those it gives itself. */
    public function insert(string $title, string $description, $sequence, bool $freeTitle, array $own = array()): int
    {
        $id = $this->catalogue->lastId() + 1;
        if ($id > $this->max)
            throw new Conflict(Conflict::TOO_MANY, 'there are no pages for more than ' . $this->max . ' worktables');
        $this->catalogue->insertWorktable(array(
            'id' => $id,
            'short_title' => $freeTitle ? $this->catalogue->freeTitle($title, $id, $this->language) : $title,
            'full_title' => $description,
            'tablename' => $this->tables->name($id),
            'sequence' => $sequence > 0 ? $sequence : $id,
        ) + $own + $this->host->newWorktableColumns($id));
        // older versions left the removed columns of a deleted worktable: they are not of this one
        $this->catalogue->removeColumns($id);
        return $id;
    }

    /* A new worktable from a list of columns; applied unless "apply" is false. */
    public function create($body, string $language): array
    {
        if (!is_array($body) || !$body)
            throw new InvalidDefinition('a worktable is given as a JSON object, or as a file');
        Input::onlyKeys($body, array('label', 'description', 'category', 'columns', 'apply'), 'worktable');
        $label = Input::worktableLabel($body['label'] ?? null, $this->language);
        $description = Input::text($body['description'] ?? '', 'description', 50);
        $apply = $body['apply'] ?? true;
        if (!is_bool($apply))
            throw new InvalidDefinition('apply must be true or false');
        $category = $body['category'] ?? null;
        if ($category !== null)
            $this->host->categoryName($category, $language);
        $columns = $body['columns'] ?? array();
        if (!is_array($columns) || $columns !== array_values($columns))
            throw new InvalidDefinition('columns must be a list');

        // everything is checked before anything is written
        $records = array();
        $taken = array();
        foreach ($columns as $column) {
            Input::onlyKeys($column, Input::COLUMN_PROPERTIES, 'column');
            if (!array_key_exists('label', $column))
                throw new InvalidDefinition('column: label is required');
            $record = Input::columnRecord($column);
            $taken[] = Input::columnName($record['name'], $taken, $this->language);
            $this->checkLookup($record['type'] ?? 'string', $record['field_options'] ?? '');
            $records[] = $record;
        }
        if ($apply && !$records)
            throw new InvalidDefinition('columns are needed, unless apply is false');

        $id = $this->insert($label, $description, 0, true);
        return $this->finish($id, function () use ($id, $records) {
            foreach ($records as $record)
                $this->columns($id)->insert($record);
        }, $description, $category, $apply, $language);
    }

    /* Fills with $fill a worktable just inserted, gives it its description and category, and
       applies it if asked. When a step fails, the worktable goes. Returns its definition. */
    public function finish(int $id, callable $fill, string $description, ?int $category, bool $apply, string $language): array
    {
        try {
            $fill();
            $definition = $this->update($id, array('description' => $description, 'category' => $category), $language);
            return $apply ? $this->apply($id, $language) : $definition;
        } catch (\Throwable $e) {
            try {
                $this->delete($id);
            } catch (\RuntimeException $left) {
                error_log('worktables API: ' . $left->getMessage());
            }
            throw $e;
        }
    }

    /* Changes the settings of a worktable, never its data table: everything is checked before
       anything is written. Returns its definition, or null when there is none with $id. */
    public function update(int $id, $changes, string $language): ?array
    {
        $before = $this->get($id);
        if ($before === null)
            return null;
        Input::onlyKeys($changes, array('label', 'description', 'category', 'sequence', 'visibilityFilter', 'order', 'can'), 'worktable');

        $record = array();
        if (array_key_exists('label', $changes)) {
            $label = Input::worktableLabel($changes['label'], $this->language);
            // another worktable answering to the same name: this one gets a number
            $record['short_title'] = $this->catalogue->freeTitle($label, $id, $this->language);
            if (mb_strlen($record['short_title'], 'UTF-8') > 50)
                throw new Conflict(Conflict::TITLE_TOO_LONG, 'the label is taken, and too long to add a number');
        }
        if (array_key_exists('description', $changes))
            $record['full_title'] = Input::text($changes['description'], 'description', 50);
        if (array_key_exists('sequence', $changes)) {
            if (!is_int($changes['sequence']) || $changes['sequence'] < 1 || $changes['sequence'] > 999)
                throw new InvalidDefinition('sequence must be a number from 1 to 999');
            $record['sequence'] = $changes['sequence'];
        }
        if (array_key_exists('visibilityFilter', $changes))
            $record['filter'] = Input::text($changes['visibilityFilter'], 'visibilityFilter', 250);

        $category = $before['category'];
        if (array_key_exists('category', $changes)) {
            $category = null;
            $record['category'] = '';
            if ($changes['category'] !== null) {
                $record['category'] = $this->host->categoryName($changes['category'], $language);
                $category = $changes['category'];
            }
        }

        if (array_key_exists('order', $changes)) {
            $order = $changes['order'];
            $record['order_field'] = '';
            $record['order_dir'] = 'asc';
            if ($order !== null) {
                Input::onlyKeys($order, array('column', 'direction'), 'order');
                $record['order_dir'] = $order['direction'] ?? 'asc';
                if ($record['order_dir'] !== 'asc' && $record['order_dir'] !== 'desc')
                    throw new InvalidDefinition('order: direction must be asc or desc');
                foreach ($this->catalogue->liveColumns($id) as $column) {
                    if ((int) $column['id'] !== ($order['column'] ?? null))
                        continue;
                    if ($before['exists'] && $column['applied_to_database'] === 'n')
                        throw new Conflict(Conflict::NOT_APPLIED, 'order: the column is not applied yet');
                    $record['order_field'] = $column['col_name'];
                }
                if ($record['order_field'] === '')
                    throw new InvalidDefinition('order: column must be the id of a column of this worktable');
            }
        }

        if (array_key_exists('can', $changes)) {
            $fields = array('create' => 'caninsert', 'update' => 'canupdate', 'delete' => 'candelete');
            Input::onlyKeys($changes['can'], array_keys($fields), 'can');
            foreach ($changes['can'] as $action => $allowed) {
                if (!is_bool($allowed))
                    throw new InvalidDefinition("can: $action must be true or false");
                $record[$fields[$action]] = $allowed ? 'y' : 'n';
            }
        }

        $this->catalogue->updateWorktable($id, $record);
        if (array_intersect_key($changes, array_flip(array('label', 'description', 'category', 'sequence', 'visibilityFilter'))))
            $this->host->publish($id, array(
                'label' => $record['short_title'] ?? $before['label'],
                'description' => $record['full_title'] ?? $before['description'],
                'visibilityFilter' => $record['filter'] ?? $before['visibilityFilter'],
                'sequence' => $record['sequence'] ?? $before['sequence'],
                'category' => $category,
            ), $language);

        if ($before['exists'] && array_intersect_key($changes, array_flip(array('label', 'description', 'order', 'can'))))
            $this->host->changed($id);

        $after = $this->get($id);
        if ($after['name'] !== $before['name'])
            $after['previousName'] = $before['name'];
        return $after;
    }

    /* Applies the definition of a worktable; null when there is none with $id. */
    public function apply(int $id, string $language): ?array
    {
        $definition = $this->get($id);
        if ($definition === null)
            return null;
        if (!$definition['columns'])
            throw new Conflict(Conflict::NO_COLUMNS, 'the worktable has no columns');
        if (!$definition['exists']) {
            foreach (array('caninsert' => 'y', 'canupdate' => 'y', 'candelete' => 'y', 'order_dir' => 'asc') as $field => $value)
                $this->catalogue->fillEmpty($id, $field, $value);
            $this->host->publish($id, $definition, $language);
        }
        $this->mustWrite($id, false);
        return $this->get($id);
    }

    /* Deletes every row and creates the data table again from the definition; null when there is
       no worktable with $id. */
    public function truncate(int $id): ?array
    {
        $definition = $this->get($id);
        if ($definition === null)
            return null;
        if (!$definition['exists'])
            throw new Conflict(Conflict::NOT_APPLIED, 'the worktable has never been applied');
        $this->mustWrite($id, true);
        return $this->get($id);
    }

    /* Writes the data table from the definition, whatever its state (see Tables::apply), and tells
       the host, while no other request updates the worktable. */
    public function write($id, bool $rebuild = false): array
    {
        return $this->tables->oneAtATime($id, function () use ($id, $rebuild) {
            $result = $this->tables->apply($id, $rebuild);
            $this->host->applied($id, $result);
            return $result;
        });
    }

    private function mustWrite($id, bool $rebuild)
    {
        $result = $this->write($id, $rebuild);
        if ($result['failure'] !== '')
            throw new StorageError($result['failure']);
    }

    /* Removes a worktable with its data table. False when there is none with $id. */
    public function delete($id): bool
    {
        return $this->tables->oneAtATime($id, function () use ($id) {
            $worktable = $this->catalogue->worktable($id);
            if ($worktable === null)
                return false;

            // The table first: when it cannot be dropped, the definition stays. With it goes the
            // copy that a failed update may have left, which the next worktable with this id would
            // trip on.
            $table = (string) $worktable['tablename'] ?: $this->tables->name((int) $id);
            foreach (array($table, 'temp_' . $table) as $name)
                $this->tables->drop($name);
            $this->host->deleting($id, $worktable);
            // removed columns too: the next worktable can get the same id
            $this->catalogue->removeColumns($id);
            $this->catalogue->removeWorktable($id);
            $this->host->deleted($id, $worktable);
            return true;
        });
    }

    /* A card lookup says where it takes its values: "Worktable(Column)". */
    public function checkLookup(string $type, string $options)
    {
        if ($type !== 'lookup')
            return;
        if (preg_match('/^(.+?)\s*\((.+)\)\s*\z/', $options, $m)) {
            foreach ($this->catalogue->worktables() as $worktable) {
                if (mb_strtolower((string) $worktable['short_title'], 'UTF-8') !== mb_strtolower(trim($m[1]), 'UTF-8'))
                    continue;
                foreach ($this->catalogue->liveColumns($worktable['id']) as $column) {
                    if (mb_strtolower((string) $column['name'], 'UTF-8') === mb_strtolower(trim($m[2]), 'UTF-8'))
                        return;
                }
            }
        }
        throw new InvalidDefinition('a lookup needs fieldOptions "Worktable(Column)" of an existing column');
    }
}
