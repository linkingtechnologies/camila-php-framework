<?php
/*  Tests of the Camila PHP Framework (tests/README.md).

    php tests/run.php              everything
    php tests/run.php --quick      the few tests a commit hook can afford
    php tests/run.php --filter=api only the tests whose name contains "api"
    php tests/run.php --keep       leave the test application on disk
*/

PHP_SAPI === 'cli' || exit;

require __DIR__ . '/lib/TestApp.php';

$options = getopt('', array('quick', 'keep', 'filter:'));
$quick = isset($options['quick']);
$keep = isset($options['keep']);
$filter = $options['filter'] ?? '';
$root = str_replace('\\', '/', dirname(__DIR__));

foreach (array('curl', 'sqlite3', 'pdo_sqlite') as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "The PHP extension '$extension' is needed to run the tests.\n");
        exit(2);
    }
}

$TESTS = array();

/* Registers a test. Options: quick (part of --quick), adodb (run a second time
   with CAMILA_API_DB_ADODB on), flags (constants to switch on), app (false: no
   application needed). */
function test(string $name, callable $body, array $options = array()): void
{
    global $TESTS;
    $TESTS[] = $options + array('name' => $name, 'body' => $body,
        'quick' => false, 'adodb' => false, 'flags' => array(), 'app' => true);
}

class TestFailure extends Exception
{
}

function check($condition, string $message): void
{
    if (!$condition) {
        throw new TestFailure($message);
    }
}

function same($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new TestFailure("$message\n      expected: " . json_encode($expected)
            . "\n      got:      " . substr((string) json_encode($actual), 0, 300));
    }
}

foreach (glob(__DIR__ . '/cases/*.php') as $file) {
    require $file;
}

$selected = array();
foreach ($TESTS as $t) {
    if (($quick && !$t['quick']) || ($filter !== '' && stripos($t['name'], $filter) === false)) {
        continue;
    }
    $selected[] = $t;
    if ($t['adodb'] && !$quick) {
        $selected[] = array('name' => $t['name'] . ' [ADOdb]',
            'flags' => array_merge($t['flags'], array('CAMILA_API_DB_ADODB'))) + $t;
    }
}

$app = null;
$passed = 0;
$failed = 0;
$start = microtime(true);
register_shutdown_function(function () use (&$app, $keep) {
    if ($app) {
        $app->destroy($keep);
    }
});

foreach ($selected as $t) {
    try {
        if ($t['app']) {
            if (!$app) {
                $app = new TestApp($root, 4);
            }
            $app->reset($t['flags']);
            ($t['body'])($app);
        } else {
            ($t['body'])($root);
        }
        $passed++;
        echo "  ok    {$t['name']}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL  {$t['name']}\n      " . $e->getMessage() . "\n";
        if (!$e instanceof TestFailure) {
            echo '      at ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
        }
    }
}

if ($app && $keep) {
    echo "\nTest application kept in {$app->dir}\n";
}
printf("\n%d passed, %d failed (%.1f s)\n", $passed, $failed, microtime(true) - $start);
exit($failed || !$selected ? 1 : 0);
