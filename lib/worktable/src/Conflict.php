<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* A change that the worktable, as it is now, does not allow. $reason says why in a word, for the
   application to put it in its own language, and $details where. */
class Conflict extends \DomainException
{
    const BUSY = 'busy';                      // another request is updating the worktable
    const ROWS_LEFT = 'rows_left';            // an update failed halfway; details: table
    const INVALID_VALUES = 'invalid_values';  // details: column, label, invalidRows
    const NAME_TAKEN = 'name_taken';          // another column has this name
    const SYSTEM_NAME = 'system_name';        // a system column has this name
    const TITLE_TOO_LONG = 'title_too_long';  // taken, and too long to add a number
    const TOO_MANY = 'too_many';              // no id left for a new worktable
    const NO_COLUMNS = 'no_columns';
    const NOT_APPLIED = 'not_applied';        // the worktable, or the column
    const DUPLICATE = 'duplicate';            // a unique value another row has; details: columns, row
    const STALE = 'stale';                    // the row was changed since it was read

    public $reason;
    public $details;

    public function __construct(string $reason, string $message, array $details = array())
    {
        parent::__construct($message);
        $this->reason = $reason;
        $this->details = $details;
    }
}
