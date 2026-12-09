<?php

/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2026 Umberto Bresciani

   Camila PHP Framework is free software; you can redistribute it and/or modify
   it under the terms of the GNU General Public License as published by
   the Free Software Foundation; either version 2 of the License, or
   (at your option) any later version.

   Camila PHP Framework is distributed in the hope that it will be useful,
   but WITHOUT ANY WARRANTY; without even the implied warranty of
   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
   GNU General Public License for more details.

   You should have received a copy of the GNU General Public License
   along with Camila PHP Framework; if not, write to the Free Software
   Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA */

/**
 * Second step of the web login (camila/specs/auth/mfa/design.md §4).
 *
 * After a valid first factor, a user who needs MFA is NOT logged in: the
 * session holds only a pending state, and camila_login_complete() (header.php)
 * runs after a valid code. Included by header.php.
 */

require_once(__DIR__ . '/mfa.class.inc.php');

define('CAMILA_MFA_PENDING_KEY', 'camila_mfa_pending');
define('CAMILA_MFA_PENDING_TTL', 300);   // seconds to enter the code
define('CAMILA_MFA_PENDING_TRIES', 5);   // wrong codes before the password is asked again

/** True if this user must pass the second factor to log in. */
function camila_mfa_needed(array $row): bool
{
    if (!CamilaMfa::isEnabled()) {
        return false;
    }
    return CamilaMfa::isRequired($row) || CamilaMfa::isEnrolled((int) $row['id']);
}

/** The pending state, or null (absent or expired; an expired one is removed). */
function camila_mfa_pending(): ?array
{
    $p = $_SESSION[CAMILA_MFA_PENDING_KEY] ?? null;
    if (!is_array($p)) {
        return null;
    }
    if ((int) ($p['created'] ?? 0) <= time() - CAMILA_MFA_PENDING_TTL || !CamilaMfa::isEnabled()) {
        unset($_SESSION[CAMILA_MFA_PENDING_KEY]);
        return null;
    }
    return $p;
}

function camila_mfa_clear(): void
{
    unset($_SESSION[CAMILA_MFA_PENDING_KEY]);
}

/**
 * First factor passed for a user who needs MFA: whatever this session was
 * logged in as is logged out, the session id changes, and only the pending
 * state is stored. $opts: username, lang, remember, redirect (as for
 * camila_login_complete()).
 */
function camila_mfa_begin(array $row, array $opts): void
{
    global $_CAMILA, $camilaAuth;

    $uid = (int) $row['id'];
    $enrolled = CamilaMfa::isEnrolled($uid);
    $enrollSecret = null;
    if (!$enrolled) {
        // Forced enrollment: the secret lives in the session until confirmed.
        if (!CamilaMfa::initKey() || !CamilaMfa::ensureTable()
            || ($enrollSecret = CamilaMfa::encryptSecret(CamilaMfa::generateSecret(), $uid)) === null) {
            camila_error_page(camila_get_translation('camila.mfa.error.setup'));
        }
    }

    $_CAMILA['db']->Execute('UPDATE ' . CAMILA_TABLE_USERS . ' SET session_id=? WHERE session_id=?', ['', session_id()]);
    $camilaAuth->putUsernameIntoSession('');
    $camilaAuth->regenerateSessionId();

    // Audit: the password was right, the second factor is next.
    CamilaLoginAudit::record(CamilaLoginAudit::MFA_REQUIRED, 'web', (string) $opts['username'], $uid, $enrolled ? 'verify' : 'enroll');

    $_SESSION[CAMILA_MFA_PENDING_KEY] = [
        'user_id'  => $uid,
        'username' => (string) $opts['username'],
        'lang'     => (string) ($opts['lang'] ?? ''),
        'remember' => !empty($opts['remember']),
        'redirect' => $opts['redirect'] ?? null,
        'created'  => time(),
        'attempts' => 0,
        'csrf'     => bin2hex(random_bytes(16)),
        'stage'    => $enrolled ? 'verify' : 'enroll',
        'enroll'   => $enrollSecret,
    ];
}

/**
 * Handles a POST of the code form. On success it calls
 * camila_login_complete(), which may redirect and exit; otherwise it leaves a
 * message in $_CAMILA['mfa_message'] for the next form.
 */
