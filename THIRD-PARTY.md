# Third-party code and assets

Camila PHP Framework is released under the GNU General Public License, version 3 or later
(see `LICENSE`). The repository also contains work by others, listed here with its licence.
Licence texts are in `licenses/` or next to the code; the notices inside each file remain valid.

## Composer packages (`vendor/`)

Each package keeps its own licence file. `composer licenses` prints the list with versions.

## Code included in the repository

| Component | Where | Copyright | Licence |
|---|---|---|---|
| PHP-CRUD-API v2 | `camila/api.include.php` | Maurits van der Schee | MIT (`licenses/MIT.txt`) |
| php-cli | `camila/cli/` | Andreas Gohr | MIT (`licenses/MIT.txt`) |
| PHPGraphLib | `camila/export/phpgraphlib/` | 2013 Elliott Brueggeman | MIT (`camila/export/phpgraphlib/LICENSE.txt`) |
| ADOdb XML Schema, modified copy (see the file header) | `camila/db/adodb-xmlschema03.inc.php` | ars Cognita Inc., John Lim and the ADOdb community | BSD 3-Clause or LGPL 2.1 or later (`licenses/BSD-3-Clause.txt`) |
| XML2PDF | `camila/export/xml-2-pdf/` | 2006 Guillaume Luchet | BSD (`camila/export/xml-2-pdf/LICENSE`) |
| EvalMath | `camila/datagrid/evalmath/` | 2005 Miles Kaufmann | BSD 3-Clause (`licenses/BSD-3-Clause.txt`) |
| Validator | `camila/datagrid/validator/` | 2003 Kevin Burke | LGPL (`licenses/LGPL-3.0.txt`) |
| ADOdb plugin of TinyButStrong | `camila/tbs/plugins/tbsdb_jladodb.php` | 2004 Skrol29 | the file states none; TinyButStrong is LGPL-3.0 |
| M2Translator | `lib/m2translator/` | 2005 Martin Grund | LGPL 2.1 or later (`licenses/LGPL-3.0.txt`) |
| MiniTemplator | `lib/minitemplator/` | 2003 Christian d'Heureuse | LGPL (`licenses/LGPL-3.0.txt`) |
| QRcode 0.99, after the scripts of Y. Swetake | `lib/qrcode/` | Laurent Minguet | LGPL (`licenses/LGPL-3.0.txt`) |
| X library 4.17 | `lib/cross-browser.com/` | Michael Foster and contributors | LGPL (`licenses/LGPL-3.0.txt`) |
| jQuery 3.8.0 | `camila/js/jquery/jquery.min.js` | OpenJS Foundation and contributors | MIT (`licenses/MIT.txt`) |
| Poshy Tip 1.1 | `camila/js/jquery/jquery.poshytip.js` | 2010-2011 Vasil Dinkov | MIT or GPL-2.0, used as MIT (`licenses/MIT.txt`) |
| X-editable 1.5.1 | `camila/js/x-editable/`, `camila/css/x-editable/` | 2013 Vitaliy Potapov | MIT (`licenses/MIT.txt`) |
| HTML5 Shiv 3.7.3 | `camila/js/html5shiv/` | @afarkas, @jdalton, @jon_neal, @rem | MIT or GPL-2.0, used as MIT (`licenses/MIT.txt`) |
| Respond.js 1.4.2 | `camila/js/respond.js/` | 2013 Scott Jehl | MIT (`licenses/MIT.txt`) |
| lit-html | `camila/js/lit-html/` | 2017 Google LLC | BSD 3-Clause (`licenses/BSD-3-Clause.txt`) |
| Leaflet 1.9.4, with its images | `camila/js/leaflet/` | 2010-2023 Volodymyr Agafonkin, 2010-2011 CloudMade | BSD 2-Clause (`camila/js/leaflet/LICENSE`) |
| jsQR | `camila/js/jsQR/` | cozmo, https://github.com/cozmo/jsQR | Apache-2.0 (`licenses/Apache-2.0.txt`) |
| Bulma 1.0.4 | `lib/bulma/` | Jeremy Thomas, https://bulma.io | MIT (`licenses/MIT.txt`) |
| flatpickr 4.6.13 | `lib/flatpickr/` | Gregory Petrosyan | MIT (`licenses/MIT.txt`) |

## Fonts and icons

| Asset | Where | Copyright | Licence |
|---|---|---|---|
| DejaVu Sans | `camila/fonts/` | Bitstream, Tavmjong Bah; DejaVu changes in the public domain | `camila/fonts/DejaVuinfo.txt` |
| Remix Icon 4.8.0 | `lib/remixicon/` | RemixIcon.com | Apache-2.0 (`licenses/Apache-2.0.txt`) |
| Silk icons | `camila/images/png/`, see below | Mark James, http://www.famfamfam.com/lab/icons/silk/ | [CC BY 2.5](https://creativecommons.org/licenses/by/2.5/) |

Silk icons, recognised by their file names: `accept`, `add`, `application_icon`, `bullet_add`,
`bullet_error`, `bullet_go`, `bullet_wrench`, `calendar`, `calendar_edit`, `disk`, `folder_go`,
`folder_wrench`, `page_white_wrench`, `resultset_previous`, `table_row_delete`,
`table_row_insert`, `wrench`, `wrench_orange`.

## Origin not yet established

These files carry no notice, and their origin still has to be checked:

- the file type icons `camila/images/png/mt_*.png`;
- the other images of `camila/images/` and `camila/css/img/` not named above;
- `camila/js/sticky-hscroll.js`.
