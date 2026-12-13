# Writing plugin SPAs (Camila framework + worktable plugin)

Status: **first draft**, 2026-12-13.

These are the rules for a Single Page Application that lives in an app plugin and
works on worktable data. They apply to every plugin, whatever its domain.

Related documents:

| Document | What it holds |
|---|---|
| [spa-architecture.md](spa-architecture.md) | the core admin SPAs in `camila/admin/` |
| `AGENTS.md` of `camila-php-framework-app-plugin-worktable` | the reference plugin: UI patterns, query rules, full PHP mount |
| `AGENTS.md` of `camila-php-framework-app-plugin-segreteria-campo` | conventions born in a large real application |

Those documents go into more detail. Where they disagree with this one, check the
code and fix whichever is wrong.

---

## 1. Ground rules

1. **No build step.** Plain ES modules, lit-html from `camila/js/lit-html/`,
   Bulma and Remix Icons. No bundler, no other UI framework, no router.
2. **Data goes through `WorkTableClient`** ([worktable-client.js](../../js/worktable-client.js)).
   Write a custom endpoint only when `/records` cannot do the job.
3. **The server decides what a user may see and do.** The SPA only reflects it.
4. **Configuration lives in the worktable**, not in the JS: column order, value
   lists, mandatory fields.
5. **Do not invent behavior.** When something is unknown, say so in the spec and
   take the safe choice: read-only, empty list, no write.

---

## 2. Files

Start from the worktable plugin. For a SPA with id `<id>` in plugin `<p>`:

| File | Role |
|---|---|
| `conf/menu.xml` | a `<tab>` for the page, or `<id>` in the `<pages>` of the tab that hosts it |
| `dashboard-<id>.inc.php` | PHP mount |
| `app-<id>.js` | entry point: a shell, nothing else |
| `views/<id>/index.js` | the view (`step1.js` … `stepN.js` for a wizard) |
| `views/<id>/guide.<lang>.md` + `docs/guide/guide.json` | user guide of the page |
| `lang/<lang>.lang.php` | texts |
| `specs/<id>/use-case.md`, `design.md` | what it does, and how |

Once per plugin: `dashboards.inc.php`, `app-boot.js`, `app.css`. Copy them from
the worktable plugin (`app-boot.js` also imports `no-pull-refresh.js`).

* Use the same `<id>` everywhere. Allowed characters: `A-Z a-z 0-9 _ -`.
* `dashboards.inc.php` only includes `camila/views/plugin_dashboards.inc.php`.
  Do not print a tab bar or a page title of your own.
* Link a page of another plugin with `?dashboard=<p>--<id>`. Do not copy or
  `require` its files.

---

## 3. PHP mount

```php
<?php
// dashboard-<id>.inc.php
global $_CAMILA;

$camilaUI = new CamilaUserInterface();
$camilaUI->mountMiniApp(basename(__DIR__), '/app-<id>.js', '/app.css', ['i18n' => '<id>.']);
```

`CamilaUserInterface::mountMiniApp()` emits `worktable-client.js`,
`window.APP_CONFIG`, `window.I18N`, `<div id="app">` with its `<script nomodule>`
message, the stylesheet and the module tag.

* `APP_CONFIG` carries `baseUrl`, the API key header, `lang` and `version`.
  `version` changes when a `js`, `mjs`, `css`, `json` or `md` file of the plugin
  is added, removed or modified, and is appended to the module and stylesheet URLs.
* `i18n`: a key prefix, or a list of them. The matching keys of
  `lang/<lang>.lang.php` become `window.I18N`; a key missing in that language
  keeps its English text. Without the option no `I18N` is published.
* `config`: extra `APP_CONFIG` entries. Build URLs from `$camilaUI->appApiUrl()`,
  never from a fixed `/app/<dir>/`: the app may be served under a URL prefix.
* Do not build the markup or the config by hand.
* **Never name a variable `$i18n`** in a dashboard file: it runs at global scope
  and would overwrite Camila's translator.

A plugin that uses the options needs a framework that has them (2026-12-13 or
later): an older one ignores the fourth argument and the page shows raw keys.

---

## 4. Entry point and view

```js
// app-<id>.js — the whole file
const VERSION = window.APP_CONFIG?.version || Date.now();

import(`./app-boot.js?v=${VERSION}`).then(({ mountSpa }) =>
  mountSpa({ view: "<id>", exportName: "MyView" })
);
```

```js
// views/<id>/index.js
export async function MyView({ client, html, render, root }) {
  const state = { loading: true, error: null, items: [] };
  const rerender = () => render(view(), root);
  const view = () => html`…`;

  async function load() { /* …; state.loading = false; rerender(); */ }

  setTimeout(load, 0);   // after mountSpa has painted the first template
  return view();
}
```

* **Every import of a plugin file is dynamic and versioned**
  (`await import(`../shared/x.js?v=${VERSION}`)`). A static `import` has no
  version, so the browser keeps serving the old file.
* The view receives `html` and `render`; it does not import lit-html.
* It returns the first template and owns every later render, into `root`.
* A load must not finish before that first template is painted, or it is
  overwritten: `await` it before returning, or start it with `setTimeout`.
* A shared component in `views/shared/` never calls `render()`: it returns a
  template and calls the host's `rerender`.
* A wizard guards every step: missing precondition, back to step 1.

---

## 5. State and rendering

* Plain objects. Every change is followed by one call to `rerender()`.
* Reset what depends on the context when the table, tab, record or step changes;
  a new filter goes back to page 1.
* Edit a draft, never the loaded record.
* **Discard stale replies** with a sequence number. A single `cancelled` flag is
  not enough: the next load clears it and the old reply gets through.

