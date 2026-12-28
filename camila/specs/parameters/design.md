# Application parameters

Status: implemented (`camila/params.class.inc.php`, `tests/cases/params.php`), with the generic
page in the `worktable` plugin and the definitions of Segreteria Campo.

## Goal

Keep the settings of an application in a framework table instead of one text file each, say
what kind of value each one is, and say which of them users who are not administrators may
see or change. The first parameters are today's text templates; the table also takes other
kinds of parameter later.

## Before

- One file per value, `var/templates/<lang>/<name>.txt`. `CamilaTemplate::getParameters()`
  reads them all and `setParameter()` writes one.
- `camila_parse_default_expression()` (`camila/camila.php`) reads the files itself: the default
  value of a worktable field may name a parameter. Segreteria Campo does so with
  `${prefissocodiceabarre}` and `${nomecampo}`.
- The XML print models include the files: `<!-- $Include var/templates/it/evento.txt -->`, and so
  on, hundreds of times in Segreteria Campo (`comune`, `data`, `evento`, `logo`, `logo2`,
  `nomecampo`, `segreteriacampo`).
- `GET /templates` and `GET /templates/<name>` give every value to every signed-in user;
  `PUT /templates/<name>` is for administrators.
- Segreteria Campo edits them in `dashboard_05.inc.php`, under a tab for administrators. The
  page shows a field for each file and picks the control by name.
- Installing or resetting a plugin copies its `templates/<lang>/*.txt` over the values.
- A table `camila_template_params` and a file/table sync in `cf_worktable_rebuild` exist, but
  work only if `CAMILA_TABLE_TEMPL` is defined, and nothing defines it.

The XML and JSON print models and the images are not parameters and stay files.

Not parameters either: the constants of `var/config.php` (some are needed before the database
is open) and the preferences of each user.

## Table

`<prefix>camila_params` (`camila/tables/camila_params.xml`):

