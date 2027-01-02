<?php
// The rules a definition puts on the values of a row (lib/worktable, ROWS.md).
PHP_SAPI === 'cli' || exit;

/* A column as Worktables::get() gives it, with what differs from a plain text. */
function rules_column(string $name, string $type = 'string', array $with = array()): array
{
    return $with + array('name' => $name, 'type' => $type, 'required' => false, 'readonly' => false,
        'maxlength' => null, 'default' => '', 'options' => array(), 'forceCase' => 'no');
}

/* What Rules says of each case, array('create' or 'update', values, administrator): the values to
   write, or array('refused' => column => reason). A default "today" becomes 2026-03-05. */
function rules_answers(TestApp $app, array $columns, array $cases): array
{
    $given = var_export(array($columns, $cases), true);
    return run_in_app($app, <<<CODE
list(\$columns, \$cases) = $given;
\$rules = new \LinkingTechnologies\Worktable\Rules(\$columns,
    fn(\$text) => \$text === 'today' ? '2026-03-05' : (\$text === 'last value' ? '' : \$text));
\$answers = array();
foreach (\$cases as list(\$what, \$values, \$administrator)) {
    try {
        \$answers[] = \$what === 'create' ? \$rules->forCreate(\$values) : \$rules->forUpdate(\$values, \$administrator);
    } catch (\LinkingTechnologies\Worktable\InvalidRecord \$e) {
        \$answers[] = array('refused' => \$e->errors);
    }
}
echo "\\nRESULT " . json_encode(\$answers) . "\\n";
CODE);
}

/* $expected: description => array(case, answer). */
function rules_check(TestApp $app, array $columns, array $expected)
{
    $answers = rules_answers($app, $columns, array_column($expected, 0));
    foreach (array_keys($expected) as $i => $what) {
        same($expected[$what][1], $answers[$i], $what);
    }
}

function rules_new(array $values): array
{
    return array('create', $values, false);
}

function rules_change(array $values, bool $administrator = false): array
{
    return array('update', $values, $administrator);
}

function rules_no(array $errors): array
{
    return array('refused' => $errors);
}

test('worktable rules: types, lengths and lists', function (TestApp $app) {
    $columns = array(
        rules_column('text'),
        rules_column('short', 'string', array('maxlength' => 3)),
        rules_column('long', 'textarea'),
        rules_column('whole', 'integer', array('maxlength' => 5)),
        rules_column('real', 'float'),
        rules_column('day', 'date', array('maxlength' => 10)),
        rules_column('time', 'datetime'),
        rules_column('pick', 'string-listofvalues', array('options' => array('a', 'b'))),
        rules_column('code', 'integer-listofvalues', array('options' => array('1', '2'))),
        rules_column('asked', 'string-listofvalues', array('options' => array('select x from y'))),
        rules_column('link', 'hyperlink'),
        rules_column('phone', 'phonenumber'),
    );
    $fine = array('text' => str_repeat('a', 250), 'short' => 'àèì', 'long' => str_repeat('a', 900),
        'whole' => -12, 'real' => '-1.5e3', 'day' => '2026-02-28', 'time' => '2026-02-28 23:59:00',
        'pick' => 'b', 'code' => 2, 'asked' => 'anything', 'link' => 'not checked', 'phone' => '+39 02');
    rules_check($app, $columns, array(
        'values that fit are written as they are' => array(rules_new($fine), $fine),
        'too long' => array(rules_new(array('text' => str_repeat('a', 251), 'short' => 'abcd', 'whole' => 123456)),
            rules_no(array('text' => 'too_long', 'short' => 'too_long', 'whole' => 'too_long'))),
        'not of the type' => array(rules_new(array('whole' => '1.5', 'real' => 'x', 'day' => 'tomorrow',
                'time' => '2026-03-05', 'text' => array('a'), 'long' => true)),
            rules_no(array('whole' => 'type', 'real' => 'type', 'day' => 'type', 'time' => 'type',
                'text' => 'type', 'long' => 'type'))),
        'a day that is not' => array(rules_new(array('day' => '2026-02-30')), rules_no(array('day' => 'type'))),
        'not in the list' => array(rules_new(array('pick' => 'c', 'code' => 3)),
            rules_no(array('pick' => 'option', 'code' => 'option'))),
        'empty numbers and dates are no value' => array(
            rules_new(array('text' => '', 'whole' => '', 'real' => '', 'day' => '', 'time' => null, 'pick' => '')),
            array('text' => '', 'whole' => null, 'real' => null, 'day' => null, 'time' => null, 'pick' => '')),
    ));
}, array('quick' => true));

