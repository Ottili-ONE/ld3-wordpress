<?php
/**
 * Standalone contract tests for LD3's The Events Calendar integration.
 * The fake repository models the supported TEC ORM surface, not WordPress internals.
 */
define( 'ABSPATH', __DIR__ . '/../' );

class WP_REST_Server {
	const READABLE = 'GET';
	const CREATABLE = 'POST';
}
class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class Tribe__Events__Main { const VERSION = '6.12.0'; }
class Tribe__Events__API {
	public static function updateEvent( $id, $args ) {
		$GLOBALS['tec_update_args'] = $args;
		$event = $GLOBALS['tec_events'][ (int) $id ] ?? null;
		if ( ! $event ) { return new WP_Error( 'event_missing', 'missing' ); }
		foreach ( array( 'post_title' => 'title', 'post_content' => 'description', 'post_excerpt' => 'excerpt', 'post_status' => 'status' ) as $source => $target ) {
			if ( isset( $args[ $source ] ) ) { $event->$target = $args[ $source ]; }
		}
		if ( isset( $args['EventStartDate'] ) ) { $event->start = $args['EventStartDate']; }
		if ( isset( $args['EventEndDate'] ) ) { $event->end = $args['EventEndDate']; }
		if ( isset( $args['EventCost'] ) ) { $event->cost = $args['EventCost']; }
		if ( isset( $args['EventCurrencySymbol'] ) ) { $event->currency_symbol = $args['EventCurrencySymbol']; }
		if ( isset( $args['EventAllDay'] ) ) { $event->all_day = (bool) $args['EventAllDay']; }
		if ( isset( $args['EventURL'] ) ) { $event->event_url = $args['EventURL']; }
		if ( isset( $args['EventCost'] ) ) { $event->cost = $args['EventCost']; }
		if ( isset( $args['EventCurrencySymbol'] ) ) { $event->currency_symbol = $args['EventCurrencySymbol']; }
		if ( isset( $args['EventFeatured'] ) ) { $event->featured = (bool) $args['EventFeatured']; }
		if ( isset( $args['FeaturedImage'] ) ) { $event->image_id = (int) $args['FeaturedImage']; }
		if ( isset( $args['Venue']['VenueID'] ) ) { $event->venue_id = (int) $args['Venue']['VenueID']; }
		if ( isset( $args['Organizer']['OrganizerID'] ) ) { $event->organizer_ids = array( (int) $args['Organizer']['OrganizerID'] ); }
		return true;
	}
}
class Tribe__Events__Timezones {
	public static function get_event_timezone_string( $id ) { return $GLOBALS['tec_timezones'][ (int) $id ] ?? ''; }
}
class LD3_Test_TEC_Repository {
	private $args = array();
	private $id = 0;
	private $field = '';
	private $value = null;
	public function set_args( $args ) { $this->args = $args; $GLOBALS['tec_create_args'] = $args; return $this; }
	public function create() {
		$id = ++$GLOBALS['tec_next_id'];
		$args = $this->args;
		$GLOBALS['tec_events'][ $id ] = (object) array(
			'ID' => $id, 'post_type' => 'tribe_events', 'post_status' => $args['status'] ?? 'draft',
			'post_name' => $args['slug'] ?? 'event-' . $id, 'title' => $args['title'] ?? '',
			'description' => $args['description'] ?? '', 'post_content' => $args['description'] ?? '', 'excerpt' => $args['excerpt'] ?? '',
			'start' => $args['start_date'] ?? '', 'end' => $args['end_date'] ?? '',
			'all_day' => (bool) ( $args['all_day'] ?? false ),
			'event_url' => $args['url'] ?? '', 'cost' => $args['cost'] ?? '',
			'currency_symbol' => $args['currency_symbol'] ?? '', 'featured' => (bool) ( $args['featured'] ?? false ),
			'image_id' => (int) ( $args['image'] ?? 0 ), 'venue_id' => (int) ( $args['venue'] ?? 0 ),
			'organizer_ids' => empty( $args['organizer'] ) ? array() : array( (int) $args['organizer'] ),
		);
		$GLOBALS['tec_timezones'][ $id ] = $args['timezone'] ?? 'UTC';
		return (object) array( 'ID' => $id );
	}
	public function where( $field, $value ) { $this->field = $field; $this->value = $value; $this->id = (int) $value; return $this; }
	public function set( $field, $value ) { $this->field = $field; $this->value = $value; return $this; }
	public function save() {
		if ( 'timezone' === $this->field && isset( $GLOBALS['tec_events'][ $this->id ] ) ) {
			$GLOBALS['tec_timezones'][ $this->id ] = $this->value;
		}
		return $this;
	}
}
class LD3_Test_Related_ORM {
	private $type;
	private $args = array();
	public function __construct( $type ) { $this->type = $type; }
	public function set_args( $args ) { $this->args = $args; return $this; }
	public function create() {
		$id = ++$GLOBALS['tec_next_id'];
		$name_field = 'tribe_venue' === $this->type ? 'venue' : 'organizer';
		$GLOBALS['tec_related_posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $this->type, 'post_title' => $this->args[ $name_field ] );
		$GLOBALS['tec_related_args'][ $this->type ] = $this->args;
		return (object) array( 'ID' => $id );
	}
}
function tribe_events() { return new LD3_Test_TEC_Repository(); }
function tribe_venues() { return new LD3_Test_Related_ORM( 'tribe_venue' ); }
function tribe_organizers() { return new LD3_Test_Related_ORM( 'tribe_organizer' ); }
function __( $value, $domain = '' ) { return $value; }
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function register_post_meta( $type, $key, $args ) { $GLOBALS['tec_registered_meta'][] = array( $type, $key, $args ); }
function register_rest_route( $namespace, $route, $args ) { $GLOBALS['tec_registered_routes'][] = array( $namespace, $route, $args ); }
function post_type_exists( $type ) { return 'tribe_events' === $type && ! empty( $GLOBALS['tec_active'] ); }
function get_post_type_object( $type ) {
	$caps = array(
		'tribe_events' => array( 'create_posts' => 'edit_tribe_events', 'edit_posts' => 'edit_tribe_events', 'publish_posts' => 'publish_tribe_events' ),
		'tribe_venue' => array( 'create_posts' => 'edit_tribe_venues', 'edit_posts' => 'edit_tribe_venues', 'publish_posts' => 'publish_tribe_venues' ),
		'tribe_organizer' => array( 'create_posts' => 'edit_tribe_organizers', 'edit_posts' => 'edit_tribe_organizers', 'publish_posts' => 'publish_tribe_organizers' ),
	);
	return isset( $caps[ $type ] ) ? (object) array( 'cap' => (object) $caps[ $type ] ) : null;
}
function current_user_can( $capability, $object_id = null ) {
	if ( 'edit_post' === $capability ) { return in_array( (int) $object_id, $GLOBALS['tec_editable_ids'], true ); }
	if ( isset( $GLOBALS['tec_test_caps'][ $capability ] ) ) { return (bool) $GLOBALS['tec_test_caps'][ $capability ]; }
	return in_array( $capability, array( 'edit_posts', 'edit_pages', 'edit_tribe_events', 'publish_tribe_events', 'edit_tribe_venues', 'edit_tribe_organizers', 'assign_tribe_events_cat' ), true );
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\\-]/', '', (string) $value ) ); }
function sanitize_title( $value ) { return strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '-', (string) $value ), '-' ) ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_kses_post( $value ) { return strip_tags( (string) $value, '<p><a><strong><em><ul><ol><li><br>' ); }
function esc_url_raw( $value, $protocols = array( 'http', 'https' ) ) {
	$url = filter_var( (string) $value, FILTER_VALIDATE_URL );
	$scheme = $url ? strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) ) : '';
	return $url && in_array( $scheme, $protocols, true ) ? $url : '';
}
function wp_timezone_string() { return 'Europe/Berlin'; }
function taxonomy_exists( $taxonomy ) { return 'tribe_events_cat' === $taxonomy; }
function term_exists( $term, $taxonomy = '' ) { return 400 === (int) $term ? array( 'term_id' => 400 ) : 0; }
function get_terms( $args = array() ) {
	$wanted = strtolower( (string) ( $args['search'] ?? '' ) );
	return array_values( array_filter( $GLOBALS['tec_terms'], function ( $term ) use ( $wanted ) { return $wanted === '' || false !== strpos( strtolower( $term->name ), $wanted ); } ) );
}
function wp_set_object_terms( $id, $terms, $taxonomy, $append = false ) { $GLOBALS['tec_assigned_terms'][] = array( $id, $terms, $taxonomy, $append ); $GLOBALS['tec_event_categories'][ (int) $id ] = array_values( array_map( 'absint', (array) $terms ) ); return $terms; }
function wp_attachment_is_image( $id ) { return 700 === (int) $id; }
function get_post( $id ) {
	$id = (int) $id;
	if ( isset( $GLOBALS['tec_events'][ $id ] ) ) { return $GLOBALS['tec_events'][ $id ]; }
	return $GLOBALS['tec_related_posts'][ $id ] ?? null;
}
function get_posts( $args = array() ) {
	$GLOBALS['tec_lookup_args'] = $args;
	$found = array();
	if ( isset( $args['meta_key'] ) ) {
		foreach ( $GLOBALS['tec_events'] as $id => $event ) {
			if ( (string) ( $GLOBALS['tec_post_meta'][ $id ]['ld3_package_id'] ?? '' ) === (string) ( $args['meta_value'] ?? '' ) ) { $found[] = $id; }
		}
	} elseif ( isset( $args['post_type'] ) ) {
		foreach ( $GLOBALS['tec_related_posts'] as $id => $post ) {
			if ( $post->post_type !== $args['post_type'] ) { continue; }
			if ( ! empty( $args['s'] ) && stripos( (string) ( $post->post_title ?? '' ), (string) $args['s'] ) === false ) { continue; }
			$found[] = $id;
		}
	}
	return array_slice( $found, 0, (int) ( $args['posts_per_page'] ?? 3 ) );
}
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['tec_post_meta'][ (int) $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['tec_post_meta'][ (int) $id ][ $key ] = $value; return true; }
function get_the_title( $post ) { return $post->title ?? ''; }
function get_permalink( $post ) { return 'https://events.example.test/event/' . $post->ID . '/'; }
function get_post_thumbnail_id( $id ) { return (int) ( $GLOBALS['tec_events'][ (int) $id ]->image_id ?? 0 ); }
function tribe_get_cost( $id ) { return (string) ( $GLOBALS['tec_events'][ (int) $id ]->cost ?? '' ); }
function tribe_event_is_featured( $id ) { return (bool) ( $GLOBALS['tec_events'][ (int) $id ]->featured ?? false ); }
function tribe_get_event_website_url( $id ) { return (string) ( $GLOBALS['tec_events'][ (int) $id ]->event_url ?? '' ); }
function tribe_get_event_meta( $id, $key, $single = true ) { return '_EventCurrencySymbol' === $key ? ( $GLOBALS['tec_events'][ (int) $id ]->currency_symbol ?? '' ) : ( '_EventCost' === $key ? ( $GLOBALS['tec_events'][ (int) $id ]->cost ?? '' ) : '' ); }
function tribe_get_venue_id( $id ) { return (int) ( $GLOBALS['tec_events'][ (int) $id ]->venue_id ?? 0 ); }
function tribe_get_organizer_ids( $id ) { return (array) ( $GLOBALS['tec_events'][ (int) $id ]->organizer_ids ?? array() ); }
function get_the_terms( $id, $taxonomy ) {
	$ids = $GLOBALS['tec_event_categories'][ (int) $id ] ?? array();
	return array_values( array_filter( $GLOBALS['tec_terms'], function ( $term ) use ( $ids ) { return in_array( (int) $term->term_id, $ids, true ); } ) );
}
function tribe_get_start_date( $id, $display = false, $format = 'Y-m-d H:i:s' ) { return $GLOBALS['tec_events'][ (int) $id ]->start ?? ''; }
function tribe_get_end_date( $id, $display = false, $format = 'Y-m-d H:i:s' ) { return $GLOBALS['tec_events'][ (int) $id ]->end ?? ''; }
function tribe_event_is_all_day( $id ) { return (bool) ( $GLOBALS['tec_events'][ (int) $id ]->all_day ?? false ); }
function rest_ensure_response( $value ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }

