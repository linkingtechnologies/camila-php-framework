# linkingtechnologies/worktable

Metadata-driven tables: administrators define them at run time, and each one is a real database table.

**Status: step 3 of 5 done**: types, names, data tables and the lock are here. The rest of the code lives in the Camila PHP Framework and moves
into this folder one step at a time, without copies. When the steps are done the folder becomes its own
repository (`git subtree split --prefix=lib/worktable`) and the framework requires it with Composer.

## Layout

```
lib/worktable/
  README.md
  LICENSE, COPYING
  composer.json   name linkingtechnologies/worktable, licence LGPL-3.0-only, PSR-4 LinkingTechnologies\Worktable\ -> src/
  schema/         XML of the two catalogue tables (from step 4)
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

## Rules

- Nothing in `src/` uses `CAMILA_*` constants, `$_CAMILA` or `camila_*` functions, prints, redirects or
  reads the request. A test of the framework fails when it does (`tests/cases/worktable_package.php`).
- **Move, then change.** A step keeps the behaviour, the database format, the table and column names and
  the API answers. New behaviour (constraints in the records API, ids by `uuid`) comes later.
- The database stays **ADOdb**: a move is not a rewrite.
- One step, one commit: the code leaves the framework in the same commit that adds it here.
- The classic pages keep calling `configurator`, whose public methods become one-line delegates.

## What the package receives

| Given by the host | Today |
|---|---|
| ADOdb connection | `$_CAMILA['db']` |
| Names of the catalogue tables, prefix of the data tables | `CAMILA_TABLE_WORKT`, `_WORKC`, `_WORKP` |
| Name of the column id sequence | `CAMILA_APPLICATION_PREFIX . 'worktablecolseq'` |
| Folder of the lock files | `CAMILA_WORKTABLES_DIR` |
| Folder for the temporary schema file | `CAMILA_TMP_DIR` |
| Language of the names (accents are removed by language) | `CAMILA_LANG` |
| Function that runs an ADOdb schema file | `create_table` (`camila/db/schema.inc.php`) |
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
| Definitions | `add_column`, `mark_changed`, `remove_column`, `addColumn`, `updateColumn`, `removeColumn`, `column_record`, `column_row`, `column_definition`, `check_column_name`, `check_column_label`, `check_separators`, `check_lookup`, `text_value`, `only_keys`, `worktable_label`, `insert_worktable`, `worktableList`, `worktableDefinition`, `emptyWorktable` |

**Split**: the package does the data, the framework adds menu and pages.

| Method | Package | Framework |
|---|---|---|
| `apply`, `update_table` | lock, schema, rows, `applied_to_database` | scripts, titles of the menu |
| `applyWorktable` | checks, defaults, apply | puts a new worktable in the menu |
| `createWorktable`, `finish_worktable` | catalogue and columns, undone on failure | category |
| `updateWorktable` | label, description, sequence, visibility filter, order, permissions | category, menu |
| `deleteWorktable`, `delete_worktable`, `drop_worktable` | data table, temporary table, catalogue | bookmarks, menu, scripts |
| `worktableList` | everything but the category | the category, read from the menu |

**Stays**, by name:

- Scripts and classic pages: `create_script_from_template`, `create_all_scripts`, `get_form_element`,
  `escape`, `ends_with`, `configure_columns`, `configure_table`, `admin`, `admin_categories`,
  `operation`, `start_wizard` and the `camila_*` functions of the file.
- Spreadsheets: `xls_import`, `importXlsData`, `xls_read`, `xls_count_sheets`, `creation_failed`,
  `read_spreadsheet`, `write_spreadsheet`, `is_configuration_sheet`, `createWorktableFromSpreadsheet`.
- Menu and categories: `category_page`, `menu_parents`, `publish_in_menu`, `hide_unused_categories`,
  `name_category_in_worktables`, `category_label`, `categoryList`, `updateCategory`.
- Translations (`translation_init`, `camila_get_translation`, `camila_get_translation_array`,
  `camila_information_text`), login and permissions of users, the REST API.

`createWorktableFromSpreadsheet` stays and still needs, public in the package: a new worktable with its
columns (`insert_worktable`, `add_column`, `finish_worktable`) and `text_value`, `check_column_label`,
`check_separators`.

## Public API

Here now:

- `Types`: the types, their database type, their default sizes, what a value of each can hold.
- `Names`: the name in the API, the name of the column of the table, a free title for a worktable.
- `Column`: what the API says of a column.
- `Tables`: writes the data table of a worktable from its definition, one update at a time.
- `Catalogue`: reads the columns of a definition; step 4 adds the rest.
- `Database`, `Lock`: what the package does with the ADOdb connection, and the lock files.
- `Conflict`, `StorageError`: see below.

```php
$database = new Database($adodb);
$tables = new Tables($database, new Catalogue($database, $columnsTable), new Lock($lockFolder),
    $dataTablePrefix, $temporaryFolder, $runSchemaFile);
