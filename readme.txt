=== LD3 Connector ===
Contributors: Ottili-ONE
Tags: ld3, ottili, wordpress, publishing, seo, rest-api
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 0.3.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.txt

A secure first-party bridge between WordPress and LD3 for editorial publishing, content discovery, media, SEO metadata, publication read-back and diagnostics.

== Description ==

LD3 Connector connects a WordPress site to LD3 through a short-lived, one-time approval flow. It then exposes native WordPress REST resources and a focused LD3 API for discovery, SEO metadata and publication reconciliation.

The plugin is designed for real WordPress installations rather than a fixed demo site. LD3 can discover the content types, REST bases, taxonomies, authors, media permissions and SEO plugins available on the connected site. WordPress capabilities remain the authority for every operation.

= Connection and authentication =

* One-click connection with a short-lived state and a server-to-server credential exchange.
* Dedicated connection token stored only as a WordPress password hash.
* Compatible with the current LD3 publisher's HTTP Basic authentication format.
* Also accepts Bearer and X-LD3-Token credentials for compatible clients.
* Authentication is bound to the WordPress user who approved the connection.
* Existing WordPress cookie-authenticated identities are not replaced by the LD3 token.
* Disconnect revokes the active token as well as the company/session association.

= Publishing and content discovery =

* Uses the native WordPress REST API for posts, pages, media, categories, tags and enabled custom post types.
* Discovers REST-enabled content types and their actual REST base, hierarchy, supported editor features and the connected user's create/edit/edit-others/publish/delete permissions.
* Discovers taxonomies attached to content types the connected user can edit.
* Returns only authors that the connected user may assign.
* Exposes the two LD3 publication correlation fields ld3_package_id and ld3_version_id as protected, single-value REST post metadata. For content types without native custom-fields support, a narrow REST meta field exposes only those two LD3 keys without changing the post type's editor supports or exposing arbitrary metadata.
* Looks up an external WordPress post by exact LD3 package ID after a timeout or uncertain publish result.
* Returns a conflict when multiple posts claim one package ID; this is a reconciliation case, not a reason to create another post.
* Exposes the current user's publish, edit and media capabilities to LD3.

LD3 sends standard WordPress posts through /wp-json/wp/v2/posts. When a WordPress connection explicitly selects the SiteOrigin editor mode, LD3 uses the authenticated /wp-json/ld3/v1/siteorigin publishing routes. The connector writes the SiteOrigin panels_data layout and SiteOrigin-rendered post_content fallback together; updates replace the first SiteOrigin Editor widget while preserving all other widgets and layout data. A protected post-meta marker reconciles uncertain creates without relying on HTML comments that WordPress may sanitize.

The optional The Events Calendar integration adds a separate event resource. It detects the TEC event ORM and exposes event capabilities, creation, update, package-idempotency lookup and authenticated read-back under /wp-json/ld3/v1/events-calendar/. Event creation and venue/organizer creation use TEC's public ORM repositories. The integration does not write arbitrary TEC private metadata. LD3 verifies dates, timezone, URL, cost, venue, organizer, categories and featured media against the event read-back before it records a confirmed publication. Events are available only when The Events Calendar is installed and active.

The plugin does not independently publish content or bypass LD3's publication approval policy.

= SEO integrations =

The connector detects these supported plugins:

* Rank Math
* Yoast SEO
* All in One SEO (AIOSEO)
* SEOPress
* The SEO Framework

Per-post metadata fields are reported per provider. Supported fields include SEO title, meta description, focus keyword, canonical URL and Open Graph/Twitter titles and descriptions where the provider exposes those fields. Provider discovery distinguishes readable fields from writable fields with `read_fields` and `write_fields`; this matters for provider APIs with read-only metadata.

On WordPress 6.9+ sites where the current Yoast SEO post Abilities are registered, LD3 also exposes the technical controls `noindex`, `nofollow`, `noimageindex`, `noarchive`, `nosnippet`, `is_cornerstone`, `schema_page_type` and `schema_article_type`. Boolean values remain booleans; `noindex` and schema types accept `null` to restore the site's default. Yoast's rendered SEO title, description, canonical URL and social previews are exposed as read-only values, so LD3 can distinguish custom overrides from the actual output after site templates are applied. The `seo_score`, `readability_score` and `inclusive_language_score` are also exposed as read-only quality signals. The focus keyphrase, rendered values and quality scores are never advertised as writable. Older Yoast installations keep the legacy metadata adapter and do not claim support for these modern-only fields.

