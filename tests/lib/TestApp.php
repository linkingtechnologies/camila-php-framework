<?php
// A throw-away application under app/apptest<random>/, with its own database
// (SQLite, GrugletDB or MySQL) and a few PHP built-in servers in front of it.

class TestApp
{
    const PASSWORD = 'Test-only-password-1';

    public $root;       // framework folder
    public $name;       // apptest<random>
    public $dir;        // application folder
    public $flags = array();   // switches of the current test
    public $plugins;    // name => source folder of the plugins installed, in order
    private $servers = array();   // port => process
    public $database;   // sqlite, grugletdb or mysql
    private $mysql = array();   // connection settings, from the DSN

    public function __construct(string $root, int $servers, array $plugins = array(),
        string $database = 'sqlite', string $dsn = '')
    {
        $this->database = $database;
        if ($database === 'mysql') {
            $this->mysql = parse_url($dsn) + array('dsn' => $dsn);
        }
        $this->root = $root;
        $this->plugins = $plugins;
        $this->name = 'apptest' . bin2hex(random_bytes(3));
        $this->dir = "$root/app/{$this->name}";
        $this->build();
        for ($i = 0; $i < $servers; $i++) {
            $this->startServer();
        }
    }

    private function build(): void
    {
        foreach (array('lang', 'plugins', 'defs/xls/it', 'var/db', 'var/files', 'var/log', 'var/tmp',
            'var/worktables', 'var/templates', 'var/plugins', 'var/counters', 'var/systmp') as $d) {
            mkdir("{$this->dir}/$d", 0700, true);
        }
        $fixture = "{$this->root}/tests/fixture";
        copy("$fixture/config.php", "{$this->dir}/var/config.php");
        copy("$fixture/1270014001.inc.php", "{$this->dir}/var/1270014001.inc.php");
        copy("$fixture/01_Rubrica.xlsx", "{$this->dir}/defs/xls/it/01_Rubrica.xlsx");
        file_put_contents("{$this->dir}/lang/it.lang.php", "<?php\n");
        file_put_contents("{$this->dir}/var/database.php", $this->databaseConfig());

        // the same entry files an application template has
        foreach (array('index' => 'index', 'cf_login' => 'cf_login', 'cf_logout' => 'cf_logout',
            'cf_docs' => 'cf_docs', 'cf_admin' => 'cf_admin', 'cf_app' => 'cf_app') as $file => $view) {
            file_put_contents("{$this->dir}/$file.php", "<?php\nrequire '../../camila/header.php';\n"
                . "require '../../camila/views/$view.inc.php';\nrequire '../../camila/footer.php';\n");
        }
        file_put_contents("{$this->dir}/cf_worktable1.php", "<?php\nrequire '../../camila/header.php';\n"
            . "require CAMILA_WORKTABLES_DIR . '/' . CAMILA_TABLE_WORKP . substr(\$_SERVER['PHP_SELF'], 12, -4) . '.inc.php';\n"
            . "require '../../camila/footer.php';\n");
        foreach (array('cf_api', 'cf_api_controller') as $file) {
            file_put_contents("{$this->dir}/$file.php", "<?php\nrequire_once '../../camila/api/cf_api_controller.inc.php';\n");
        }

        foreach ($this->plugins as $name => $source) {
            copy_tree($source, "{$this->dir}/plugins/$name", array('.git', '.github', 'tests'));
        }
        if ($this->plugins) {
            mkdir("{$this->dir}/var/templates/images/it", 0700, true);
            mkdir("{$this->dir}/var/templates/it", 0700, true);
        }

        list($code, $output) = $this->php("{$this->root}/tests/setup.php",
            array_merge(array('defs', self::PASSWORD), array_keys($this->plugins)));
        if ($code !== 0 || !str_contains($output, 'setup done')) {
            throw new RuntimeException("The test application could not be created:\n$output");
        }
        // one page for each sheet, as the application templates have
        foreach ($this->sql('SELECT id FROM ' . $this->table('camila_worktables') . ' WHERE id > 1') as $row) {
            copy("{$this->dir}/cf_worktable1.php", "{$this->dir}/cf_worktable{$row['id']}.php");
        }
        $this->snapshot();
        // the pages of the sheets are generated files: a reconfiguration rewrites them
        copy_tree("{$this->dir}/var/worktables", "{$this->dir}/var/db/pristine-worktables");
    }

    /* Runs a PHP script from inside the application folder: array(exit code, output).
       The script loads the framework with tests/lib/bootstrap.php. */
    public function php(string $script, array $args = array()): array
    {
        return run_command(array_merge(array(PHP_BINARY, $script), $args), $this->dir);
    }

