<?php
// getParams() wraps every scalar value in a single-element array (e.g. size=20 → ['20']).
// cfParam() unwraps it back to a scalar.
function cfParam(array $params, string $key, $default = null) {
    $v = $params[$key] ?? $default;
    return is_array($v) ? ($v[0] ?? $default) : $v;
}

/**
 * The language of the text templates. It is part of their folder path, so only
 * the languages the framework is translated into are accepted.
 *
 * @return string|null null when the request asks for any other value.
 */
function cfTemplateLang(array $params): ?string {
    $lang = cfParam($params, 'lang', defined('CAMILA_DEFAULT_LANG') ? CAMILA_DEFAULT_LANG : 'it');
    $valid = is_string($lang) && preg_match('/^[a-z]{2}\z/', $lang) && is_file(CAMILA_DIR . 'lang/' . $lang . '.lang.php');
    return $valid ? $lang : null;
}

/**
 * The context of the parameters. Those that begin with "_" are the framework's own.
 *
 * @return string|null null when the request asks for anything that is not one.
 */
function cfParamContext(array $params): ?string {
    $context = cfParam($params, 'context', CamilaParams::APP);
    return is_string($context) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_]{0,63}\z/', $context) ? $context : null;
}

/* The language of the labels: the one of the pages the user sees. */
function cfLabelLang(string $default): string {
    global $_CAMILA;
    return (string) ($_CAMILA['lang'] ?? $default);
}

/* Saves {"value": ...} in a parameter, for PUT /params/<name> and PUT /templates/<name>. */
function cfSaveParam(string $name, string $lang, string $context, ?array $body): array {
    $isAdmin = (new CamilaAuth())->isAdmin();
    $row = CamilaParams::get($name, $lang, $context);
    if (!$isAdmin) {
        // one the user may not read is answered like a missing one
        if ($row === null || !CamilaParams::canRead($row, false)) {
            return ['__status' => 404, 'message' => 'not found'];
        }
        if (!CamilaParams::canWrite($row, false)) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
    }
    if ($row === null && !preg_match('/^[A-Za-z0-9_]{1,128}\z/', $name)) {
        return ['__status' => 400, 'message' => 'invalid name'];
    }
    $value = $body['value'] ?? null;
    if (!is_scalar($value)) {
        return ['__status' => 400, 'message' => 'value is required'];
    }
    $value = is_bool($value) ? ($value ? '1' : '0') : (string)$value;
    $error = CamilaParams::check($name, $value, $lang, $context);
    if ($error !== null) {
        return ['__status' => 400, 'message' => $error];
    }
    if (!CamilaParams::set($name, $value, $lang, $context)) {
        return ['__status' => 500, 'message' => 'the value was not saved'];
    }
    return ['status' => 'ok', 'name' => $name, 'lang' => $lang];
}

/* The worktable definitions, for administrators (specs/api/worktables/design.md). */
function cfWorktables(callable $operation): array {
    global $_CAMILA;
    if (!(new CamilaAuth())->isAdmin()) {
        return ['__status' => 403, 'message' => 'Forbidden'];
    }
    require_once CAMILA_DIR . 'datagrid/configurator.class.php';
    $configurator = new configurator();
    $configurator->db = $_CAMILA['db'];
    try {
        return $operation($configurator);
    } catch (InvalidArgumentException $e) {
        return ['__status' => 400, 'message' => $e->getMessage()];
    } catch (DomainException $e) {
        $details = $e instanceof CamilaWorktableConflict ? ['column' => $e->details['column'], 'invalidRows' => $e->details['invalidRows']] : [];
        return ['__status' => 409, 'message' => $e->getMessage()] + $details;
    } catch (RuntimeException $e) {
        error_log('worktables API: ' . $e->getMessage());
        return ['__status' => 500, 'message' => 'database error'];
    }
}

/* A change under /worktables/<id>: $change gets the ids in the path, and answers null for one that
   is not there. */
function cfWorktableChange(array $path, callable $change): array {
    $number = fn($i) => preg_match('/^[1-9][0-9]{0,8}\z/', (string) ($path[$i] ?? '')) ? (int) $path[$i] : null;
    $id = $number(1);
    $column = $number(3);
    return cfWorktables(function ($configurator) use ($path, $change, $id, $column) {
        $changed = $id === null || (isset($path[3]) && $column === null) ? null : $change($configurator, $id, $column);
        if ($changed === null) {
            return ['__status' => 404, 'message' => 'not found'];
        }
        cfForgetSchema();
        return $changed;
    });
}

