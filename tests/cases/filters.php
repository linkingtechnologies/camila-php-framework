<?php
PHP_SAPI === 'cli' || exit;

// The filters of a sheet (camila_w<N>f, c, v, w in the address of its page): each condition on
// text, numbers, dates and dates with a time, and what the address cannot do to the query.

/* Five rows, A to E, in the sheet Rubrica, with a number, a decimal, a date and a date with
   a time beside its own text columns. Returns an administrator and the column of "Ruolo". */
function filter_rows(TestApp $app): array
{
    $table = $app->value('SELECT tablename FROM ' . $app->table('camila_worktables') . ' WHERE id = 1');
    foreach (array('p_int INTEGER', 'p_dec DOUBLE', 'p_day DATE', 'p_at DATETIME') as $column) {
        $app->sql("ALTER TABLE $table ADD COLUMN $column");
    }
    $names = array();
    foreach (array('Nominativo', 'Ruolo', 'Titolo') as $name) {
        $names[] = $app->value('SELECT col_name FROM ' . $app->table('camila_worktables_cols')
            . " WHERE wt_id = 1 AND name = '$name'");
    }
    $rows = array(
        // Ruolo, Titolo, number, decimal, date, date and time
        'ROWA' => "'Autista', 'x_y', 0, 2, '2025-01-01', '2025-01-01 10:00:00'",
        'ROWB' => "'AUTISTA', 'xzy', 5, 2.5, '2026-03-19', '2026-03-19 23:59:59'",
        'ROWC' => "'', '50%', 10, 10, '2026-03-20', '2026-03-20 15:00:00'",
        'ROWD' => 'NULL, NULL, NULL, NULL, NULL, NULL',
        'ROWE' => "'Città', '500', 100, 0, '2027-06-01', '2027-06-01 10:00:00'",
    );
    $id = 100;
    foreach ($rows as $marker => $values) {
        $app->sql("INSERT INTO $table (id, {$names[0]}, {$names[1]}, {$names[2]}, p_int, p_dec, p_day, p_at)"
            . ' VALUES (' . $id++ . ", '$marker', $values)");
    }
    return array($app->login('admin1'), $names[1], $names[2]);
}

/* The letters of the rows the page shows, '-' for none, 'error' when the page is not there. */
function filter_shows(TestVisitor $visitor, array $filters, array $more = array()): string
{
    $query = $more;
    foreach ($filters as $i => $filter) {
        $n = $i + 1;
        $query += array("camila_w{$n}f" => $filter[0], "camila_w{$n}c" => $filter[1], "camila_w{$n}v" => $filter[2]);
        if ($n > 1) {
            $query["camila_w{$n}w"] = $filter[3] ?? 'and';
        }
    }
    $body = $visitor->get('cf_worktable1.php?' . http_build_query($query + array('submit_button' => 'Filtra i dati')))->body;
    if (!str_contains($body, 'camila_w1f')) {
        return 'error';
    }
    preg_match_all('/>\s*ROW([A-F])\b/', $body, $found);
    $letters = array_unique($found[1]);
    sort($letters);
    return implode('', $letters) ?: '-';
}

/* Several filters of one condition each: "field condition value" => the rows expected. */
function filter_check(TestVisitor $visitor, array $cases): void
{
    $shown = array();
    foreach ($cases as $case => $rows) {
        list($field, $condition, $value) = array_pad(explode(' ', $case, 3), 3, '');
        $shown[$case] = filter_shows($visitor, array(array($field, $condition, $value)));
    }
    same($cases, $shown, 'rows shown');
}

test('filters: text', function (TestApp $app) {
    list($admin, $role, $title) = filter_rows($app);
    $role = "_C_$role";
    $title = "_C_$title";
    filter_check($admin, array(
        "$role like utist" => 'AB',
        // a cell never filled in is different from, and does not contain, any text
        "$role notlike utist" => 'CDE',
        "$role eq autista" => 'AB',
        "$role neq autista" => 'CDE',
        "$role eq città" => 'E',
        "$role eq CITTÀ" => 'E',
        "$role like ITTÀ" => 'E',
        "$role neq CITTÀ" => 'ABCD',
        "$role lt B" => 'AB',
        "$role let B" => 'AB',
        "$role gt B" => 'E',
        "$role empty" => 'CD',
        "$role notempty" => 'ABE',
        // the characters of a search are only themselves
        "$title like _" => 'A',
        "$title like %" => 'C',
        "$title like 50" => 'CE',
        "$title eq 500" => 'E',
        "$title eq X_Y" => 'A',
    ));
}, array('quick' => true));

test('filters: numbers', function (TestApp $app) {
    list($admin) = filter_rows($app);
    filter_check($admin, array(
        '_I_p_int eq 5' => 'B',
        '_I_p_int neq 5' => 'ACDE',
        '_I_p_int gt 5' => 'CE',
        '_I_p_int get 5' => 'BCE',
        '_I_p_int lt 10' => 'AB',
        '_I_p_int let 10' => 'ABC',
        // zero is a number like any other, not an empty cell
        '_I_p_int empty' => 'D',
        '_I_p_int notempty' => 'ABCE',
        '_I_p_int eq 0' => 'A',
        '_I_p_int eq abc' => '-',
        '_N_p_dec eq 2' => 'A',
        '_N_p_dec eq 2.5' => 'B',
        '_N_p_dec gt 2' => 'BC',
        '_N_p_dec empty' => 'D',
        '_I_id eq 102' => 'C',
    ));
});

