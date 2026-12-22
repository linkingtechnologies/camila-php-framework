<?php
PHP_SAPI === 'cli' || exit;

// The information about a plugin's repository, written when the plugin is installed.

test('plugins: an error answer of GitHub is not saved as repository information', function () {
    require_once dirname(__DIR__, 2) . '/camila/plugins.class.inc.php';
    $dir = sys_get_temp_dir() . '/camila-plugin-' . bin2hex(random_bytes(4));
    mkdir("$dir/conf", 0700, true);
    $file = "$dir/conf/repo.json";

    foreach (array(false, '', 'not json', '{"message":"API rate limit exceeded for 192.0.2.1."}') as $answer) {
        CamilaPlugins::saveRepositoryInformation($dir, $answer);
        check(!file_exists($file), 'an error answer was saved: ' . var_export($answer, true));
    }

    $good = '{"name":"plugin","pushed_at":"2026-12-13T15:56:42Z"}';
    CamilaPlugins::saveRepositoryInformation($dir, $good);
    same($good, file_get_contents($file), 'the answer of GitHub was not saved');
    CamilaPlugins::saveRepositoryInformation($dir, '{"message":"Not Found"}');
    same($good, file_get_contents($file), 'a later error overwrote the information');

    remove_tree($dir, true);
}, array('app' => false, 'quick' => true));