    private function startServer(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $log = "{$this->dir}/var/log/server-$port.log";
        $process = proc_open(
            array(PHP_BINARY, '-d', 'opcache.enable=0',
                '-d', "session.save_path={$this->dir}/var/systmp",
                '-d', "sys_temp_dir={$this->dir}/var/systmp",
                '-S', "127.0.0.1:$port", '-t', $this->root),
            array(0 => array('pipe', 'r'), 1 => array('file', $log, 'a'), 2 => array('file', $log, 'a')),
            $pipes,
            $this->root
        );
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
            if ($socket) {
                fclose($socket);
                $this->servers[$port] = $process;
                return;
            }
            usleep(50000);
        }
        throw new RuntimeException("The test server did not start on port $port");
    }

    public function url(string $path, int $server = 0): string
    {
        $ports = array_keys($this->servers);
        return 'http://127.0.0.1:' . $ports[$server % count($ports)] . "/app/{$this->name}/$path";
    }

    public function dbFile(): string
    {
        return "{$this->dir}/var/db/camila.db";
    }

    /* var/database.php of the application: $dsn, and what the driver needs. */
    private function databaseConfig(): string
    {
        if ($this->database === 'mysql') {
            return "<?php\n\$dsn = " . var_export($this->mysql['dsn'], true) . ";\n";
        }
        if ($this->database === 'grugletdb') {
            // as the packages do: PDO cannot open GrugletDB, so the API goes through ADOdb
            return <<<'PHP'
<?php
require_once __DIR__ . '/../../../vendor/adodb/adodb-php/adodb.inc.php';
require_once __DIR__ . '/../../../vendor/linkingtechnologies/grugletdb/drivers/adodb/register.php';
$dsn = 'grugletdb://' . str_replace('+', '%20', urlencode(__DIR__ . '/db/grugletdb'));
defined('CAMILA_API_DB_ADODB') || define('CAMILA_API_DB_ADODB', true);

PHP;
        }
        return "<?php\n\$dsn = 'sqlite3://' . str_replace('+', '%20', urlencode(__DIR__ . '/db/camila.db'));\n";
    }

    /* Keeps the database as it is now, for reset(). */
    private function snapshot(): void
    {
        if ($this->database === 'sqlite') {
            copy($this->dbFile(), "{$this->dir}/var/db/pristine.db");
        } elseif ($this->database === 'grugletdb') {
            copy_tree("{$this->dir}/var/db/grugletdb", "{$this->dir}/var/db/pristine-grugletdb");
        } else {
            foreach ($this->tables() as $table) {
                $this->sql("CREATE TABLE `keep_$table` LIKE `$table`");
                $this->sql("INSERT INTO `keep_$table` SELECT * FROM `$table`");
            }
        }
    }

    private function restore(): void
    {
        if ($this->database === 'sqlite') {
            copy("{$this->dir}/var/db/pristine.db", $this->dbFile());
        } elseif ($this->database === 'grugletdb') {
            remove_tree("{$this->dir}/var/db/grugletdb", true);
            copy_tree("{$this->dir}/var/db/pristine-grugletdb", "{$this->dir}/var/db/grugletdb");
        } else {
            foreach ($this->tables() as $table) {
                $this->sql("DROP TABLE `$table`");
            }
            foreach ($this->tables('keep_') as $kept) {
                $table = substr($kept, strlen('keep_'));
                $this->sql("CREATE TABLE `$table` LIKE `$kept`");
                $this->sql("INSERT INTO `$table` SELECT * FROM `$kept`");
            }
        }
    }

    /* Names of the tables of the database. On MySQL, which other applications may
       share, only those of this one, after $before. */
    public function tables(string $before = ''): array
    {
        if ($this->database === 'sqlite') {
            return array_column($this->sql("SELECT name FROM sqlite_master WHERE type='table'"), 'name');
        }
        if ($this->database === 'grugletdb') {
            return array_values($this->gruglet()->MetaTables('TABLES'));
        }
        $like = str_replace('_', '\\_', $before . $this->name . '_') . '%';
        return array_map('current', $this->sql("SHOW TABLES LIKE '$like'"));
    }

    /* Names of the columns of a table, in their order. */
    public function columns(string $table): array
    {
        if ($this->database === 'sqlite') {
            return array_column($this->sql("PRAGMA table_info($table)"), 'name');
        }
        if ($this->database === 'grugletdb') {
            return array_values($this->gruglet()->MetaColumnNames($table, true));
        }
        return array_column($this->sql("SHOW COLUMNS FROM `$table`"), 'Field');
    }

    /* Names of the indexes of a table. */
    public function indexes(string $table): array
    {
        if ($this->database === 'sqlite') {
            return array_column($this->sql(
                "SELECT name FROM sqlite_master WHERE type='index' AND tbl_name='$table'"), 'name');
        }
        if ($this->database === 'grugletdb') {
            return array_keys((array) $this->gruglet()->MetaIndexes($table));
        }
        return array_values(array_unique(array_column($this->sql("SHOW INDEX FROM `$table`"), 'Key_name')));
    }

    /* A connection of the runner's own to the GrugletDB of the application. */
    private function gruglet()
    {
        require_once "{$this->root}/vendor/autoload.php";
        require_once "{$this->root}/vendor/linkingtechnologies/grugletdb/drivers/adodb/register.php";
        $db = ADONewConnection('grugletdb');
        if (!$db->Connect("{$this->dir}/var/db/grugletdb")) {
            throw new RuntimeException('GrugletDB: ' . $db->ErrorMsg());
        }
        $db->SetFetchMode(ADODB_FETCH_ASSOC);
        return $db;
    }

    public function table(string $suffix): string
    {
        return "{$this->name}_$suffix";
    }

    /* Back to the state right after setup, with the given switches on. */
    public function reset(array $flags = array()): void
    {
        $this->restore();
        remove_tree("{$this->dir}/var/worktables", true);
        copy_tree("{$this->dir}/var/db/pristine-worktables", "{$this->dir}/var/worktables");
        $this->flags = $flags;
        $php = "<?php\n";
        foreach ($flags as $constant) {
            $php .= "define('$constant', true);\n";
        }
        file_put_contents("{$this->dir}/var/flags.php", $php);
        @unlink("{$this->dir}/var/log/php-errors.log");
        // the API keeps the table structure in a cache there
        remove_tree("{$this->dir}/var/systmp", false);
    }

    /* What PHP complained about in the application since the last reset: warnings,
       notices and deprecations too. */
    public function phpErrors(): array
    {
        $file = "{$this->dir}/var/log/php-errors.log";
        preg_match_all('/^\[[^\]]+\] (PHP .*?)\r?$/m', is_file($file) ? file_get_contents($file) : '', $found);
        return array_values(array_unique($found[1]));
    }

    /* Runs SQL directly on the database: rows as arrays. */
    public function sql(string $query): array
    {
        if ($this->database === 'grugletdb') {
            $db = $this->gruglet();
            $result = $db->Execute($query);
            if ($result === false) {
                throw new RuntimeException($db->ErrorMsg() . ": $query");
            }
            $rows = $result->GetAll();
            $db->Close();
            return $rows;
        }
        if ($this->database === 'mysql') {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $db = mysqli_init();
            // numbers as numbers, as SQLite gives them
            $db->options(MYSQLI_OPT_INT_AND_FLOAT_NATIVE, true);
            $db->real_connect($this->mysql['host'], urldecode($this->mysql['user'] ?? ''),
                urldecode($this->mysql['pass'] ?? ''), ltrim($this->mysql['path'], '/'), $this->mysql['port'] ?? 3306);
            $db->set_charset('utf8mb4');
            $result = $db->query($query);
            $rows = $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : array();
            $db->close();
            return $rows;
        }
        $db = new SQLite3($this->dbFile());
        $db->busyTimeout(5000);
        $db->enableExceptions(true);
        $result = $db->query($query);
        $rows = array();
        while ($result->numColumns() > 0 && ($row = $result->fetchArray(SQLITE3_ASSOC))) {
            $rows[] = $row;
        }
        $db->close();
        return $rows;
    }

    public function value(string $query)
    {
        $rows = $this->sql($query);
        return $rows ? reset($rows[0]) : null;
    }

    /* A visitor: keeps its cookies between requests. */
    public function visitor(): TestVisitor
    {
        return new TestVisitor($this);
    }

    public function login(string $user, string $password = self::PASSWORD): TestVisitor
    {
        $visitor = $this->visitor();
        $visitor->post('cf_login.php', array('username' => $user, 'pwd' => $password,
            'submit' => 'Login', 'camila_pwloginbox' => 'yes', 'lang' => 'it'));
        return $visitor;
    }

    /* Sends the API requests at the same time, spread over the servers.
       Each request: array(method, path, body). Returns array(status, body) pairs. */
    public function parallel(array $requests, string $token): array
    {
        $multi = curl_multi_init();
        $handles = array();
        foreach (array_values($requests) as $i => $request) {
            list($method, $path, $body) = $request;
            $handle = curl_init($this->url("cf_api.php/$path", $i));
            curl_setopt_array($handle, array(
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_POSTFIELDS => json_encode($body),
                CURLOPT_HTTPHEADER => array('X-API-Key: ' . $token, 'Content-Type: application/json'),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 60,
            ));
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
        }
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.1);
        } while ($running);

        $answers = array();
        foreach ($handles as $handle) {
            $answers[] = array(curl_getinfo($handle, CURLINFO_HTTP_CODE), (string) curl_multi_getcontent($handle));
            curl_multi_remove_handle($multi, $handle);
        }
        return $answers;
    }

    public function destroy(bool $keep): void
    {
        foreach ($this->servers as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        $this->servers = array();
        if (!$keep) {
            if ($this->database === 'mysql') {
                foreach (array_merge($this->tables(), $this->tables('keep_')) as $table) {
                    $this->sql("DROP TABLE `$table`");
                }
            }
            remove_tree($this->dir, true);
        }
    }
}