function camila_mfa_handle_post(): void
{
    global $_CAMILA;
    $p = camila_mfa_pending();
    if ($p === null) {
        $_CAMILA['mfa_message'] = camila_get_translation('camila.mfa.expired');
        return;
    }
    $csrf = is_string($_POST['camila_mfa_csrf'] ?? null) ? $_POST['camila_mfa_csrf'] : '';
    if ($csrf === '' || !hash_equals((string) $p['csrf'], $csrf) || ($_POST['camila_mfa'] ?? '') !== $p['stage']) {
        $_CAMILA['mfa_message'] = camila_get_translation('camila.mfa.invalidrequest');
        return;
    }
    if (isset($_POST['camila_mfa_cancel'])) {
        camila_mfa_clear();
        return;
    }

    $uid = (int) $p['user_id'];
    $code = is_string($_POST['camila_mfa_code'] ?? null) ? trim($_POST['camila_mfa_code']) : '';

    if ($p['stage'] === 'verify') {
        $r = CamilaMfa::verify($uid, $code);
        if ($r['ok'] && $r['method'] === 'recovery') {
            // A recovery code is a sign the phone is missing: say how many are
            // left before going on (the user is let in on "continue").
            $p['stage'] = 'recovered';
            $p['recovery_left'] = (int) $r['recovery_left'];
            $p['created'] = time();
            $_SESSION[CAMILA_MFA_PENDING_KEY] = $p;
            return;
        }
        if ($r['ok']) {
            camila_mfa_finish($p);
            return;
        }
        if ($r['reason'] === 'locked') {
            CamilaLoginAudit::record(CamilaLoginAudit::MFA_LOCKED, 'web', (string) $p['username'], $uid, 'locked');
            $_CAMILA['mfa_message'] = sprintf(camila_get_translation('camila.mfa.locked'), date('H:i', (int) $r['locked_until']));
            return;
        }
        if ($r['reason'] === 'key_error') {
            $_CAMILA['mfa_message'] = camila_get_translation('camila.mfa.error.key');
            return;
        }
        if ($r['reason'] === 'not_enrolled') {
            // Reset by an administrator meanwhile: start over from the password.
            camila_mfa_clear();
            $_CAMILA['mfa_message'] = camila_get_translation('camila.mfa.expired');
            return;
        }
        camila_mfa_failed($p, $r['locked_until'] ?? null);
        return;
    }

    if ($p['stage'] === 'enroll') {
        $secret = CamilaMfa::decryptSecret((string) $p['enroll'], $uid);
        $step = $secret === null ? null : CamilaMfa::matchStep($secret, preg_replace('/\s/', '', $code), 0);
        if ($step === null) {
            camila_mfa_failed($p, null);
            return;
        }
        [$plain, $hashes] = CamilaMfa::generateRecoveryCodes();
        if (!CamilaMfa::saveEnrollment($uid, $secret, $step, $hashes)) {
            camila_error_page(camila_get_translation('camila.mfa.error.setup'));
        }
        $p['stage'] = 'enrolled';
        $p['enroll'] = null;
        $p['attempts'] = 0;
        // A little more time to copy the codes.
        $p['created'] = time();
        $_SESSION[CAMILA_MFA_PENDING_KEY] = $p;
        // Shown once, in this response only; never stored in clear.
        $_CAMILA['mfa_recovery_plain'] = $plain;
        return;
    }

    if ($p['stage'] === 'enrolled' || $p['stage'] === 'recovered') {
        camila_mfa_finish($p);
    }
}

/** A wrong code: count it; past the limit the password is asked again. */
function camila_mfa_failed(array $p, ?int $lockedUntil): void
{
    global $_CAMILA;
    $p['attempts'] = (int) $p['attempts'] + 1;
    CamilaLoginAudit::record(CamilaLoginAudit::MFA_FAIL, 'web', (string) $p['username'], (int) $p['user_id'],
        $lockedUntil !== null ? 'wrong_code_locked' : ($p['attempts'] >= CAMILA_MFA_PENDING_TRIES ? 'too_many' : 'wrong_code'));
    if ($lockedUntil !== null) {
        camila_mfa_clear();
        $_CAMILA['mfa_message'] = sprintf(camila_get_translation('camila.mfa.locked'), date('H:i', $lockedUntil));
    } elseif ($p['attempts'] >= CAMILA_MFA_PENDING_TRIES) {
        camila_mfa_clear();
        $_CAMILA['mfa_message'] = camila_get_translation('camila.mfa.toomany');
    } else {
        $_SESSION[CAMILA_MFA_PENDING_KEY] = $p;
        $_CAMILA['mfa_message'] = camila_get_translation('camila.mfa.wrongcode');
    }
}

/** Second factor passed: the login completes exactly as without MFA. */
function camila_mfa_finish(array $p): void
{
    global $_CAMILA, $camilaAuth;
    camila_mfa_clear();
    $rs = $_CAMILA['db']->Execute($camilaAuth->getUserInfoSqlFromUsername($p['username']));
    $row = ($rs !== false && $rs->RecordCount() == 1) ? $rs->fields : false;
    if ($row === false || (int) $row['id'] !== (int) $p['user_id']) {
        $_CAMILA['mfa_message'] = camila_get_translation('camila.mfa.expired');
        return;
    }
    camila_login_complete($row, [
        'username' => $p['username'],
        'lang'     => $p['lang'],
        'remember' => $p['remember'],
        'redirect' => $p['redirect'],
        'channel'  => 'web',
        'method'   => ($p['stage'] ?? '') === 'recovered' ? 'recovery' : 'mfa',
    ]);
}