class LD3_Test_Request {
	private $params;
	private $body;
	public function __construct( $params = array(), $body = null ) { $this->params = $params; $this->body = $body; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
	public function get_json_params() { return $this->body; }
}

$GLOBALS['tec_active'] = true;
$GLOBALS['tec_events'] = array();
$GLOBALS['tec_timezones'] = array();
$GLOBALS['tec_post_meta'] = array();
$GLOBALS['tec_related_posts'] = array(
	201 => (object) array( 'ID' => 201, 'post_type' => 'tribe_venue', 'post_title' => 'Festplatz' ),
	301 => (object) array( 'ID' => 301, 'post_type' => 'tribe_organizer', 'post_title' => 'Verein' ),
	700 => (object) array( 'ID' => 700, 'post_type' => 'attachment' ),
);
$GLOBALS['tec_related_args'] = array();
$GLOBALS['tec_terms'] = array( (object) array( 'term_id' => 400, 'name' => 'Kultur' ) );
$GLOBALS['tec_editable_ids'] = array( 201, 301, 700 );
$GLOBALS['tec_test_caps'] = array();
$GLOBALS['tec_next_id'] = 500;
$GLOBALS['tec_registered_meta'] = array();
$GLOBALS['tec_registered_routes'] = array();
$GLOBALS['tec_assigned_terms'] = array();
$GLOBALS['tec_event_categories'] = array();

require __DIR__ . '/../includes/class-ld3-events-calendar-api.php';

$tests = 0;
$failures = array();
function event_expect( $name, $expected, $actual ) {
	global $tests, $failures;
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
		echo "FAIL {$name}\n";
	} else { echo "PASS {$name}\n"; }
}