Provider behavior:

* **AIOSEO:** Reads and updates the documented `aioseo_meta_data` field on the native WordPress REST post endpoint. Reads also return the provider's `aioseo_head_json` unchanged as the read-only `rendered_output`, including the rendered social and schema data without guessing its internal shape. Reads use WordPress edit-post permission. REST writes require any one of AIOSEO's documented general, social, schema or advanced settings capabilities.
* **SEOPress:** Reads and writes through SEOPress' own per-post REST endpoints for title/description, target keywords, social settings and robots/canonical settings. Partial multi-endpoint updates are surfaced as errors with the successful and failed portions; callers should read the post back before retrying.
* **Yoast SEO:** Uses yoast-seo/get-post-seo-data and yoast-seo/update-post-seo-data through WordPress Abilities when registered. The connector enforces Yoast's advanced metadata capability before provider access; the Ability also applies its own per-post edit checks. The modern Ability supports focus_keyphrase reads but does not include that field in its write schema, so it is advertised as read-only in this mode. Older installations use Yoast's WPSEO_Meta public API for both reads and writes.
* **Rank Math:** Uses the native /rankmath/v1/updateMeta REST endpoint for writes and verifies the result through the provider's post metadata.
* **The SEO Framework:** Uses the public Post metadata API exposed through tsf()->data()->plugin()->post(), including read-back after writes. Unsupported plugin versions are reported as unavailable instead of silently writing unknown metadata keys.

If more than one supported SEO plugin is active, the caller must select one explicitly. The connector never guesses which plugin should own a write. It does not modify global SEO plugin settings.

= Diagnostics and administration =

The Settings → LD3 Connector page includes:

* Connection health and re-check.
* Connect, reconnect, token revocation and full disconnect actions.
* LD3 base URL configuration.
* REST-enabled content type and media capability inventory.
* SEO provider inventory and supported fields.
* Publication read-back contract details.
* Recent connection activity.
* WordPress, PHP and connector version information.

The administrator-only diagnostics endpoint is separate from editorial content discovery.

== REST API ==

All LD3-specific routes use /wp-json/ld3/v1/. Except for the one-time token exchange, routes require authentication and the relevant WordPress capability.

| Method | Route | Permission / purpose |
| --- | --- | --- |
| GET | /site | Administrator; site identity and connection state |
| GET | /check | Administrator; probe LD3 origin |
| GET | /verify | Administrator; identity and base permissions |
| GET | /capabilities | Edit at least one REST-enabled content type; full feature discovery |
| GET | /content-types | Edit the returned content type |
| GET | /taxonomies | Edit related content and assign terms |
| GET | /authors | Select authors available to the connected user |
| GET | /publications/lookup?package_id=... | Edit the matching post; read-back and reconciliation |
| GET | /siteorigin | Edit a post; report whether SiteOrigin Page Builder and the SiteOrigin Editor widget are available |
| GET | /siteorigin/lookup?marker=... | Find the exact post from an uncertain SiteOrigin create using a protected marker |
| POST | /siteorigin/posts | Create a post and its SiteOrigin layout + rendered fallback in one request |
| POST | /siteorigin/posts/{id} | Update the SiteOrigin Editor widget and preserve all other layout widgets |
| GET | /events-calendar/capabilities | Edit any content type; detect TEC and discover event permissions |
| GET | /events-calendar/publications/lookup?package_id=...&version_id=... | Edit the matching event; package reconciliation |
| POST | /events-calendar/events | Create/resume or update one LD3 package event |
| GET | /events-calendar/events/{event_id} | Edit the requested event; authenticated read-back |
| POST | /events-calendar/events/{event_id} | Edit an event owned by the supplied LD3 package |
| GET | /seo/providers | Edit at least one REST-enabled content type; provider discovery |
| GET | /seo/posts/{id} | Edit the requested post; read per-post metadata |
| POST | /seo/posts/{id} | Edit the requested post and satisfy provider permissions |
| GET | /seo | LD3 publisher companion contract; discover one unambiguous active provider and writable fields |
| PUT | /posts/{id}/seo | LD3 publisher companion contract; update provider fields and verify them by read-back |
| GET | /diagnostics | Administrator only |
| POST | /connect | Administrator; obtain LD3 connect URL |
| POST | /disconnect | Administrator; revoke token and disconnect |
| POST | /token | One-time state exchange, called server-to-server |

