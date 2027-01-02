<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* The rules of the rows of a data table: what the system writes in them, the identifier they are
   known by, and which of them a user reaches. Whoever reads and writes the rows asks these. The
   numbers of the rows come from Database::nextNumber(). */
final class Rows
{
    /* The system columns of a new row, column => value, in the order they are written. $time: as the
       database takes it; $uuid: null where the application does not use them; $user, $surname, $name:
       who writes. "API" in the _src columns says how the row came. */
    public static function inserted($id, ?string $uuid, string $time, $user, $surname, $name): array
    {
        return array('id' => $id) + ($uuid === null ? array() : array('uuid' => $uuid)) + array(
            'created_by' => $user, 'created' => $time, 'created_src' => 'API',
            'created_by_surname' => $surname, 'created_by_name' => $name,
            'last_upd' => $time, 'last_upd_by' => $user, 'last_upd_src' => 'API',
            'last_upd_by_surname' => $surname, 'last_upd_by_name' => $name,
            'mod_num' => 0,
        );
    }

    /* The system columns of a changed row. Beside these, mod_num goes up by one. */
    public static function updated(string $time, $user, $surname, $name): array
    {
        return array('last_upd' => $time, 'last_upd_by' => $user, 'last_upd_src' => 'API',
            'last_upd_by_surname' => $surname, 'last_upd_by_name' => $name);
    }

    /* $value as "LIKE ... ESCAPE '!'" is given it, to find "%" and "_" as they are written. */
    public static function likeText(string $value): string
    {
        return str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $value);
    }

    /* A new random uuid (version 4). */
    public static function newUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);    // version
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);    // variant
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function isUuid(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) === 1;
    }

    /* Rows as they are shown where the uuid identifies them: it takes the place of the id, and the
       number, the column $key, becomes id2. */
    public static function withUuidAsId(array $records, string $key): array
    {
        foreach ($records as &$record) {
            $number = $record[$key] ?? null;
            if (isset($record['uuid'])) {
                $record['id'] = $record['uuid'];
                unset($record['uuid']);
            }
            if ($number !== null) {
                $record['id2'] = $number;
                if ($key !== 'id')
                    unset($record[$key]);
            }
        }
        unset($record);
        return $records;
    }

    /* The condition on the rows for a user who sees only their own ("personal") or those of their
       group ("group"), or '' when nothing restricts. $columns: the column that says whose a row is,
       by kind of visibility; $quote writes a value in SQL. */
    public static function visibility(string $type, array $columns, $user, $group, callable $quote): string
    {
        if (($type !== 'personal' && $type !== 'group') || ($columns[$type] ?? '') === '')
            return '';
        return $columns[$type] . '=' . $quote($type === 'personal' ? $user : $group);
    }

    /* The WHERE clause of a query, which may be empty, with one more condition. */
    public static function restricted(string $where, string $condition): string
    {
        if ($condition === '')
            return $where;
        if (trim($where) === '')
            return ' WHERE ' . $condition . ' ';
        return ' WHERE (' . substr(ltrim($where), strlen('WHERE ')) . ') AND ' . $condition . ' ';
    }
}
