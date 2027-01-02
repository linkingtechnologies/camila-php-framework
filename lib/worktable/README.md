# linkingtechnologies/worktable

> Draft description, to be revised.

A PHP library for metadata-driven tables: tables that are defined at run time and exist as real database
tables, not as entity-attribute-value rows. From a definition it creates the table and later changes it
while keeping the data: new columns are added, removed columns keep their values, a type change is
refused when a value cannot be converted, and only one update of a table runs at a time. It works with
SQLite, MySQL and GrugletDB through ADOdb, and depends on no framework. With SQLite or GrugletDB it needs
no database server. It also keeps the definitions, checks what
is asked of them and holds the rules of the rows; reading and writing the rows is left to the application.

**Status: the five steps are done.** The code left the Camila PHP Framework one step at a time, without
copies. Next, the folder becomes its own repository (`git subtree split --prefix=lib/worktable`) and the
framework requires it with Composer.

## Layout

```
lib/worktable/
  README.md
  LICENSE, COPYING
  composer.json   name linkingtechnologies/worktable, licence LGPL-3.0-only, PSR-4 LinkingTechnologies\Worktable\ -> src/
  schema/         XML of the two catalogue tables, loaded by the installer with those of the framework
  src/
```

`lib/` is already copied into every build by peichp. While the folder is here, `camila/autoloader.inc.php`
registers the namespace (from `__DIR__`, not from the relative `CAMILA_LIB_DIR`).

## Licence

LGPL-3.0-only, as GrugletDB. The framework, where the code comes from, is GPL-3.0-or-later: what moves
here is its author's own code, offered under the LGPL from now on.

The function that removes accents came from WordPress (GPL) and did not move: `Names::withoutAccents`
is new, with its letters generated from the Unicode Character Database (`src/Letters.php`). Names must
not change, so it simplifies the same letters as the old one: the two were compared by running them,
on every character of the Basic Multilingual Plane in Italian and German (combining marks aside) and on
the texts of the spreadsheets and XML files of the projects, with no difference. One thing differs:
accents typed as separate characters are now removed also without the `intl` extension, as they
already were with it.

The list of reserved words credits a Drupal page; it is a list of SQL keywords.

## Another language

A version of the package in Python writes `Schema` and `Database` again, for MySQL, SQLite and
GrugletDB, and translates the rest. A test keeps ADOdb and the differences between databases inside
those two (`tests/cases/worktable_package.php`).

Translate with care where the languages differ without an error: `strtolower` changes ASCII letters
only, and `\d` in a pattern means the ten ASCII digits. Shared test cases are still to be written.

## Rules

- Nothing in `src/` uses `CAMILA_*` constants, `$_CAMILA` or `camila_*` functions, prints, redirects or
  reads the request. A test of the framework fails when it does (`tests/cases/worktable_package.php`).
- **Move, then change.** A step keeps the behaviour, the database format, the table and column names and
  the API answers. New behaviour (constraints in the records API, ids by `uuid`) comes later.
- The database stays **ADOdb**: a move is not a rewrite. Data tables are written with its data
  dictionary, part of ADOdb itself; the XML schema library, a layer above it, is not used (the statements
  were compared with those it produced, on SQLite, GrugletDB and the MySQL dictionary).
- One step, one commit: the code leaves the framework in the same commit that adds it here.
- The classic pages keep calling `configurator`, whose public methods become one-line delegates.

## What the package receives

| Given by the host | Today |
|---|---|
| ADOdb connection | `$_CAMILA['db']` |
| Names of the catalogue tables, prefix of the data tables | `CAMILA_TABLE_WORKT`, `_WORKC`, `_WORKP` |
| Name of the column id sequence | `CAMILA_APPLICATION_PREFIX . 'worktablecolseq'` |
| Folder of the lock files | `CAMILA_WORKTABLES_DIR` |
| Language of the names (accents are removed by language) | `CAMILA_LANG` |
| Largest worktable id | 99, the number of classic pages |
| Hooks: after apply, after delete | scripts, menu, titles, bookmarks |

The catalogue tables keep their columns. The package uses those of the definition; the host fills the
ones that are its own (`scriptname`, `filename`, `sheetnum`, menu category and the like).

## Boundaries

Method names are those of `camila/datagrid/configurator.class.php`, unless another class is named.

**Moves**

