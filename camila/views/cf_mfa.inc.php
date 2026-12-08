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
 * The user's own two-step verification page (camila/specs/auth/mfa/design.md §6):
 * turn it on, replace the recovery codes, turn it off. Replacing and turning
 * off need a current code from the app, not a recovery code.
 */

defined('CAMILA_APPLICATION_NAME') or die('No direct script access.');

require_once(CAMILA_DIR . 'mfa.class.inc.php');

$_CAMILA['page']->camila_export_enabled = false;
header('Cache-Control: no-store');

define('CAMILA_MFA_SETUP_KEY', 'camila_mfa_setup');
define('CAMILA_MFA_SETUP_TTL', 600);

$mfaT = 'camila_get_translation';
$mfaH = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$mfaRaw = function ($html) { global $_CAMILA; $_CAMILA['page']->add_raw(new HAW_raw(HAW_HTML, $html)); };

$camilaUI = new CamilaUserInterface();
$camilaUI->openBox();
$camilaUI->insertTitle($mfaT('camila.mfa.title'), 'shield-keyhole');
$camilaUI->openButtonBar();
$camilaUI->insertSecondaryButton('./', camila_get_translation('camila.back'), 'chevron-left');
$camilaUI->closeButtonBar();

$mfaUid = (int) ($_CAMILA['user_id'] ?? 0);

if (!CamilaMfa::isEnabled() || $mfaUid <= 0) {
    $camilaUI->insertWarning($mfaH($mfaT('camila.mfa.page.off')));
    $camilaUI->closeBox();
    return;
}

$mfaRequired = CamilaMfa::isRequired(['grp' => (string) ($_CAMILA['user_group'] ?? '')]);

if (empty($_SESSION['camila_mfa_page_csrf'])) {
    $_SESSION['camila_mfa_page_csrf'] = bin2hex(random_bytes(16));
}
$mfaCsrf = $_SESSION['camila_mfa_page_csrf'];

// Enrollment in progress: the secret lives in the session until confirmed.
$mfaSetup = $_SESSION[CAMILA_MFA_SETUP_KEY] ?? null;
if (!is_array($mfaSetup) || (int) ($mfaSetup['user_id'] ?? 0) !== $mfaUid
    || (int) ($mfaSetup['created'] ?? 0) <= time() - CAMILA_MFA_SETUP_TTL) {
    unset($_SESSION[CAMILA_MFA_SETUP_KEY]);
    $mfaSetup = null;
}