WordPress core endpoints remain the canonical content and media interface. Common endpoints include:

* /wp-json/wp/v2/posts
* /wp-json/wp/v2/pages
* /wp-json/wp/v2/media
* /wp-json/wp/v2/categories
* /wp-json/wp/v2/tags
* The registered REST bases of enabled custom post types and taxonomies.

The connector does not expose arbitrary WordPress options, arbitrary metadata, filesystem paths, user passwords or database contents.

= SEO request format =

The POST /wp-json/ld3/v1/seo/posts/{id} endpoint accepts a provider slug and a metadata object. A caller should first inspect GET /seo/providers and choose one active provider explicitly.

Example request body:

    {"provider":"rank_math","metadata":{"title":"Article title","description":"Search description","focus_keyword":"regional news"}}

Only the selected provider's allowlisted fields are accepted. Values are sanitized. Canonical URLs must use HTTP or HTTPS. Unknown fields are returned in unsupported_fields; nested objects and arrays are rejected.

The companion contract consumed by LD3's publishing adapter uses GET /wp-json/ld3/v1/seo to return `ok`, `available`, `plugin`, `conflict`, `detected`, `fields` and an explanatory `code`. It never chooses between multiple active providers. When exactly one provider is active and the connected user has the provider-specific read/write permission, `available` is true.

PUT /wp-json/ld3/v1/posts/{id}/seo accepts the SEO fields directly as a JSON object (for example `{"title":"Article title","description":"Search description"}`). The server validates every requested field against the selected provider before writing any field, then reads the metadata back. Success returns `{"ok":true,"verified":true,"plugin":"...","fields":[...],"metadata":{...}}`. A provider conflict, unsupported field, permission refusal or failed read-back is an error; no unverified write is reported as successful.

= Authentication format =

The one-time connect exchange returns a credential with the ld3: prefix. The current LD3 publisher sends HTTP Basic authentication using username ld3. The connector accepts these equivalent presentations:

* Authorization: Basic base64("ld3:ld3:<secret>")
* Authorization: Basic base64("ld3:<secret>")
* Authorization: Bearer ld3:<secret>
* X-LD3-Token: ld3:<secret>

The token hash is bound to the WordPress user who approved the connection. On each REST request, WordPress capabilities are checked; the token does not grant administrator permissions by itself.

== Installation ==

1. Install the plugin ZIP or copy ld3-wordpress into /wp-content/plugins/.
2. Activate **LD3 Connector**.
3. Open **Settings → LD3 Connector**.
4. Click **Connect with LD3**.
5. Approve the site in LD3 and return to WordPress.

The LD3 origin defaults to https://wordpress.ld3.ottili.one. Platform login uses https://platform.ottili.one, with identity handled by https://auth.ottili.one.

== Security and data handling ==

* The raw connection token is never stored in WordPress options; only its password hash and approving user ID are stored.
* Token issuance uses a short-lived state and an atomic one-time exchange claim to prevent concurrent reuse.
* The browser callback is bound to the WordPress user who started the connection.
* Activity records contain event labels and sanitized metadata, never credentials.
* Native WordPress permissions govern editing, publishing, taxonomy assignment, author selection and media uploads.
* LD3 publication meta is limited to the two correlation fields registered by the plugin.
* Disconnect revokes the token so subsequent requests cannot authenticate.
* The plugin does not make arbitrary third-party option writes or direct database table modifications.

== Development and tests ==

The standalone test suite is exercised on PHP 7.4 and PHP 8.2 (the plugin runtime supports PHP 7.4 and newer):

* php -l ld3-wordpress.php
* php tests/api-client.test.php
* php tests/connector-auth.test.php
* php tests/connect-flow.test.php
* php tests/seo-integration.test.php
* php tests/wordpress-api.test.php
* php tests/events-calendar-api.test.php
* php tests/siteorigin-publishing.test.php
* php tests/uninstall.test.php

GitHub Actions lints every PHP file and runs all eight behavioral suites on the self-hosted PHP 8.4 runner. Release validation additionally runs the same full suite on PHP 7.4 and PHP 8.2.

== Frequently Asked Questions ==

= Does this plugin publish posts by itself? =

