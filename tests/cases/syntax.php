<?php
PHP_SAPI === 'cli' || exit;

// Every PHP source of the framework parses (vendor and lib are third-party).

function changed_php_files(string $root): ?array
{
    $files = array();
    foreach (array(
        array('git', 'diff', '--name-only', '--diff-filter=ACMR', 'HEAD'),
        array('git', 'ls-files', '--others', '--exclude-standard'),
    ) as $command) {
        list($code, $output) = run_command($command, $root);
        if ($code !== 0) {
            return null;
        }
        foreach (preg_split('/\R/', trim($output)) as $file) {
            if (preg_match('#^(camila|tests)/.*\.php$#', $file) && is_file("$root/$file")) {
                $files[] = "$root/$file";
            }
        }
    }
    return $files;
}

function all_php_files(string $root): array
{
    $files = array("$root/cli.php", "$root/index.php");
    foreach (array('camila', 'tests') as $dir) {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            if ($item->getExtension() === 'php') {
                $files[] = $item->getPathname();
            }
        }
    }
    return array_filter($files, 'is_file');
}

/* In a --quick run only what changed since the last commit is checked. */
test('syntax: PHP files parse', function (string $root) {
    global $quick;
    $files = $quick ? changed_php_files($root) : null;
    $errors = array();
    foreach ($files ?? all_php_files($root) as $file) {
        $relative = substr(str_replace('\\', '/', $file), strlen($root) + 1);
        // templates are code with placeholders, completed when a page is generated
        if (str_starts_with($relative, 'camila/templates/')) {
            continue;
        }
        list($code, $output) = run_command(array(PHP_BINARY, '-l', $file));
        if ($code !== 0) {
            $errors[] = trim($output);
        }
    }
    check(!$errors, implode("\n      ", array_slice($errors, 0, 5)));
}, array('quick' => true, 'app' => false));