$mfaError = null;
$mfaSuccess = null;
$mfaPlain = null;   // new recovery codes, shown in this response only

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cf_mfa_csrf'])) {
    $posted = is_string($_POST['cf_mfa_csrf']) ? $_POST['cf_mfa_csrf'] : '';
    $code = is_string($_POST['cf_mfa_code'] ?? null) ? trim($_POST['cf_mfa_code']) : '';
    $enrolled = CamilaMfa::isEnrolled($mfaUid);

    if (!hash_equals($mfaCsrf, $posted)) {
        $mfaError = $mfaT('camila.mfa.invalidrequest');

    } elseif (isset($_POST['cf_mfa_start']) && !$enrolled) {
        $enc = null;
        if (!CamilaMfa::initKey() || !CamilaMfa::ensureTable()
            || ($enc = CamilaMfa::encryptSecret(CamilaMfa::generateSecret(), $mfaUid)) === null) {
            $mfaError = $mfaT('camila.mfa.error.setup');
        } else {
            $mfaSetup = ['user_id' => $mfaUid, 'enroll' => $enc, 'created' => time()];
            $_SESSION[CAMILA_MFA_SETUP_KEY] = $mfaSetup;
        }

    } elseif (isset($_POST['cf_mfa_setup_cancel'])) {
        unset($_SESSION[CAMILA_MFA_SETUP_KEY]);
        $mfaSetup = null;

    } elseif (isset($_POST['cf_mfa_confirm']) && !$enrolled) {
        $secret = $mfaSetup ? CamilaMfa::decryptSecret((string) $mfaSetup['enroll'], $mfaUid) : null;
        $step = $secret === null ? null : CamilaMfa::matchStep($secret, preg_replace('/\s/', '', $code), 0);
        if ($mfaSetup === null) {
            $mfaError = $mfaT('camila.mfa.page.setupexpired');
        } elseif ($step === null) {
            $mfaError = $mfaT('camila.mfa.wrongcode');
        } else {
            [$plain, $hashes] = CamilaMfa::generateRecoveryCodes();
            if (CamilaMfa::saveEnrollment($mfaUid, $secret, $step, $hashes)) {
                unset($_SESSION[CAMILA_MFA_SETUP_KEY]);
                $mfaSetup = null;
                $mfaPlain = $plain;
                $mfaSuccess = $mfaT('camila.mfa.enrolled');
            } else {
                $mfaError = $mfaT('camila.mfa.error.setup');
            }
        }

    } elseif ($enrolled && (isset($_POST['cf_mfa_regen']) || isset($_POST['cf_mfa_disable']))) {
        $disable = isset($_POST['cf_mfa_disable']);
        if ($disable && $mfaRequired) {
            $mfaError = $mfaT('camila.mfa.page.disable.notallowed');
        } else {
            // A code from the app, not a recovery code: an unattended open
            // session must not be enough to remove the factor.
            $r = CamilaMfa::verify($mfaUid, $code, null, false);
            if ($r['ok']) {
                if ($disable) {
                    CamilaMfa::disable($mfaUid);
                    $mfaSuccess = $mfaT('camila.mfa.page.disabled');
                } else {
                    $mfaPlain = CamilaMfa::regenerateRecoveryCodes($mfaUid);
                    $mfaSuccess = $mfaT('camila.mfa.page.regenerated');
                }
            } elseif ($r['reason'] === 'locked') {
                $mfaError = sprintf($mfaT('camila.mfa.locked'), date('H:i', (int) $r['locked_until']));
            } elseif ($r['reason'] === 'key_error') {
                $mfaError = $mfaT('camila.mfa.error.key');
            } elseif ($r['locked_until'] !== null) {
                $mfaError = sprintf($mfaT('camila.mfa.locked'), date('H:i', (int) $r['locked_until']));
            } else {
                $mfaError = $mfaT('camila.mfa.page.wrongcode');
            }
        }
    }
}

if ($mfaError !== null) {
    $camilaUI->insertError($mfaH($mfaError));
}
if ($mfaSuccess !== null) {
    $camilaUI->insertSuccess($mfaH($mfaSuccess));
}

$mfaServerTime = function () use ($mfaRaw, $mfaH, $mfaT) {
    // On an offline laptop a wrong clock makes every code fail: show it.
    $mfaRaw('<p class="is-size-7 has-text-grey mt-2 mb-3">'
        . $mfaH(sprintf($mfaT('camila.mfa.servertime'), date('d/m/Y H:i:s') . ' (' . gmdate('H:i') . ' UTC)')) . '</p>');
};

$mfaForm = function () use ($mfaCsrf) {
    $form = new CHAW_form('cf_mfa.php', HAW_METHOD_POST);
    $form->add_hidden(new CHAW_hidden('cf_mfa_csrf', $mfaCsrf));
    return $form;
};

$mfaCodeInput = function ($form) use ($mfaT) {
    $in = new CHAW_input('cf_mfa_code', '', $mfaT('camila.mfa.code') . ': ');
    $in->set_size(12);
    $in->set_maxlength(12);
    $in->set_css_class('form-control input');
    $form->add_input($in);
};