No. LD3 is the publishing client. WordPress exposes native REST content and media endpoints together with LD3-specific discovery and read-back routes. LD3's current delivery contract defaults to drafts.

= Does it replace WordPress Application Passwords? =

Yes. The one-time LD3 connect flow issues a dedicated hashed token. The LD3 publisher authenticates with the dedicated ld3 Basic-auth username. No personal WordPress password is stored.

= Does it support The Events Calendar? =

Yes, when The Events Calendar is installed and active. The connector exposes a separate authenticated event API at /wp-json/ld3/v1/events-calendar/. LD3 discovers the plugin and the connected user's event capabilities before it sends. Event writes use the TEC public ORM; retries reconcile by LD3 package ID, and a publication is confirmed only after the event can be read back and checked.

= Does it support custom post types? =

Yes, when a post type is registered with show_in_rest and the connected user has its edit capability. The exact REST base and supported features are returned by /content-types.

= Can LD3 upload images? =

The connector leaves media creation to WordPress's native /wp/v2/media endpoint. The connected user must have the WordPress upload_files capability.

= What happens when multiple SEO plugins are active? =

The connector reports each detected provider. A write must identify the target provider explicitly; automatic selection is rejected to avoid writing to the wrong plugin.

= What happens after a publish timeout? =

LD3 can query /publications/lookup?package_id=... . If one post is found, the connector returns its external ID, status and permalink. If multiple posts claim the same package ID, the endpoint returns a conflict so LD3 can reconcile instead of creating another post.

= Can access be revoked? =

Yes. Use **Revoke token only** to keep connection metadata while disabling the credential, or **Disconnect site and revoke token** to revoke the token and clear the site association.

== Changelog ==

= 0.3.1 =
* AIOSEO: LD3 now writes the focus keyword too; additional keyphrases set on the site are kept.

= 0.3.0 =
* Added answers for AI search: LD3 sends the short answer, questions, sources and subjects of an article (`PUT /ld3/v1/posts/{id}/answers`), and the page carries them as JSON-LD next to the active SEO plugin.
* Added `/llms.txt` with the newest articles, only when the site has none and allows search engines.

= 0.2.0 =
* Added authenticated SiteOrigin Page Builder publishing routes for atomic post creation and surgical editor-widget updates.
* Preserved non-editor widgets and copied the rendered SiteOrigin layout into post_content as the fallback.

= 0.1.0 =
* Fixed authentication compatibility with LD3's actual Basic-auth publishing transport; retained Bearer and X-LD3-Token compatibility.
* Preserved WordPress cookie authentication by running token authentication after the core cookie authenticator.
* Added atomic one-time connect state claims, callback user binding and disconnect token revocation.
* Registered LD3 publication package/version metadata for WordPress REST writes.
* Added content type, taxonomy, author and capability discovery.
* Added publication read-back by exact LD3 package ID with duplicate detection and reconciliation conflict responses.
* Added per-post SEO provider discovery and metadata routes for Rank Math, Yoast, AIOSEO, SEOPress and The SEO Framework.
* Added Yoast's WordPress 6.9+ post SEO Abilities integration with permission-aware compatibility fallback.
* Used native provider REST APIs for AIOSEO and SEOPress; surfaced partial SEOPress updates.
* Added administrator diagnostics, activity inventory and an expanded integration dashboard.
* Expanded standalone PHP behavioral tests and CI coverage.

= 0.0.4 =
* Replaced manual token copying with an OAuth-like connect flow: redirect to LD3, approve, server-to-server token handoff, callback to the settings page.
* The LD3 base URL can be overridden at build time with the LD3_CONNECTOR_DEFAULT_ORIGIN constant.

= 0.0.3 =
* Aligned the plugin version with the incrementing release tags.

= 0.0.2 =
* Correct hosts: LD3 base, Platform and Keycloak.
* Moved the UI to Settings → LD3 Connector.
* Added a generated connection token that replaces the Application Password.

= 0.0.1 =
* Clean rebuild of the plugin: mini dashboard, settings, connect flow, REST ld3/v1 namespace.

== Upgrade Notice ==

= 0.2.0 =
SiteOrigin Page Builder posts can now be published and maintained through the LD3 channel editor mode.

= 0.1.0 =
This release fixes the LD3 publisher authentication contract and adds WordPress content discovery, SEO provider integration, publication read-back and diagnostics.
