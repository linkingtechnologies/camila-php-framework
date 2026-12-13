# Custom plugin endpoints (PHP side)

A plugin adds routes to the API with `plugins/<plugin>/api/handlers.inc.php`. Write one only when the
[records API](../api/records/design.md) cannot do the job.

## The file

It is `require`d by `CamilaPluginController` (in `camila/api.include.php`) on every API request, and must
**return an array** that maps `'METHOD /path'` to a callable:

```php
<?php
return [
    // GET cf_api.php/<plugin>/summary
    'GET /summary' => function (array $params, ?array $body, array $segments) {
        return ['total' => 0];                        // 200, JSON
    },
    'POST /summary' => function (array $params, ?array $body, array $segments) {
        return ['__status' => 400, 'message' => '…'];  // '__status' sets the HTTP status
    },
];
```

* `$params`: query string; `$body`: decoded JSON body; `$segments`: path segments. There is no `$method`
  or `$path` variable.
* A file that does not return an array is ignored without any message: its routes answer `Route not found`.
* The prefix is the plugin directory name, so routes inside the file do not repeat it. A new plugin needs no
  other wiring.
* From a SPA: `client.call("GET", "/<plugin>/summary")`.

## Authentication

Routes are behind the normal API authentication. A public route says so, and must then authenticate by
itself if it needs to:

```php
'GET /ping' => ['public' => true, 'handler' => function ($params, $body, $segments) {
    return ['pong' => true];
}],
```

Never make a route public if it reads or writes table data without its own authentication.

## Permissions and visibility

The API middleware sets `$_CAMILA['adm_user_group']`: it equals `CAMILA_ADM_USER_GROUP` for members of the
administrators' group and for users with an empty group. A destructive route checks it first:

```php
if (($_CAMILA['adm_user_group'] ?? '') !== CAMILA_ADM_USER_GROUP) {
    return ['__status' => 403, 'message' => 'Administrators only.'];
}
```

A button hidden in the SPA is not a check.

**A handler that reads the database gets no visibility filter** (see
[visibility](plugin-spa-guidelines.md#8-visibility)): apply it, or restrict the route to administrators.

## Database

Use `$_CAMILA['db']` and `CamilaWorkTable`. In SQL, `${SHEET NAME.COLUMN NAME}` stands for the physical
names. Validate every parameter and bind it. Do not assume SQLite: the framework also runs on MySQL and
PostgreSQL.

## Operations on the server itself

* **Do not start `PHP_BINARY`** to run a script: inside a request it is the web SAPI (`php-cgi.exe` behind
  nginx on Windows). Find the command line `php` next to it, and report an error if it is not there.
* A command line script inside a plugin is inside the web root: its first statement is
  `if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }`. It validates its own arguments.
* Never offer "stop the server and retry" from a page that the server serves. If the current request is
  what blocks the operation, start a detached process that retries after the request ends, and give the
  manual command as a fallback.
* Put platform assumptions in code, not in translated text (guard them with `PHP_OS_FAMILY`).

## When a route answers 404

`GET /status/plugins` lists every handler file the API tried to load, the routes it registered and why any
of them failed.
