<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* What a user may do with the rows of a worktable: administrators everything, the others what its
   settings allow. Everyone who reaches the worktable reads it. */
final class Permissions
{
    /* array('create', 'read', 'update', 'delete') => bool. Null when there is no such worktable:
       there is nothing to say about it. */
    public static function of(Catalogue $catalogue, int $id, bool $administrator): ?array
    {
        $settings = $catalogue->rowSettings($id);
        if ($settings === null)
            return null;
        // a setting that says nothing does not allow
        $may = fn(string $setting) => $administrator || $settings[$setting] === 'y';
        return array('create' => $may('caninsert'), 'read' => true, 'update' => $may('canupdate'),
            'delete' => $may('candelete'));
    }
}
