<?php
PHP_SAPI === 'cli' || exit;

// The application parameters (CamilaParams) and the template API on top of them.

/* A plugin that declares parameters, and the files an older version left in var/templates.
   Uses run_in_app() of codes.php. */
function params_fixture(TestApp $app, string $sharedPermission = 'userRead="true"'): void
{
    foreach (array('plugins/zzparams/conf', 'plugins/zzparams/tables', 'var/templates/it') as $dir) {
        if (!is_dir("{$app->dir}/$dir")) {
            mkdir("{$app->dir}/$dir", 0700, true);
        }
    }
    file_put_contents("{$app->dir}/plugins/zzparams/conf/params.xml", <<<XML
<params>
  <group id="main">
    <label lang="it">Principali</label>
    <param name="shared" $sharedPermission maxlength="20">
      <label lang="it">Condiviso</label>
      <default>from the plugin</default>
    </param>
    <param name="editable" userRead="true" userWrite="true"><default>e</default></param>
  </group>
  <param name="secret"><default>s</default></param>
  <param name="blind" userWrite="true"><default>b</default></param>
  <param name="number" type="integer" userRead="true" userWrite="true"><default>1</default></param>
  <param name="address" type="url"/>
  <param name="flag" type="boolean"/>
  <param name="model" type="model" prefix="mezzi"/>
  <param name="nodefault"/>
  <param name="picture" type="image"/>
  <param name="bylang"><default>any language</default><default lang="it">in italiano</default></param>
  <param name="blank"><default/></param>
  <obsolete name="gone"/>
</params>
XML);
    file_put_contents("{$app->dir}/var/templates/it/shared.txt", 'from the file');
    file_put_contents("{$app->dir}/var/templates/it/legacy.txt", "Città d'Ambrà");
    file_put_contents("{$app->dir}/var/templates/it/empty.txt", '');
    file_put_contents("{$app->dir}/var/templates/it/gone.txt", 'old key');
    file_put_contents("{$app->dir}/var/templates/it/mezzi_Modulo.xml", '<root/>');
    if (!is_dir("{$app->dir}/var/templates/images/it")) {
        mkdir("{$app->dir}/var/templates/images/it", 0700, true);
    }
    file_put_contents("{$app->dir}/var/templates/images/it/zzpicture.png", 'png');
}

/* The files stay between tests: the database does not. */
function params_clean(TestApp $app): void
{
    remove_tree("{$app->dir}/plugins/zzparams", true);
    foreach (array('shared.txt', 'legacy.txt', 'empty.txt', 'gone.txt', 'mezzi_Modulo.xml') as $file) {
        @unlink("{$app->dir}/var/templates/it/$file");
    }
    @unlink("{$app->dir}/var/templates/images/it/zzpicture.png");
}

function params_values(TestApp $app, string $before = ''): array
{
    return run_in_app($app, $before . ' echo "\nRESULT ", json_encode(CamilaParams::values("it")), "\n";');
}

test('params: the text files are imported once, install and reset', function (TestApp $app) {
    params_fixture($app);
    try {
        $values = params_values($app);
        same('from the file', $values['shared'], 'the value of the file');
        same("Città d'Ambrà", $values['legacy'], 'quotes and accents');
        same('', $values['empty'], 'an empty value');
        check(!isset($values['gone']), 'an obsolete name was imported');

        file_put_contents("{$app->dir}/var/templates/it/legacy.txt", 'changed later');
        file_put_contents("{$app->dir}/var/templates/it/shared.txt", 'changed later');
        same("Città d'Ambrà", params_values($app)['legacy'], 'the files are read again');

        $values = params_values($app, 'CamilaParams::install("zzparams", "it");');
        same('from the file', $values['shared'], 'install changed a value');
        same('e', $values['editable'], 'install did not add a parameter');
        same('', $values['nodefault'], 'a declared parameter without a default');
        same('in italiano', $values['bylang'], 'the default of the language');
        check(!isset($values['gone']), 'an obsolete name was added');

        $values = params_values($app, 'CamilaParams::set("shared", "mine", "it");'
            . 'CamilaParams::set("nodefault", "kept", "it"); CamilaParams::set("blank", "filled", "it");'
            . 'CamilaParams::install("zzparams", "it");');
        same('mine', $values['shared'], 'installing again changed a value');

        $values = params_values($app, 'CamilaParams::reset("zzparams", "it");');
        same('from the plugin', $values['shared'], 'reset did not put the default back');
        same('', $values['blank'], 'reset did not put an empty default back');
        same('kept', $values['nodefault'], 'reset changed a parameter without a default');
        same("Città d'Ambrà", $values['legacy'], 'reset changed a parameter of nobody');

        $r = run_in_app($app, <<<'CODE'
$template = new CamilaTemplate('it');
$template->setParameter('editable', 'through the template class');
echo "\nRESULT ", json_encode($template->getParameters()), "\n";
CODE);
        same('through the template class', $r['editable'], 'CamilaTemplate');
    } finally {
        params_clean($app);
    }
});

