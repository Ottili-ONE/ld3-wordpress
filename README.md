# LD3 WordPress connector — SEO metadata

The connector exposes a single normalized SEO contract so LD3 does not need to know each plugin's storage model.

## Supported plugins

| Plugin | Detection | Write adapter | Verified fields |
|---|---|---|---|
| Rank Math | RANK_MATH_VERSION / rank_math() | Rank Math REST endpoint rankmath/v1/updateMeta using Rank Math post-meta field names | SEO title, description, focus keyword, canonical URL |
| Yoast SEO | WPSEO_VERSION / WPSEO_Meta | WordPress Abilities API yoast-seo/update-post-seo-data + get-post-seo-data; legacy WPSEO_Meta fallback on WordPress 6.0–6.8 | Current API: SEO title, description, canonical URL; legacy API also supports focus keyphrase |
| All in One SEO | AIOSEO_VERSION / aioseo() | WordPress REST aioseo_meta_data field | SEO title, description |
| SEOPress | SEOPRESS_VERSION | SEOPress PUT routes for title/description, target keywords and meta-robot settings | SEO title, description, target keyword, canonical URL |
| The SEO Framework | tsf() / the_seo_framework() | TSF post data API | SEO title, description, canonical URL |

Exactly one supported plugin must be active. A conflict is returned as 409 seo_plugin_conflict; no plugin is modified when multiple are detected. No plugin returns 424 seo_plugin_not_found.

## Routes

- GET /wp-json/ld3/v1/seo — plugin identity and field capabilities; requires an authenticated user who can edit posts.
- PUT /wp-json/ld3/v1/posts/{post_id}/seo — normalized metadata write; requires current_user_can('edit_post', $post_id) for the exact post.

Normalized request properties are title, description, focus_keyword, and canonical_url. The connector ignores fields not supported by the selected plugin and reports the supported field list. Invalid values are rejected.

The write result is successful only when every requested supported field is read back from the selected plugin API and matches the normalized value. A failed verification returns 502 ld3_seo_verify_failed.

## Publish ordering

LD3 stages the WordPress post as a draft, writes the SEO fields to that exact post ID, verifies them, and only then requests the destination status. If the SEO write cannot be confirmed, the post remains a draft and the delivery result includes seo.ok: false. An idempotency marker is retained so retrying does not create a duplicate post.

## Plugin compatibility

The connector uses public plugin APIs or plugin-specific REST interfaces where available. The SEO Framework supports its current post data API and the older public post metadata method names. AIOSEO and SEOPress route availability depends on the installed plugin version and its role permissions. The connector does not bypass those checks: a rejected write keeps a newly created post in draft. When an existing published post is revised, it remains published and LD3 reports the SEO failure as a partial update rather than claiming the SEO metadata was saved. Yoast uses its documented WordPress Abilities API for both update and read-back when available (WordPress 6.9+), with a compatibility fallback to the Yoast metadata API on WordPress 6.0–6.8. Both paths require the Yoast advanced metadata capability in addition to per-post edit permission. The current ability accepts title, description and canonical URL but does not expose a focus-keyphrase write field; LD3 reports that field as unsupported instead of claiming it was written. The legacy fallback supports the focus keyphrase. AIOSEO writes use its documented aioseo_meta_data REST field and therefore also require one of AIOSEO's documented page-general, social, schema or advanced settings capabilities. SEOPress writes use its documented per-post PUT routes; SEOPress's own blocked-role settings remain authoritative.

## Local checks

Run the PHP syntax check on all plugin files with find . -name '*.php' -print0 | xargs -0 -n1 php -l. The existing CI job runs tests/api-client.test.php; that entrypoint also launches all five isolated SEO adapter contract tests in fresh PHP processes. Run the same suite locally with php tests/api-client.test.php.

## Upstream API references

The adapters are based on the plugin vendors' public API documentation:

- Rank Math: https://rankmath.com/kb/meta-data-not-saving/
- Yoast post SEO abilities: https://developer.yoast.com/features/yoast-seo-abilities/posts-seo-data/
- AIOSEO REST metadata updates: https://aioseo.com/docs/fetching-updating-aioseo-data-via-the-wordpress-rest-api/
- SEOPress REST API: https://www.seopress.org/support/guides/get-started-with-the-seopress-rest-api/
- The SEO Framework data API: https://theseoframework.com/release-notes/tsf/5-0-0-apex/ and https://theseoframework.com/release-notes/tsf/5-2-0-complete/

The API mapping was checked on 2026-11-28. Plugin permissions remain authoritative; unsupported plugin fields are not sent.
