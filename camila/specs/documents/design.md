# Documents page (`cf_docs.php`)

Read-only list of the exported files under `CAMILA_FM_ROOTDIR`, and their download.
Code: `views/cf_docs.inc.php`. Changed on 2026-12-12: it replaces the web file manager of
`fm.class.inc.php`, which read, deleted and uploaded files at any path named by the request.

* Listed: `xlsx`, `xls`, `csv`, `pdf`, `rtf`, `ods`, also in subfolders (5 levels). Not listed:
  hidden files, links, any `attachments` folder (the API serves those with its own permissions).
* `?camila_download=<relative path>` is served only if the path is one of the listed entries, so
  no path on disk is built from the request.
* Users with `group` visibility see `CAMILA_FM_ROOTDIR/<group>` only.
* Every logged-in user who can open the page sees the whole list, as before.
* No upload, delete or folder creation.

`CamilaFileManagement` keeps only the helpers used by the installer, the plugin installer and the
reset page: `copyFiles`, `listDir`, `listDirAux`, `deleteFiles`. `js/camila_fm.js` and
`css/fm.css` are removed.

## Exports are never saved on the server

Since 2026-12-12 the export options page has no "action" choice: every export (CSV, XLSX, ODS, PDF,
RTF) is sent to the browser. The "save to documents" and "send by mail" paths were removed from
`export.php`, `header.php`, `footer.php`, `camila_hawhaw.php` and the exporters, so a request that
still carries `camila_export_action` is just a download. `CAMILA_FM_EXPORT_SAVETO_DISABLED` is no
longer read.

`camila_export_filename` comes from the request and only names the download
(`camila_export_safe_filename` removes separators, control characters and leading dots). The PDF
export ignores it and sends `file.pdf`, as before.

So this page only lists files saved by earlier versions.
