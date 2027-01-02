<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* Who reads or writes rows. The application builds it from its own login, never from what a request
   says of itself. */
final class Actor
{
    /* $visibility: '' or 'all' for every row, 'group' for those of $group, 'personal' for those of
       $user. */
    public function __construct(
        public readonly string $user,
        public readonly string $visibility = '',
        public readonly string $group = '',
        public readonly bool $administrator = false,
        public readonly string $surname = '',
        public readonly string $name = ''
    ) {
        // a word that is not known would restrict nothing
        if (!in_array($visibility, array('', 'all', 'group', 'personal'), true))
            throw new \InvalidArgumentException("unknown visibility: $visibility");
    }
}