$api = new LD3_Events_Calendar_API();
$api->register_integration_hooks();
$api->register_delivery_meta();
$api->register_rest_routes();
event_expect( 'the TEC routes expose discovery, package lookup, create and read/update operations', 4, count( $GLOBALS['tec_registered_routes'] ) );
event_expect( 'the plugin registers only LD3 correlation and timezone metadata', array( 'ld3_package_id', 'ld3_version_id', 'ld3_timezone' ), array_column( $GLOBALS['tec_registered_meta'], 1 ) );

$capabilities = $api->rest_capabilities();
event_expect( 'capabilities explicitly identify The Events Calendar', 'the-events-calendar', $capabilities['plugin'] );
event_expect( 'capabilities expose the active TEC version', '6.12.0', $capabilities['version'] );
event_expect( 'capabilities advertise event creation and read-back', true, $capabilities['features']['create'] && $capabilities['features']['read_back'] );
event_expect( 'capabilities expose the calendar timezone-aware event API', true, $capabilities['features']['timezone'] );
event_expect( 'capabilities expose venue, organizer, category and media permissions separately', array( true, true, true, false ), array( $capabilities['can']['venue_create'], $capabilities['can']['organizer_create'], $capabilities['can']['assign_categories'], $capabilities['can']['upload_media'] ) );