/* After a change of name or structure, so that the next request of the records API sees it. */
function cfForgetSchema(): void {
    list($cache) = camila_api_cache_handle();
    if ($cache !== null) {
        $cache->clear();
    }
}

return [
    'GET /status/app' => function(array $params, ?array $body, array $path): array {
        return [
            'status'  => 'ok',
            'app'     => defined('CAMILA_APPLICATION_NAME') ? CAMILA_APPLICATION_NAME : null,
            'time'    => date('c'),
        ];
    },

    // The calling user as Camila knows them. APP_CONFIG does not carry the group
    // and the users table is not served by the REST API, so this is how the browser
    // learns it. `group` is the raw users.grp: empty for an
    // administrator, which is why `isAdmin` is reported separately (unknown = false).
    'GET /whoami' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;
        return [
            'user'           => (string)($_CAMILA['user'] ?? ''),
            'group'          => (string)($_CAMILA['user_group'] ?? ''),
            'isAdmin'        => (new CamilaAuth())->isAdmin(),
            'level'          => isset($_CAMILA['user_level']) ? (int)$_CAMILA['user_level'] : null,
            'visibilityType' => (string)($_CAMILA['user_visibility_type'] ?? ''),
        ];
    },

    // The parameters of the application (camila/specs/parameters/design.md). Users who
    // are not administrators see and change only those that say so.
    'GET /params' => function(array $params, ?array $body, array $path): array {
        $lang = cfTemplateLang($params);
        $context = cfParamContext($params);
        if ($lang === null || $context === null) {
            return ['__status' => 400, 'message' => $lang === null ? 'invalid lang' : 'invalid context'];
        }
        $plugin = cfParam($params, 'plugin');
        $list = CamilaParams::describe($lang, cfLabelLang($lang), (new CamilaAuth())->isAdmin(),
            is_string($plugin) && $plugin !== '' ? $plugin : null, $context);
        return ['lang' => $lang, 'params' => $list];
    },

    'GET /params/*' => function(array $params, ?array $body, array $path): array {
        $name = $path[1] ?? '';
        $lang = cfTemplateLang($params);
        $context = cfParamContext($params);
        if ($lang === null || $context === null) {
            return ['__status' => 400, 'message' => $lang === null ? 'invalid lang' : 'invalid context'];
        }
        foreach (CamilaParams::describe($lang, cfLabelLang($lang), (new CamilaAuth())->isAdmin(), null, $context) as $item) {
            if ($item['name'] === $name) {
                return ['lang' => $lang] + $item;
            }
        }
        return ['__status' => 404, 'message' => 'not found'];
    },

    'PUT /params/*' => function(array $params, ?array $body, array $path): array {
        $name = $path[1] ?? '';
        if ($name === '') {
            return ['__status' => 400, 'message' => 'name is required'];
        }
        $lang = cfTemplateLang($params);
        $context = cfParamContext($params);
        if ($lang === null || $context === null) {
            return ['__status' => 400, 'message' => $lang === null ? 'invalid lang' : 'invalid context'];
        }
        return cfSaveParam($name, $lang, $context, $body);
    },

    // The older routes of the "app" parameters, with their own answers.
    'GET /templates' => function(array $params, ?array $body, array $path): array {
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        $isAdmin = (new CamilaAuth())->isAdmin();
        $list = [];
        foreach (CamilaParams::all($lang) as $name => $row) {
            if (CamilaParams::canRead($row, $isAdmin)) {
                $list[] = ['name' => (string)$name, 'lang' => $lang, 'value' => $row['value']];
            }
        }
        return ['lang' => $lang, 'templates' => $list];
    },

    'GET /templates/*' => function(array $params, ?array $body, array $path): array {
        $name = $path[1] ?? '';
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        $row = CamilaParams::get($name, $lang);
        // one the user may not read is answered like a missing one
        if ($row === null || !CamilaParams::canRead($row, (new CamilaAuth())->isAdmin())) {
            return ['error' => 'not found', 'name' => $name];
        }
        return ['name' => $name, 'lang' => $lang, 'value' => $row['value']];
    },

    'PUT /templates/*' => function(array $params, ?array $body, array $path): array {
        $name = $path[1] ?? '';
        if ($name === '') {
            return ['__status' => 400, 'message' => 'name is required'];
        }
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        return cfSaveParam($name, $lang, CamilaParams::APP, $body);
    },

    // --- Worktable import ---

    // Administrators only: it loads many rows at once, from an uploaded file or
    // from the example files of the plugins.
    'POST /tables/*/import' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $apiName = $path[1] ?? '';
        if ($apiName === '') {
            return ['__status' => 400, 'message' => 'table name required'];
        }

        $lang = defined('CAMILA_DEFAULT_LANG') ? CAMILA_DEFAULT_LANG : 'it';
        $camilaWT = new CamilaWorkTable();
        $camilaWT->db = $_CAMILA['db'];
        $sheets = $camilaWT->getWorktableSheets();
        $worktableId = null;
        while ($sheets && !$sheets->EOF) {
            $mapped = $camilaWT->removeSpaces(strtolower($camilaWT->remove_accents($sheets->fields['short_title'], $lang)));
            if ($mapped === $apiName) {
                $worktableId = $sheets->fields['id'];
                break;
            }
            $sheets->MoveNext();
        }
        if ($worktableId === null) {
            return ['__status' => 404, 'message' => 'worktable not found'];
        }

        $sheetnum = (int) cfParam($params, 'sheet', 0);

        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $filenamePath = $_FILES['file']['tmp_name'];
            $originalName = $_FILES['file']['name'];
        } elseif (!empty($body['filepath'])) {
            // Only files under the application's plugins folder (the example
            // files): the path used to be appended as given, "../" included.
            $filenamePath = camila_import_example_path((string) $body['filepath']);
            if ($filenamePath === false) {
                return ['__status' => 404, 'message' => 'file not found'];
            }
            $originalName = basename($filenamePath);
        } else {
            return ['__status' => 400, 'message' => 'provide a file upload (multipart field "file") or a filepath in the body'];
        }

        if (!file_exists($filenamePath)) {
            return ['__status' => 404, 'message' => 'file not found'];
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xls', 'xlsx'])) {
            return ['__status' => 400, 'message' => 'only .xlsx and .xls files are supported'];
        }

        $result = (new configurator())->importXlsData($worktableId, $filenamePath, $originalName, $sheetnum);

        if (isset($result['error'])) {
            $code = $result['error'] === 'worktable not found' ? 404 : 500;
            return ['__status' => $code, 'message' => $result['error']];
        }

        return ['status' => 'ok', 'imported' => $result['imported'], 'failed' => $result['failed'], 'total' => $result['total']];
    },

    // --- User management (admin only) ---

    'GET /worktables' => function(array $params, ?array $body, array $path): array {
        return cfWorktables(fn($configurator) => ['worktables' => $configurator->worktableList()]);
    },

    'GET /worktables/*' => function(array $params, ?array $body, array $path): array {
        $id = (string) ($path[1] ?? '');
        return cfWorktables(function ($configurator) use ($id) {
            $found = preg_match('/^[1-9][0-9]{0,8}\z/', $id) ? $configurator->worktableDefinition((int) $id) : null;
            return $found ?? ['__status' => 404, 'message' => 'not found'];
        });
    },

    // JSON with the columns, or a spreadsheet as multipart field "file"
    'POST /worktables' => function(array $params, ?array $body, array $path): array {
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        return cfWorktables(function ($configurator) use ($body, $lang) {
            $file = $_FILES['file'] ?? null;
            if ($file === null) {
                $created = $configurator->createWorktable($body, cfLabelLang($lang));
            } else {
                if (!is_string($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException('the file did not arrive');
                }
                $created = $configurator->createWorktableFromSpreadsheet($file['tmp_name'], $file['name'],
                    $body ?? [], cfLabelLang($lang));
            }
            cfForgetSchema();
            return ['__status' => 201] + $created;
        });
    },

    // every row goes with it: asking is up to the client
    'DELETE /worktables/*' => function(array $params, ?array $body, array $path): array {
        return cfWorktableChange($path, fn($configurator, $id) => $configurator->deleteWorktable($id));
    },

    'POST /worktables/*/empty' => function(array $params, ?array $body, array $path): array {
        return cfWorktableChange($path, fn($configurator, $id) => $configurator->emptyWorktable($id));
    },

    'PATCH /worktables/*' => function(array $params, ?array $body, array $path): array {
        $id = (string) ($path[1] ?? '');
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        return cfWorktables(function ($configurator) use ($id, $body, $lang) {
            $changed = preg_match('/^[1-9][0-9]{0,8}\z/', $id)
                ? $configurator->updateWorktable((int) $id, $body, cfLabelLang($lang)) : null;
            if ($changed === null) {
                return ['__status' => 404, 'message' => 'not found'];
            }
            cfForgetSchema();
            return $changed;
        });
    },

    'PATCH /worktable-categories/*' => function(array $params, ?array $body, array $path): array {
        $number = (string) ($path[1] ?? '');
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        return cfWorktables(function ($configurator) use ($number, $body, $lang) {
            $changed = preg_match('/^[1-9]\z/', $number)
                ? $configurator->updateCategory((int) $number, $body, cfLabelLang($lang)) : null;
            return $changed ?? ['__status' => 404, 'message' => 'not found'];
        });
    },

    // Columns and apply. $path is worktables/<id>/columns[/<column>] or worktables/<id>/apply.
    'POST /worktables/*/columns' => function(array $params, ?array $body, array $path): array {
        return cfWorktableChange($path, function ($configurator, $id) use ($body) {
            $column = $configurator->addColumn($id, $body);
            return $column === null ? null : ['__status' => 201] + $column;
        });
    },

    'PATCH /worktables/*/columns/*' => function(array $params, ?array $body, array $path): array {
        return cfWorktableChange($path, fn($configurator, $id, $column) => $configurator->updateColumn($id, $column, $body));
    },

    'DELETE /worktables/*/columns/*' => function(array $params, ?array $body, array $path): array {
        return cfWorktableChange($path, fn($configurator, $id, $column) => $configurator->removeColumn($id, $column));
    },

    'POST /worktables/*/apply' => function(array $params, ?array $body, array $path): array {
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        return cfWorktableChange($path, fn($configurator, $id) => $configurator->applyWorktable($id, cfLabelLang($lang)));
    },

    'GET /worktable-field-types' => function(array $params, ?array $body, array $path): array {
        return cfWorktables(fn($configurator) => ['types' => $configurator->fieldTypes()]);
    },

    'GET /worktable-categories' => function(array $params, ?array $body, array $path): array {
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        return cfWorktables(fn($configurator) => ['categories' => $configurator->categoryList(cfLabelLang($lang))]);
    },

    'GET /users' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $auth = new CamilaAuth();
        $res = $auth->getUsers(
            cfParam($params, 'username', ''),
            (int) cfParam($params, 'page', 1),
            (int) cfParam($params, 'size', 50)
        );
        // Whether the user has turned on two-step verification; never the secret.
        require_once(dirname(__DIR__) . '/mfa.class.inc.php');
        $enrolled = CamilaMfa::enrolledUserIds();
        foreach ($res['records'] as $i => $u) {
            $res['records'][$i]['has_mfa'] = isset($enrolled[(int) $u['id']]) ? 1 : 0;
        }
        return $res;
    },

    // Login audit (specs/auth/login-audit.md): read-only, administrators only.
    // Reading never creates the table: with the audit off and no table, it is empty.
    'GET /login-audit' => function(array $params, ?array $body, array $path): array {
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        require_once(dirname(__DIR__) . '/login_audit.class.inc.php');
        $enabled = CamilaLoginAudit::isEnabled();
        if (!CamilaLoginAudit::tableExists()) {
            return ['enabled' => $enabled, 'records' => [], 'results' => 0];
        }
        $res = CamilaLoginAudit::search([
            'username' => (string) cfParam($params, 'username', ''),
            'event'    => (string) cfParam($params, 'event', ''),
            'result'   => (string) cfParam($params, 'result', ''),
            'from'     => (string) cfParam($params, 'from', ''),
            'to'       => (string) cfParam($params, 'to', ''),
            'ip'       => (string) cfParam($params, 'ip', ''),
        ], (int) cfParam($params, 'page', 1), (int) cfParam($params, 'size', 50));
        $res['enabled'] = $enabled;
        return $res;
    },

    'POST /users' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $username = trim($body['username'] ?? '');
        $password = $body['password'] ?? '';
        if ($username === '' || $password === '') {
            return ['__status' => 400, 'message' => 'username and password are required'];
        }
        $auth = new CamilaAuth();
		$auth->db = $_CAMILA['db'];
        $existing = $auth->db->Execute(
            'SELECT id FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(username) = UPPER(?)', [$username]
        );
        if ($existing && $existing->RecordCount() > 0) {
            return ['__status' => 409, 'message' => 'User already exists'];
        }
        if (!$auth->createUser($username, $password, $body)) {
            $ts    = date('Y-m-d H:i:s');
            $dbErr = $auth->db->ErrorMsg();
            file_put_contents(CAMILA_LOG_DIR . '/cf-api-errors.log',
                "$ts POST /users\n  username: $username\n  db error: " . ($dbErr ?: '-') . "\n",
                FILE_APPEND | LOCK_EX);
            return ['__status' => 500, 'message' => 'Failed to create user'];
        }
        return ['status' => 'ok', 'username' => $username];
    },

    'PATCH /users/*' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $username = $path[count($path) - 1] ?? '';
        if ($username === '') {
            return ['__status' => 400, 'message' => 'username is required'];
        }
        $auth = new CamilaAuth();
		$auth->db = $_CAMILA['db'];
        if (!$auth->updateUser($username, $body ?? [])) {
            $existing = $auth->db->Execute(
                'SELECT id FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(username) = UPPER(?)', [$username]
            );
            if (!$existing || $existing->RecordCount() === 0) {
                return ['__status' => 404, 'message' => 'User not found'];
            }
            return ['__status' => 400, 'message' => 'No updatable fields provided'];
        }
        return ['status' => 'ok', 'username' => $username];
    },

    'DELETE /users/*' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $username = $path[count($path) - 1] ?? '';
        if ($username === '') {
            return ['__status' => 400, 'message' => 'username is required'];
        }
        $auth = new CamilaAuth();
        $auth->db = $_CAMILA['db'];
        $existing = $auth->db->Execute(
            'SELECT id FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(username) = UPPER(?)', [$username]
        );
        if (!$existing || $existing->RecordCount() === 0) {
            return ['__status' => 404, 'message' => 'User not found'];
        }
        // An id can be given again to a new user: its MFA row must not survive.
        require_once(dirname(__DIR__) . '/mfa.class.inc.php');
        CamilaMfa::disable((int) ($existing->fields['id'] ?? reset($existing->fields)));
        $result = $auth->db->Execute(
            'DELETE FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(username) = UPPER(?)', [$username]
        );
        if ($result === false) {
            return ['__status' => 500, 'message' => 'Failed to delete user'];
        }
        return ['status' => 'ok', 'username' => $username];
    },

    'POST /users/*/reset-password' => function(array $params, ?array $body, array $path): array {
        global $_CAMILA;
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $resetIdx = array_search('reset-password', $path);
        $username = $resetIdx !== false ? ($path[$resetIdx - 1] ?? '') : '';
        $password = $body['password'] ?? '';
        if ($username === '' || $password === '') {
            return ['__status' => 400, 'message' => 'username and password are required'];
        }
        $auth = new CamilaAuth();
		$auth->db = $_CAMILA['db'];
        if (!$auth->updatePassword($username, $password)) {
            return ['__status' => 404, 'message' => 'User not found'];
        }
        // Close the user's open session, in PHP pages and API alike: whoever
        // knew the old password may be logged in with it. Not the caller's own
        // session, when an admin resets their own password.
        $_CAMILA['db']->Execute(
            'UPDATE ' . CAMILA_TABLE_USERS . " SET session_id = '' WHERE UPPER(username) = UPPER(?) AND session_id <> ?",
            [$username, (string) session_id()]
        );
        return ['status' => 'ok', 'username' => $username];
    },

    // Removes the user's two-step verification and closes their session, like
    // `cli.php mfa reset` (camila/specs/auth/mfa/design.md §7). A user of a
    // required group sets it up again at the next login.
    'POST /users/*/reset-mfa' => function(array $params, ?array $body, array $path): array {
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $idx = array_search('reset-mfa', $path);
        $username = $idx !== false ? ($path[$idx - 1] ?? '') : '';
        if ($username === '') {
            return ['__status' => 400, 'message' => 'username is required'];
        }
        require_once(dirname(__DIR__) . '/mfa.class.inc.php');
        $u = CamilaMfa::fetchRow('SELECT id, username FROM ' . CAMILA_TABLE_USERS . ' WHERE UPPER(username) = UPPER(?)', [$username]);
        if ($u === null) {
            return ['__status' => 404, 'message' => 'User not found'];
        }
        CamilaMfa::reset((int) $u['id']);
        return ['status' => 'ok', 'username' => $u['username']];
    },
];
