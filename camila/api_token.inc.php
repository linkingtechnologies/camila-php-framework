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

// ---- API tokens (users.token) -------------------------------------------
// With CAMILA_AUTH_TOKEN_HASHING on, users.token holds "sha256:<hex>" rather
// than the token, so a copy of the table is not a list of usable keys. A token
// is a long random value: a plain SHA-256 is enough (no salt, no stretching)
// and keeps the lookup an equality test. The prefix tells a hash from a token
// that has not been migrated yet. Specification: specs/auth/token-hashing.md.
function camila_api_token_hashing()
{
    return defined('CAMILA_AUTH_TOKEN_HASHING') && CAMILA_AUTH_TOKEN_HASHING;
}

function camila_api_token_is_hashed($value)
{
    return is_string($value) && strncmp($value, 'sha256:', 7) === 0;
}

function camila_api_token_hash($token)
{
    return 'sha256:' . hash('sha256', (string) $token);
}

// The value to store for a token that is being set. Idempotent: a value that
// is already a hash is kept (an edit form shows what is stored), and an empty
// one stays empty, which clears the token.
function camila_api_token_store_value($token)
{
    if (!camila_api_token_hashing() || $token === null || $token === '' || camila_api_token_is_hashed($token))
        return $token;
    return camila_api_token_hash($token);
}

// The stored values a presented token may match: its hash and, until the row
// is migrated, the token itself. A presented value that looks like a stored
// hash is refused (empty list): otherwise whoever read the table could
// present the hash as the token.
function camila_api_token_lookup_values($presented)
{
    if (!is_string($presented) || $presented === '' || camila_api_token_is_hashed($presented))
        return [];
    return camila_api_token_hashing() ? [camila_api_token_hash($presented), $presented] : [$presented];
}

?>