class TestResponse
{
    public $status;
    public $body;
    public $headers;

    public function __construct(int $status, string $body, string $headers)
    {
        $this->status = $status;
        $this->body = $body;
        $this->headers = $headers;
    }

    public function json()
    {
        return json_decode($this->body, true);
    }

    /* The page asks for a password, so nobody is logged in. */
    public function isLoginForm(): bool
    {
        return (bool) preg_match('/name=["\']pwd["\']/', $this->body);
    }
}

class TestVisitor
{
    private $app;
    private $handle;
    public $server = 0;     // which of the application's servers (ports) is asked

    public function __construct(TestApp $app)
    {
        $this->app = $app;
        $this->handle = curl_init();
        curl_setopt($this->handle, CURLOPT_COOKIEFILE, '');
    }

    public function request(string $method, string $path, $body = null, array $headers = array()): TestResponse
    {
        if ($this->crossSite) {
            $this->filterCookies();
        }
        curl_setopt_array($this->handle, array(
            CURLOPT_URL => $this->app->url($path, $this->server),
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 60,
        ));
        curl_setopt($this->handle, CURLOPT_POSTFIELDS, $body === null ? '' : $body);
        $raw = curl_exec($this->handle);
        if ($raw === false) {
            throw new RuntimeException("$method $path: " . curl_error($this->handle));
        }
        $size = curl_getinfo($this->handle, CURLINFO_HEADER_SIZE);
        $response = new TestResponse(curl_getinfo($this->handle, CURLINFO_HTTP_CODE),
            substr($raw, $size), substr($raw, 0, $size));
        if (preg_match('/<b>(Fatal error|Parse error)<\/b>/', $response->body)) {
            throw new RuntimeException("$method $path: PHP error\n" . trim(strip_tags(substr($response->body, 0, 600))));
        }
        return $response;
    }

