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

/**
 * HTML pages of the OAuth authorization endpoint: consent and errors.
 * Standalone pages (no Camila deck): they are served by cf_api.php, which
 * does not build one. Every value goes through htmlspecialchars.
 */

function camila_oauth_h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Headers for every authorization page: never framed, cached or leaked. */
function camila_oauth_html_headers(int $status): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: frame-ancestors 'none'");
    header('Referrer-Policy: no-referrer');
    http_response_code($status);
}

function camila_oauth_page_open(string $title, string $css): void
{
    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . camila_oauth_h($title) . '</title>'
        . ($css !== '' ? '<link rel="stylesheet" href="' . camila_oauth_h($css) . '">' : '')
        . '</head><body><section class="section"><div class="container" style="max-width:32rem">';
}

function camila_oauth_page_close(): void
{
    echo '</div></section></body></html>';
}

/** Error page; never a redirect to the client (§5.2 step 2). */
function camila_oauth_error_page(int $status, string $title, string $message): void
{
    camila_oauth_html_headers($status);
    $css = rtrim(str_replace('\\', '/', dirname(dirname(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))))), '/')
        . '/lib/bulma/css/bulma.min.css';
    camila_oauth_page_open($title, $css);
    echo '<div class="notification is-danger is-light"><p class="title is-5">' . camila_oauth_h($title) . '</p>'
        . '<p>' . camila_oauth_h($message) . '</p></div>';
    camila_oauth_page_close();
}

/**
 * Consent page. $v: action, csrf, client_name, redirect_host, username,
 * app_name, wants_write, css.
 */
function camila_oauth_consent_page(array $v): void
{
    camila_oauth_html_headers(200);
    camila_oauth_page_open('Autorizza l\'accesso', $v['css']);
    $app = $v['app_name'] !== '' ? $v['app_name'] : 'questa applicazione';

    echo '<div class="box">'
        . '<p class="title is-4">Autorizza l\'accesso</p>'
        . '<p class="mb-3"><strong>' . camila_oauth_h($v['client_name']) . '</strong> chiede di accedere ai dati di <strong>'
        . camila_oauth_h($app) . '</strong> a nome tuo.</p>'
        . '<p class="mb-3">Utente: <strong>' . camila_oauth_h($v['username']) . '</strong><br>'
        . 'Dopo la conferma il browser torna a: <code>' . camila_oauth_h($v['redirect_host']) . '</code></p>'
        . '<div class="content"><ul>'
        . '<li>Leggere tabelle e record che il tuo utente può vedere</li>'
        . ($v['wants_write'] ? '<li>Solo se lo spunti qui sotto: creare, modificare ed eliminare record</li>' : '')
        . '</ul></div>'
        . '<form method="post" action="' . camila_oauth_h($v['action']) . '">'
        . '<input type="hidden" name="csrf" value="' . camila_oauth_h($v['csrf']) . '">';
    if ($v['wants_write']) {
        echo '<div class="field"><label class="checkbox">'
            . '<input type="checkbox" name="write" value="1"> Consenti anche la scrittura (creare, modificare, eliminare)'
            . '</label></div>';
    }
    echo '<p class="is-size-7 has-text-grey mb-4">L\'accesso si può revocare dal client, o chiedendo a un amministratore.</p>'
        . '<div class="buttons">'
        . '<button class="button is-primary" type="submit" name="decision" value="allow">Consenti</button>'
        . '<button class="button" type="submit" name="decision" value="deny">Nega</button>'
        . '</div></form></div>';
    camila_oauth_page_close();
}
