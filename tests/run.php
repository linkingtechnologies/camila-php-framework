<?php
/*  Tests of the Camila PHP Framework (tests/README.md).

    php tests/run.php              everything
    php tests/run.php --quick      the few tests a commit hook can afford
    php tests/run.php --filter=api only the tests whose name contains "api"
    php tests/run.php --keep       leave the test application on disk
    php tests/run.php --plugin=DIR [--with=DIR ...]
                                   the tests of a plugin (DIR/tests/cases) instead of
                                   the framework's, with it and the others installed
*/

PHP_SAPI === 'cli' || exit;

require __DIR__ . '/lib/TestApp.php';

$options = getopt('', array('quick', 'keep', 'filter:', 'plugin:', 'with:'));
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

// name => folder, the plugin under test last
$plugins = array();
foreach (array_merge((array) ($options['with'] ?? array()), (array) ($options['plugin'] ?? array())) as $dir) {
    $path = realpath($dir);
    if (!$path || !is_dir("$path/conf")) {
        fwrite(STDERR, "Not a plugin folder: $dir\n");
        exit(2);
    }
    $path = str_replace('\\', '/', $path);
    $plugins[preg_replace('/^camila-php-framework-app-plugin-/', '', basename($path))] = $path;
}
$cases = isset($options['plugin']) ? end($plugins) . '/tests/cases' : __DIR__ . '/cases';

foreach (glob("$cases/*.php") as $file) {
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
                $app = new TestApp($root, 4, $plugins);
            }
            $app->reset($t['flags']);
            ($t['body'])($app);
            // a warning may leave the answer readable, and still be a mistake
            if ($errors = $app->phpErrors()) {
                throw new TestFailure(count($errors) . " PHP errors in the application, among them:\n      "
                    . implode("\n      ", array_slice($errors, 0, 5)));
            }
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
