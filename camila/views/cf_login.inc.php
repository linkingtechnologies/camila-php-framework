<?php
/*  This File is part of Camila PHP Framework
    Copyright (C) 2006-2022 Umberto Bresciani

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

defined('CAMILA_APPLICATION_NAME') or die('No direct script access.');

$_CAMILA['page']->camila_export_enabled = false;

// Back to an OAuth authorization (MCP connector) after logging in. The target
// is fixed: the pending request lives in the session, nothing comes from the URL.
if (($_REQUEST['camila_next'] ?? '') === 'oauth') {
    $camilaOAuthResume = 'cf_api.php/oauth/authorize?resume=1';
    $_CAMILA['page']->add_link(new CHAW_link(camila_get_translation('camila.clickhere'), $camilaOAuthResume));
    $_CAMILA['page']->set_redirection(0.1, $camilaOAuthResume);
}

if (CAMILA_HELPURL) {
    $myLink = new CHAW_link(camila_get_translation('camila.helpdesc'), CAMILA_HELPURL);
    $_CAMILA['page']->add_link($myLink);
}

?>