$body = array(
	'package_id' => 'pkg_1234567890', 'version_id' => 'ver_1234567890',
	'title' => 'Steigerwald Fest', 'description' => '<p>Ein schönes Fest</p><script>bad()</script>', 'excerpt' => 'Sommerfest',
	'status' => 'draft', 'start_date' => '2027-06-18 17:30:00', 'end_date' => '2027-06-18 22:00:00',
	'timezone' => 'Europe/Berlin', 'url' => 'https://events.example.test/tickets', 'cost' => 12.5,
	'currency_symbol' => '€', 'featured' => true, 'image_id' => 700, 'venue_id' => 201,
	'organizer_id' => 301, 'category_ids' => array( 400 ),
);
$created = $api->rest_create_event( new LD3_Test_Request( array(), $body ) );
event_expect( 'event creation returns a confirmed event', true, ! is_wp_error( $created ) && ! empty( $created['created'] ) );
$event_id = $created['event']['id'] ?? 0;
$GLOBALS['tec_editable_ids'][] = $event_id;
event_expect( 'the event uses TEC event post type', 'tribe_events', $created['event']['type'] ?? null );
event_expect( 'the event read-back preserves its start and end', array( '2027-06-18 17:30:00', '2027-06-18 22:00:00' ), array( $created['event']['start_date'], $created['event']['end_date'] ) );
event_expect( 'the event timezone is confirmed through TEC timezone API', 'Europe/Berlin', $created['event']['timezone'] );
event_expect( 'read-back confirms the external event URL, cost, currency and featured flag', array( 'https://events.example.test/tickets', 12.5, '€', true ), array( $created['event']['event_url'], $created['event']['cost'], $created['event']['currency_symbol'], $created['event']['featured'] ) );
event_expect( 'read-back confirms the featured image, venue and organizer IDs', array( 700, array( 'id' => 201, 'name' => 'Festplatz' ), array( array( 'id' => 301, 'name' => 'Verein' ) ) ), array( $created['event']['image_id'], $created['event']['venue'], $created['event']['organizers'] ) );
event_expect( 'read-back confirms the actual assigned calendar category names', array( 'Kultur' ), $created['event']['categories'] );
event_expect( 'HTML is sanitized before it reaches TEC', false, strpos( $GLOBALS['tec_create_args']['description'], '<script>' ) !== false );
event_expect( 'the official TEC ORM receives named venue, organizer and image references', array( 201, 301, 700 ), array( $GLOBALS['tec_create_args']['venue'], $GLOBALS['tec_create_args']['organizer'], $GLOBALS['tec_create_args']['image'] ) );
event_expect( 'event categories are assigned only through the dedicated TEC taxonomy', array( $event_id, array( 400 ), 'tribe_events_cat', false ), $GLOBALS['tec_assigned_terms'][0] ?? null );
event_expect( 'site timezone is discoverable for articles without a source timezone', 'Europe/Berlin', $capabilities['site_timezone'] );
event_expect( 'the LD3 package/version IDs are stored as correlation metadata', array( 'pkg_1234567890', 'ver_1234567890' ), array( get_post_meta( $event_id, 'ld3_package_id' ), get_post_meta( $event_id, 'ld3_version_id' ) ) );

