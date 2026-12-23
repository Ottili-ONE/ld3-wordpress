# How the connection works

There are two credentials, one for each direction. Neither ever passes through the browser.

| | From LD3 to the website | From the website to LD3 |
| --- | --- | --- |
| Made by | the website (site key) | LD3 (link token) |
| Stored | in WordPress as a SHA-256 hash, in LD3 encrypted | in LD3 encrypted, in WordPress encrypted with the keys from `wp-config.php` |
| Acts as | the WordPress person who connected | the LD3 person who approved, while they are signed in |

## One click

1. The administrator enters the address of LD3. The website asks `GET <LD3>/wp-json/ld3/v1/connector` whether an LD3 answers there.
2. The browser goes to `<LD3>/auth/connect?request=…`. The request holds the address and name of the website, the way back and a state that works once and expires.
3. The person approves. LD3 calls `POST /wp-json/ld3/v1/token` with the state and gets a new site key. This key is *pending*: it can only read whom it belongs to and finish the connection. An existing connection keeps working.
4. LD3 checks the key, stores it and calls `POST /wp-json/ld3/v1/link` with the link token. Now the new key counts and the old one ends.
5. The browser returns with the state and the outcome.

## Access key

For an LD3 without `/auth/connect`: create a key under LD3 → Connect with an access key, and enter website address, user name `ld3` and the key in LD3 under Channels → WordPress. The website then has no link token, so WordPress cannot control LD3.

## What the site key opens

Content types and taxonomies with a REST address, media, comments, search, `users/me`, the site settings LD3 offers, and `/ld3/v1/*` except the administrator's routes. Everything else is refused before the person is signed in at all. Deleting content is always refused. Other plugins can open more with the filter `ld3_connector_allowed_routes`.

The key is accepted as `Authorization: Bearer <key>`, as Basic with the user name `ld3`, and as `X-LD3-Token` for hosts that drop the `Authorization` header.

## What the link token opens

Routes under `<LD3>/wp-json/ld3/v1/connector`:

| Route | |
| --- | --- |
| `GET /overview` | Projects, their autopilot and articles in progress, publishing settings |
| `POST /articles` | Start an article for this website |
| `PATCH /settings` | Draft or direct, status, default category |
| `PUT /autopilot` | On or off |
| `POST /disconnect` | End the connection |

## Settings for operators

* `define( 'LD3_CONNECTOR_ORIGIN', 'https://…' );` in `wp-config.php` fixes the address of LD3.
* The filter `ld3_connector_capability` changes who may open the LD3 page (default `manage_options`).