```js
let seq = 0;
async function load() {
  const mine = ++seq;
  const res = await client.table("items").list(query());
  if (mine !== seq) return;          // a newer load has started
  state.items = res.records ?? [];
  rerender();
}
```

* On a `<select>` use `?selected` on each `<option>`, not `.value` on the select.
* Leave escaping to lit-html: never turn data into markup (`unsafeHTML`,
  `innerHTML`).

---

## 6. Data

```js
const res = await client.table("items").list({
  filters: [client.filter("status", "eq", "active")],
  order:   [["name", "asc"]],
  page:    [1, 50],
  include: ["id", "name", "status"],
});
```

* `list()` understands `filters`, `orFilters`, `include`, `exclude`, `order`,
  `size`, `page`. **Anything else is silently ignored**, so a misspelled filter
  returns the whole table.
* Read the column definition with `describe()`: value lists and column order
  (`sequence`) come from there.
* In `create` and `update`, send `null` to empty a field (omitting it keeps the
  old value); omit an empty mandatory field.
* Ask `permissions()`. If the call fails, the page is read-only.
* Relations by name do not follow a rename. Count the references before deleting.
* Attachments: images only, one per record. Show them with `fetchAttachment()`
  and an object URL, not by pointing `<img>` at `attachmentUrl()`.
* Administrator only: `importTable()`, `importTableUpload()`. To import the
  example files, link `?dashboard=worktable--import-wizard`.

---

## 7. Visibility

A worktable column with the field option `VG` holds the **group code** of the
record, `VP` marks personal visibility. `D.V.G.` is only the description that goes
with the group code.

Which column filters depends on the user's `visibility_type`: `group` compares
`VG` with the user's group, `personal` compares `VP` with the user name. Other
users, and tables without that column, are not filtered.

What the API does (with the `camila/api.include.php` fix of 2026-12-13):

| Operation | Records the user may not see |
|---|---|
| list, count, read by id | hidden |
| update, delete, increment | refused |
| attachments | hidden |
| create | **the group code is not filled in and not checked** |
| `GET /tables?count=1` | **counted** |

So:

* never filter by group in the browser to hide data: the server does it;
* when a page creates records in a table with `VG` or `VP`, set that column
  yourself, from `client.call("GET", "/whoami")` (`group`, `user`, `isAdmin`);
* do not show the totals of `/tables?count=1` to group users;
* a custom endpoint that reads the database directly **gets no filter**: it must
  apply it itself, or be restricted to administrators.

---

## 8. Custom endpoints

`plugins/<p>/api/handlers.inc.php` returns an array, served under
`cf_api.php/<p>/…`:

```php
return [
    // GET /<p>/summary
    'GET /summary' => function ($params, $body, $segments) {
        global $_CAMILA;
        if (($_CAMILA['adm_user_group'] ?? '') !== CAMILA_ADM_USER_GROUP) {
            return ['__status' => 403, 'message' => 'Administrators only.'];
        }
        return ['total' => 0];
    },
];
```

A route requires a session unless declared `['public' => true, 'handler' => …]`.
From the SPA: `client.call("GET", "/<p>/summary")`. Validate every parameter and
bind it in queries.

---

## 9. Errors and session

The client rejects with an `Error`: `err.status` (HTTP), `err.payload` (the API
JSON, `{ code, message }`).

| Case | How to tell | What to show |
|---|---|---|
| session gone | `err.payload.code` 1011 or 1012 | "sign in again", with a `cf_logout.php` button; a reload is not enough |
| not allowed | any other 403 | a permission message |
| timeout (20 s) | `err.name === "AbortError"` | retry button |
| anything else | | `err.payload?.message`, retry button |

* `app-boot.js` handles errors while mounting. **Loads and saves made later are
  the view's job.**
* Never print `String(err.payload)`: it is `[object Object]`.
* When a page writes many rows one by one, report which ones failed.
* Do not retry 401, 403 or 404. Do not retry a `create` automatically.

See [session.md](../auth/session.md).

---

## 10. Texts

* `lang/<lang>.lang.php`, one `key = value` per line, keys prefixed by the page
  (`teams.btn.save`). `en` is the fallback; keep the same keys in every language.
* The mount publishes keys by prefix: a key outside the page's prefixes reaches
  the screen as its raw name.
* In JS: `t(key, ...args)` with `%s` placeholders.
* Tab titles: `<lic_title>menu.<p>.<tab></lic_title>` in `menu.xml`.

---

## 11. Interface

* Start with the toolbar or the first box, right under the tab bar.
* Every list has loading, empty and error states; filters stay visible when the
  result is empty.
* Delete asks for confirmation on the row, and removes it only after the server
  answers.
* Disable the buttons while a write is running.
* Check a narrow screen.

---

## 12. Specs, guides, security

* A change the user can see updates the spec and the guides in the same change.
* In a guide, **bold** is a label exactly as the screen shows it
  (`docs/check-guides.php` checks it).
* **The plugin directory is public**: anything that is not `.php` is served without
  a session. No secrets, no exports, no real data in it.

---

## 13. Before calling it done

* [ ] Opens from the tab bar and from `?dashboard=<id>`.
* [ ] First load, empty list, more than one page, filters, sorting.
* [ ] Create, edit, delete; an emptied field stays empty.
* [ ] As a **group user**: sees only the group's records, and what they create is
      visible to them.
* [ ] Without write permission: read-only.
* [ ] API failure and expired session show a usable message.
* [ ] Every language: no raw keys on screen.
* [ ] Spec and guides updated, `php docs/check-guides.php` clean.

---

## Open points

To decide before this stops being a draft:

1. **Copied files.** `app-boot.js` is copied in every plugin and the copies have
   already diverged. Should it move into `camila/`?
2. **Group code on create.** Should the API fill it in, instead of leaving it to
   each SPA?
