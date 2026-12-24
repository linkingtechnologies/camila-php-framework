# Camila Framework — Report XML Guide

Report files are XML documents that define the queries and visual elements rendered
by `CamilaReport`. They live in:

```
app/<plugin>/reports/<lang>/
```

The same XML config drives all supported output formats: **HTML** (browser view),
**PDF**, **Word (.docx)** and **ODT**.

---

## Minimal structure

```xml
<?xml version='1.0' standalone='yes' ?>
<reports>
  <report>
    <id>1</id>
    <query>SELECT category, COUNT(*) AS total FROM volunteers GROUP BY category</query>
    <graphs>
      <graph>
        <id>1</id>
        <type>table</type>
        <title>Volunteers by category</title>
      </graph>
    </graphs>
  </report>
</reports>
```

A single report file can contain multiple `<report>` blocks. Each block is rendered
as a separate section in the output document.

---

## `<groups>` — who may see a report

Without it, everybody who can open the page sees the report. With it, only the administrators and
the user groups listed (comma separated) do; an empty element means administrators only. It goes
under `<reports>`, for the whole file, or under a single `<report>`; both apply.

```xml
<reports>
  <groups>default</groups>          <!-- the file: administrators and group "default" -->

  <report>
    <groups></groups>               <!-- this block: administrators only -->
    ...
  </report>
</reports>
```

The server drops what the user may not see before running its queries, in every output format, so
typing the address of the report does not help. A user who may see nothing gets the "page forbidden"
message. The group is the one of the user's record (`grp`).

## `<report>` — report block

| Element              | Required | Notes |
|----------------------|----------|-------|
| `<id>`               | Yes      | Unique identifier within the file. Any string (`1`, `r2`, `c04`, …). |
| `<query>`            | Yes*     | SQL query. Use `${TABLE.COLUMN}` Worktable placeholders resolved by the framework. |
| `<graphs>`           | Yes      | Contains one or more `<graph>` elements. |
| `<pageBreakBefore>`  | No       | `true` inserts a page break before this report block in all output formats. |

