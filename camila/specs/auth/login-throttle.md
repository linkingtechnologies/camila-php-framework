# Limit on login attempts

Class `CamilaLoginThrottle` (`camila/login_throttle.class.inc.php`), table
`<prefix>camila_login_throttle`, created on first use.

- After **10** wrong passwords for a name from one address, that name is refused
  from that address for **15 minutes** from the last failure, the right password
  included. Another address is not affected.
- After **50** failures from one address, whatever the names, the address is refused.
- The right password clears the count of the name. A quiet quarter of an hour
  clears every count.
- It covers the web sign-in page and `POST cf_api.php/login`. The second factor has
  its own lock (see `mfa/`).
- `define('CAMILA_LOGIN_MAX_FAILS', 20);` in `var/config.php` changes the limit; `0`
  turns it off.
- To unlock at once, empty the table.

Limits: guesses spread over many addresses are not stopped; behind a reverse proxy
that hides the address of the client, all users share one.