| Column | Type | Content |
| --- | --- | --- |
| `context` | C(64), key | group of parameters; `app` for today's ones |
| `name` | C(128), key | letters, digits and `_` |
| `lang` | C(10), key | `''` for a value that is the same in every language |
| `value` | X | always stored as text |
| `type` | C(16) | see [Types](#types) |
| `user_read` | I, default 0 | 1: users who are not administrators see it |
| `user_write` | I, default 0 | 1: users who are not administrators change it |
| `updated_at` | T | last change |
| `updated_by` | C(255) | who made it |

Label, order and the options of a type are not stored: they come from the plugin (see
[Definitions](#definitions)), so a new version of a plugin changes them without touching the
values.

The table is created on first use, as `camila_login_throttle` is, and by `init-app` with the other
tables of the framework. The reset of the framework tables leaves it alone. The record
API does not reach it, as it reflects only the worktables. The application backup of the
`worktable` plugin takes every table with the application prefix, so it includes this one.

## Permissions

| `user_read` | `user_write` | Administrators | Other signed-in users |
| --- | --- | --- | --- |
| 0 | 0 | read, write | nothing |
| 1 | 0 | read, write | read |
| 1 | 1 | read, write | read, write |
| 0 | 1 | refused: whoever changes a value must see it | |

- A parameter that nothing declares is for administrators only.
- The permissions apply where values are shown or received: API and forms. Server code reads
  every value, so a report has the same header whoever prints it.
- A default value of a worktable field that names a parameter puts it in the record, where
  whoever sees the sheet sees it, whatever `user_read` says.
- Type and permissions come only from the plugin definitions (`params.xml`): neither the API
  nor the page changes them. A parameter created by hand stays a `text` one for
  administrators.

## Types

| Type | Control | Check on save |
| --- | --- | --- |
| `text` | text field | length |
| `url` | text field | empty, or an `http`/`https` address |
| `integer` | number field | a whole number |
| `boolean` | checkbox | `0` or `1` |
| `image` | list of the files in `var/templates/images/<lang>/` | the file exists |
| `model` | list of the print models with a given prefix | the model exists |

The options of a `model` are the `<prefix>_*.xml` files that `getXmlTemplatePath()` can find
(`var/templates/<lang>/` and `templates/<lang>/` of the plugins), saved without `.xml` as
today. `form_template_file_listbox` cannot be used as it is: it lists the models of the
worktable page it is on.

## Names

They are **parameters** (`params`) everywhere: table, class, routes, page. "Template" stays for
the print models. The context of today's values is `app`, in place of `template`: the table has
not been released, so no row has to be migrated.

## Definitions

A plugin declares its parameters in `conf/params.xml`:

```xml
<params>
  <param name="comune" type="text" maxlength="200" userRead="true">
    <label lang="it">Comune</label>
    <default>Ornate</default>
  </param>
  <param name="modelloattestatomezzi" type="model" prefix="mezzi">
    <label lang="it">Modello attestato mezzi</label>
    <default>mezzi_Modulo A</default>
  </param>
  <obsolete name="chiave_mappa_google"/>
</params>
```

Parameters may be put in groups, which the page shows under a title of their own:

```xml
<params>
  <group id="event">
    <label lang="it">Dati intervento</label>
    <param name="comune" type="text"/>
  </group>
</params>
```

A group is presentation only, like the labels: nothing about it is stored. A parameter outside
every group is shown without a title.

- `context` defaults to `app`, `userRead` and `userWrite` to false, `localized` to false.
- The order of the form is the order of the file.
- The default value of a parameter is its `<default>` element; `<default lang="it">` wins
  over the one without `lang` in an installation of that language. `<default/>` is an empty
  value, no `<default>` at all is no default.
- What a plugin does not declare here is not installed: there are no default files.
- Two plugins that declare the same `context` and `name` share the value.

## Code

`CamilaParams` (`camila/params.class.inc.php`) is the only code that touches the table.

- It loads the whole table with one query the first time a request asks for a value, keeps it
  in memory for that request, and drops it after a write. There is no cache between requests:
  the table has tens of rows, and several PHP processes would have to be told of each change.
- A value for the requested language wins over the one with `lang = ''`.
- Writes are prepared statements, so that an empty value stays an empty string.
- `CamilaTemplate::getParameters()` and `setParameter()` keep their signatures and use the
  context `app`: dashboards and reports do not change. The class keeps its name, as it also
  finds the print models.
- `camila_parse_default_expression()` takes its values from `CamilaParams` instead of reading
  the files.
- `CamilaPrintTemplate` (`camila/export/print_template.class.inc.php`) reads the print models.
  A model writes a parameter as `${param:<name>}`. An include of
  `var/templates/<lang>/<name>.txt`, as older and customized models have, gives the same value.
  In both cases the value is escaped and converted to ISO-8859-1, like the values of the sheet
  columns, so that `&`, `<` and accented letters come out as typed.

## API

| Route | Who | Answer |
| --- | --- | --- |
| `GET /params` | signed-in users | what the user may read |
| `GET /params/<name>` | signed-in users | one parameter; 404 if missing or not readable |
| `PUT /params/<name>` | administrators, or `user_write` | saves `{"value": ...}` |

Query parameters: `lang` (checked as today), `context` (default `app`) and, on the list,
`plugin`.

```json
{
  "lang": "it",
  "params": [
    {
      "name": "modelloattestatomezzi",
      "plugin": "segreteria-campo",
      "group": { "id": "models", "label": "Modelli di stampa" },
      "label": "Modello attestato mezzi",
      "type": "model",
      "value": "mezzi_Modulo A",
      "writable": true,
      "options": ["mezzi_Modulo A"]
    }
  ]
}
```

- `value`, `type` and `writable` come from the table and the user; `label`, `maxlength`,
  `options` and the order come from `params.xml` and the files. The label of a parameter
  without one is its name.
- An administrator also gets a parameter a plugin declares and the table does not have yet
  (the plugin files were updated and the plugin not installed again), with an empty value:
  saving it creates it.
- Names listed as obsolete are left out.
- `context` cannot begin with `_`: those are the framework's own rows.
- `group` is `null` for a parameter outside every group.
- `options` is given for `model` and `image` only.
- With `plugin`, the list has the parameters that plugin declares, in its order, and for an
  administrator also the ones no plugin declares, last, with `"plugin": null`: those imported
  from old files or created through the API, and those of a plugin without `params.xml`.
- `PUT` answers 400 when the value does not suit the type, with the reason in `message`; 403
  when the parameter is readable but not writable; 404 when it is hidden or, for a user who is
  not an administrator, missing. Only administrators create a parameter, always a `text` one
  for administrators only.

`GET /templates`, `GET /templates/<name>` and `PUT /templates/<name>` stay as aliases of the
`app` context, with their answers of today (a missing name is 200 with an `error` field): the
Smart Assistant and scripts written for them keep working.

## Generic page

One SPA edits the parameters of the plugin that opens it. It lives in the `worktable` plugin,
which already holds the generic pages: `app-params.js`, `views/params/`, its texts, guide and
specifications, as in `specs/framework/plugin-spa-guidelines.md`.

A plugin adds a dashboard of a few lines, so the page keeps the tabs of that plugin:

```php
$camilaUI->mountMiniApp('worktable', '/app-params.js', '/app.css',
    ['i18n' => 'params.', 'config' => ['paramsPlugin' => basename(__DIR__)]]);
```

- The page shows what `GET /params?plugin=<paramsPlugin>` returns, with the control of the
  [type](#types). It decides nothing about permissions: what is not writable is shown as
  text.
- Each group is shown in a block with its title, in the order the groups first appear.
- It saves with one `PUT` for each field that changed, and shows the error beside the field
  that was refused. Fields that did not change are never sent.
- Parameters of no plugin are under a heading of their own, which only administrators get.
- Images are still uploaded from the page that does it today.

In Segreteria Campo `dashboard_05` becomes that mount and keeps its id, so the links and the
guides that point to it still work. Its tab is for administrators: when a parameter first has
`userWrite`, the plugin adds an entry outside that tab for the same page.

## Migration

1. The first time the table is read, import `var/templates/<lang>/*.txt`, skipping obsolete
   names, with the type and permissions that the installed plugins declare. A row
   (`context` `_system`) records that the import is complete; until then every request tries
   again.
   A name that is not `localized` gets `lang = ''`, taking the value of the language of the
   application; differing values in other languages are written to the log.
2. The import inserts only what is missing and accepts a duplicate key as already done, as
   two PHP processes can run it at the same time.
3. From then on the table is the only source. The files of `var/templates` are left on disk
   and no longer read; there is no sync back. Going back to an older version therefore shows
   the values as they were at the upgrade.
4. Installing a plugin, or installing it again, inserts the missing parameters and updates
   type and permissions from `params.xml`, never values. Updating an installation keeps the
   values too.
5. Remove `CAMILA_TABLE_TEMPL`, `camila_template_params` and the sync in
   `cf_worktable_rebuild`.

## Reset

An explicit reset of a plugin is the only operation that overwrites values: it puts back the
defaults of `params.xml` for the parameters of that plugin. A parameter without a `<default>`
keeps its value.

## Segreteria Campo

Proposed definitions, in form order:

| Name | Type | `userRead` |
| --- | --- | --- |
| `evento`, `comune`, `segreteriacampo`, `nomecampo` | `text` | yes |
| `logo`, `logo2` | `image` | no |
| `modelloattestatovolontari` | `model`, prefix `volontari` | no |
| `modelloattestatomezzi` | `model`, prefix `mezzi` | no |
| `modelloaccreditamentovolontari` | `model`, prefix `volontari attesi` | no |
| `modelloaccreditamentomezzi` | `model`, prefix `mezzi attesi` | no |
| `modellouscitavolontaripermissione` | `model`, prefix `volontari` | no |
| `prefissocodiceabarre`, `data` | `text` | no |
| `URL_geotracker`, `host_geotracker` | `url`, `text` | no |
| `chiave_mappa_google` | obsolete | |

No parameter is writable by other users to begin with. `comune` must be readable: the Smart
Assistant asks for it through the API, for every user, to warn that the event is not set up.

## Tests

With `--db=sqlite`, `grugletdb` and `mysql`:

- each row of the permission table, through `/params` and `/templates`;
- `GET /params?plugin=`: order, labels, options, parameters of no plugin;
- the page, in a browser: each control, a refused value, a user who may write one parameter;
- a save by a user who may write one parameter leaves the others as they were;
- the import: values, empty values, obsolete names, run twice;
- a default value that names a parameter, in a new record;
- a print model that writes or includes a parameter, with characters XML reserves;
- installing a plugin again keeps the values, a reset puts the defaults back;
- the existing test of the `lang` check.
