<?php
/*  This File is part of Camila PHP Framework
    Copyright (C) 2006-2026 Umberto Bresciani

    Camila PHP Framework is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    Camila PHP Framework is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Camila PHP Framework. If not, see <http://www.gnu.org/licenses/>. */

/*
 * Documents: read-only list of the exported files under CAMILA_FM_ROOTDIR, and
 * their download. No upload, no delete, no folder creation.
 *
 * A file is served only when it is one of the listed entries, so no path on
 * disk is ever built from what the request says.
 */

defined('CAMILA_APPLICATION_NAME') or die('No direct script access.');

/**
 * Exported files under $root: relative path => name, size, mtime.
 * Skips hidden files, links and the API attachments (they have their own
 * permissions).
 */
function camila_docs_list(string $root, string $prefix = '', int $depth = 0): array
{
    $dir = $prefix === '' ? $root : $root . '/' . $prefix;
    $entries = is_dir($dir) ? @scandir($dir) : false;
    $list = [];
    foreach ($entries ?: [] as $entry) {
        if ($entry === '' || $entry[0] === '.' || is_link($dir . '/' . $entry)) {
            continue;
        }
        $path = $dir . '/' . $entry;
        $rel = $prefix === '' ? $entry : $prefix . '/' . $entry;
        if (is_dir($path)) {
            if ($depth < 5 && strcasecmp($entry, 'attachments') !== 0) {
                $list += camila_docs_list($root, $rel, $depth + 1);
            }
            continue;
        }
        // With the extended file system the stored name carries a suffix.
        $name = CAMILA_FM_EXTFS_ENABLED ? substr($entry, 0, -CAMILA_FM_PREFIX) : $entry;
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['xlsx', 'xls', 'csv', 'pdf', 'rtf', 'ods'], true)) {
            continue;
        }
        $list[$rel] = ['name' => $name, 'size' => (int) filesize($path), 'mtime' => (int) filemtime($path)];
    }
    return $list;
}

function camila_docs_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$_CAMILA['page']->camila_export_enabled = false;

$camilaDocsRoot = CAMILA_FM_ROOTDIR;
$camilaDocsGroup = ($_CAMILA['user_visibility_type'] ?? '') == 'group' ? (string) $_CAMILA['user_group'] : '';
if ($camilaDocsGroup !== '') {
    $camilaDocsRoot .= '/' . $camilaDocsGroup;
}
$camilaDocs = camila_docs_list($camilaDocsRoot);

if (isset($_REQUEST['camila_download'])) {
    $rel = is_string($_REQUEST['camila_download']) ? $_REQUEST['camila_download'] : '';
    if (!isset($camilaDocs[$rel]) && $camilaDocsGroup !== '' && strpos($rel, $camilaDocsGroup . '/') === 0) {
        $rel = substr($rel, strlen($camilaDocsGroup) + 1);
    }
    if (!isset($camilaDocs[$rel])) {
        camila_error_page(camila_get_translation('camila.pageforbidden'));
    }
    $name = $camilaDocs[$rel]['name'];
    $name = substr(strrchr('/' . $name, '/'), 1);

    while (ob_get_level() > 0 && @ob_end_clean()) {
    }
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . $camilaDocs[$rel]['size']);
    header('Content-Disposition: attachment; filename="' . str_replace(['"', '\\', "\r", "\n"], '_', $name)
        . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    readfile($camilaDocsRoot . '/' . $rel);
    exit;
}

uasort($camilaDocs, function ($a, $b) {
    return $b['mtime'] <=> $a['mtime'];
});

$html = '<table class="table is-fullwidth is-striped is-hoverable"><thead><tr>'
    . '<th>' . camila_docs_escape(camila_get_translation('camila.fm.nameheader')) . '</th>'
    . '<th>' . camila_docs_escape(camila_get_translation('camila.fm.sizeheader')) . '</th>'
    . '<th>' . camila_docs_escape(camila_get_translation('camila.fm.lastmodifyheader')) . '</th>'
    . '</tr></thead><tbody>';
foreach ($camilaDocs as $rel => $doc) {
    $label = CAMILA_FM_EXTFS_ENABLED ? $doc['name'] : (string) $rel;
    $html .= '<tr><td><a href="cf_docs.php?camila_download=' . urlencode((string) $rel) . '">'
        . camila_docs_escape($label) . '</a></td>'
        . '<td>' . number_format($doc['size'] / 1024, 1) . ' KB</td>'
        . '<td>' . date('Y-m-d H:i', $doc['mtime']) . '</td></tr>';
}
if (!$camilaDocs) {
    $html .= '<tr><td colspan="3">' . camila_docs_escape(camila_get_translation('camila.fm.nofiles')) . '</td></tr>';
}
$html .= '</tbody></table>';

$myText = new CHAW_text('');
$myText->set_br(2);
$_CAMILA['page']->add_text($myText);
$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, $html));
?>
