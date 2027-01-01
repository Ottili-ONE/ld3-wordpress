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

## LD3 Sites

LD3 Sites changes the pages of this website. It has its own key, created on the LD3 page under "LD3 Sites", and sends it as `X-LD3-Sites-Token`. LD3 and LD3 Sites can be connected at the same time; ending one does not touch the other. This key opens only these routes, as the person who created it:

| Route under `/wp-json/ld3/v1/sites` | |
| --- | --- |
| `GET /` | Name, language, front page, theme, what the person may do |
| `GET /pages`, `GET /pages/<id>` | Pages and posts with the builder they were made with; one page with its stored content and what visitors see |
| `POST /pages` | A new page or post with title and content, always as a draft. `ref` is a UUID: asked twice with the same one, there is still one page |
| `PUT /pages/<id>` | New content. `expected` is the SHA-256 the change is based on; if the page holds something else, the answer is 409 and nothing changes. Only for the block editor, classic and empty pages |
| `POST /pages/<id>/preview` | An address that shows other content on the page for 15 minutes, without saving it |
| `POST /pages/<id>/status` | `publish` or `draft`, for the content named by `expected`. The start page and the page with the posts stay online |
| `POST /pages/<id>/trash` | Moves a page that LD3 Sites has made to the trash. Other pages are refused |
| `POST /pages/<id>/menu` | Adds a published page to the end of the menu named by `menu` (an `id` from `GET /menus`), once. Needs the right to change menus |
| `GET /menus` | Menus as lists with parents |
| `POST /media` | Adds an image to the media library |
| `GET /export` | How much there is to move, and which content types and plugins LD3 Sites does not know |
| `GET /export/page`, `/export/post` | Pages or posts with what visitors see, status, categories, tags and SEO texts, also drafts and private ones |
| `GET /export/media`, `/export/category`, `/export/tag` | Media library and terms |
| `GET /export/redirects` | Redirects of Redirection and Rank Math, and the former addresses of posts |
| `POST /disconnect` | Ends this key |

The export lists go by ID: `after` says where to go on, `limit` how many at most. The answer holds `items` and `next`, which is null at the end. A list ends early when page builders take longer than 8 seconds. With `plain=1` a page comes without shortcodes, for one that breaks the answer otherwise. Redirects of plugins are shown only to somebody who may manage the website.

Before every change WordPress keeps a revision. If WordPress would filter the content, because the person may not write this HTML, the page stays as it was and the answer is 422; a preview of such content is refused the same way.
