<?php
/**
 * Camila PHP Framework
 *
 * Application parameters: the table <prefix>camila_params.
 * See camila/specs/parameters/design.md.
 *
 * The methods read and write whatever the user: whoever shows or receives values
 * asks canRead() and canWrite() first.
 *
 * @license GPL-2.0-or-later
 */

class CamilaParams
{
    private const TABLE = 'camila_params';

    /** The context of the parameters of the application: the old text files. */
    public const APP = 'app';

    /* The row that says the text files of older versions have been imported. */
    private const SYSTEM = '_system';
    private const IMPORTED = 'imported';

    private const COLUMNS = array('context', 'name', 'lang', 'value', 'type', 'user_read', 'user_write');

    private static $db = null;
    private static bool $tableChecked = false;
    /** @var array|null context => name => lang => row */
    private static ?array $rows = null;
    private static ?array $definitions = null;

    /** For the scripts that open their own connection. */
    public static function useDatabase($db): void
    {
        self::$db = $db;
        self::$tableChecked = false;
        self::$rows = null;
    }

    /* Reading */

    /** name => value of a context, in a language, sorted by name. */
    public static function values(string $lang, string $context = self::APP): array
    {
        return array_map(fn($row) => $row['value'], self::all($lang, $context));
    }

    /** name => row (value, type, lang, user_read, user_write) of a context, in a language. */
    public static function all(string $lang, string $context = self::APP): array
    {
        $found = array();
        foreach (self::rows()[$context] ?? array() as $name => $byLang) {
            $row = $byLang[$lang] ?? $byLang[''] ?? null;
            if ($row !== null) {
                $found[$name] = $row;
            }
        }
        ksort($found, SORT_STRING);
        return $found;
    }

    public static function get(string $name, string $lang, string $context = self::APP): ?array
    {
        $byLang = self::rows()[$context][$name] ?? array();
        return $byLang[$lang] ?? $byLang[''] ?? null;
    }

    public static function canRead(array $row, bool $isAdmin): bool
    {
        return $isAdmin || $row['user_read'];
    }

    public static function canWrite(array $row, bool $isAdmin): bool
    {
        return $isAdmin || ($row['user_read'] && $row['user_write']);
    }

    /**
     * The parameters a user may see, as the API and the generic page show them: name,
     * plugin, group, label, type, value, writable and, where they apply, maxlength and
     * options.
     *
     * With a plugin: the ones it declares, in its order, and for an administrator also
     * the ones nothing declares, last. Without: the declared ones, then the others.
     */
    public static function describe(string $lang, string $labelLang, bool $isAdmin, ?string $plugin = null, string $context = self::APP): array
    {
        $read = self::readDefinitions();
        $rows = self::all($lang, $context);
        $declaring = $plugin === null ? $read['plugins'] : array($read['plugins'][$plugin] ?? array());

        $entries = array(); // name => definition, or null, in the order of the form
        foreach ($declaring as $declared) {
            foreach ($declared as $definition) {
                if ($definition['context'] === $context) {
                    $entries[$definition['name']] ??= $definition;
                }
            }
        }
        if ($plugin === null || $isAdmin) {
            foreach (array_keys($rows) as $name) {
                if (self::definition((string) $name, $context) === null && !isset($read['obsolete'][$name])) {
                    $entries[$name] = null;
                }
            }
        }

        $list = array();
        foreach ($entries as $name => $definition) {
            $name = (string) $name;
            // without a row: declared by a plugin that has not been installed again yet
            $row = $rows[$name] ?? ($isAdmin ? array('value' => '') + self::columns($definition) : null);
            if ($row === null || !self::canRead($row, $isAdmin)) {
                continue;
            }
            $item = array(
                'name' => $name,
                'plugin' => $definition['plugin'] ?? null,
                'group' => empty($definition['group']) ? null : array(
                    'id' => $definition['group'],
                    'label' => self::label($definition['groupLabels'], array($labelLang, $lang, 'en')) ?? $definition['group'],
                ),
                'label' => self::label($definition['labels'] ?? array(), array($labelLang, $lang, 'en')) ?? $name,
                'type' => $row['type'],
                'value' => $row['value'],
                'writable' => (bool) self::canWrite($row, $isAdmin),
            );
            if (!empty($definition['maxlength'])) {
                $item['maxlength'] = $definition['maxlength'];
            }
            if ($row['type'] === 'image') {
                $item['options'] = self::images($lang);
            } elseif ($row['type'] === 'model') {
                $item['options'] = self::models((string) ($definition['prefix'] ?? ''), $lang);
            }
            $list[] = $item;
        }
        return $list;
    }

    /* Writing */

