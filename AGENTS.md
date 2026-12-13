# AGENTS.md — Camila PHP Framework

Instructions for people and AI agents working on this repository. What the framework is:
[README.md](README.md).

## Layout

| Path | Content |
|---|---|
| `camila/` | the framework |
| `camila/api.include.php` | REST API: php-crud-api in one file, with Camila changes |
| `camila/api/` | API controller and framework routes |
| `camila/admin/` | administration pages, including the core SPAs |
| `camila/js/` | browser code served to applications (`worktable-client.js`, lit-html) |
| `camila/cli/` | `cli.php` commands |
| `camila/lang/` | framework translations |
| `camila/specs/` | specifications and guides |
| `lib/`, `vendor/` | third-party code |
| `tests/` | tests, see [tests/README.md](tests/README.md) |
| `app/` | where applications are created; no application is versioned here |

Plugins live in their own repositories (`camila-php-framework-app-plugin-<id>`) and are installed in
`app/<app>/plugins/<id>/`.

## Before changing something

* Read the matching specification in `camila/specs/`. Change code and specification together; if they
  disagree, report it.
* Plugins depend on `camila/js/worktable-client.js`, the API and
  `CamilaUserInterface::mountMiniApp()` (`camila/ui.class.inc.php`). Keep them backward compatible: add,
  do not rename or remove.
* No speculative refactors: much of the code is old and in use.
* `var/` of an application must never be served by the web server.

## Testing

```
php tests/run.php            full run
php tests/run.php --quick    fast subset
```

A fixed bug gets a test that fails without the fix. Details in [tests/README.md](tests/README.md).

## Documentation rules

These apply to this repository and to the plugin repositories.

1. **English** for `README.md`, `AGENTS.md` and new technical documents. Code comments are in English too.
   User guides, and older specifications, keep their language.
2. **One home per topic.** A fact is written in the repository that owns the code; the others link to it and
   add only what is specific to them.
3. **`README.md`** says what the repository is, how to install it and where the documentation is.
   **`AGENTS.md`** says what one must know to change it.
4. Links inside a repository are relative; links to another repository are GitHub URLs
   (this one on branch `master`, the plugins on `main`).

| Topic | Owner |
|---|---|
| API, client, permissions, visibility, sessions | this repository |
| Rules common to plugin SPAs, custom endpoints | this repository: [guidelines](camila/specs/framework/plugin-spa-guidelines.md), [endpoints](camila/specs/framework/plugin-endpoints.md) |
| Pages, tables, data conventions of an application | its plugin |