test('params: who sees and changes them through the API', function (TestApp $app) {
    params_fixture($app);
    try {
        params_values($app, 'CamilaParams::install("zzparams", "it");');
        $v = $app->visitor();
        $names = fn($token) => array_column($v->api('GET', 'templates', null, $token)->json()['templates'], 'name');

        same(array('editable', 'number', 'shared'), $names(OPERATOR), 'what a user reads');
        check(in_array('secret', $names(ADMIN), true) && in_array('legacy', $names(ADMIN), true),
            'an administrator does not read everything');

        same('not found', $v->api('GET', 'templates/secret', null, OPERATOR)->json()['error'] ?? null, 'hidden');
        same('not found', $v->api('GET', 'templates/blind', null, OPERATOR)->json()['error'] ?? null,
            'userWrite without userRead');
        same('s', $v->api('GET', 'templates/secret', null, ADMIN)->json()['value'], 'administrator');

        $put = fn($name, $value, $token) => $v->api('PUT', "templates/$name", array('value' => $value), $token)->status;
        same(403, $put('shared', 'x', OPERATOR), 'readable only');
        same(404, $put('secret', 'x', OPERATOR), 'hidden');
        same(404, $put('blind', 'x', OPERATOR), 'userWrite without userRead');
        same(404, $put('brandnew', 'x', OPERATOR), 'a user creates no parameter');
        same(200, $put('editable', 'by the operator', OPERATOR), 'writable');
        same(200, $put('brandnew', 'by the administrator', ADMIN), 'a new parameter');
        same('not found', $v->api('GET', 'templates/brandnew', null, OPERATOR)->json()['error'] ?? null,
            'a new parameter is for administrators');

        same(400, $put('bad.name', 'x', ADMIN), 'name');
        same(400, $put('number', 'ten', OPERATOR), 'integer');
        same(200, $put('number', '-12', OPERATOR), 'integer');
        same(400, $put('address', 'javascript:alert(1)', ADMIN), 'url');
        same(200, $put('address', 'https://example.org/a', ADMIN), 'url');
        same(400, $put('flag', 'yes', ADMIN), 'boolean');
        same(200, $put('flag', true, ADMIN), 'boolean');
        same(400, $put('model', 'mezzi_Missing', ADMIN), 'model');
        same(200, $put('model', 'mezzi_Modulo', ADMIN), 'model');
        same(400, $put('shared', str_repeat('à', 21), ADMIN), 'too long');
        same(200, $put('shared', str_repeat('à', 20), ADMIN), 'as long as allowed');
        same(400, $put('shared', array('a'), ADMIN), 'not a text');

        $values = params_values($app);
        same('by the operator', $values['editable'], 'the value was not saved');
        same('s', $values['secret'], 'a refused write changed a value');
        same('1', $values['flag'], 'boolean');

        $records = $v->api('GET', 'records/' . $app->table('camila_params'), null, ADMIN);
        check($records->status >= 400, "the record API reaches the table: {$records->status}");

        // a new version of the plugin changes who may read, not the values
        params_fixture($app, '');
        params_values($app, 'CamilaParams::install("zzparams", "it");');
        same('not found', $v->api('GET', 'templates/shared', null, OPERATOR)->json()['error'] ?? null,
            'the permission was not updated');
        same(str_repeat('à', 20), $v->api('GET', 'templates/shared', null, ADMIN)->json()['value'], 'value');
    } finally {
        params_clean($app);
    }
}, array('quick' => true));

test('params: a default value of a field can name one', function (TestApp $app) {
    params_fixture($app);
    try {
        // as the pages load the framework: camila.php is its whole start
        file_put_contents("{$app->dir}/probe.php", <<<'CODE'
<?php
require '../../vendor/autoload.php';
require_once '../../camila/autoloader.inc.php';
require '../../camila/camila.php';
// the signed-in user a default value can name
$_CAMILA['user'] = $_CAMILA['user_name'] = $_CAMILA['user_surname'] = '';
for ($i = 1; $i <= 15; $i++) {
    $_CAMILA[sprintf('user_attrib_%02d', $i)] = '';
}
$value = camila_parse_default_expression('X ${legacy}', 7);
echo "\nRESULT ", json_encode($value), "\n";
CODE);
        list($exit, $output) = $app->php("{$app->dir}/probe.php");
        check($exit === 0 && preg_match('/^RESULT (.*)$/m', $output, $match) === 1,
            "the script failed:\n" . substr($output, -800));
        $r = json_decode($match[1], true);
        same("X Città d'Ambrà", $r, 'the parameter was not replaced');
    } finally {
        params_clean($app);
    }
});