test('worktable rules: required, read only, computed, defaults and case', function (TestApp $app) {
    $columns = array(
        rules_column('req', 'string', array('required' => true)),
        rules_column('ro', 'string', array('readonly' => true)),
        rules_column('sum', 'formula'),
        rules_column('found', 'query'),
        rules_column('def', 'string', array('default' => 'hello')),
        rules_column('day', 'date', array('default' => 'today')),
        rules_column('last', 'string', array('default' => 'last value')),
        rules_column('up', 'string', array('forceCase' => 'upper')),
        rules_column('low', 'string-listofvalues', array('forceCase' => 'lower', 'options' => array('a'))),
        rules_column('number', 'autoincrement', array('required' => true)),
    );
    $defaults = array('def' => 'hello', 'day' => '2026-03-05');
    rules_check($app, $columns, array(
        'defaults fill what is not given' => array(rules_new(array('req' => 'x')), array('req' => 'x') + $defaults),
        'what is given empty stays empty' => array(rules_new(array('req' => 'x', 'def' => '', 'day' => '')),
            array('req' => 'x', 'def' => '', 'day' => null)),
        'a required value is missing' => array(rules_new(array()), rules_no(array('req' => 'required'))),
        'a required value is empty' => array(rules_new(array('req' => '')), rules_no(array('req' => 'required'))),
        'forced case' => array(rules_new(array('req' => 'x', 'up' => 'città', 'low' => 'A')),
            array('req' => 'x', 'up' => 'CITTÀ', 'low' => 'a') + $defaults),
        'computed and unknown columns' => array(rules_new(array('req' => 'x', 'sum' => 1, 'found' => '', 'id' => 5)),
            rules_no(array('sum' => 'computed', 'found' => 'computed', 'id' => 'unknown'))),
        'a new row may give a read only value' => array(rules_new(array('req' => 'x', 'ro' => 'r')),
            array('req' => 'x', 'ro' => 'r') + $defaults),
        'an empty automatic number is no value' => array(rules_new(array('req' => 'x', 'number' => '')),
            array('req' => 'x') + $defaults),

        'a change fills nothing' => array(rules_change(array('up' => 'a')), array('up' => 'A')),
        'a change of nothing' => array(rules_change(array()), array()),
        'a change cannot empty a required value' => array(rules_change(array('req' => null)),
            rules_no(array('req' => 'required'))),
        'a change of a read only value' => array(rules_change(array('ro' => 'r')), rules_no(array('ro' => 'read_only'))),
        'an administrator changes it' => array(rules_change(array('ro' => 'r'), true), array('ro' => 'r')),
    ));
}, array('quick' => true));

// the names Rules looks for are those a definition really has
test('worktable rules: the definition of a worktable is what they read', function (TestApp $app) {
    $admin = $app->login('admin1');
    worktable_api_send($admin, 'POST', 'worktables/1/columns',
        array('label' => 'Scelta', 'type' => 'string-listofvalues', 'required' => true,
            'options' => array('a', 'b'), 'forceCase' => 'lower'), 201);
    $definition = worktable_api_send($admin, 'GET', 'worktables/1');

    rules_check($app, $definition['columns'], array(
        'refused' => array(rules_new(array('nominativo' => 'x', 'scelta' => 'c')),
            rules_no(array('scelta' => 'option'))),
        'missing' => array(rules_new(array()), rules_no(array('nominativo' => 'required', 'scelta' => 'required'))),
        'taken' => array(rules_new(array('nominativo' => 'x', 'scelta' => 'B')),
            array('nominativo' => 'X', 'scelta' => 'b')),
    ));
}, array('quick' => true));