$retry = $api->rest_create_event( new LD3_Test_Request( array(), $body ) );
event_expect( 'retries resume the matching event instead of creating duplicates', true, ! is_wp_error( $retry ) && ! empty( $retry['resumed'] ) );
event_expect( 'idempotent retries leave the event count unchanged', 1, count( $GLOBALS['tec_events'] ) );

$updated_body = $body;
$updated_body['version_id'] = 'ver_2234567890';
$updated_body['title'] = 'Steigerwald Fest – aktualisiert';
$updated_body['start_date'] = '2027-06-18 18:00:00';
$updated = $api->rest_create_event( new LD3_Test_Request( array(), $updated_body ) );
event_expect( 'an owned event updates in place through the TEC event API', true, ! is_wp_error( $updated ) && ! empty( $updated['updated'] ) );
event_expect( 'the event update advances the LD3 version marker only after success', 'ver_2234567890', get_post_meta( $event_id, 'ld3_version_id' ) );
event_expect( 'the event update uses the official TEC update endpoint contract', 'Steigerwald Fest – aktualisiert', $GLOBALS['tec_update_args']['post_title'] ?? null );

$wrong_owner = $updated_body;
$wrong_owner['package_id'] = 'pkg_different';
$conflict = $api->rest_update_event( new LD3_Test_Request( array( 'event_id' => $event_id ), $wrong_owner ) );
event_expect( 'events belonging to another LD3 package cannot be overwritten', 'ld3_event_ownership_conflict', is_wp_error( $conflict ) ? $conflict->get_error_code() : null );

$invalid_dates = $body;
$invalid_dates['package_id'] = 'pkg_invalid_date';
$invalid_dates['start_date'] = '2027-06-18 22:00:00';
$invalid_dates['end_date'] = '2027-06-18 17:30:00';
$bad_range = $api->rest_create_event( new LD3_Test_Request( array(), $invalid_dates ) );
event_expect( 'events ending before they start are refused', 'ld3_event_date_range_invalid', is_wp_error( $bad_range ) ? $bad_range->get_error_code() : null );

$invalid_tz = $body;
$invalid_tz['package_id'] = 'pkg_invalid_timezone';
$invalid_tz['timezone'] = 'Mars/Olympus';
$bad_timezone = $api->rest_create_event( new LD3_Test_Request( array(), $invalid_tz ) );
event_expect( 'unknown IANA timezones are refused', 'ld3_event_timezone_invalid', is_wp_error( $bad_timezone ) ? $bad_timezone->get_error_code() : null );

$all_day = array(
	'package_id' => 'pkg_all_day_123', 'version_id' => 'ver_all_day_123', 'title' => 'Ganztagsveranstaltung',
	'all_day' => true, 'start_date' => '2027-07-01', 'timezone' => 'Europe/Berlin', 'status' => 'draft',
);
$all_day_result = $api->rest_create_event( new LD3_Test_Request( array(), $all_day ) );
event_expect( 'all-day events accept date-only input', true, ! is_wp_error( $all_day_result ) && $all_day_result['event']['all_day'] );
event_expect( 'all-day events default to the following calendar day as their end date', '2027-07-02 00:00:00', $all_day_result['event']['end_date'] );

