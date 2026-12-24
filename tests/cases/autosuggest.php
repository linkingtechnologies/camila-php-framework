<?php
PHP_SAPI === 'cli' || exit;

// The autocomplete of the forms and of the filter box: it reads the sheets, nothing else.

function autosuggest_url(string $table, array $with = array(), string $mode = 'camila_autosuggest'): string
{
    return 'index.php?' . http_build_query($with + array($mode => '', 'table' => $table, 'id' => 'id',
        'field' => 'nominativo', 'infofields' => 'titolo', 'pickfields' => 'titolo', 'input' => '',
        'objectid' => '', 'maxresults' => 10));
}

test('autosuggest: suggests the rows of a sheet', function (TestApp $app) {
    $app->visitor()->api('POST', 'records/rubrica', array('nominativo' => "D'Ambrà Ugo", 'titolo' => 'dott'), 'token-admin1');
    $oper = $app->login('oper1');
    $table = $app->table('worktable1');

    $found = $oper->get(autosuggest_url($table, array('input' => "d'am")))->json();
    same("D'Ambrà Ugo", $found['results'][0]['value'], 'the row was not suggested');
    same('dott', $found['results'][0]['titolo'], 'the other field was not returned');

    $found = $oper->get(autosuggest_url($table, array('input' => 'ugo', 'src' => 'modal'), 'camila_autosuggest_filterbox'))->json();
    same("D'Ambrà Ugo", $found['results'][0]['value'], 'the filter box did not suggest the value');
}, array('quick' => true));

test('autosuggest: cannot read other tables or inject SQL', function (TestApp $app) {
    $app->visitor()->api('POST', 'records/rubrica', array('nominativo' => 'Rossi'), 'token-admin1');
    $oper = $app->login('oper1');
    $table = $app->table('worktable1');
    $users = $app->table('camila_users');
    $hash = '(select password from ' . $users . ' limit 1)';

    $attacks = array(
        'another table' => array($users, array('field' => 'username', 'pickfields' => 'password', 'infofields' => 'password')),
        'table list' => array("$table, $users", array()),
        'pickfields' => array($table, array('pickfields' => "$hash as titolo")),
        'field' => array($table, array('field' => $hash)),
        'id' => array($table, array('id' => $hash)),
        'maxresults' => array($table, array('maxresults' => '1 union select 1')),
    );
    foreach (array('camila_autosuggest', 'camila_autosuggest_filterbox') as $mode) {
        foreach ($attacks as $name => list($from, $with)) {
            // the filter box only takes the table, the field and the limit
            if ($mode == 'camila_autosuggest_filterbox' && ($name == 'pickfields' || $name == 'id')) {
                continue;
            }
            if ($mode == 'camila_autosuggest_filterbox' && $name == 'another table') {
                $with = array('field' => 'password');
            }
            $body = $oper->get(autosuggest_url($from, $with, $mode))->body;
            check(!str_contains($body, '$2y$') && !str_contains($body, 'argon'), "$mode, $name: a password hash came back");
            if ($name != 'maxresults') {
                same(array('results' => array()), json_decode($body, true), "$mode, $name: not refused");
            }
        }
    }
}, array('quick' => true));
