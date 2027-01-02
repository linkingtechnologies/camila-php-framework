<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* Values of a row that break the rules of the definition. $errors says of each column that is wrong
   why, in a word, for the application to put it in its own language. */
class InvalidRecord extends \InvalidArgumentException
{
    const UNKNOWN = 'unknown';      // no such column
    const REQUIRED = 'required';
    const TYPE = 'type';            // not a value of the type of the column
    const TOO_LONG = 'too_long';
    const OPTION = 'option';        // not in the list of the column
    const READ_ONLY = 'read_only';
    const COMPUTED = 'computed';    // a formula or a query
    const GROUP = 'group';          // a group that is not the actor's
    const PERSON = 'person';        // a person that the actor may not give a row
    const LOOKUP = 'lookup';        // not in the other worktable
    const UNCHECKED = 'unchecked';  // its list is a query that nobody here can run

    public $errors;
    public $row;    // which of the rows written together, from 0; null for one row

    public function __construct(array $errors, ?int $row = null)
    {
        $this->row = $row;
        $said = array();
        foreach ($errors as $column => $reason)
            $said[] = "$column: $reason";
        parent::__construct(implode(', ', $said));
        $this->errors = $errors;
    }
}
