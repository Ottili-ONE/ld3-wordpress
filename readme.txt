=== LD3 Connector ===
Contributors: Ottili-ONE
Tags: ld3, ottili, publishing, connector, dashboard
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.txt

Connect your WordPress site to LD3 (Ottili). Mini dashboard with connection status, settings, and one-click redirect to LD3.

== Description ==

The **LD3 Connector** connects a WordPress site with [LD3 by Ottili-ONE](https://ld3.ottili.dev). It provides a small admin dashboard to configure the LD3 origin, check the connection, and jump into LD3 with one click.

= Features =

* **Mini dashboard** — connection status, LD3 origin, company/session state, and live re-check.
* **Settings** — configure the LD3 Platform origin (default `https://ld3.ottili.dev`).
* **One-click Connect to LD3** — redirects through LD3 OIDC login (`/v2/auth/oidc/login?return_to=...`) and returns to the dashboard.
* **Disconnect** — clears local session/company identifiers.
* **Activity log** — recent connection/settings events stored locally in WordPress options.
* **REST endpoints** — `GET /wp-json/ld3/v1/site`, `GET /wp-json/ld3/v1/check`, `POST /wp-json/ld3/v1/connect`, `POST /wp-json/ld3/v1/disconnect` (admin-authenticated).

= Data handling =

The plugin stores the configured LD3 origin and, when you connect, opaque session/company identifiers in WordPress options. It does not store LD3 passwords. No data is sent anywhere unless you click **Connect to LD3** or **Re-check**.

== Installation ==

1. Upload the `ld3-wordpress` folder to `/wp-content/plugins/` (or install the ZIP).
2. Activate **LD3 Connector** in **Plugins**.
3. Open **LD3 Connector** in the admin menu.
4. Confirm the LD3 Platform origin (default `https://ld3.ottili.dev`).
5. Click **Connect to LD3** to authorize through LD3.

== Frequently Asked Questions ==

= Where is the dashboard? =

WordPress admin menu → **LD3 Connector**.

= What does “Connect to LD3” do? =

It redirects your browser to LD3’s OIDC login and returns you to the WordPress dashboard after authorization.

= Does this plugin store my LD3 password? =

No. It stores only the configured origin and opaque local connection identifiers.

= Is this compatible with LD3? =

Yes. LD3 exposes the companion `/wp-json/ld3/v1/*` connector namespace for the LD3 WordPress Connector integration.

== Screenshots ==

1. LD3 Connector mini dashboard with connection status, settings and activity.

== Changelog ==

= 1.0.0 =
* Clean rebuild: mini dashboard, settings, connect/disconnect, activity log, ld3/v1 REST endpoints, WP.org-compliant structure.

== Upgrade Notice ==

= 1.0.0 =
Clean rebuild of the LD3 Connector plugin.