$tables->apply($id);                   // array('existed' => bool, 'failure' => string)
```

`configurator` calls it, then writes the scripts and the titles of the menu.

A sketch of the rest; the signatures are settled by the step that moves the code.

```php
$worktables = new LinkingTechnologies\Worktable\Worktables($adodb, $config, $hooks);

$worktables->all();                    // worktableList
$worktables->get($id);                 // worktableDefinition
$worktables->create($definition);      // createWorktable
$worktables->update($id, $changes);    // updateWorktable
$worktables->apply($id);               // applyWorktable
$worktables->truncate($id);            // emptyWorktable
$worktables->delete($id);              // deleteWorktable
$worktables->columns($id)->add($column);
```

A definition is given and returned as the arrays the API already uses.

## Errors

The exceptions extend the ones thrown today, so the `catch` blocks of `cf_handlers.inc.php` stay.

| Exception | Extends | HTTP |
|---|---|---|
| `InvalidDefinition` | `InvalidArgumentException` | 400 |
| `Conflict` | `DomainException` | 409 |
| `StorageError` | `RuntimeException` | 500 |

`Conflict` carries a reason (`busy`, `rows_left`, `invalid_values`, ...) and its details. The messages
are English; the framework translates by reason, as it does today for `camila.worktable.busy` and
`camila.worktable.rowsleft`. `CamilaWorktableConflict` is gone: no caller was left, plugins included.
`InvalidDefinition` comes with step 4.

## Steps

Each step ends with the whole suite on SQLite and GrugletDB; MySQL runs in CI.

| Step | Content | Covered by | To add first |
|---|---|---|---|
| 1 | This design | | |
| 2 | Folder, autoload, `composer.json`, rule test; types and names | field types, a column of each type, rename | names of accented labels, in each language in use |
| 3 | Tables, apply, lock; `Conflict` | apply, type changes, large table, lock | |
| 4 | Definitions, catalogue schema, hooks | the tests of `worktables_api.php` and `worktables.php` | the order in which hooks run on delete |
| 5 | Rows: create, read and update, out of the customised PHP-CRUD-API in `api.include.php` | `api.php` | a design of its own |

The catalogue XML moves from `camila/tables/` in step 4; the installer, which loads every file of that
folder, loads `schema/` too.

## Open decisions

- **A second mapping of types.** `camila_worktable_get_schema_type` (`camila/camila.php`) repeats
  `Types::schemaType` without `float` and `html-textarea`. It was left alone: using the other one
  changes behaviour.
- **ADOdb.** The framework pins a `dev-master` commit; the constraint of the package must accept it.
- **Schema files.** `create_table` and the modified copy of `camila/db/adodb-xmlschema03.inc.php` stay
  in the framework, which creates its own tables with them; the package receives the function. In a
  repository of its own the package needs one of its own to offer, and the copy (a fix for PHP 8.4,
  ADOdb issue 1076) or an ADOdb that has it.
- **Rows.** Step 5 is a different job: the records API is third-party code with changes inside.
