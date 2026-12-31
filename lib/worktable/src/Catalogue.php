<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The definitions of the worktables, in the catalogue table of the columns. */
final class Catalogue
{
    private $database;
    private $columns;

    public function __construct(Database $database, string $columns)
    {
        $this->database = $database;
        $this->columns = $columns;
    }

    private function of($id): string
    {
        return 'wt_id=' . $this->database->connection->qstr($id);
    }

    /* Every column of the worktable, the removed ones too. */
    public function columns($id): array
    {
        return $this->database->rows('select * from ' . $this->columns . ' where ' . $this->of($id) . ' order by sequence');
    }

    public function liveColumns($id): array
    {
        return $this->database->rows('select * from ' . $this->columns . ' where ' . $this->of($id)
            . ' and is_deleted<>' . $this->database->connection->qstr('y') . ' order by sequence, id');
    }

    /* How many columns have reached the data table. Removed ones count too: any applied column means
       the table already exists, with rows to keep, even when every column applied before has been
       removed. */
    public function appliedColumns($id): int
    {
        $rows = $this->database->rows('select count(*) as c from ' . $this->columns . ' where (' . $this->of($id)
            . ' and applied_to_database <> ' . $this->database->connection->qstr('n') . ')');
        return intval($rows[0]['c']);
    }

    public function markApplied($id)
    {
        $this->database->write($this->columns, array('applied_to_database' => 'y'), 'UPDATE', $this->of($id));
    }
}