    /** Changes a value. A parameter that does not exist yet is for administrators only. */
    public static function set(string $name, string $value, string $lang, string $context = self::APP): bool
    {
        $row = self::get($name, $lang, $context);
        if ($row !== null) {
            return self::update($context, $name, $row['lang'], array('value' => $value));
        }
        $definition = self::definition($name, $context);
        return self::insert($context, $name, !empty($definition['localized']) ? $lang : '', $value, $definition);
    }

    /** null if the value suits the type of the parameter, else why it does not. */
    public static function check(string $name, string $value, string $lang, string $context = self::APP): ?string
    {
        $row = self::get($name, $lang, $context);
        $definition = self::definition($name, $context) ?? array();
        $type = $row['type'] ?? $definition['type'] ?? 'text';

        if (!empty($definition['maxlength'])) {
            $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
            if ($length > $definition['maxlength']) {
                return "the value is longer than {$definition['maxlength']} characters";
            }
        }
        switch ($type) {
            case 'integer':
                return preg_match('/^-?\d+\z/', $value) ? null : 'the value is not a whole number';
            case 'boolean':
                return $value === '0' || $value === '1' ? null : 'the value is neither 0 nor 1';
            case 'url':
                return $value === '' || (preg_match('~^https?://~i', $value) && filter_var($value, FILTER_VALIDATE_URL))
                    ? null : 'the value is not an http or https address';
            case 'image':
                return $value === '' || (self::isFileName($value) && is_file(CAMILA_TMPL_DIR . "/images/$lang/$value"))
                    ? null : 'there is no such image';
            case 'model':
                return $value === '' || in_array($value, self::models((string) ($definition['prefix'] ?? ''), $lang), true)
                    ? null : 'there is no such print model';
        }
        return null;
    }

    /** The print models "<prefix>_*.xml" of the application and of its plugins, without ".xml". */
    public static function models(string $prefix, string $lang): array
    {
        $dirs = array_merge(array(CAMILA_TMPL_DIR . "/$lang"),
            array_map(fn($dir) => "$dir/templates/$lang", self::pluginDirs()));
        $models = array();
        foreach ($dirs as $dir) {
            foreach (is_dir($dir) ? scandir($dir) : array() as $file) {
                if (str_ends_with($file, '.xml') && ($prefix === '' || str_starts_with($file, $prefix . '_'))) {
                    $models[substr($file, 0, -4)] = true;
                }
            }
        }
        $models = array_map('strval', array_keys($models));
        sort($models, SORT_STRING);
        return $models;
    }

    /** The files an image parameter may name. */
    public static function images(string $lang): array
    {
        $dir = CAMILA_TMPL_DIR . "/images/$lang";
        $images = array();
        foreach (is_dir($dir) ? scandir($dir) : array() as $file) {
            if ($file[0] !== '.' && is_file("$dir/$file")) {
                $images[] = (string) $file;
            }
        }
        sort($images, SORT_STRING);
        return $images;
    }

    /* Plugins */

    /**
     * Adds the parameters a plugin declares, with their default values, and applies
     * the types and permissions it declares. Values already there are never changed.
     */
    public static function install(string $pluginId, string $lang): void
    {
        self::apply($pluginId, $lang, false);
    }

    /** Puts the default values of a plugin back. */
    public static function reset(string $pluginId, string $lang): void
    {
        self::apply($pluginId, $lang, true);
    }

    /**
     * What conf/params.xml of the plugins declares, in the order of the files:
     * "context.name" => context, name, type, userRead, userWrite, localized,
     * maxlength, prefix, labels (lang => text), defaults (lang => value, '' for any
     * language), group, groupLabels, plugin.
     */
    public static function definitions(): array
    {
        return self::readDefinitions()['params'];
    }

    public static function definition(string $name, string $context = self::APP): ?array
    {
        return self::definitions()["$context.$name"] ?? null;
    }

    private static function apply(string $pluginId, string $lang, bool $overwrite): void
    {
        self::rows();
        foreach (self::readDefinitions()['plugins'][$pluginId] ?? array() as $definition) {
            $context = $definition['context'];
            $name = $definition['name'];
            $default = $definition['defaults'][$lang] ?? $definition['defaults'][''] ?? null;
            $row = self::get($name, $lang, $context);
            $rowLang = $definition['localized'] ? $lang : '';
            if ($row === null || ($definition['localized'] && $row['lang'] !== $lang)) {
                self::insert($context, $name, $rowLang, (string) $default, $definition);
                continue;
            }
            if ($overwrite && $default !== null) {
                self::update($context, $name, $row['lang'], array('value' => $default));
            }
            foreach (array_keys(self::rows()[$context][$name]) as $each) {
                self::update($context, $name, (string) $each, self::columns($definition));
            }
        }
    }