$with_related = array(
	'package_id' => 'pkg_related_123', 'version_id' => 'ver_related_123', 'title' => 'Open-Air-Konzert',
	'start_date' => '2027-08-03 18:00:00', 'end_date' => '2027-08-03 21:00:00',
	'timezone' => 'Europe/Berlin', 'status' => 'draft',
	'venue' => array( 'name' => 'Neuer Festplatz', 'address' => 'Hauptstraße 1', 'city' => 'Schlüsselfeld' ),
	'organizer' => array( 'name' => 'Neuer Kulturverein', 'email' => 'info@example.test', 'url' => 'https://example.test' ),
	'category_names' => array( 'Kultur' ),
);
$related_result = $api->rest_create_event( new LD3_Test_Request( array(), $with_related ) );
event_expect( 'new venues and organizers are created through their public TEC ORM', true, ! is_wp_error( $related_result ) && isset( $GLOBALS['tec_related_args']['tribe_venue'], $GLOBALS['tec_related_args']['tribe_organizer'] ) );
event_expect( 'existing category names are resolved to their existing TEC term IDs', array( $related_result['event']['id'], array( 400 ), 'tribe_events_cat', false ), end( $GLOBALS['tec_assigned_terms'] ) );
event_expect( 'new venue fields are passed through TEC ORM rather than arbitrary post meta', array( 'Neuer Festplatz', 'Hauptstraße 1', 'Schlüsselfeld' ), array( $GLOBALS['tec_related_args']['tribe_venue']['venue'], $GLOBALS['tec_related_args']['tribe_venue']['address'], $GLOBALS['tec_related_args']['tribe_venue']['city'] ) );
event_expect( 'the organizer website is mapped to the TEC ORM website field', 'https://example.test', $GLOBALS['tec_related_args']['tribe_organizer']['website'] ?? null );

$publish_only_body = array(
	'package_id' => 'pkg_publish_restricted', 'version_id' => 'ver_publish_restricted',
	'title' => 'Nicht veröffentlichbares Event', 'status' => 'publish',
	'start_date' => '2027-09-10 18:00:00', 'end_date' => '2027-09-10 20:00:00', 'timezone' => 'Europe/Berlin',
);
$GLOBALS['tec_test_caps']['publish_tribe_events'] = false;
$publish_denied = $api->rest_create_event( new LD3_Test_Request( array(), $publish_only_body ) );
event_expect( 'the companion API refuses direct publish without the TEC publish capability', 'ld3_event_publish_forbidden', is_wp_error( $publish_denied ) ? $publish_denied->get_error_code() : null );
$GLOBALS['tec_test_caps']['publish_tribe_events'] = true;

$related_denied_body = array(
	'package_id' => 'pkg_related_denied', 'version_id' => 'ver_related_denied', 'title' => 'Kein Venue Recht',
	'start_date' => '2027-10-10 18:00:00', 'end_date' => '2027-10-10 20:00:00', 'timezone' => 'Europe/Berlin',
	'venue' => array( 'name' => 'Nicht anlegbarer Ort' ),
);
$GLOBALS['tec_test_caps']['edit_tribe_venues'] = false;
$related_denied = $api->rest_create_event( new LD3_Test_Request( array(), $related_denied_body ) );
event_expect( 'the companion API refuses Venue ORM creation without the venue create capability', 'ld3_event_related_create_forbidden', is_wp_error( $related_denied ) ? $related_denied->get_error_code() : null );
$GLOBALS['tec_test_caps']['edit_tribe_venues'] = true;

$private_image_body = $body;
$private_image_body['package_id'] = 'pkg_private_image';
$private_image_body['image_id'] = 700;
$GLOBALS['tec_editable_ids'] = array();
$private_image = $api->rest_create_event( new LD3_Test_Request( array(), $private_image_body ) );
event_expect( 'the companion API refuses featured images the connected user cannot edit', 'ld3_event_image_invalid', is_wp_error( $private_image ) ? $private_image->get_error_code() : null );
$GLOBALS['tec_editable_ids'] = array( $event_id );

$GLOBALS['tec_active'] = false;
event_expect( 'the capability route remains readable to editors when TEC is absent', true, $api->rest_capabilities_permission() );
$unavailable = $api->rest_capabilities();
event_expect( 'a missing or inactive TEC plugin fails closed with a stable discovery error', 'ld3_events_calendar_unavailable', is_wp_error( $unavailable ) ? $unavailable->get_error_code() : null );

if ( ! empty( $failures ) ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$tests} The Events Calendar tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$tests} The Events Calendar integration tests passed.\n";
