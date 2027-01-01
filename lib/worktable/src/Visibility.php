<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* Which column of a worktable says whose a row is. A column says so in its options, with a word of
   the application: one for the rows of a group ("VG" in Italian), one for those of a user ("VP").
   Rows::visibility() writes the condition on these columns. */
final class Visibility
{
    private $words;

    /* $words: array('group' => words, 'personal' => words). The first of each is the word of the
       language of the application, found anywhere in the options of a column. The others, of the
       other languages, count only where they stand on their own: "PV" is also in the options of
       columns that have nothing to do with this. */
    public function __construct(array $words)
    {
        $this->words = $words;
    }

    public function marks(string $options, string $type): bool
    {
        $apart = preg_split('/[\s,;]+/', strtolower($options));
        foreach (array_values($this->words[$type] ?? array()) as $i => $word) {
            if ($word !== '' && ($i === 0 ? stripos($options, $word) !== false : in_array(strtolower($word), $apart)))
                return true;
        }
        return false;
    }

    /* The columns of the worktable $id, by kind of visibility: '' where it has none. With more than
       one column marked, the last one counts. Only columns the data table has: not one still to be
       applied, and one removed until the removal is applied. */
    public function columns(Catalogue $catalogue, int $id): array
    {
        $found = array('group' => '', 'personal' => '');
        foreach ($catalogue->columnOptions($id) as $row) {
            $state = (string) $row['applied_to_database'];
            if ($state === 'n' || ($row['is_deleted'] === 'y' && $state !== 'c'))
                continue;
            foreach (array_keys($found) as $type) {
                if ($this->marks((string) $row['field_options'], $type))
                    $found[$type] = $row['col_name'];
            }
        }
        return $found;
    }
}