    /* Imports the files "var/templates/<lang>/<name>.txt" older versions wrote. */
    private static function import(): void
    {
        global $_CAMILA;
        $main = defined('CAMILA_DEFAULT_LANG') ? CAMILA_DEFAULT_LANG : ($_CAMILA['lang'] ?? 'it');
        $langs = array($main);
        foreach (is_dir(CAMILA_TMPL_DIR) ? scandir(CAMILA_TMPL_DIR) : array() as $dir) {
            if ($dir !== $main && preg_match('/^[a-z]{2}\z/', $dir) && is_dir(CAMILA_TMPL_DIR . "/$dir")) {
                $langs[] = $dir;
            }
        }
        $obsolete = self::readDefinitions()['obsolete'];
        $complete = true;
        foreach ($langs as $lang) {
            foreach (self::textFiles(CAMILA_TMPL_DIR . "/$lang") as $name => $value) {
                $name = (string) $name;
                if (isset($obsolete[$name])) {
                    continue;
                }
                $definition = self::definition($name);
                $rowLang = !empty($definition['localized']) ? $lang : '';
                $existing = self::$rows[self::APP][$name][$rowLang] ?? null;
                if ($existing === null) {
                    $complete = self::insert(self::APP, $name, $rowLang, $value, $definition) && $complete;
                    self::load();
                } elseif ($existing['value'] !== $value && $lang !== $main) {
                    error_log("Camila parameters: $lang/$name.txt differs from the value of '$main' and was not imported");
                }
            }
        }
        // left out after a failure, so that a later request tries again
        if ($complete) {
            self::insert(self::SYSTEM, self::IMPORTED, '', '1', null);
        }
    }

    /* Storage */

    private static function db()
    {
        global $_CAMILA;
        return self::$db ?? $_CAMILA['db'] ?? null;
    }

    private static function table(): string
    {
        return CAMILA_APPLICATION_PREFIX . self::TABLE;
    }

    /** Creates the table on first use (never drops). */
    private static function ensureTable(): bool
    {
        if (self::$tableChecked) {
            return true;
        }
        $db = self::db();
        if (!$db) {
            return false;
        }
        $has = fn() => in_array(strtolower(self::table()), array_map('strtolower', (array) $db->MetaTables('TABLES')), true);
        if (!$has()) {
            require_once(__DIR__ . '/db/schema.inc.php');
            create_table(rtrim(CAMILA_TABLES_DIR, '/\\') . '/' . self::TABLE . '.xml', CAMILA_APPLICATION_PREFIX, $db, false);
            if (!$has()) {
                return false;
            }
        }
        self::$tableChecked = true;
        return true;
    }

    /* The whole table, read once in a request. */
    private static function rows(): array
    {
        if (self::$rows === null) {
            if (!self::ensureTable()) {
                error_log('Camila parameters: the table ' . self::table() . ' cannot be created');
                return array();
            }
            self::load();
            if (!isset(self::$rows[self::SYSTEM][self::IMPORTED])) {
                self::import();
                self::load();
            }
        }
        return self::$rows;
    }

    private static function load(): void
    {
        $db = self::db();
        $mode = $db->SetFetchMode(ADODB_FETCH_NUM);
        $rs = $db->Execute('SELECT ' . implode(', ', self::COLUMNS) . ' FROM ' . self::table());
        $db->SetFetchMode($mode);
        self::$rows = array();
        while ($rs && !$rs->EOF) {
            $row = array_combine(self::COLUMNS, array_slice(array_values($rs->fields), 0, count(self::COLUMNS)));
            $row['lang'] = (string) $row['lang'];
            $row['value'] = (string) $row['value'];
            $row['type'] = (string) $row['type'] !== '' ? (string) $row['type'] : 'text';
            $row['user_read'] = (int) $row['user_read'] === 1;
            $row['user_write'] = (int) $row['user_write'] === 1;
            self::$rows[$row['context']][$row['name']][$row['lang']] = $row;
            $rs->MoveNext();
        }
    }

    /* Type and permissions of a definition, as columns. */
    private static function columns(?array $definition): array
    {
        return array(
            'type' => $definition['type'] ?? 'text',
            'user_read' => !empty($definition['userRead']) ? 1 : 0,
            'user_write' => !empty($definition['userWrite']) ? 1 : 0,
        );
    }

    /* true also when another request has added the same parameter first. */
    private static function insert(string $context, string $name, string $lang, string $value, ?array $definition): bool
    {
        $record = array('context' => $context, 'name' => $name, 'lang' => $lang, 'value' => $value)
            + self::columns($definition) + self::stamp();
        $done = self::execute('INSERT INTO ' . self::table() . ' (' . implode(', ', array_keys($record)) . ') VALUES ('
            . implode(', ', array_fill(0, count($record), '?')) . ')', array_values($record));
        if (!$done) {
            self::load();
            return isset(self::$rows[$context][$name][$lang]);
        }
        self::$rows = null;
        return true;
    }

