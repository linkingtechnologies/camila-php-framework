<?php
/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2025 Umberto Bresciani */

$camilaUI = new CamilaUserInterface();

$scheme = $camilaUI->isHttps() ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'];
// See mountMiniApp() in ui.class.inc.php for why this isn't hardcoded to
// '/app/<dir>/' — it must still resolve correctly when the app is served
// from under a URL prefix (e.g. a reverse-proxied subfolder).
$appBasePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$config = [
    'baseUrl'           => $scheme . '://' . $host . $appBasePath . '/cf_api.php',
    'apiKeyHeaderName'  => 'Authorization',
    'apiKeyHeaderValue' => 'PHPSESSID',
];

$usersI18N = [
    'save'                   => camila_get_translation('camila.save'),
    'cancel'                 => camila_get_translation('camila.cancel'),
    'edit'                   => camila_get_translation('camila.edit'),
    'delete'                 => camila_get_translation('camila.delete'),
    'users.title'            => camila_get_translation('camila.users.title'),
    'users.modal.create'     => camila_get_translation('camila.users.modal.create'),
    'users.modal.edit'       => camila_get_translation('camila.users.modal.edit'),
    'users.modal.reset'      => camila_get_translation('camila.users.modal.reset'),
    'users.new'              => camila_get_translation('camila.users.new'),
    'users.saving'           => camila_get_translation('camila.users.saving'),
    'users.error.load'       => camila_get_translation('camila.users.error.load'),
    'users.error.save'       => camila_get_translation('camila.users.error.save'),
    'users.error.delete'     => camila_get_translation('camila.users.error.delete'),
    'users.empty'            => camila_get_translation('camila.users.empty'),
    'users.search.placeholder' => camila_get_translation('camila.users.search.placeholder'),
    'users.reset.button'     => camila_get_translation('camila.users.reset.button'),
    'users.delete.confirm'   => camila_get_translation('camila.users.delete.confirm'),
    'users.page'             => camila_get_translation('camila.users.page'),
    'users.prev'             => camila_get_translation('camila.users.prev'),
    'users.next'             => camila_get_translation('camila.users.next'),
    'users.level.admin'      => camila_get_translation('camila.users.level.admin'),
    'users.level.default'    => camila_get_translation('camila.users.level.default'),
    'users.field.username'   => camila_get_translation('camila.users.field.username'),
    'users.field.password'   => camila_get_translation('camila.users.field.password'),
    'users.field.name'       => camila_get_translation('camila.users.field.name'),
    'users.field.surname'    => camila_get_translation('camila.users.field.surname'),
    'users.field.group'      => camila_get_translation('camila.users.field.group'),
    'users.field.level'      => camila_get_translation('camila.users.field.level'),
    'users.field.new_password_for' => camila_get_translation('camila.users.field.new_password_for'),
    'users.modal.token'            => camila_get_translation('camila.users.modal.token'),
    'users.token.button'           => camila_get_translation('camila.users.token.button'),
    'users.token.label'            => camila_get_translation('camila.users.token.label'),
    'users.token.hint'             => camila_get_translation('camila.users.token.hint'),
    'users.token.generate'         => camila_get_translation('camila.users.token.generate'),
    'users.token.placeholder'      => camila_get_translation('camila.users.token.placeholder'),
    'users.mfa.on'                 => camila_get_translation('camila.users.mfa.on'),
    'users.mfa.reset.button'       => camila_get_translation('camila.users.mfa.reset.button'),
    'users.mfa.reset.confirm'      => camila_get_translation('camila.users.mfa.reset.confirm'),
    'users.audit.tab' => camila_get_translation('camila.users.audit.tab'),
    'users.audit.title' => camila_get_translation('camila.users.audit.title'),
    'users.audit.back' => camila_get_translation('camila.users.audit.back'),
    'users.audit.button' => camila_get_translation('camila.users.audit.button'),
    'users.audit.off' => camila_get_translation('camila.users.audit.off'),
    'users.audit.off.rows' => camila_get_translation('camila.users.audit.off.rows'),
    'users.audit.empty' => camila_get_translation('camila.users.audit.empty'),
    'users.audit.error.load' => camila_get_translation('camila.users.audit.error.load'),
    'users.audit.time.utc' => camila_get_translation('camila.users.audit.time.utc'),
    'users.audit.col.time' => camila_get_translation('camila.users.audit.col.time'),
    'users.audit.col.event' => camila_get_translation('camila.users.audit.col.event'),
    'users.audit.col.channel' => camila_get_translation('camila.users.audit.col.channel'),
    'users.audit.col.user' => camila_get_translation('camila.users.audit.col.user'),
    'users.audit.col.ip' => camila_get_translation('camila.users.audit.col.ip'),
    'users.audit.col.reason' => camila_get_translation('camila.users.audit.col.reason'),
    'users.audit.filter.user' => camila_get_translation('camila.users.audit.filter.user'),
    'users.audit.filter.event' => camila_get_translation('camila.users.audit.filter.event'),
    'users.audit.filter.result' => camila_get_translation('camila.users.audit.filter.result'),
    'users.audit.filter.from' => camila_get_translation('camila.users.audit.filter.from'),
    'users.audit.filter.to' => camila_get_translation('camila.users.audit.filter.to'),
    'users.audit.filter.all' => camila_get_translation('camila.users.audit.filter.all'),
    'users.audit.filter.ok' => camila_get_translation('camila.users.audit.filter.ok'),
    'users.audit.filter.fail' => camila_get_translation('camila.users.audit.filter.fail'),
    'users.audit.ev.login_ok' => camila_get_translation('camila.users.audit.ev.login_ok'),
    'users.audit.ev.login_fail' => camila_get_translation('camila.users.audit.ev.login_fail'),
    'users.audit.ev.mfa_required' => camila_get_translation('camila.users.audit.ev.mfa_required'),
    'users.audit.ev.mfa_fail' => camila_get_translation('camila.users.audit.ev.mfa_fail'),
    'users.audit.ev.mfa_locked' => camila_get_translation('camila.users.audit.ev.mfa_locked'),
    'users.audit.ev.api_login_ok' => camila_get_translation('camila.users.audit.ev.api_login_ok'),
    'users.audit.ev.api_login_fail' => camila_get_translation('camila.users.audit.ev.api_login_fail'),
    'users.audit.ev.apikey_fail' => camila_get_translation('camila.users.audit.ev.apikey_fail'),
    'users.audit.ev.oauth_allow' => camila_get_translation('camila.users.audit.ev.oauth_allow'),
    'users.audit.ev.oauth_deny' => camila_get_translation('camila.users.audit.ev.oauth_deny'),
    'users.audit.ev.logout' => camila_get_translation('camila.users.audit.ev.logout'),
];

$refrCode  = "<script src='../../camila/js/worktable-client.js'></script>";
$refrCode .= "<script>window.APP_CONFIG = " . json_encode($config, JSON_UNESCAPED_SLASHES) . "</script>";
$refrCode .= "<script>window.I18N = " . json_encode($usersI18N, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>";
$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, $refrCode));

$html = <<<HTML
<div id="app"></div>
<script nomodule>
  document.body.innerHTML = `
    <section class="section"><div class="container">
      <article class="message is-danger">
        <div class="message-header"><p>Browser non supportato</p></div>
        <div class="message-body">
          Questa applicazione richiede un browser moderno.<br>
          Usa <strong>Chrome</strong> o <strong>Edge</strong> aggiornati.
        </div>
      </article>
    </div></section>`;
</script>
HTML;

$_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, $html));
// Versioned by modification time: without it the browser keeps an old copy.
$_CAMILA['page']->camila_add_js("<script type='module' src='../../camila/admin/app-users.js?v=" . (int) @filemtime(__DIR__ . '/app-users.js') . "'></script>");
?>