if ($mfaPlain !== null) {
    // Shown once: the page reached by reload or back does not have them.
    $mfaRaw('<p class="mb-2">' . $mfaH($mfaT('camila.mfa.recovery.intro')) . '</p>'
        . '<pre class="mb-3" style="font-size:1.1em">' . $mfaH(implode("\n", $mfaPlain)) . '</pre>');
    $camilaUI->insertButton('cf_mfa.php', $mfaT('camila.mfa.page.done'), 'check');

} elseif (CamilaMfa::isEnrolled($mfaUid)) {
    $row = CamilaMfa::getRow($mfaUid);
    $since = CamilaMfa::parseTime($row['enabled_at'] ?? null);
    $last = CamilaMfa::parseTime($row['last_used'] ?? null);
    $left = CamilaMfa::recoveryLeft($mfaUid);

    $info = '<p class="mb-2">' . $mfaH(sprintf($mfaT('camila.mfa.page.since'), $since !== false ? date('d/m/Y H:i', $since) : '-')) . '</p>';
    if ($last !== false) {
        $info .= '<p class="mb-2">' . $mfaH(sprintf($mfaT('camila.mfa.page.lastused'), date('d/m/Y H:i', $last))) . '</p>';
    }
    $info .= '<p class="mb-3">' . $mfaH(sprintf($mfaT('camila.mfa.page.recoveryleft'), $left)) . '</p>';
    $mfaRaw($info);
    if ($left <= CamilaMfa::RECOVERY_LOW) {
        $camilaUI->insertWarning($mfaH(sprintf($mfaT('camila.mfa.recovered.low'), $left)));
    }
    $lu = CamilaMfa::parseTime($row['locked_until'] ?? null);
    if ($lu !== false && $lu > time() && $mfaError === null) {
        $camilaUI->insertWarning($mfaH(sprintf($mfaT('camila.mfa.locked'), date('H:i', $lu))));
    }
    if ($mfaRequired) {
        $mfaRaw('<p class="mb-3 has-text-grey">' . $mfaH($mfaT('camila.mfa.page.required')) . '</p>');
    }

    $form = $mfaForm();
    $form->set_css_class('box');
    $form->add_raw(new HAW_raw(HAW_HTML, '<p class="mb-2">' . $mfaH($mfaT('camila.mfa.page.codehint')) . '</p>'));
    $mfaCodeInput($form);
    $regen = new CHAW_submit($mfaT('camila.mfa.page.regen'), 'cf_mfa_regen');
    $regen->set_css_class('button is-primary');
    $form->add_submit($regen);
    if (!$mfaRequired) {
        // One submit per HAWHAW form: the second action is a named plain button.
        $form->add_raw(new HAW_raw(HAW_HTML, ' <button type="submit" name="cf_mfa_disable" value="1" class="button is-danger is-light ml-2">'
            . $mfaH($mfaT('camila.mfa.page.disable')) . '</button>'));
    }
    $_CAMILA['page']->add_form($form);
    $mfaServerTime();

} elseif ($mfaSetup !== null) {
    $secret = CamilaMfa::decryptSecret((string) $mfaSetup['enroll'], $mfaUid);
    if ($secret === null) {
        unset($_SESSION[CAMILA_MFA_SETUP_KEY]);
        $camilaUI->insertError($mfaH($mfaT('camila.mfa.error.key')));
    } else {
        $form = $mfaForm();
        $form->set_css_class('box');
        $form->add_raw(new HAW_raw(HAW_HTML,
            '<p class="mb-3">' . $mfaH($mfaT('camila.mfa.page.scan')) . '</p>'
            . '<div class="mb-3">' . CamilaMfa::qrSvg(CamilaMfa::otpauthUri((string) $_CAMILA['user'], $secret)) . '</div>'
            . '<p class="mb-3">' . $mfaH($mfaT('camila.mfa.enroll.key')) . '<br><code style="font-size:1.1em">'
            . $mfaH(CamilaMfa::formatKey($secret)) . '</code></p>'
            . '<p class="mb-2">' . $mfaH($mfaT('camila.mfa.enroll.confirm')) . '</p>'));
        $mfaCodeInput($form);
        $ok = new CHAW_submit($mfaT('camila.mfa.activate'), 'cf_mfa_confirm');
        $ok->set_css_class('button is-primary');
        $form->add_submit($ok);
        $form->add_raw(new HAW_raw(HAW_HTML, ' <button type="submit" name="cf_mfa_setup_cancel" value="1" class="button ml-2">'
            . $mfaH($mfaT('camila.mfa.cancel')) . '</button>'));
        $_CAMILA['page']->add_form($form);
        $mfaServerTime();
    }

} else {
    $mfaRaw('<p class="mb-3">' . $mfaH($mfaT('camila.mfa.page.intro')) . '</p>');
    $form = $mfaForm();
    $start = new CHAW_submit($mfaT('camila.mfa.page.start'), 'cf_mfa_start');
    $start->set_css_class('button is-primary');
    $form->add_submit($start);
    $_CAMILA['page']->add_form($form);
}

$camilaUI->closeBox();
?>