    private static function update(string $context, string $name, string $lang, array $record): bool
    {
        $record += self::stamp();
        $done = self::execute('UPDATE ' . self::table() . ' SET ' . implode('=?, ', array_keys($record))
            . '=? WHERE context=? AND name=? AND lang=?',
            array_merge(array_values($record), array($context, $name, $lang)));
        self::$rows = null;
        return $done;
    }

    private static function execute(string $sql, array $values): bool
    {
        try {
            return self::db()->Execute($sql, $values) !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function stamp(): array
    {
        global $_CAMILA;
        return array('updated_at' => date('Y-m-d H:i:s'), 'updated_by' => (string) ($_CAMILA['user'] ?? ''));
    }

    /* Files */

    private static function isFileName(string $name): bool
    {
        return $name !== '.' && $name !== '..' && strpbrk($name, "/\\\0") === false;
    }

    /** name => content of the .txt files of a folder. */
    private static function textFiles(string $dir): array
    {
        $files = array();
        foreach (is_dir($dir) ? scandir($dir) : array() as $file) {
            if (str_ends_with($file, '.txt') && is_file("$dir/$file")) {
                $files[substr($file, 0, -4)] = (string) file_get_contents("$dir/$file");
            }
        }
        return $files;
    }

    private static function pluginDirs(): array
    {
        $root = CAMILA_APP_PATH . '/plugins';
        $dirs = array();
        foreach (is_dir($root) ? scandir($root) : array() as $name) {
            if ($name !== '.' && $name !== '..' && is_dir("$root/$name")) {
                $dirs[$name] = "$root/$name";
            }
        }
        return $dirs;
    }

    /* The label in the first of the languages it is written in, or in any. */
    private static function label(array $labels, array $langs): ?string
    {
        foreach ($langs as $lang) {
            if (isset($labels[$lang])) {
                return $labels[$lang];
            }
        }
        return $labels ? reset($labels) : null;
    }

    /* lang => text of the elements of a node with a given name, '' for one without lang. */
    private static function texts(\SimpleXMLElement $node, string $element): array
    {
        $texts = array();
        foreach ($node->$element as $each) {
            $texts[(string) $each['lang']] = (string) $each;
        }
        return $texts;
    }

    private static function readDefinitions(): array
    {
        if (self::$definitions !== null) {
            return self::$definitions;
        }
        $params = $obsolete = $plugins = array();
        foreach (self::pluginDirs() as $plugin => $dir) {
            $file = "$dir/conf/params.xml";
            $xml = is_file($file) ? simplexml_load_file($file) : false;
            if ($xml === false) {
                continue;
            }
            foreach ($xml->obsolete as $node) {
                $obsolete[(string) $node['name']] = true;
            }
            // in the order of the file, inside a <group> or not
            foreach ($xml->xpath('param|group/param') as $node) {
                $parent = $node->xpath('..')[0];
                $group = $parent->getName() === 'group' ? $parent : null;
                $definition = array(
                    'context' => (string) $node['context'] ?: self::APP,
                    'name' => (string) $node['name'],
                    'type' => (string) $node['type'] ?: 'text',
                    'userRead' => (string) $node['userRead'] === 'true',
                    'userWrite' => (string) $node['userWrite'] === 'true',
                    'localized' => (string) $node['localized'] === 'true',
                    'maxlength' => (int) $node['maxlength'],
                    'prefix' => (string) $node['prefix'],
                    'labels' => self::texts($node, 'label'),
                    'defaults' => self::texts($node, 'default'),
                    'group' => $group ? (string) $group['id'] : '',
                    'groupLabels' => $group ? self::texts($group, 'label') : array(),
                    'plugin' => (string) $plugin,
                );
                // whoever changes a value must see it
                if ($definition['userWrite'] && !$definition['userRead']) {
                    error_log("Camila parameters: $file, {$definition['name']}: userWrite needs userRead");
                    $definition['userWrite'] = false;
                }
                $params["{$definition['context']}.{$definition['name']}"] = $definition;
                $plugins[$plugin]["{$definition['context']}.{$definition['name']}"] = $definition;
            }
        }
        // a name one plugin declares stays, whatever another calls obsolete
        foreach ($params as $definition) {
            unset($obsolete[$definition['name']]);
        }
        return self::$definitions = array('params' => $params, 'obsolete' => $obsolete, 'plugins' => $plugins);
    }
}
