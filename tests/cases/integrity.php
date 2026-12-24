<?php
PHP_SAPI === 'cli' || exit;

// The checks on the data: a query may have a variant for one database, as in the reports.

test('integrity: a check runs the query written for its database', function (TestApp $app) {
    $queries = run_in_app($app, <<<'CODE'
file_put_contents(__DIR__ . '/var/integrity.xml', '<root><checks>'
    . '<check><id>1</id><query>SELECT 1</query><mysqlQuery>SELECT 2 &lt; 3</mysqlQuery></check>'
    . '<check><id>2</id><query>SELECT 1</query><sqliteQuery>SELECT 4</sqliteQuery></check>'
    . '</checks></root>');
$integrity = new CamilaIntegrity(__DIR__ . '/var/integrity.xml');
$queries = array();
foreach ($integrity->getChecks()->check as $check) {
    $queries[] = (string) $check->query;
}
echo "\nRESULT ", json_encode($queries), "\n";
CODE);
    // GrugletDB takes the queries written for SQLite
    $expected = $app->database === 'mysql' ? array('SELECT 2 < 3', 'SELECT 1') : array('SELECT 1', 'SELECT 4');
    same($expected, $queries, 'queries');
}, array('quick' => true));
