<?php
PHP_SAPI === 'cli' || exit;

// The classic pages. The runner fails a test on any PHP message, so opening them is the check.

test('pages: the links of a sheet and its exports raise no PHP message', function (TestApp $app) {
    $admin = $app->login('admin1');
    // enough rows for a second page
    for ($i = 0; $i < 30; $i++) {
        $admin->api('POST', 'records/rubrica', array('nominativo' => "Person $i"));
    }

    // follow the links from the home page and from the sheet: one page of each shape
    $queue = array('index.php', 'cf_worktable1.php', 'index.php?camila_preferences');
    $seen = array();
    while ($queue && count($seen) < 80) {
        $url = array_shift($queue);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $names = array_keys($query);
        sort($names);
        $shape = parse_url($url, PHP_URL_PATH) . '?' . implode('&', $names)
            . (isset($query['dashboard']) ? $query['dashboard'] : '');
        if (isset($seen[$shape]) || str_contains($url, 'logout')) {
            continue;
        }
        $seen[$shape] = true;
        preg_match_all('/href=["\']((?:index|cf_[a-z0-9_]+)\.php[^"\'#]*)/', $admin->get($url)->body, $links);
        foreach ($links[1] as $link) {
            $queue[] = html_entity_decode($link);
        }
    }
    check(count($seen) > 10, 'only ' . count($seen) . ' pages were found');

    // SOAP is left out: it needs a library the framework does not ship
    foreach (array('csv', 'xls', 'ods', 'rtf', 'pdf', 'json', 'xml', 'gva', 'rest', 'js', 'print') as $format) {
        $admin->get("cf_worktable1.php?camila_$format=Esporta&camila_export_filename=out&camila_pagnum=-1");
    }
    // as the Google visualization library asks for its data
    $admin->get('cf_worktable1.php?camila_gva=Esporta&camila_pagnum=-1&tqx=reqId%3A1');
});