    private $strict = array();  // SameSite=Strict cookies set aside
    private $crossSite = false;

    /* false: the requests that follow are like those a browser makes when the
       link is on another site, without the cookies named "..._strict". */
    public function keepStrictCookies(bool $send): void
    {
        $this->crossSite = !$send;
        $this->filterCookies($send ? $this->strict : array());
    }

    private function filterCookies(array $add = array()): void
    {
        $all = curl_getinfo($this->handle, CURLINFO_COOKIELIST);
        if ($this->crossSite) {
            // an answer can set the cookie again: the browser keeps it, and still does not send it
            $this->strict = preg_grep('/_strict\t/', $all) ?: $this->strict;
            $all = array_diff($all, $this->strict);
        }
        $all = array_merge($all, $add);
        curl_setopt($this->handle, CURLOPT_COOKIELIST, 'ALL');
        foreach ($all as $cookie) {
            curl_setopt($this->handle, CURLOPT_COOKIELIST, $cookie);
        }
    }

    public function get(string $path): TestResponse
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $fields): TestResponse
    {
        return $this->request('POST', $path, http_build_query($fields));
    }

    /* An API call. With a token it is a script, without it the browser session. */
    public function api(string $method, string $path, $body = null, ?string $token = null): TestResponse
    {
        $headers = array('Content-Type: application/json',
            $token !== null ? "X-API-Key: $token" : 'Authorization: Basic eDp4');
        return $this->request($method, "cf_api.php/$path", $body === null ? null : json_encode($body), $headers);
    }
}

/* array(exit code, stdout and stderr) */
function run_command(array $command, ?string $cwd = null): array
{
    $out = tempnam(sys_get_temp_dir(), 'cmd');
    $process = proc_open($command, array(1 => array('file', $out, 'w'), 2 => array('file', $out, 'a')), $pipes, $cwd);
    $code = proc_close($process);
    $text = (string) file_get_contents($out);
    unlink($out);
    return array($code, $text);
}

function copy_tree(string $from, string $to, array $skip = array()): void
{
    mkdir($to, 0700, true);
    foreach (array_diff(scandir($from), array('.', '..'), $skip) as $name) {
        if (is_dir("$from/$name")) {
            copy_tree("$from/$name", "$to/$name", $skip);
        } else {
            copy("$from/$name", "$to/$name");
        }
    }
}

function remove_tree(string $dir, bool $removeRoot): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    if ($removeRoot) {
        @rmdir($dir);
    }
}
