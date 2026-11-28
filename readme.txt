=== LD3 Connector ===
Contributors: Ottili-ONE
Tags: ld3, ottili, wordpress, connector, publishing
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 0.0.5
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.txt

Connect this WordPress site to LD3 without an Application Password. Settings → LD3 Connector.

== Description ==

The **LD3 Connector** connects a WordPress site to LD3 (Ottili). It replaces the manual **Application Password** setup with an OAuth-like browser flow: click **Connect with LD3**, approve in LD3, and land back on the settings page with the site connected. No token needs to be copied or pasted.

The whole plugin is one small page under **Settings → LD3 Connector**.

= What it does =

* Runs an OAuth-like connect flow with one-time `state` and a server-to-server token handoff.
* Generates a **connection token** (stored only as a WordPress password hash) that LD3 uses as `ld3:<token>` instead of `user:application password`.
* Lets you set the **LD3 base URL** (default `https://wordpress.ld3.ottili.one`).
* Shows connection status and lets you revoke or reconnect at any time.
* Provides a REST namespace ld3/v1 (site, check, verify, connect, disconnect) for LD3 integration.
* Detects and writes verified SEO metadata through Rank Math, Yoast SEO, All in One SEO, SEOPress or The SEO Framework. Exactly one supported plugin must be active.

Sign-in runs through the Ottili Platform (`https://platform.ottili.one`) with Keycloak behind `https://auth.ottili.one`.

= Data handling =

The plugin stores the LD3 base URL, optional LD3 session/company identifiers, and a hash of the connection token. The token itself is shown once and never stored in plain text. No LD3 password is stored in WordPress.

== Installation ==

1. Install the ZIP or copy `ld3-wordpress` into `/wp-content/plugins/`.
2. Activate **LD3 Connector**.
3. Go to **Settings → LD3 Connector**.
4. Click **Connect with LD3**.
5. Approve the connection in LD3. WordPress issues the token server-to-server and you return to a connected settings page.

== Frequently Asked Questions ==

= Where do I find the plugin? =

**Settings → LD3 Connector** in the WordPress admin. There is no separate top-level menu.

= What replaces the Application Password? =

The connection token issued during the LD3 connect flow. LD3 sends it as `Authorization: Bearer <token>`; WordPress validates it against the stored hash and maps it to the admin user who started the flow.

= Which hosts are used? =

LD3 base URL: `https://wordpress.ld3.ottili.one` (configurable). Platform/OIDC: `https://platform.ottili.one`. Identity provider (Keycloak): `https://auth.ottili.one`.

= Can I revoke access? =

Yes. **Revoke connection** immediately invalidates the token. Use **Reconnect with LD3** to create a new one.

== Screenshots ==

1. Settings → LD3 Connector with connection status, the Connect button and base URL.

== Changelog ==

= 0.0.5 =
* Added per-post SEO metadata capabilities and write routes for Rank Math, Yoast SEO, All in One SEO, SEOPress and The SEO Framework.
* Detects conflicting SEO plugins and verifies persisted metadata before LD3 promotes a draft to its requested status.

= 0.0.4 =
* Replaced manual token copying with an OAuth-like connect flow: redirect to LD3, approve, server-to-server token handoff, callback to the settings page.
* The LD3 base URL can be overridden at build time with the `LD3_CONNECTOR_DEFAULT_ORIGIN` constant (e.g. localhost for development).

= 0.0.3 =
* Aligned the plugin version with the incrementing release tags.

= 0.0.2 =
* Correct hosts: LD3 base `https://wordpress.ld3.ottili.one`, Platform `https://platform.ottili.one`, Keycloak `https://auth.ottili.one`.
* Moved the UI to Settings → LD3 Connector.
* Added a generated connection token that replaces the Application Password.

= 0.0.1 =
* Clean rebuild of the plugin: mini dashboard, settings, connect flow, REST `ld3/v1` namespace.

== Upgrade Notice ==

= 0.0.4 =
Use "Connect with LD3" on the settings page; manual token copying is no longer needed.
