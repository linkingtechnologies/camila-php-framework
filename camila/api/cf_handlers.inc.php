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

    'GET /templates' => function(array $params, ?array $body, array $path): array {
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        $tmpl = new CamilaTemplate($lang);
        $all  = $tmpl->getParameters();
        $list = [];
        foreach ($all as $name => $value) {
            $list[] = ['name' => $name, 'lang' => $lang, 'value' => $value];
        }
        return ['lang' => $lang, 'templates' => $list];
    },

    'GET /templates/*' => function(array $params, ?array $body, array $path): array {
        $name = $path[1] ?? '';
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        $tmpl = new CamilaTemplate($lang);
        $all  = $tmpl->getParameters();
        if (!array_key_exists($name, $all)) {
            return ['error' => 'not found', 'name' => $name];
        }
        return ['name' => $name, 'lang' => $lang, 'value' => $all[$name]];
    },

    'PUT /templates/*' => function(array $params, ?array $body, array $path): array {
        if (!(new CamilaAuth())->isAdmin()) {
            return ['__status' => 403, 'message' => 'Forbidden'];
        }
        $name = $path[1] ?? '';
        if ($name === '') {
            return ['__status' => 400, 'message' => 'name is required'];
        }
        if (!isset($body['value'])) {
            return ['__status' => 400, 'message' => 'value is required'];
        }
        $lang = cfTemplateLang($params);
        if ($lang === null) {
            return ['__status' => 400, 'message' => 'invalid lang'];
        }
        $tmpl = new CamilaTemplate($lang);
        $tmpl->setParameter($name, $body['value']);
        return ['status' => 'ok', 'name' => $name, 'lang' => $lang];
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