/** The code / enrollment page, in place of the password form. */
function camila_mfa_render(array $p): void
{
    global $_CAMILA;
    $h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $t = 'camila_get_translation';

    $form = new CHAW_form($_SERVER['PHP_SELF'], HAW_METHOD_POST);
    $form->set_css_class('form-signin box');
    $form->add_hidden(new CHAW_hidden('camila_mfa', $p['stage']));
    $form->add_hidden(new CHAW_hidden('camila_mfa_csrf', $p['csrf']));

    $html = '<h2 class="form-signin-heading title is-4">' . $h($t('camila.mfa.title')) . '</h2>';

    if (!empty($_CAMILA['mfa_message'])) {
        $html .= '<p class="notification is-danger is-light">' . $h($_CAMILA['mfa_message']) . '</p>';
    }

    if ($p['stage'] === 'enrolled' || $p['stage'] === 'recovered') {
        $plain = $_CAMILA['mfa_recovery_plain'] ?? null;
        if ($p['stage'] === 'recovered') {
            $left = (int) ($p['recovery_left'] ?? 0);
            $html .= '<p class="notification ' . ($left <= CamilaMfa::RECOVERY_LOW ? 'is-warning' : 'is-info') . ' is-light">'
                . $h(sprintf($t('camila.mfa.recovered'), $left));
            if ($left <= CamilaMfa::RECOVERY_LOW) {
                $html .= ' ' . $h(sprintf($t('camila.mfa.recovered.low'), $left));
            }
            $html .= '</p>';
        } else {
            $html .= '<p class="mb-3">' . $h($t('camila.mfa.enrolled')) . '</p>';
        }
        if ($plain) {
            $html .= '<p class="mb-2">' . $h($t('camila.mfa.recovery.intro')) . '</p>'
                . '<pre class="mb-3" style="font-size:1.1em">' . $h(implode("\n", $plain)) . '</pre>';
        }
        $form->add_raw(new HAW_raw(HAW_HTML, $html));
        $ok = new CHAW_submit($t($p['stage'] === 'recovered' ? 'camila.mfa.recovered.continue' : 'camila.mfa.continue'), 'camila_mfa_ok');
        $ok->set_css_class('button is-primary is-fullwidth');
        $form->add_submit($ok);
        $_CAMILA['page']->add_form($form);
        return;
    }

    if ($p['stage'] === 'enroll') {
        $secret = CamilaMfa::decryptSecret((string) $p['enroll'], (int) $p['user_id']);
        if ($secret === null) {
            camila_error_page($t('camila.mfa.error.key'));
        }
        $html .= '<p class="mb-3">' . $h($t('camila.mfa.enroll.intro')) . '</p>'
            . '<div class="mb-3" style="text-align:center">' . CamilaMfa::qrSvg(CamilaMfa::otpauthUri($p['username'], $secret)) . '</div>'
            . '<p class="mb-3">' . $h($t('camila.mfa.enroll.key')) . '<br><code style="font-size:1.1em">'
            . $h(CamilaMfa::formatKey($secret)) . '</code></p>'
            . '<p class="mb-2">' . $h($t('camila.mfa.enroll.confirm')) . '</p>';
    } else {
        $html .= '<p class="mb-3">' . $h($t('camila.mfa.verify.intro')) . '</p>';
        // Say so before the user types: during a lock no code is accepted.
        $row = CamilaMfa::getRow((int) $p['user_id']);
        $lu = $row ? CamilaMfa::parseTime($row['locked_until']) : false;
        if ($lu !== false && $lu > time() && empty($_CAMILA['mfa_message'])) {
            $html .= '<p class="notification is-warning is-light">'
                . $h(sprintf($t('camila.mfa.locked'), date('H:i', $lu))) . '</p>';
        }
    }
    $form->add_raw(new HAW_raw(HAW_HTML, $html));

    $in = new CHAW_input('camila_mfa_code', '', $t('camila.mfa.code') . ': ');
    $in->set_size(12);
    $in->set_maxlength(12);
    $in->set_css_class('form-control input');
    $form->add_input($in);

    // On an offline laptop a wrong clock makes every code fail: show it.
    $form->add_raw(new HAW_raw(HAW_HTML, '<p class="is-size-7 has-text-grey mt-2 mb-3">'
        . $h(sprintf($t('camila.mfa.servertime'), date('d/m/Y H:i:s'))) . '</p>'));

    $ok = new CHAW_submit($t($p['stage'] === 'enroll' ? 'camila.mfa.activate' : 'camila.mfa.verify'), 'camila_mfa_ok');
    $ok->set_css_class('button is-primary is-fullwidth');
    $form->add_submit($ok);
    // HAWHAW allows one submit per form and one form per page: cancelling is a
    // plain button of this form, told apart by its name.
    $form->add_raw(new HAW_raw(HAW_HTML, '<button type="submit" name="camila_mfa_cancel" value="1" class="button is-fullwidth mt-2">'
        . $h($t('camila.mfa.cancel')) . '</button>'));

    $_CAMILA['page']->add_form($form);
}
