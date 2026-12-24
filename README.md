# Camila PHP Framework

**Camila PHP Framework** is an open-source PHP framework designed for rapidly building **data-centric web applications** — dashboards, admin panels, internal tools, and reporting systems — with minimal boilerplate.

At its core is the **Worktable** concept: database tables are described declaratively, and the framework automatically generates the corresponding UI, forms, filters, and CRUD operations. No need to hand-write views or controllers for standard data management.

---

## Core Features

### Data Tables (Worktable)
Each module is a **data sheet** (Worktable), analogous to a spreadsheet tab, automatically rendered from its declarative definition.

- Paginated table view with **column sorting** by clicking headers
- **Column selector** — show/hide columns on the fly
- **Inline editing** — click directly on a cell value to edit it in place
- **Insert / Edit / Delete** per row via dedicated buttons
- Auto-suggest / typeahead on configured fields

### Filters
- Multi-condition filter bar above every table: pick **field → operator → value** (*contains, equals, greater than, …*)
- **Group-by** filter — groups rows by a selected field and shows occurrence counts
- **Starred rows** filter — show/hide records flagged as special
- **Selected rows** filter — show/hide records ticked with a checkmark

### Export
- **XLSX** (MS Excel), **ODS** (LibreOffice), **PDF**, **RTF** (Word / Writer), **HTML** (printable)
- **CSV** — machine-readable and integration-oriented formats
- **Template engine** — apply pre-loaded document templates to produce formatted PDFs (badges with barcodes, certificates, official forms)

### Import
- **Excel import** — load a `.xlsx` file into any data sheet; first row = column headers matching field names

### REST APIs
- Expose any database table as a **JSON / REST endpoint** via the integrated `php-crud-api` layer

### Authentication & Users
- Session-based **multi-user access** (multiple concurrent users)
- Two built-in roles: **operator** (standard) and **administrator**
- Admin-only operations: Excel import, DB structure editing, bulk data reset, locked-field updates
- Per-user **change password** via preferences panel

### Reporting & Dashboards
- Summary **charts and tables** in a dedicated Reports section
- **Export report to PDF** with one click
- **Data integrity checker** — flags anomalies and inconsistencies across sheets

### Navigation & Layout
- Top menu bar with **breadcrumb navigation** sub-bar
- Per-user **preferences** panel (font type & size, password change)
- Row count displayed inline; **"show all pages"** toggle for full-list view

### Internationalisation
- Built-in **English and Italian** language files
- Extensible i18n system

### Plugin System
- Extend the framework with **custom modules** via a dedicated plugin architecture

---

## Technology

- **PHP**
- **AdoDB** for database abstraction (MySQL, PostgreSQL, SQLite, and more)
- **Bulma CSS** + jQuery for the front-end
- **Composer** for dependency management
- Export powered by **FPDF**, **PhpSpreadsheet**, **TBS** template engine, and more

---

## Plugins

An application is the framework plus the plugins installed in `app/<app>/plugins/<id>/`. A plugin brings its
data sheets, dashboards, pages, translations and documentation.

| Plugin | What it is |
|---|---|
| [worktable](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-worktable) | general tools for any application (data explorer, imports, backup, configuration) and the reference for writing plugins |
| [segreteria-campo](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-segreteria-campo) | field operations: check-in, monitoring and check-out of volunteers, vehicles and materials |
| [preaccreditamenti](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-preaccreditamenti) | pre-accreditation of resources for events |

Installing a plugin: copy its repository into `app/<app>/plugins/<id>/`, then from `app/<app>/`:

```
php cli.php init-plugin <id> <lang>
php cli.php generate-plugin-docs <id> <lang>
```

---

## Documentation

| Topic | Document |
|---|---|
| Working on this repository (also for AI agents) | [AGENTS.md](AGENTS.md) |
| Writing plugin SPAs | [plugin SPA guidelines](camila/specs/framework/plugin-spa-guidelines.md) |
| Custom API routes of a plugin | [plugin endpoints](camila/specs/framework/plugin-endpoints.md) |
| Browser API client | [WorkTableClient](camila/specs/api/worktable-client.md) |
| REST API | [records](camila/specs/api/records/design.md), [schema](camila/specs/api/schema/design.md), [attachments](camila/specs/api/attachments/design.md), [import](camila/specs/api/worktable-import/design.md), [users](camila/specs/api/user-management/design.md), [utilities](camila/specs/api/utilities/design.md) |
| Login, sessions, tokens | [specs/auth](camila/specs/auth/) |
| MCP server | [specs/mcp](camila/specs/mcp/design.md) |
| Reports defined in XML | [report XML guide](camila/REPORT-XML-GUIDE.md) |
| Tests | [tests/README.md](tests/README.md) |

---

## License

Camila PHP Framework is free software released under the **GNU General Public License v3** (or later).
See the `LICENSE` file for details.
Third-party code and assets are listed in `THIRD-PARTY.md`.