test('params: a print model gets the values of the table, as text of its XML', function (TestApp $app) {
    params_fixture($app);
    try {
        // ${param:...} in text, attribute and a repeated block, and the include of older models
        file_put_contents("{$app->dir}/var/templates/it/model.xml",
            '<?xml version="1.0" encoding="iso-8859-1"?>' . "\n"
            . '<a image="${param:editable}" none="${param:missing}"><b>${param:legacy}</b>'
            . '<b><!-- $Include var/templates/it/legacy.txt --></b><b><!-- $Include var/templates/it/editable.txt --></b>'
            . '<!-- $BeginBlock row --><c>${PARAM:editable} ${row}</c><!-- $EndBlock row --></a>');
        $r = run_in_app($app, <<<'CODE'
CamilaParams::install('zzparams', 'it');
CamilaParams::set('legacy', "Città d'Ambrà", 'it');
CamilaParams::set('editable', 'A & <B> "C"', 'it');
require_once '../../camila/export/print_template.class.inc.php';
$template = new CamilaPrintTemplate();
$template->readTemplateFromFile(__DIR__ . '/var/templates/it/model.xml');
$template->setParameters('it');
foreach (array('one', 'two') as $row) {
    $template->setVariable('row', $row, true);
    $template->addBlock('row');
}
$output = '';
$template->generateOutputToString($output);
// the parser gives UTF-8, whatever the model is written in
$xml = simplexml_load_string($output);
echo "\nRESULT ", json_encode($xml === false ? 'not well formed' : array((string) $xml['image'], (string) $xml['none'],
    array_map('strval', iterator_to_array($xml->b, false)), array_map('strval', iterator_to_array($xml->c, false)))), "\n";
CODE);
        $special = 'A & <B> "C"';
        same(array($special, '', array("Città d'Ambrà", "Città d'Ambrà", $special), array("$special one", "$special two")),
            $r, 'the values in the model');
    } finally {
        @unlink("{$app->dir}/var/templates/it/model.xml");
        params_clean($app);
    }
});

test('params: /params gives a form what it needs and saves what it may', function (TestApp $app) {
    params_fixture($app);
    try {
        params_values($app, 'CamilaParams::install("zzparams", "it");');
        $v = $app->visitor();
        $list = function ($token, $query = 'params?plugin=zzparams') use ($v) {
            $response = $v->api('GET', $query, null, $token);
            same(200, $response->status, $response->body);
            return array_column($response->json()['params'], null, 'name');
        };

        $admin = $list(ADMIN);
        $declared = array('shared', 'editable', 'secret', 'blind', 'number', 'address', 'flag', 'model', 'nodefault', 'picture', 'bylang',
            'blank');
        same($declared, array_slice(array_keys($admin), 0, count($declared)), 'the order of the plugin');
        check(array_key_exists('legacy', $admin) && $admin['legacy']['plugin'] === null, 'a parameter of no plugin');
        check(!isset($admin['gone']), 'an obsolete name is listed');
        same('zzparams', $admin['shared']['plugin'], 'the plugin');
        same('Condiviso', $admin['shared']['label'], 'the label');
        same(20, $admin['shared']['maxlength'], 'the length');
        same('editable', $admin['editable']['label'], 'a parameter without a label');
        $main = array('id' => 'main', 'label' => 'Principali');
        same(array($main, $main, null, null), array($admin['shared']['group'], $admin['editable']['group'],
            $admin['secret']['group'], $admin['legacy']['group']), 'the groups');
        same('integer', $admin['number']['type'], 'the type');
        same(array('mezzi_Modulo'), $admin['model']['options'], 'the print models');
        check(in_array('zzpicture.png', $admin['picture']['options'], true), 'the images');
        check(!isset($admin['shared']['options']), 'options of a text');
        same(true, $admin['secret']['writable'], 'writable by an administrator');

        $user = $list(OPERATOR);
        same(array('shared', 'editable', 'number'), array_keys($user), 'what a user reads');
        same(array(false, true), array($user['shared']['writable'], $user['editable']['writable']), 'writable');
        check(!isset($list(ADMIN, 'params?plugin=nobody')['shared']), 'the parameters of another plugin');
        same(array('shared', 'editable', 'number'), array_keys($list(OPERATOR, 'params')), 'without a plugin');

        same('e', $v->api('GET', 'params/editable', null, OPERATOR)->json()['value'], 'one parameter');
        same(404, $v->api('GET', 'params/secret', null, OPERATOR)->status, 'hidden');
        same(404, $v->api('GET', 'params/missing', null, ADMIN)->status, 'missing');
        same(400, $v->api('GET', 'params?context=_system', null, ADMIN)->status, "the framework's own context");
        same(400, $v->api('GET', 'params?lang=../x', null, ADMIN)->status, 'lang');

        $put = fn($name, $value, $token) => $v->api('PUT', "params/$name", array('value' => $value), $token);
        same(403, $put('shared', 'x', OPERATOR)->status, 'readable only');
        same(404, $put('secret', 'x', OPERATOR)->status, 'hidden');
        $refused = $put('number', 'ten', OPERATOR);
        same(400, $refused->status, 'integer');
        check(!empty($refused->json()['message']), 'no reason');
        same(200, $put('picture', 'zzpicture.png', ADMIN)->status, 'image');
        same(400, $put('picture', 'zzother.png', ADMIN)->status, 'no such image');
        same(200, $put('editable', 'from the page', OPERATOR)->status, 'writable');
        same('from the page', $v->api('GET', 'templates/editable', null, OPERATOR)->json()['value'], 'the older route');
    } finally {
        params_clean($app);
    }
}, array('quick' => true));