| Part | Methods |
|---|---|
| Types and names (done) | `schema_type`, `value_fits`, `get_field_name`, `check_fieldname`, the reserved words, default sizes, the types of `fieldTypes`; from `CamilaWorkTable`: `getSheetApiName`, `removeSpaces`, `remove_accents` and its helpers, `columnEntry`, `getUniqueSheetTitle`, `REMOVED_COLUMN` |
| Tables (done) | `physical_types`, `needs_new_table`, `add_columns`, `table_matches`, `row_blocks`, `drop_table`, `empty_to_null`, `check_values`, `check_types`, `stop_if_rows_left_in`, `one_update_at_a_time`, `get_xml_schema_tag`, `uses_sqlite_sql`, `execute`, `write`, `definition_rows`, `live_columns`, the table part of `update_table` |
| Definitions (done) | `add_column`, `mark_changed`, `remove_column`, `addColumn`, `updateColumn`, `removeColumn`, `column_record`, `column_row`, `column_definition`, `check_column_name`, `check_column_label`, `check_separators`, `check_lookup`, `text_value`, `only_keys`, `worktable_label`, `insert_worktable`, `worktableList`, `worktableDefinition`, `emptyWorktable` |

**Split**: the package does the data, the framework adds menu and pages.

| Method | Package | Framework |
|---|---|---|
| `apply`, `update_table` | lock, schema, rows, `applied_to_database` | scripts, titles of the menu |
| `applyWorktable` | checks, defaults, apply | puts a new worktable in the menu |
| `createWorktable`, `finish_worktable` | catalogue and columns, undone on failure | category |
| `updateWorktable` | label, description, sequence, visibility filter, order, permissions | category, menu |
| `deleteWorktable`, `delete_worktable`, `drop_worktable` | data table, temporary table, catalogue | bookmarks, menu, scripts |
| `worktableList` | everything but the category | the category, read from the menu |

**Rows.** PHP-CRUD-API, as changed inside `api.include.php`, stays the records API of the framework: routes,
filters, ordering, pagination, joins, authentication and answers. The rules it had of its own for the data
tables are the package's:

| Rule | Package | Framework |
|---|---|---|
| System columns of a new and of a changed row, and the statements that write | `Writer` (with `Rows::inserted`, `Rows::updated`) | who the user is, whether there is a uuid, which rows may be written |
| Numbers of the rows | `Writer::number`, `raise` | the name of the counter |
| The uuid as identifier | `Rows::isUuid`, `withUuidAsId` | whether it is used |
| Who reaches which rows | `Visibility`, `Rows::visibility`, `restricted` | the words that mark a column, who the user is |
| What a user may do with them | `Permissions` | who is an administrator |

The columns that say whose a row is come from the definition, not from the generated scripts: a mark
changed in a worktable counts at once for the records API, and for the classic list page once the worktable
has been updated. `Catalogue::columnOptions` reads them once per request; nothing is kept between requests,
where a stale answer would show rows to the wrong user.

What a user may do (create, update, delete) comes from the definition too: the records API asks
`Permissions`, which reads the settings through `Catalogue::rowSettings`, once per request. The classic pages
have theirs written in them.

**Stays**, by name:

- Scripts and classic pages: `create_script_from_template`, `create_all_scripts`, `get_form_element`,
  `escape`, `ends_with`, `configure_columns`, `configure_table`, `admin`, `admin_categories`,
  `operation`, `start_wizard` and the `camila_*` functions of the file.
- Spreadsheets: `xls_import`, `importXlsData`, `xls_read`, `xls_count_sheets`, `creation_failed`,
  `read_spreadsheet`, `write_spreadsheet`, `is_configuration_sheet`, `createWorktableFromSpreadsheet`.
- Menu and categories: `category_page`, `menu_parents`, `publish_in_menu`, `hide_unused_categories`,
  `name_category_in_worktables`, `categoryName`, `categoryList`, `updateCategory`.
- Translations (`translation_init`, `camila_get_translation`, `camila_get_translation_array`,
  `camila_information_text`), login and permissions of users, the REST API.

`createWorktableFromSpreadsheet` stays and asks the package for the rest: `Worktables::insert` and `finish`,
and the checks of `Input`.

## Public API

- `Worktables`: the worktables. `all`, `get`, `create`, `update`, `apply`, `truncate`, `delete`; `insert` and
  `finish` for a host that fills a new one its own way; `write`, which writes the data table whatever the
  definition says.
