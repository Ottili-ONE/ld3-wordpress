# The Events Calendar companion API

The LD3 connector exposes The Events Calendar as a distinct WordPress resource. Normal /wp/v2/posts publishing remains unchanged.

## Requirements

- WordPress REST API over HTTPS.
- LD3 Connector active, including /ld3/v1/events-calendar/.
- The Events Calendar active, with tribe_events() and the event post type available.
- The connected WordPress user must hold the matching TEC capability for each operation. Publishing additionally requires the event publish_posts capability. Venue/organizer creation, taxonomy assignment and featured-image use are checked separately.

## API

All routes require WordPress authentication:

| Method | Route | Description |
|---|---|---|
| GET | /wp-json/ld3/v1/events-calendar/capabilities | TEC detection, version, timezone, capabilities and features |
| GET | /wp-json/ld3/v1/events-calendar/publications/lookup?package_id=...&version_id=... | Find the unique event associated with an LD3 package |
| POST | /wp-json/ld3/v1/events-calendar/events | Create or resume/update the package event |
| GET | /wp-json/ld3/v1/events-calendar/events/{event_id} | Authenticated event read-back |
| POST | /wp-json/ld3/v1/events-calendar/events/{event_id} | Update an event after LD3 package ownership and edit permission checks |

The create body uses package_id, version_id, title, start_date, end_date, all_day, timezone, and optional description, excerpt, slug, HTTPS event URL, cost/currency, venue, organizer, existing category names/IDs and WordPress featured image ID. Timed dates use YYYY-MM-DD HH:mm:ss; all-day dates use YYYY-MM-DD.

## TEC API boundary

Event and related record creation uses tribe_events(), tribe_venues() and tribe_organizers(). Event updates use the documented Tribe__Events__API::updateEvent() method; event timezone confirmation uses the TEC timezone API. Category assignment uses the registered tribe_events_cat taxonomy. No TEC private metadata is written directly.

LD3 identifiers are registered as protected single-value post metadata:

- ld3_package_id
- ld3_version_id
- ld3_timezone

Retries search by package ID. A single matching event can be resumed or updated; duplicate matches are a conflict requiring reconciliation. The API never creates a second event to work around an ambiguous result.

## Security and result semantics

The capability route is readable to an authenticated editor even when TEC is absent so LD3 can distinguish an unavailable integration from ordinary WordPress REST support. Create/update/read/lookup operations fail closed when TEC is missing or the connected user lacks the exact permission. A direct publish status is refused without the TEC publish capability. Existing venue/organizer records and media must be editable by the connected user.

Only the LD3 correlation and timezone keys are registered. TEC event fields remain owned by TEC's public API. The plugin does not expose arbitrary metadata or WordPress options.

## Tests

- php -l includes/class-ld3-events-calendar-api.php
- php tests/events-calendar-api.test.php
- php tests/wordpress-api.test.php
