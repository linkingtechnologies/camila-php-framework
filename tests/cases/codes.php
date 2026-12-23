<?php
PHP_SAPI === 'cli' || exit;

// CamilaCode, and the report component that writes its codes.

/* Runs PHP code inside the test application and returns what it prints after "RESULT ". */
function run_in_app(TestApp $app, string $code): array
{
    $script = "{$app->dir}/probe.php";
    file_put_contents($script, "<?php\nrequire __DIR__ . '/../../tests/lib/bootstrap.php';\n" . $code);
    list($exit, $output) = $app->php($script);
    check($exit === 0 && preg_match('/^RESULT (.*)$/m', $output, $match) === 1,
        "the script failed:\n" . substr($output, -800));
    return json_decode($match[1], true);
}

test('codes: stable for a text, different for a context or a secret', function (TestApp $app) {
    $r = run_in_app($app, <<<'CODE'
$r = array('code' => CamilaCode::numeric('Alpha Città', 'organization'));
$secret = file_get_contents(CamilaCode::keyFile());
$r['spelled'] = CamilaCode::numeric("  alpha   CITTÀ ", 'organization');
$r['context'] = CamilaCode::numeric('Alpha Città', 'volunteer');
$r['six'] = CamilaCode::numeric('Alpha Città', 'organization', 6);
$r['kept'] = file_get_contents(CamilaCode::keyFile()) === $secret;
unlink(CamilaCode::keyFile());
$r['new secret'] = CamilaCode::numeric('Alpha Città', 'organization');
echo "\nRESULT ", json_encode($r), "\n";
CODE);
    same(8, strlen((string) $r['code']), 'digits of the code');
    same(6, strlen((string) $r['six']), 'digits of a six digit code');
    same($r['code'], $r['spelled'], 'capitals or spaces changed the code');
    check($r['kept'], 'the secret changed between two codes');
    check($r['context'] !== $r['code'], 'two contexts share a code');
    check($r['new secret'] !== $r['code'], 'the code does not depend on the secret');
});

test('codes: a report component adds them to HTML and Word tables', function (TestApp $app) {
    if (!is_dir("{$app->dir}/var/templates/it")) {
        mkdir("{$app->dir}/var/templates/it", 0700, true);
    }
    file_put_contents("{$app->dir}/var/templates/it/codes.xml", <<<'XML'
<reports><report><id>1</id>
<query>SELECT 'Alpha' AS 'Name' UNION ALL SELECT '' UNION ALL SELECT 'Beta'</query>
<graphs><graph><id>1</id><type>table</type><title>Codes</title>
<component name="numeric-code" source="name" column="Code" context="organization"/>
<qrcodeColumn>1</qrcodeColumn>
</graph></graphs></report></reports>
XML);
    $r = run_in_app($app, <<<'CODE'
$wt = new CamilaWorkTable();
$wt->db = $_CAMILA['db'];
$report = new CamilaReport('it', $wt, __DIR__ . '/var/templates', 'codes');
$report->shouldGenerateToc = $report->shouldGenerateHeader = $report->shouldGenerateFooter = false;
$xml = simplexml_load_file(__DIR__ . '/var/templates/it/codes.xml');
$r = array('codes' => array(CamilaCode::numeric('Alpha', 'organization'), CamilaCode::numeric('Beta', 'organization')),
    'html' => $report->generateHtmlContent($xml->report[0], 0, 'Codes', true));
\PhpOffice\PhpWord\IOFactory::createWriter($report->getPhpWordDocument(), 'Word2007')->save(__DIR__ . '/codes.docx');
$zip = new ZipArchive();
$zip->open(__DIR__ . '/codes.docx');
$r['word'] = $zip->getFromName('word/document.xml');
$xml->report[0]->graphs->graph->component['name'] = 'unknown';
try {
    $report->generateHtmlContent($xml->report[0], 0, 'Codes', true);
    $r['unknown'] = 'no error';
} catch (InvalidArgumentException $e) {
    $r['unknown'] = $e->getMessage();
}
echo "\nRESULT ", json_encode($r), "\n";
CODE);
    foreach (array('html', 'word') as $format) {
        foreach ($r['codes'] as $code) {
            check(str_contains($r[$format], (string) $code), "the $format table has no code $code");
        }
    }
    same(2, substr_count($r['html'], '<img '), 'QR codes: one for each name, none for the empty one');
    check(str_contains($r['unknown'], 'Unknown report component'), "an unknown component: {$r['unknown']}");
});

test('reports: <groups> hides a report or a block from the other groups', function (TestApp $app) {
    if (!is_dir("{$app->dir}/var/templates/it")) {
        mkdir("{$app->dir}/var/templates/it", 0700, true);
    }
    $block = function (string $text, string $groups) {
        return "<report><id>1</id>$groups<query>SELECT '$text' AS 'Name'</query>"
            . '<graphs><graph><id>1</id><type>table</type></graph></graphs></report>';
    };
    file_put_contents("{$app->dir}/var/templates/it/groups.xml",
        '<reports><groups>default, staff</groups>' . $block('open', '') . $block('closed', '<groups></groups>') . '</reports>');
    $r = run_in_app($app, <<<'CODE'
$wt = new CamilaWorkTable();
$wt->db = $_CAMILA['db'];
$r = array();
foreach (array('admin', 'default', 'staff', 'totem', null) as $group) {
    $_CAMILA['adm_user_group'] = $group;
    $report = new CamilaReport('it', $wt, __DIR__ . '/var/templates', 'groups');
    $report->shouldGenerateToc = $report->shouldGenerateHeader = $report->shouldGenerateFooter = false;
    \PhpOffice\PhpWord\IOFactory::createWriter($report->getPhpWordDocument(), 'Word2007')->save(__DIR__ . '/groups.docx');
    $zip = new ZipArchive();
    $zip->open(__DIR__ . '/groups.docx');
    $text = strip_tags($zip->getFromName('word/document.xml'));
    $zip->close();
    $r[$group ?? 'nobody'] = array($report->isForbidden(), str_contains($text, 'open'), str_contains($text, 'closed'));
}
echo "\nRESULT ", json_encode($r), "\n";
CODE);
    // forbidden, shows the open block, shows the administrators' block
    same(array(
        'admin'   => array(false, true, true),
        'default' => array(false, true, false),
        'staff'   => array(false, true, false),
        'totem'   => array(true, false, false),
        'nobody'  => array(true, false, false),
    ), $r, 'who sees what');
});
