=== LD3 Connector ===
Contributors: Ottili-ONE
Tags: ld3, ottili, publishing, connector, dashboard
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.txt

Connect your WordPress to LD3 (Ottili). Mini dashboard with connection status, settings, and one-click redirect to LD3.

== Description ==

The **LD3 Connector** bridges a WordPress site with the [LD3 product by Ottili-ONE](https://github.com/Ottili-ONE/ld3) (ld3.ottili.dev). It gives you a small, clear dashboard inside WordPress to configure the LD3 origin, check the connection, and jump into LD3 with one click.

### What you get

* **Mini dashboard** — connection status, origin, company id, and a live re-check.
* **3-step connect wizard** — set origin, connect via LD3 OAuth2, verify status.
* **One-click redirect to LD3** — "Connect to LD3" sends you through the LD3 OIDC door (`/v2/auth/oidc/login`) and back to your dashboard.
* **Activity log** — recent connection/settings events on this WordPress install.
* **REST namespace `ld3/v1`** — `GET /wp-json/ld3/v1/site`, `GET /wp-json/ld3/v1/check`, `POST /wp-json/ld3/v1/connect`, `POST /wp-json/ld3/v1/disconnect` for the dashboard and LD3 integration.

### Data handling

The plugin stores only the LD3 origin URL and, when you connect, opaque session/company identifiers in WordPress options. It does **not** store LD3 passwords or API keys. No data is sent anywhere unless you click "Connect to LD3" or "Re-check".

== Installation ==

1. Upload the `ld3-wordpress` folder to `/wp-content/plugins/` (or install the ZIP).
2. Activate the plugin through **Plugins** in WordPress.
3. Go to **LD3 Connector** in the admin menu.
4. Set the LD3 Platform origin (default `https://ld3.ottili.dev`).
5. Click **Connect to LD3** to authorize through LD3 OAuth2.

== Frequently Asked Questions ==

= Where do I find the dashboard? =

In the WordPress admin menu: **LD3 Connector**. It also adds Settings/Activity/About subpages.

= What does "Connect to LD3" do? =

It redirects your browser to LD3’s OIDC login (`/v2/auth/oidc/login?return_to=...`). After you authorize in LD3, you return to the WordPress dashboard.

= Does this plugin store my LD3 password? =

No. It stores only the configured LD3 origin and opaque session/company identifiers returned by the LD3 flow.

= Is this compatible with LD3? =

Yes. The LD3 shell exposes the companion `/wp-json/ld3/v1/*` connector namespace used by this plugin.

== Screenshots ==

1. LD3 Connector mini dashboard with status, wizard, settings and activity.

== Changelog ==

= 1.0.0 =
* Initial release: mini dashboard, settings, connect/disconnect, activity log, ld3/v1 REST endpoints, WP.org-compliant structure.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
