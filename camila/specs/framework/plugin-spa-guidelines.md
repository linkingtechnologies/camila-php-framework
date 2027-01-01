# Writing plugin SPAs

Status: draft, 2026-12-13 (see [open points](#open-points)).

The rules for a Single Page Application that lives in an app plugin and works on worktable data. They apply
to every plugin, whatever its domain.

## Where things are documented

One topic has one home. The other documents link to it and add only what is specific to them.

| Document | What it holds |
|---|---|
| this file | rules and patterns common to all plugin SPAs |
| [WorkTableClient](../api/worktable-client.md) | the client: methods, queries, operators, errors |
| [plugin endpoints](plugin-endpoints.md) | custom API routes written in PHP |
| [session](../auth/session.md) | how long a login lasts |
| [SPA architecture](spa-architecture.md) | the core admin SPAs in `camila/admin/`, not plugins |
| [worktable plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-worktable/blob/main/AGENTS.md) | the reference plugin and its pages |
| [segreteria-campo plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-segreteria-campo/blob/main/AGENTS.md) | field operations: its domain and pages |
| [preaccreditamenti plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-preaccreditamenti/blob/main/AGENTS.md) | pre-accreditations: its domain and pages |

Where a document disagrees with the code, check the code and fix the document.

---

## 1. Ground rules

1. **No build step.** Plain ES modules, lit-html from `camila/js/lit-html/`, Bulma and Remix Icons. No
   bundler, no JSX, no other UI framework, no router, no state library.
2. **Data goes through [`WorkTableClient`](../api/worktable-client.md).** No second client or layer on top.
3. **The server decides what a user may see and do.** The SPA only reflects it.
4. **Configuration lives in the worktable**, not in the JS: column order, value lists, mandatory fields.
5. **Deterministic behavior.** Same result across reloads, repeated operations, paging, filtering, editing.
   No hidden state transitions.
6. **Backward compatibility.** Add rather than rename: state keys, API fields, table names, DOM
   assumptions. Do not remove behavior without a specification change.
7. **No speculative refactors.** Do not rewrite working code for style or abstraction.
8. **Explicit over generic.** Explicit table names, field lists, label overrides, derived-field rules.
   Readable code and small deterministic helpers rather than abstraction.
9. **Do not invent behavior.** When something is unknown, say so in the spec, ask, and meanwhile take the
   safe choice: read-only, empty list, no write without a record id, no destructive action without
   confirmation.

Not to be introduced without being asked: framework migrations, global state managers, optimistic updates,
speculative server validation, hidden API conventions, unrelated redesigns, large rewrites.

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

Once per plugin: `dashboards.inc.php`, `app-boot.js`, `app.css`, `no-pull-refresh.js`. Copy them from an
existing plugin.

* Use the same `<id>` everywhere. Allowed characters: `A-Z a-z 0-9 _ -`.
* Link a page of another plugin with `?dashboard=<p>--<id>`. Do not copy or `require` its files.

---

## 3. Tabs and routing

`dashboards.inc.php` has no logic of its own:

```php
<?php
$_camilaPluginDir = __DIR__;
require_once(CAMILA_DIR . '/views/plugin_dashboards.inc.php');
```

That dispatcher:

* prints the tab bar from `conf/menu.xml` and highlights the active tab; it prints none for users whose name
  starts with `totem`; export is off on every dashboard;
* includes `dashboard-<id>.inc.php` for `?dashboard=<id>` (`dashboard_<id>.inc.php` is accepted too);
* without `dashboard`, opens the **first `<tab>`** of `menu.xml`;
* accepts `<p>--<id>` for a page of plugin `<p>` and `<p>--` for its first tab, and shows that plugin's tab
  bar;
* shows "Dashboard not found" for an unknown id.

Do not print a tab bar or a page title of your own.

```xml
<menu>
 <tab>
  <id>home</id>
  <title>Home</title>
  <lic_title>menu.myplugin.home</lic_title>
  <url>?dashboard=home</url>
  <pages></pages>
 </tab>
</menu>
```

A tab with `<admin>true</admin>` is for administrators: the others do not see it and get "Dashboard not found"
for its `<id>` and for the ids in its `<pages>`. It does not protect what the page calls: the API still checks
for itself.

`<pages>` lists the ids that highlight this tab without having one. `<title>` is the fallback text;
`<lic_title>` is the key of the translation in `lang/<lang>.lang.php`. The framework merges into the menu
dictionary **only the lines that start with `menu.`** of a plugin's lang file.

---

## 4. PHP mount

```php
<?php
// dashboard-<id>.inc.php
global $_CAMILA;

$camilaUI = new CamilaUserInterface();
$camilaUI->mountMiniApp(basename(__DIR__), '/app-<id>.js', '/app.css', ['i18n' => '<id>.']);
```

`CamilaUserInterface::mountMiniApp()` emits `worktable-client.js`, `window.APP_CONFIG`, `window.I18N`,
`<div id="app">` with its `<script nomodule>` message, the stylesheet and the module tag.

| `APP_CONFIG` key | Value |
|---|---|
| `baseUrl` | URL of `cf_api.php`, built from the running script, so a URL prefix survives |
| `apiKeyHeaderName`, `apiKeyHeaderValue` | `Authorization`, `PHPSESSID` |
| `lang` | language of the page |
| `version` | changes when a `js`, `mjs`, `css`, `json` or `md` file of the plugin is added, removed or modified; also appended to the module and stylesheet URLs |

| Option (4th argument) | Value |
|---|---|
| `i18n` | a key prefix, or a list of them: the matching keys become `window.I18N`. A key missing in the language keeps its English text. Without the option no `I18N` is published |
| `config` | extra `APP_CONFIG` entries, e.g. `['mcpDefaultUrl' => $camilaUI->appApiUrl() . '?mcp=1']` |

* The options need a framework of 2026-12-13 or later: an older one ignores them and the page shows raw keys.
* Do not build the markup, the config or an API URL by hand. Use `$camilaUI->appApiUrl()`.
* **Never name a variable `$i18n`** in a dashboard file: it runs at global scope and overwrites Camila's
  translator, which breaks the top menu.
* A dashboard file prints nothing of its own: no closing `?>`, no stray whitespace.

---

## 5. Entry point, boot and views

```js
// app-<id>.js — the whole file
const VERSION = window.APP_CONFIG?.version || Date.now();

import(`./app-boot.js?v=${VERSION}`).then(({ mountSpa }) =>
  mountSpa({ view: "<id>", exportName: "MyView" })
);
```

`mountSpa()` (in the plugin's `app-boot.js`) finds `#app`, checks `WorkTableClient`, builds the client,
imports the view with the version in its URL, renders what the view returns, adds the guide button, imports
`no-pull-refresh.js`, and shows an error box if anything fails (a yellow one with a sign-out button when the
session is gone).

| Option | Default | Use |
|---|---|---|
| `view` | — | folder under `views/` |
| `exportName` | — | export of a single view |
| `module` | `"index.js"` | file in that folder, when it has another name |
| `steps` | `0` | number of wizard steps: loads `step<n>.js`, export `Step<n>` |
| `state` | `{}` | initial state, merged into `{ step: 1 }` |
| `guards` | `{}` | `{ step: (state) => boolean }`; false goes back to step 1. Checked at every render |
| `loading` | `"blank"` | `"spinner"` for a spinner during the first load |

The entry point uses `.then()`, not a top-level `await`: a browser without it would fail while parsing
and leave a blank page, without the `nomodule` message.

While `goTo(step)` of a wizard is running, `app-boot.js` covers the page with a busy indicator (after
150 ms), which also stops double clicks. Loads inside a view are the view's job.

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
  (`await import(`../shared/x.js?v=${VERSION}`)`). A static `import` carries no version, so the browser
  keeps serving the old file. (`app-boot.js` still imports `no-pull-refresh.js` statically.)
* The view receives `state`, `client`, `html`, `render` and `root`. It does not import lit-html and does not check
  `WorkTableClient` again.
* It returns the first template and owns every later render, into the `root` it was given.
* A load must not finish before that first template is painted, or it is overwritten: `await` it before
  returning, or start it with `setTimeout`.
* A wizard guards every step. A single view carries no wizard state.
* A shared component in `views/shared/` never calls `render()`: it exports a factory that receives `html`
  and the host's `rerender` and returns a `template()` (plus `afterRender()` if it must act on the DOM).

---

## 6. State and rendering

* Plain objects or closure variables. Every change is followed by one call to the single
  `rerender()` of the view.
* Define only the state the page uses; keep its shape across changes (`state.step2 ||= {}`).
* Reset what depends on the context when the table, tab, record or step changes. A new filter, sort or tab
  goes back to page 1. Saving invalidates the cached list.
* Edit a draft, never the loaded record (`baseRow` / `draftRow`). Compare them field by field to know
  whether something changed.
* **Discard stale replies** with a sequence number. A single `cancelled` flag is not enough: the next load
  clears it and the old reply gets through. In a chain of calls, check after every `await`, `catch` included.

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

* On a `<select>` use `?selected` on each `<option>`. `.value` on the select is lost when the options arrive
  later. (`.value` on `<input>` and `<textarea>` is fine.)
* Templates are pure functions of state. Leave escaping to lit-html: never turn data into markup
  (`unsafeHTML`, `innerHTML`).

---

## 7. Data

Methods, query options and operators: [WorkTableClient](../api/worktable-client.md). Mind that an unknown
query option is silently ignored, so a misspelled `filters` returns everything.

* Value lists, column order (`sequence`) and mandatory fields come from `describe()`. A list shown for a
  column is read from **that** column, not from a namesake in another table.
* A value no longer in its list is shown as "out of list", not dropped.
* To empty a field send `null` (omitting it keeps the old value). Omit an empty mandatory field.
* Ask `permissions()`. If the call fails, the page is read-only.
* When a record refers to another by **name**, the name cannot be empty and a rename does not propagate:
  warn, and count the references before deleting.
* Keep a value as a **copy** when it is history (a movement log), as a **reference** when it is the current
  state.
* Table and field names are those of the live table (`describe()`), not those of the spreadsheet that
  created it: users add columns.
* Show loading errors without losing what is on screen. With several tables, `Promise.allSettled` keeps the
  ones that answered.
* A failing lookup of a catalog does not block the page: show a fallback.

---

## 8. Visibility

A worktable column with the field option `VG` holds the **group code** of the record, `VP` marks personal
visibility. `D.V.G.` is only the description that goes with the group code.

Which column filters depends on the user's `visibility_type`: `group` compares `VG` with the user's group,
`personal` compares `VP` with the user name. Other users, and tables without that column, are not filtered.
`VP` filters from the framework of 2027-01-01 on. The API reads the definition of the worktable; the
classic list page filters once the worktable has been updated again.

What the API does (framework of 2026-12-13 or later):

| Operation | Records the user may not see |
|---|---|
| list, count, read by id | hidden |
| update, delete, increment | refused |
| attachments | hidden |
| create | **the group code is not filled in and not checked** |
| `GET /tables?count=1` | **counted** |

So:

* never filter by group in the browser to hide data: the server does it;
* when a page creates records in a table with `VG` or `VP`, set that column yourself, from
  `client.call("GET", "/whoami")` (`group`, `user`, `isAdmin`);
* do not show the totals of `tables()` counts to group users;
* a [custom endpoint](plugin-endpoints.md) that reads the database gets no filter.

---

## 9. Custom endpoints

`plugins/<p>/api/handlers.inc.php`, called with `client.call("GET", "/<p>/…")`: see
[plugin endpoints](plugin-endpoints.md).

---

## 10. Errors and session

Every API call handles failure: a message, no corrupted state, a usable page.

| Case | How to tell | What to show |
|---|---|---|
| session gone | `err.payload.code` 1011 or 1012 | "sign in again", with a `cf_logout.php` button |
| not allowed | any other 401/403 (1014 is *Operation forbidden*) | a permission message |
| timeout (20 s) | `err.name === "AbortError"` | retry button |
| anything else | | `err.payload?.message`, then `err.message`; retry button |

* Tell the session apart by the **code**, not by the status: a permission refusal is also 403.
* **A reload does not restore a lost session.** A user has one session: signing in elsewhere ends it (see
  [session](../auth/session.md)).
* `app-boot.js` handles errors while mounting. Loads and saves made later are the view's job.
* Never print `String(err.payload)`: it is `[object Object]`.
* When a page writes many rows one by one, report which ones failed, and the lost session once.
* Retry only transient failures (network, timeout, 429, 5xx), with a growing delay. Do not retry 401, 403
  or 404. Do not retry a `create` automatically.

```js
function normalizeApiError(err) {
  const raw     = err?.payload ?? err;
  const status  = err?.status;
  const code    = raw?.code;
  const message = raw?.message ?? err?.message ?? (typeof raw === "string" ? raw : "Unknown error");

  let kind = "unknown";
  if (code === 1011 || code === 1012)        kind = "session";
  else if (status === 401 || status === 403) kind = "auth";
  else if (status === 404)                   kind = "not_found";
  else if (status === 429)                   kind = "rate_limit";
  else if (status >= 500)                    kind = "server";
  else if (err?.name === "AbortError")       kind = "timeout";
  else if (err?.name === "TypeError")        kind = "network";

  return { status, code, message, kind, raw };
}

const sleep = ms => new Promise(r => setTimeout(r, ms));

async function withRetry(fn, { retries = 2, baseDelay = 400 } = {}) {
  for (let attempt = 0; ; attempt++) {
    try { return await fn(); }
    catch (err) {
      const e = normalizeApiError(err);
      if (attempt === retries || !["network", "timeout", "server", "rate_limit"].includes(e.kind)) throw e;
      await sleep(baseDelay * 2 ** attempt + Math.random() * 150);
    }
  }
}
```

---

## 11. Texts

* `lang/<lang>.lang.php`, one `key = value` per line, `//` comments, keys prefixed by the page
  (`teams.btn.save`). `en` is the fallback, key by key; keep the same keys in every language.
* The mount publishes keys by prefix: a key outside the page's prefixes reaches the screen as its raw name.
* Command line scripts of a plugin read the same files under their own prefix.

```js
const t = (key, ...args) => {
  let s = window.I18N?.[key] ?? key;
  args.forEach(a => { s = s.replace('%s', a); });
  return s;
};
```

---

## 12. Interface

* No page title box: the tab bar names the page. Start with the toolbar or the first box.
* The first box actually rendered carries `spa-title-box` (square top corners, blue top rule), so that it
  joins the tab bar.
* Responsive layout: `flex-wrap`, `min-width: 0`, Bulma utilities. Fixed widths only for action columns.
  Check a narrow screen.
* Dense tables: `table is-small is-narrow is-fullwidth is-hoverable is-striped`. A short list whose rows are
  the main action keeps the normal size.
* Every list has loading, empty and error states, and permission-aware actions. Filters and paging stay
  visible when the result is empty.
* Forms use controlled values: each field reads from and writes to the state.
* A derived field (name → code) is updated on screen and before saving.
* **Create**: clean draft, derived fields, `create()`, invalidate the list.
  **Update**: load by id, draft, save only on an explicit action.
  **Delete**: confirm on the row, `remove()`, and only then take it off the list; handle an empty last page.
* Disable the buttons while a write is running. An action that is not available is disabled, not hidden.
* Errors and warnings are inline, between the toolbar and the list. The progress bar is for the first
  load; per-row work shows its progress and result in the row.
* Results of single operations are temporary banners (success 3 s, error 5 s, never both). A failed load
  stays until retried.
* Closing an overlay releases what it took: media streams, object URLs.
* Icons: `ri-pencil-line` edit, `ri-delete-bin-6-line` delete, `ri-add-line` add, `ri-save-line` save,
  `ri-arrow-left-line` back, `ri-upload-2-line` import, `ri-lock-line` read-only, `ri-refresh-line` refresh,
  `ri-close-line` close, `ri-filter-3-line` filter, `ri-attachment-2` attachment, `ri-camera-line` camera.

---

## 13. Specifications

Read the spec before changing a page. A change of behavior lands as spec change and code change together. If
they disagree, report it; do not silently change behavior.

`use-case.md` (what), Cockburn style, in this order, omitting what does not apply:
ID (`UC-XXX`) and one line, system context, goal, primary actor, stakeholders, preconditions,
postconditions on success, postconditions on failure, status classification, main success scenario (one part
per view or step), extensions (`Na.`: empty states, API errors, validation, partial failures). Steps describe
what can be observed, one sentence each, with table and field names but no implementation words.

`design.md` (how): structure, state shape, tables involved (operation → table), merge or classification
logic, payloads, other notes (loading strategy, guards). A copied or ported page opens with its
**provenance** and every intentional difference. Client methods it relies on are checked against the client.

Each plugin keeps the language its specs are written in.

---

## 14. Guides and manual

Each plugin has its own user guides and manual, built the same way.

| File | What |
|---|---|
| `views/<id>/guide.<lang>.md` | guide of a page |
| `views/dashboards/<id>/guide.<lang>.md` | guide of a PHP dashboard without SPA |
| `docs/guide/<lang>/` | general guide, root of the manual |
| `docs/guide/guide.json` | index: languages, default language, guides in order |
| `views/shared/guide.js`, `guide.php` | the "?" panel and the full manual |
| `docs/check-guides.php` | drift check |
| `docs/build-guide.php` | check, then `docs/<lang>/manual.odt` (generated: do not edit); not in preaccreditamenti |

* A change the operator sees (label, button, step, field) updates spec and guides in the same change, then
  `php docs/build-guide.php`. Internal changes do not touch the guides. If a guide cannot be updated, say so
  or mark the spot.
* **Bold is a label exactly as the screen shows it** (the check looks for it in the code); emphasis is
  *italic*; a number in a label is `N`.
* Section ids are the same in every language (`{#passo-N}` for wizard steps).
* What could not be confirmed is marked `[TO VERIFY]` / `[DA VERIFICARE]`; a `--release` build refuses it.
* A page listed in `guide.json` gets the "?" button by itself.

The format is specified in
[segreteria-campo](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-segreteria-campo/tree/main/specs/guide).

---

## 15. Security

* **The plugin directory is public**: any file that is not `.php` is served without a session. No secrets,
  no exports, no real data, no `.env` in it. A server-side listing names only the files it means to offer.
* The data directory of the application (`var/`: database, uploads, logs) must be denied by the web server.
* A permission check in the browser is a convenience; the server is authoritative.
* Do not log sensitive payloads.

---

## 16. Before calling it done

* [ ] Opens from the tab bar and from `?dashboard=<id>`; without `dashboard` the first tab still opens.
* [ ] First load, empty list, more than one page, filters, sorting.
* [ ] Create, edit, delete; an emptied field stays empty.
* [ ] As a **group user**: sees only the group's records, and what they create is visible to them.
* [ ] Without write permission: read-only.
* [ ] API failure and expired session show a usable message.
* [ ] Leaving a view while it loads does not repaint it.
* [ ] Every language: no raw keys on screen.
* [ ] Spec and guides updated, `php docs/check-guides.php` clean.

---

## Open points

1. **Copied files.** `app-boot.js`, `views/shared/guide.js` and others are copied between plugins and can
   diverge. Should they move into `camila/`?
2. **Group code on create.** Should the API fill it in, instead of leaving it to each SPA?
