=== LD3 Connector ===
Contributors: Ottili-ONE
Tags: ld3, ottili, wordpress, connector, publishing
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 0.0.3
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.txt

Connect this WordPress site to LD3 without an Application Password. Settings → LD3 Connector.

== Description ==

The **LD3 Connector** connects a WordPress site to LD3 (Ottili). It replaces the manual **Application Password** setup: generate a connection token in WordPress, paste it into the LD3 WordPress connection, and LD3 can publish drafts to this site.

The whole plugin is one small page under **Settings → LD3 Connector**.

= What it does =

* Generates a **connection token** (stored only as a WordPress password hash) that LD3 uses as `ld3:<token>` instead of `user:application password`.
* Lets you set the **LD3 base URL** (default `https://wordpress.ld3.ottili.one`).
* Shows connection status and lets you revoke/replace the token at any time.
* Provides a REST namespace `ld3/v1` (`site`, `check`, `verify`, `connect`, `disconnect`) for LD3 integration.

Sign-in runs through the Ottili Platform (`https://platform.ottili.one`) with Keycloak behind `https://auth.ottili.one`.

= Data handling =

The plugin stores the LD3 base URL, optional LD3 session/company identifiers, and a hash of the connection token. The token itself is shown once and never stored in plain text. No LD3 password is stored in WordPress.

== Installation ==

1. Install the ZIP or copy `ld3-wordpress` into `/wp-content/plugins/`.
2. Activate **LD3 Connector**.
3. Go to **Settings → LD3 Connector**.
4. Click **Generate connection token** and copy the value shown once.
5. In LD3, set the WordPress connection secret to `ld3:<token>`.

== Frequently Asked Questions ==

= Where do I find the plugin? =

**Settings → LD3 Connector** in the WordPress admin. There is no separate top-level menu.

= What replaces the Application Password? =

The generated connection token. LD3 sends it as `Authorization: Bearer <token>`; WordPress validates it against the stored hash and maps it to the admin user who created it.

= Which hosts are used? =

LD3 base URL: `https://wordpress.ld3.ottili.one` (configurable). Platform/OIDC: `https://platform.ottili.one`. Identity provider (Keycloak): `https://auth.ottili.one`.

= Can I revoke access? =

Yes. **Revoke token** immediately invalidates it. **Replace token** invalidates the old one and creates a new one.

== Screenshots ==

1. Settings → LD3 Connector with connection status, token management and base URL.

== Changelog ==

= 0.0.3 =
* Aligned the plugin version with the incrementing release tags.

= 0.0.2 =
* Correct hosts: LD3 base `https://wordpress.ld3.ottili.one`, Platform `https://platform.ottili.one`, Keycloak `https://auth.ottili.one`.
* Moved the UI to Settings → LD3 Connector.
* Added a generated connection token that replaces the Application Password.

= 0.0.1 =
* Clean rebuild of the plugin: mini dashboard, settings, connect flow, REST `ld3/v1` namespace.

== Upgrade Notice ==

= 0.0.3 =
Version alignment only; no functional change from 0.0.2.
