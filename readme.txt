=== LD3 Connector for WordPress ===
Contributors: Ottili-ONE
Donate link: https://github.com/Ottili-ONE/ld3-wordpress
Tags: ld3, publishing, connect, dashboard, distribuition
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.txt

Connects your WordPress to LD3, Ottili's publishing platform. Mini dashboard with connection status, settings, and one-click to LD3.

== Description ==

The LD3 Connector for WordPress bridges a WordPress site with the [LD3 product by Ottili-ONE](https://github.com/Ottili-ONE/ld3) (the "LD3 platform"). The mini dashboard — under Settings → LD3 (or via the admin menu) — shows the live connection status between your site and LD3, the current company id, and lets you adjust the LD3 Platform origin.

Two flows are supported:

1. **Connection status & dashboard** — the "LD3" page lists the connection status (connected / not connected), when it was last checked and (when signed in) the LD3 company id. A "Check connection" button probes the LD3 product's REST API live.

2. **One-click to LD3** — the "LD3" admin page gives an OAuth2-style path: click **Connect to LD3** to authorize the current WordPress against the LD3 OIDC door (`/v2/auth/oidc/login`). On return, the plugin stores the LD3 session id and company id in WordPress options (`ld3_platform_session_id`, `ld3_platform_company_id`) so LD3 can address this site. The stored session is the ticket LD3 uses to push publishing tasks ("weiterleitung auf ld3").

3. **Publish draft posts via LD3 (future)** — the REST namespace `ld3/v1` is ready: `POST /wp-json/ld3/v1/publish` is scheduled to let LD3 deliver posts as drafts of your content. The plugin's per-post webhook handler accepts incoming posts from LD3 and records them, so your content stays in WordPress while LD3 keeps the scheduling.

Data handling: this plugin stores only a URL and (via one-click connect) opaque session id + company id. It never stores passwords, API keys, or credentials. No data is sent anywhere unless you use the "Connect to LD3" action, which redirects you through LD3's own OAuth endpoint.

== Installation ==

1. Upload the `ld3-wordpress/` folder to the `/wp-content/plugins/` directory of your site.
2. Activate the plugin through the WordPress Plugins screen.
3. Go to **Settings → LD3 Connector** or the **LD3** admin menu.
4. Enter the LD3 product origin (default `https://ld3.ottili.dev`).
5. Optionally click **Connect to LD3** — you'll be redirected to the LD3 product for OAuth2.

== Screenshots ==

1. The LD3 Connector admin dashboard showing connection status.

== Upgrade Notice ==

1.0.0: Initial release of the LD3 Connector for WordPress.

== Changelog ==

== 1.0.0 ==
* Initial release of the LD3 Connector for WordPress. Includes the mini dashboard (status, one-click connect), settings page, and REST endpoints under `ld3/v1`.

== Frequently Asked Questions ==

== Q: I click Connect to LD3 but get a redirect loop or nothing happens. ==
A: The OAuth callback on the LD3 side must accept the current WordPress URL (stored as `ld3_wordpress_url`). Make sure the LD3 admin-side "allowed callback URLs" includes this site. The `rest_connect` route is how LD3 registers your site: `POST /wp-json/ld3/v1/connect`.

== Q: I don't see the LD3 menu — why? ==
A: The menu requires `ld3_manage_options` (or `manage_options`). Ask an administrator to grant you this capability via the WP User Role Editor plugin, or log in with an admin account.

== Q: Is my data safe? ==
A: The plugin stores an LD3 session id and company id (opaque tokens), not your LD3 credentials. All data stays in WordPress options; no logs or network calls happen without explicit user action.

== Changelog & Reporting ==

The plugin follows the WordPress.org plugin repository guidelines:
- GPLv2 or later license (see LICENSE file in the plugin folder).
- No closed-source code — all PHP is GPL-compatible and readable.
- Valid plugin header with required fields (Plugin Name, Description, Version, etc.).
- Valid readme.txt (this file) following wp.org formatting rules.
- Tested up to setting maintained.
- No keyword stuffing in the readme; descriptive text only.
- Optionally provide plugin screenshots in the `assets/` subdirectory (766×250px banner, 128×128px icon).

== Additional Notes ==

For developer/development installs, override with `LD3_CONNECTOR_ORIGIN` constant in `wp-config.php`.

== Contributors ==

- [Ottili-ONE](https://github.com/Ottili-ONE) — platform development
