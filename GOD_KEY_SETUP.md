# GOD key

One machine key with full rights on every dashboard API, locked to an IP
allowlist. It is meant for one trusted integration (the ChatGPT plugin) that
runs from a known server address.

## Rules it enforces

- **One key at a time.** `god_keys` holds a single row (`id = 1`). Only an HMAC
  of the key is stored; the key itself is shown once, when it is made.
- **IP and secret, both.** A call must come from an address in
  `god_allowed_ips` and carry `Authorization: Bearer god_...`. A wrong IP or a
  wrong key is refused and logged. The IP is checked first, so a caller from
  anywhere else learns nothing about the key.
- **Full rights.** A valid call passes the dashboard sign-in, CSRF, Branch
  tier, the Branch password prompt, the accounting `admin_key` prompt, the
  column-removal PIN, the partner-password unlock token and the Store Ops and
  order-webhook tokens.
- **Replacing it.** A new key can only be made after the old one has deleted
  itself. If the old key is lost, a server command deletes it.
- **Settings stay on the server.** The allowlist and the hashing secret are
  read from environment variables or the git-ignored `config.runtime.php`.
  Values placed in the committed `config.local.php` are ignored on purpose.

Without both settings the key is switched off and every GOD request is refused.

## 1. Server settings

Add to the deployment-only `config.runtime.php` (or `/public_html/config.runtime.php`):

```php
<?php
return [
    // ...existing values...
    'god_allowed_ips' => 'REPLACE_WITH_HOSTINGER_IP',          // comma separated; IPv4, IPv6 or CIDR
    'god_key_pepper'  => 'REPLACE_WITH_64_RANDOM_HEX_CHARACTERS', // at least 32 characters
];
```

Make the pepper on the server with:

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

The same settings as environment variables: `JG_GOD_ALLOWED_IPS`,
`JG_GOD_KEY_PEPPER`.

**Which IP to allow.** Make one call with any made-up key from the machine that
will use the GOD key, then open **Settings → GOD key & API list**. The refused
call is in *Recent GOD activity* with the address the dashboard saw. That
address is the value for `god_allowed_ips`. Hostinger shared hosting can send
from IPv6, and a shared address is used by other Hostinger customers too, which
is why the key is always required as well.

**Behind a proxy or CDN.** By default only the connection's own address
(`REMOTE_ADDR`) counts; `X-Forwarded-For` and similar headers are ignored
because anyone can type them. If the dashboard sits behind a proxy, name the
header and the proxy addresses, and the header is then trusted only for
connections that come from those proxies:

```php
    'god_client_ip_header' => 'CF-Connecting-IP',
    'god_trusted_proxies'  => '173.245.48.0/20, 103.21.244.0/22',
```

A header that carries a list (`X-Forwarded-For`) is read from the right, past
the trusted proxies, so an address the caller typed at the front is never
believed.

An allowlist rule of `/0` ("every address") is refused: it would undo the lock.

## 2. Make the key

Sign in to the dashboard, open **Settings → GOD key & API list**, type the
Branch password and press **Make the GOD key**. Copy the key then; it cannot be
shown again. Five wrong passwords pause key creation for 15 minutes.

## 3. Use it

Always over HTTPS:

```sh
curl -H "Authorization: Bearer god_..." https://admin.jenanggemi.com/api/god/apis
curl -H "Authorization: Bearer god_..." "https://admin.jenanggemi.com/api/accounting/?action=summary&month=2026-12"
curl -X POST -H "Authorization: Bearer god_..." -H "Content-Type: application/json" \
     -d '{"item_key":"syrup:plain:250ml","sku":"ZEROSYRP0001","price":39000,"is_active":true}' \
     "https://admin.jenanggemi.com/api/zero-store/?action=save_item"
```

A GOD call never reads or sets the dashboard cookie.

Prompts that exist to make a person stop and think still apply, because they
are not credentials: accounting removals still need the typed confirmation
(`REMOVE TRANSACTION 123`) and a reason, and Big Set still needs
`ACTIVATE BIG SET`.

## 4. The route list

- `GET /api/god/apis` (also `/api/god/?action=apis`): JSON list of every API
  route with its method, URL, inputs and a plain description.
- **Settings → GOD key & API list** shows the same list with a filter.

The list lives in `data/god-api-registry.json`. When you add an API file or an
action, add it there. `php tests/god-api-registry-test.php` fails when an API
file or an action found in the code is missing from the list, or when a route
has no description.

## 5. Replace the key

```sh
curl -X POST -H "Authorization: Bearer god_OLD_KEY" "https://admin.jenanggemi.com/api/god/?action=delete"
```

Then make the new key on the GOD page. Nothing but the key itself can delete
it over HTTP, not even a signed-in dashboard session.

## 6. Lost key

On the server, from the dashboard folder:

```sh
php bin/god-key-delete.php          # only reports whether a key exists
php bin/god-key-delete.php --yes    # deletes it
```

The command refuses to run from a browser. Hosts without SSH can run the second
line once as a one-off cron job. Changing `god_key_pepper` also makes the
stored key useless, but the row still has to be deleted this way before a new
key can be made.

## What is logged

`god_access_log` records every accepted call (time, IP, method, path, action
and the query string with secrets hidden) and every refusal (`wrong_ip`,
`wrong_key`, `not_configured`), plus `created`, `deleted`, `force_deleted` and
`create_denied`. The newest entries are on the GOD page and in
`GET /api/god/?action=status`. Request bodies and keys are never logged.
Refusals are capped at 30 rows per IP and 300 in total per 10 minutes, so a
flood cannot fill the table; one `refusals_capped` row then says that the rest
of that flood was not stored. Rows older than 180 days are pruned.

## What the key does not replace

- Duitku and Biteship callbacks (`/api/zero-commerce/?action=duitku_callback`
  and `biteship_webhook`) are accepted only with the provider's own signature
  or secret. A GOD call cannot fake a payment.
- The partner portal's own sign-in and password endpoints
  (`/api/partners/auth/`, `/api/partners/password/`) keep working on partner
  credentials.
- The assistant connection (`/assistant/`) has its own OAuth sign-in and is not
  part of `/api/`.

## Files

| File | What it does |
| --- | --- |
| `god-key.php` | Settings, IP rules, key hashing, tables, log and the gate. Loaded by `auth.php` and by the API files that do not use `auth.php`. |
| `api/god/index.php` | `status`, `create`, `delete`, `apis`. |
| `god/index.php` | The GOD page. |
| `god-api-registry.php`, `data/god-api-registry.json` | The route list and the check against the code. |
| `bin/god-key-delete.php` | Server command for a lost key. |
| `tests/god-key-test.php` | Rules on SQLite. |
| `tests/god-key-http-test.php` | The same rules over real HTTP, including every API file and every access check. Uses `tests/fixtures/god-http-*.php`, which answer only on PHP's built-in test server. |
| `tests/god-api-registry-test.php` | Fails when a route is missing or has no description. |