test('filters: dates, with and without a time', function (TestApp $app) {
    list($admin) = filter_rows($app);
    $cases = array();
    // the address may announce the column as a date or, as SQLite does, as text
    foreach (array('_D_p_day', '_C_p_day') as $day) {
        $cases += array(
            "$day eq 20/03/2026" => 'C',
            "$day neq 20/03/2026" => 'ABDE',
            "$day gt 20/03/2026" => 'E',
            "$day get 20/03/2026" => 'CE',
            "$day lt 20/03/2026" => 'AB',
            "$day let 20/03/2026" => 'ABC',
            "$day eq 2026-03-20" => 'C',
            "$day empty" => 'D',
            "$day notempty" => 'ABCE',
        );
    }
    // a day, on a column with a time, is the whole of that day
    foreach (array('_T_p_at', '_C_p_at') as $at) {
        $cases += array(
            "$at eq 20/03/2026" => 'C',
            "$at neq 20/03/2026" => 'ABDE',
            "$at gt 19/03/2026" => 'CE',
            "$at get 19/03/2026" => 'BCE',
            "$at lt 20/03/2026" => 'AB',
            "$at let 20/03/2026" => 'ABC',
            "$at eq 20/03/2026 15:00" => 'C',
            "$at gt 20/03/2026 15:00" => 'E',
            "$at get 20/03/2026 15:00:00" => 'CE',
            "$at empty" => 'D',
            "$at notempty" => 'ABCE',
        );
    }
    filter_check($admin, $cases);
});

test('filters: a cell left empty is the same as one never filled', function (TestApp $app) {
    list($admin, $role) = filter_rows($app);
    $role = "_C_$role";
    $table = $app->value('SELECT tablename FROM ' . $app->table('camila_worktables') . ' WHERE id = 1');
    $name = $app->value('SELECT col_name FROM ' . $app->table('camila_worktables_cols') . " WHERE wt_id = 1 AND name = 'Nominativo'");
    // F is empty as the imports and the plugins write it, D is NULL. A MySQL in strict mode
    // does not take '' as a number or a date
    $blank = $app->database === 'mysql' ? 'NULL' : "''";
    $app->sql("INSERT INTO $table (id, $name, " . substr($role, 3) . ", p_int, p_dec, p_day, p_at)"
        . " VALUES (105, 'ROWF', '', $blank, $blank, $blank, $blank)");
    $different = array();
    $columns = array($role => 'B', '_I_p_int' => '5', '_N_p_dec' => '2.5', '_D_p_day' => '20/03/2026', '_T_p_at' => '20/03/2026');
    foreach ($columns as $column => $value) {
        foreach (array('eq', 'neq', 'lt', 'let', 'gt', 'get', 'like', 'notlike', 'empty', 'notempty') as $condition) {
            foreach ($condition === 'eq' || $condition === 'neq' ? array($value, '') : array($value) as $typed) {
                $shown = filter_shows($admin, array(array($column, $condition, $typed)));
                if (str_contains($shown, 'D') !== str_contains($shown, 'F')) {
                    $different[] = "$column $condition '$typed': $shown";
                }
            }
        }
    }
    same(array(), $different, 'D and F are not shown together');
    filter_check($admin, array(
        '_I_p_int gt 5' => 'CE',
        '_I_p_int lt 10' => 'AB',
        '_I_p_int empty' => 'DF',
        '_D_p_day lt 20/03/2026' => 'AB',
        '_T_p_at let 20/03/2026' => 'ABC',
        "$role lt B" => 'AB',
        "$role eq " => 'CDF',
    ));
});

test('filters: several conditions, within the limits of the page', function (TestApp $app) {
    list($admin, $role, $title) = filter_rows($app);
    $role = "_C_$role";
    $title = "_C_$title";
    same('B', filter_shows($admin, array(array($role, 'eq', 'autista'), array('_I_p_int', 'gt', '0', 'and'))), 'and');
    same('ABE', filter_shows($admin, array(array($role, 'eq', 'autista'), array($role, 'eq', 'città', 'or'))), 'or');
    // a page that shows only some rows keeps doing it, whatever the filters are joined with
    $table = $app->value('SELECT tablename FROM ' . $app->table('camila_worktables') . ' WHERE id = 1');
    $script = "{$app->dir}/var/worktables/$table.inc.php";
    $limited = str_replace('new report($stmt.$filter,', 'new report($stmt." where id < 103",', file_get_contents($script), $count);
    same(1, $count, 'the query of the page was not found');
    file_put_contents($script, $limited);
    same('A', filter_shows($admin, array(array($title, 'eq', 'x_y'), array($title, 'eq', '500', 'or'))), 'or, on a limited page');
});

test('filters: the address cannot write the query', function (TestApp $app) {
    list($admin, $role) = filter_rows($app);
    $role = "_C_$role";
    same('-', filter_shows($admin, array(array("_C_$role is null) or (1=1", 'eq', 'x'))), 'field name');
    same('-', filter_shows($admin, array(array('_C_(SELECT password FROM ' . $app->table('camila_users') . ' LIMIT 1)', 'gt', ''))), 'subquery');
    same('-', filter_shows($admin, array(array($role, 'eq', 'x'), array($role, 'eq', 'y', ') or (1=1) or ('))), 'connector');
    same('-', filter_shows($admin, array(array($role, "= 'x' or 1=1 or 'x' =", 'x'))), 'condition');
    check(filter_shows($admin, array(array($role, 'like', 'utist')), array('camila_f0' => 'id", (SELECT 1), "id')) !== 'error', 'order');
});
