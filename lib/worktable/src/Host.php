<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* What the application that uses the package does beside the data: what it keeps of its own about a
   worktable, and what it shows of it. */
interface Host
{
    /* The columns of the catalogue that are the host's own, for the new worktable $id. */
    public function newWorktableColumns(int $id): array;

    /* id => number of its category, or null, for these rows of the catalogue. */
    public function categories(array $worktables): array;

    /* The name of the category $number in $language; InvalidDefinition when there is none. */
    public function categoryName($number, string $language): string;

    /* Shows a worktable, or what changed of it. $settings: label, description, visibilityFilter,
       sequence, category (a number, or null). */
    public function publish($id, array $settings, string $language);

    /* The data table was written from the definition, or could not be: $result is what
       Tables::apply() says. Called while no other request updates the worktable. */
    public function applied($id, array $result);

    /* The label, description, order or permissions of an applied worktable changed. */
    public function changed($id);

    /* A worktable is being deleted and its data table is gone: called with its row of the
       catalogue before its definition goes, and after. */
    public function deleting($id, array $worktable);

    public function deleted($id, array $worktable);
}