- `Columns` (`$worktables->columns($id)`): `add`, `change`, `remove`, and `insert` without checks.
- `Rows`: what is written in the system columns, the uuid as identifier, the rows a user reaches.
- `Visibility` (built with the words of the application): `marks`, and `columns($catalogue, $id)`.
- `Permissions`: `of($catalogue, $id, $administrator)`, what a user may do with the rows.
- `Records` (`Records::open(...)`, for an `Actor`): `get`, `find`, `version`, `create`, `createMany`,
  `update`, `delete`, `can`, on the rows that actor reaches ([ROWS.md](ROWS.md)).
- `Writer` (a data table, by the names of its columns): `newRow`, `changedRow`, `number`, `raise`, `insert`,
  `update`, `delete`. No checks and no permissions: for a caller that has its own, as the records API.
- `Rules` (built with the columns of a definition): `forCreate`, `forUpdate`, what a row may hold
  ([ROWS.md](ROWS.md)).
- `Host`: what the application does beside the data. It is given to `Worktables`.
- `Input`: the checks of what is given for a definition.
- `Catalogue`: the two tables of the definitions.
- `Tables`: writes the data table of a worktable from its definition, one update at a time.
- `Schema`: everything that differs from a database to another, reading and changing the structure of a
  table. `Tables` decides what to do, `Schema` knows how.
- `Types`, `Names`, `Column`: types, names, and what the API says of a column.
- `Database`, `Lock`: the queries through the ADOdb connection, and the lock files.
- `InvalidDefinition`, `Conflict`, `StorageError`: see below.

```php
$database = new Database($adodb);
$catalogue = new Catalogue($database, $worktablesTable, $columnsTable, $columnSequence);
$tables = new Tables($database, $catalogue, new Lock($lockFolder), $dataTablePrefix);
$worktables = new Worktables($catalogue, $tables, $host, $nameLanguage, $largestId);

$made = $worktables->create(array('label' => 'Materials',
    'columns' => array(array('label' => 'Quantity', 'type' => 'integer'))), $language);
$worktables->columns($made['id'])->add(array('label' => 'Note'));
$worktables->apply($made['id'], $language);
```

A definition is given and returned as the arrays the API uses. `configurator` is the host of the framework:
its public methods call these, and its methods of `Host` write the menu, the scripts and the bookmarks.

The host is called in this order when a worktable is deleted, while no other request updates it: the data
table is dropped (when it cannot be, the definition stays), `deleting`, the definition goes, `deleted`.

## Errors

The exceptions extend the ones thrown today, so the `catch` blocks of `cf_handlers.inc.php` stay.

| Exception | Extends | HTTP |
|---|---|---|
| `InvalidDefinition` | `InvalidArgumentException` | 400 |
| `InvalidRecord` | `InvalidArgumentException` | 400 |
| `InvalidQuery` | `InvalidArgumentException` | 400 |
| `Conflict` | `DomainException` | 409 |
| `Forbidden` | `DomainException` | 403 |
| `StorageError` | `RuntimeException` | 500 |

`Conflict` carries a reason (`busy`, `rows_left`, `invalid_values`, ...) and its details. The messages
are English; the framework translates by reason `busy` and `rows_left`. `CamilaWorktableConflict` is gone: no caller was left, plugins included.
The other reasons name what the definition runs into: see `Conflict`.

## Steps

Each step ends with the whole suite on SQLite and GrugletDB; MySQL runs in CI.

| Step | Content | Covered by | To add first |
|---|---|---|---|
| 1 | This design | | |
| 2 | Folder, autoload, `composer.json`, rule test; types and names | field types, a column of each type, rename | names of accented labels, in each language in use |
| 3 | Tables, apply, lock; `Conflict` | apply, type changes, large table, lock | |
| 4 | Definitions, catalogue schema, `Host` | the tests of `worktables_api.php` and `worktables.php` | the order in which the host is called on delete |
| 5 | Rules of the rows, out of the customised PHP-CRUD-API in `api.include.php` | `api.php` | |

## Open decisions

- **A second mapping of types.** `camila_worktable_get_schema_type` (`camila/camila.php`) repeats
  `Types::schemaType` without `float` and `html-textarea`. It was left alone: using the other one
  changes behaviour.
- **ADOdb.** The framework pins a `dev-master` commit; the constraint of the package must accept it.
- **Catalogue tables.** The installer of the framework loads `schema/` with its own tables
  (`camila_table_schema_files`). A repository of its own needs a few lines to create them.
- **Reading and writing rows.** The package has the rules, not the queries. The design of its own
  operations is in [ROWS.md](ROWS.md).
- **"Personal" visibility without a VP column.** The classic pages show those users the rows they inserted,
  the records API shows them every row.