> `*` `<query>` can be left empty (`<query/>`) when driver-specific variants are
> provided (see [Driver-specific queries](#driver-specific-queries)).

---

## Driver-specific queries

When MySQL and SQLite require different syntax (date formatting, string functions…),
provide both variants. The engine picks the first one that matches the active driver
and ignores the other. A generic `<query>` can coexist as a fallback.

```xml
<report>
  <id>3</id>
  <query/>   <!-- empty fallback, overridden below -->
  <mysqlQuery>
    SELECT DATE_FORMAT(date_col, '%e/%c') AS dt, description FROM log ORDER BY dt
  </mysqlQuery>
  <sqliteQuery>
    SELECT strftime('%d/%m', date_col) AS dt, description FROM log ORDER BY dt
  </sqliteQuery>
  <graphs>…</graphs>
</report>
```

Selection order: `mysqlQuery` → `sqliteQuery` → `query`.

---

## `<graph>` — visual element

Each `<graph>` inside `<graphs>` defines one visual element (chart or table).
Multiple graphs in the same report are displayed side-by-side.

| Element   | Required | Notes |
|-----------|----------|-------|
| `<id>`    | Yes      | Unique within the report (e.g. `1`, `2`). |
| `<type>`  | Yes      | `pie` · `bar` · `table` · `text` |
| `<title>` | Yes      | Heading shown above the element. |

---

## Graph types

### `pie` and `bar` — charts

Renders a pie or bar chart image from a **two-column query** (label, value).

```xml
<graph>
  <id>1</id>
  <type>pie</type>
  <title>Volunteers by province</title>
  <width>500</width>    <!-- image width in pixels -->
  <height>400</height>  <!-- image height in pixels -->
</graph>
```

```xml
<graph>
  <id>1</id>
  <type>bar</type>
  <title>Registered vehicles by province</title>
  <width>500</width>
  <height>200</height>
</graph>
```

The query must return exactly two columns: the first is used as the label,
the second as the numeric value.

Charts are drawn by `camila/chart/CamilaChart.php`. `<width>` is kept, while `<height>` is a
target: the image grows for the legend of a pie and for long bar charts. Bars become
horizontal when there are more than 10, or when the labels do not fit under them.

A bar chart shows at most 30 bars and a pie at most 24 slices: the smallest values are summed
into "Altri". Put a `table` graph next to the chart to list every row. In PDF, Word and ODT a
tall chart is scaled down to stay within one page.

```sql
SELECT province, COUNT(*) AS total FROM volunteers GROUP BY province
```

> `<filename>` is accepted in the XML for compatibility but is ignored —
> the engine computes the image path internally.

---

### `table` — data table

Renders the full query result as a formatted table.

```xml
<graph>
  <id>2</id>
  <type>table</type>
  <title>Accredited volunteers</title>
  <sum>1</sum>
  <hideFirstColumn>true</hideFirstColumn>
  <columnWidths>10,30,30,30</columnWidths>
</graph>
```

| Element             | Default | Notes |
|---------------------|---------|-------|
| `<sum>`             | `0`     | `1` appends a totals row summing all numeric columns. |
| `<hideFirstColumn>` | `false` | `true` hides column 0 from header and rows. Useful when the first column is a sort key (e.g. a raw timestamp) that should not be shown. |
| `<columnWidths>`    | equal   | Comma-separated percentages for Word/ODT output. Must match the number of **visible** columns. Ignored in HTML/PDF. |

#### Combining a chart and a table

Place both graphs in the same `<report>` and they will appear side-by-side:

```xml
<graphs>
  <graph>
    <id>1</id>
    <type>pie</type>
    <title>By province</title>
    <width>500</width>
    <height>400</height>
  </graph>
  <graph>
    <id>2</id>
    <type>table</type>
    <title>By province</title>
    <columnWidths>50,50</columnWidths>
    <sum>1</sum>
  </graph>
</graphs>
```

---

### `text` — free HTML block

Renders a raw HTML template. Column values from the query replace `${0}`, `${1}`, …
(0-based column index). Only the first result row is used.

```xml
<graph>
  <id>1</id>
  <type>text</type>
  <title>Summary</title>
  <html><![CDATA[
    <p>Total volunteers: <strong>${1}</strong></p>
  ]]></html>
</graph>
```

---

## Optional extensions

### `<style>` — custom table CSS

Applies inline CSS to the HTML `<table>` element (HTML and PDF output only).

```xml
<style>width:100%;font-size:9pt</style>
```

### `<barcodeColumn>` — 1-D barcode in a column

Draws a 1-D barcode, as an image above its value, in the specified column of a `table` graph.
Works in PDF, Word and ODT output.

```xml
<barcodeColumn>2</barcodeColumn>       <!-- 0-based, counts all columns including hidden ones -->
<barcodeType>C39</barcodeType>
<barcodeSize>0.5</barcodeSize>
<barcodeHeight>2</barcodeHeight>
```

`barcodeType` is `C39` (or `code39`), `C39E` (or `code39extend`), or another type of
tc-lib-barcode, such as `C128` or `EAN13`. At `barcodeSize` 1 the narrowest bar is 0.381 mm wide;
at `barcodeHeight` 1 the bars are 10 mm high, times the size. A value the type cannot encode is
shown as text only.

## PDF output

The PDF is made by `CamilaPdf` on tc-lib-pdf, A4 portrait, with DejaVu Sans. It understands a
part of HTML and CSS: in `text` graphs and in `headerHtml` keep to tables, simple blocks, bold,
colours, sizes and images. `<pagebreak />` starts a new page. An image wider than the page is
narrowed; inside a table cell, give its `width`.

### `<component>` — a column computed in PHP

In a `table` graph, adds to the rows of the query a column that SQL cannot compute. The other
elements see it as the last column, so `<qrcodeColumn>` can draw it.

```xml
<component name="numeric-code" source="Organization" column="Code" digits="8" context="organization"/>
```

`numeric-code` is the only component. It writes in `column` a numeric code derived from the column
`source` of the query, as `CamilaCode::numeric()` does:

- the same text gives the same code in every installation, whatever its capitals and extra spaces;
- the default key is public, so anybody who knows the text can compute the code. For private codes
  put a secret of your own in `code.key` in the var folder, by hand: copy it to every installation
  that must show the same codes, and keep it with the database, or the codes change;
- `context` says what the text is, so that equal texts of different kinds differ; a page or an API
  that shows the same codes must pass the same `context` and `digits`;
- `digits` goes from 4 to 12, 8 by default. Two texts with the same code are very unlikely, not
  impossible;
- an empty text gets no code.

An unknown component, or a missing `source`, `column` or `context`, stops the report with an error.

### `<qrcodeColumn>` — QR code in a column

Renders a QR code image in the specified column of a `table` graph.
Works in all output formats (HTML, PDF, Word, ODT).

```xml
<qrcodeColumn>2</qrcodeColumn>   <!-- 0-based, counts all columns including hidden ones -->
<qrcodeSize>80</qrcodeSize>      <!-- output image size in pixels (default: 80) -->
<qrcodeLevel>M</qrcodeLevel>     <!-- error correction: L | M | Q | H (default: M) -->
<qrcodePadding>4</qrcodePadding> <!-- cell padding in pixels (default: 4) -->
```

---

## Complete example

The report below mirrors `02_Finale.xml` from the segreteria-campo plugin.
It demonstrates driver-specific queries, a hidden sort column, column widths,
and a combined pie+table layout.

```xml
<?xml version='1.0' standalone='yes' ?>
<reports>

  <!-- Report 1: organisations by province — pie chart + table side by side -->
  <report>
    <id>1</id>
    <query>
      SELECT ${VOLUNTEERS.PROVINCE} AS 'PROVINCE',
             COUNT(DISTINCT ${volunteers.ORGANISATION}) AS 'NUM. ORGANISATIONS'
      FROM ${VOLUNTEERS}
      GROUP BY ${volunteers.PROVINCE}
      ORDER BY ${volunteers.PROVINCE}
    </query>
    <graphs>
      <graph>
        <id>1</id>
        <type>table</type>
        <title>Accredited organisations by province</title>
        <columnWidths>50,50</columnWidths>
        <sum>1</sum>
      </graph>
      <graph>
        <id>2</id>
        <type>pie</type>
        <title>Accredited organisations</title>
        <width>500</width>
        <height>400</height>
      </graph>
    </graphs>
  </report>

  <!-- Report 2: chronological log — starts on a new page, hidden sort column, driver-specific date format -->
  <report>
    <id>2</id>
    <pageBreakBefore>true</pageBreakBefore>
    <query/>
    <mysqlQuery>
      SELECT ${LOG.timestamp} AS TS,
             DATE_FORMAT(${LOG.timestamp}, '%e/%c %H:%i') AS 'Date/time',
             ${LOG.description} AS 'Description'
      FROM ${LOG}
      ORDER BY TS
    </mysqlQuery>
    <sqliteQuery>
      SELECT ${LOG.timestamp} AS TS,
             CAST(strftime('%d', ${LOG.timestamp}) AS INTEGER) || '/' ||
             CAST(strftime('%m', ${LOG.timestamp}) AS INTEGER) || ' ' ||
             strftime('%H:%M', ${LOG.timestamp}) AS 'Date/time',
             ${LOG.description} AS 'Description'
      FROM ${LOG}
      ORDER BY TS
    </sqliteQuery>
    <graphs>
      <graph>
        <id>1</id>
        <type>table</type>
        <title>Recorded activities</title>
        <hideFirstColumn>true</hideFirstColumn>   <!-- hide the raw TS sort column -->
        <columnWidths>20,80</columnWidths>
      </graph>
    </graphs>
  </report>

</reports>
```

---

## Tips

- **Column placeholders** use the form `${TABLE.COLUMN}` (Worktable placeholders
  resolved by the framework before the query is executed). Table and column names
  are case-insensitive.
- **`<sum>`** only totals columns whose values are numeric. Non-numeric cells
  are left blank in the totals row.
- **`<columnWidths>`** percentages must add up to 100 and must match the number
  of visible columns (after `<hideFirstColumn>` is applied). They affect Word/ODT
  only; HTML and PDF use the browser/renderer defaults.
- **`<qrcodeColumn>` and `<barcodeColumn>`** indices count from 0 and include
  the hidden column if `<hideFirstColumn>true</hideFirstColumn>` is set.
- Comments (`<!-- … -->`) are allowed anywhere in the XML and are a good way
  to disable a report block without deleting it.
