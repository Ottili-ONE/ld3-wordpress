<?php
/**
 * The Events Calendar publishing API for LD3.
 *
 * Uses The Events Calendar's public ORM for event creation and Tribe__Events__API for event updates, plus
 * WordPress post metadata only for LD3's correlation identifiers. No TEC private
 * metadata is written directly by this integration.
 *
 * @package ld3-connector
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LD3_Events_Calendar_API {

	const REST_NAMESPACE = 'ld3/v1';
	const POST_TYPE = 'tribe_events';
	const PACKAGE_META = 'ld3_package_id';
	const VERSION_META = 'ld3_version_id';
	const TIMEZONE_META = 'ld3_timezone';

	public function register_integration_hooks() {
		add_action( 'init', array( $this, 'register_delivery_meta' ), 100 );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	public function register_delivery_meta() {
		if ( ! $this->available() || ! function_exists( 'register_post_meta' ) ) {
			return;
		}
		foreach ( array( self::PACKAGE_META, self::VERSION_META, self::TIMEZONE_META ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => function ( $allowed, $meta_key, $post_id ) {
						return $post_id ? current_user_can( 'edit_post', (int) $post_id ) : current_user_can( $this->create_capability() );
					},
				)
			);
		}
	}

	public function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/events-calendar/capabilities',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_capabilities' ),
				'permission_callback' => array( $this, 'rest_capabilities_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/events-calendar/publications/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_publication_lookup' ),
				'permission_callback' => array( $this, 'rest_create_permission' ),
				'args'                => array(
					'package_id' => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'version_id' => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/events-calendar/events',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_create_event' ),
				'permission_callback' => array( $this, 'rest_create_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/events-calendar/events/(?P<event_id>\\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_read_event' ),
					'permission_callback' => array( $this, 'rest_event_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_update_event' ),
					'permission_callback' => array( $this, 'rest_event_permission' ),
				),
			)
		);
	}

	private function available() {
		return function_exists( 'tribe_events' )
			&& class_exists( 'Tribe__Events__API' )
			&& class_exists( 'Tribe__Events__Main' )
			&& post_type_exists( self::POST_TYPE );
	}

	private function create_capability() {
		$type = get_post_type_object( self::POST_TYPE );
		return $type && isset( $type->cap->create_posts ) ? $type->cap->create_posts : 'edit_posts';
	}

	private function publish_capability() {
		$type = get_post_type_object( self::POST_TYPE );
		return $type && isset( $type->cap->publish_posts ) ? $type->cap->publish_posts : 'publish_posts';
	}

	private function related_create_capability( $post_type ) {
		$type = get_post_type_object( $post_type );
		return $type && isset( $type->cap->create_posts ) ? $type->cap->create_posts : 'edit_posts';
	}

	private function plugin_error() {
		return new WP_Error(
			'ld3_events_calendar_unavailable',
			__( 'The Events Calendar is not installed and active or its event API is unavailable.', 'ld3-connector' ),
			array( 'status' => 409 )
		);
	}

	public function rest_capabilities_permission() {
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || ( $this->available() && current_user_can( $this->create_capability() ) );
	}

	public function rest_create_permission() {
		return $this->available() && current_user_can( $this->create_capability() );
	}

	public function rest_event_permission( $request ) {
		if ( ! $this->available() ) {
			return false;
		}
		$event_id = absint( $request->get_param( 'event_id' ) );
		$event = $event_id ? get_post( $event_id ) : null;
		return $event && self::POST_TYPE === $event->post_type && current_user_can( 'edit_post', $event_id );
	}

	public function rest_capabilities() {
		if ( ! $this->available() ) {
			return $this->plugin_error();
		}
		$type = get_post_type_object( self::POST_TYPE );
		$cap = $type && isset( $type->cap ) ? $type->cap : (object) array();
		$can = function ( $name, $fallback ) use ( $cap ) {
			return current_user_can( isset( $cap->$name ) ? $cap->$name : $fallback );
		};
		$version = null;
		if ( defined( 'Tribe__Events__Main::VERSION' ) ) {
			$version = constant( 'Tribe__Events__Main::VERSION' );
		}
		return rest_ensure_response(
			array(
				'available'  => true,
				'plugin'     => 'the-events-calendar',
				'version'    => is_string( $version ) ? $version : null,
				'namespace'  => 'tribe/events/v1',
				'post_type'  => self::POST_TYPE,
				'site_timezone' => wp_timezone_string(),
				'can'        => array(
					'create'             => $can( 'create_posts', 'edit_posts' ),
					'edit'               => $can( 'edit_posts', 'edit_posts' ),
					'publish'            => $can( 'publish_posts', 'publish_posts' ),
					'venue_create'       => current_user_can( $this->related_create_capability( 'tribe_venue' ) ),
					'organizer_create'   => current_user_can( $this->related_create_capability( 'tribe_organizer' ) ),
					'assign_categories'  => taxonomy_exists( 'tribe_events_cat' ) && current_user_can( 'assign_tribe_events_cat' ),
					'upload_media'       => current_user_can( 'upload_files' ),
				),
				'features'   => array(
					'events'        => true,
					'create'        => true,
					'update'        => true,
					'read_back'     => true,
					'lookup'        => true,
					'all_day'       => true,
					'timezone'      => class_exists( 'Tribe__Events__Timezones' ) && method_exists( 'Tribe__Events__Timezones', 'get_event_timezone_string' ),
					'venue'         => true,
					'organizer'     => true,
					'venue_create'  => function_exists( 'tribe_venues' ),
					'organizer_create' => function_exists( 'tribe_organizers' ),
					'cost'          => true,
					'external_url'  => true,
					'featured_media'=> true,
					'categories'    => taxonomy_exists( 'tribe_events_cat' ),
					'idempotency'   => true,
				),
			)
		);
	}

	public function rest_publication_lookup( $request ) {
		if ( ! $this->available() ) {
			return $this->plugin_error();
		}
		$package_id = sanitize_text_field( (string) $request->get_param( 'package_id' ) );
		$version_id = sanitize_text_field( (string) $request->get_param( 'version_id' ) );
		if ( ! $this->valid_identifier( $package_id ) || ! $this->valid_identifier( $version_id ) ) {
			return new WP_Error( 'ld3_event_correlation_invalid', __( 'Package and version IDs must be valid LD3 identifiers.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$ids = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'         => 3,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'meta_key'               => self::PACKAGE_META,
				'meta_value'             => $package_id,
			)
		);
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		if ( count( $ids ) > 1 ) {
			return new WP_Error( 'ld3_event_publication_duplicate', __( 'Multiple events claim this LD3 package. Reconciliation is required before retrying.', 'ld3-connector' ), array( 'status' => 409, 'event_ids' => $ids ) );
		}
		if ( empty( $ids ) ) {
			return rest_ensure_response( array( 'found' => false, 'package_id' => $package_id, 'version_id' => $version_id ) );
		}
		if ( ! current_user_can( 'edit_post', $ids[0] ) ) {
			return new WP_Error( 'ld3_event_forbidden', __( 'An event already exists for this LD3 package, but the connected user cannot edit it.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$summary = $this->event_summary( $ids[0] );
		return rest_ensure_response(
			array(
				'found'      => true,
				'package_id' => $package_id,
				'version_id' => $summary['version_id'],
				'event'      => $summary,
			)
		);
	}

	public function rest_create_event( $request ) {
		if ( ! $this->available() ) {
			return $this->plugin_error();
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'ld3_event_payload_invalid', __( 'The event payload must be a JSON object.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$package_id = sanitize_text_field( (string) ( $body['package_id'] ?? '' ) );
		$version_id = sanitize_text_field( (string) ( $body['version_id'] ?? '' ) );
		if ( ! $this->valid_identifier( $package_id ) || ! $this->valid_identifier( $version_id ) ) {
			return new WP_Error( 'ld3_event_correlation_invalid', __( 'Package and version IDs must be valid LD3 identifiers.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$existing = $this->rest_publication_lookup( new LD3_Events_Calendar_Request( $package_id, $version_id ) );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( ! empty( $existing['found'] ) ) {
			if ( (string) ( $existing['version_id'] ?? '' ) === $version_id ) {
				return rest_ensure_response( array( 'created' => false, 'resumed' => true, 'event' => $existing['event'] ) );
			}
			$updated = $this->rest_update_event( new LD3_Events_Calendar_Update_Request( $existing['event']['id'], $body ) );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
			$updated['created'] = false;
			$updated['updated'] = true;
			return rest_ensure_response( $updated );
		}
		$args = $this->event_args( $body );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		if ( 'publish' === $args['tec']['post_status'] && ! current_user_can( $this->publish_capability() ) ) {
			return new WP_Error( 'ld3_event_publish_forbidden', __( 'The connected user may create Events Calendar events but cannot publish them.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$created = tribe_events()->set_args( $args['orm'] )->create();
		if ( is_wp_error( $created ) ) {
			return new WP_Error( 'ld3_event_create_failed', $created->get_error_message(), array( 'status' => 422 ) );
		}
		$id = is_object( $created ) && isset( $created->ID ) ? absint( $created->ID ) : absint( $created );
		if ( ! $id ) {
			return new WP_Error( 'ld3_event_create_failed', __( 'The Events Calendar did not return an event ID.', 'ld3-connector' ), array( 'status' => 502 ) );
		}
		update_post_meta( $id, self::PACKAGE_META, $package_id );
		update_post_meta( $id, self::TIMEZONE_META, $args['timezone'] );
		if ( ! $this->event_timezone_matches( $id, $args['timezone'] ) ) {
			return new WP_Error( 'ld3_event_timezone_unconfirmed', __( 'The event was created, but The Events Calendar did not confirm the requested timezone. Read back the event before retrying.', 'ld3-connector' ), array( 'status' => 500, 'event_id' => $id ) );
		}
		if ( ! empty( $args['category_ids'] ) ) {
			$assigned = wp_set_object_terms( $id, $args['category_ids'], 'tribe_events_cat', false );
			if ( is_wp_error( $assigned ) ) {
				return new WP_Error( 'ld3_event_taxonomy_failed', __( 'The event was created, but its event categories could not be assigned. Read back the event before retrying.', 'ld3-connector' ), array( 'status' => 500, 'event_id' => $id ) );
			}
		}
		update_post_meta( $id, self::VERSION_META, $version_id );
		return rest_ensure_response( array( 'created' => true, 'event' => $this->event_summary( $id ) ) );
	}

	public function rest_update_event( $request ) {
		if ( ! $this->available() ) {
			return $this->plugin_error();
		}
		$event_id = absint( $request->get_param( 'event_id' ) );
		$event = $event_id ? get_post( $event_id ) : null;
		if ( ! $event || self::POST_TYPE !== $event->post_type || ! current_user_can( 'edit_post', $event_id ) ) {
			return new WP_Error( 'ld3_event_forbidden', __( 'The connected user cannot edit this event.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'ld3_event_payload_invalid', __( 'The event payload must be a JSON object.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$package_id = sanitize_text_field( (string) ( $body['package_id'] ?? '' ) );
		$version_id = sanitize_text_field( (string) ( $body['version_id'] ?? '' ) );
		if ( ! $this->valid_identifier( $package_id ) || ! $this->valid_identifier( $version_id ) ) {
			return new WP_Error( 'ld3_event_correlation_invalid', __( 'Package and version IDs must be valid LD3 identifiers.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( (string) get_post_meta( $event_id, self::PACKAGE_META, true ) !== $package_id ) {
			return new WP_Error( 'ld3_event_ownership_conflict', __( 'This event is not owned by the supplied LD3 package ID.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$args = $this->event_args( $body );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		if ( 'publish' === $args['tec']['post_status'] && ! current_user_can( $this->publish_capability() ) ) {
			return new WP_Error( 'ld3_event_publish_forbidden', __( 'The connected user may edit Events Calendar events but cannot publish them.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$updated = Tribe__Events__API::updateEvent( $event_id, $args['tec'] );
		if ( is_wp_error( $updated ) || ! $updated ) {
			$message = is_wp_error( $updated ) ? $updated->get_error_message() : __( 'The Events Calendar did not confirm the update.', 'ld3-connector' );
			return new WP_Error( 'ld3_event_update_failed', $message, array( 'status' => 422 ) );
		}
		if ( ! $this->apply_event_timezone( $event_id, $args['timezone'] ) ) {
			return new WP_Error( 'ld3_event_timezone_update_failed', __( 'The event was updated, but The Events Calendar did not confirm its timezone. Read back the event before retrying.', 'ld3-connector' ), array( 'status' => 500, 'event_id' => $event_id ) );
		}
		if ( ! empty( $args['category_ids'] ) ) {
			$assigned = wp_set_object_terms( $event_id, $args['category_ids'], 'tribe_events_cat', false );
			if ( is_wp_error( $assigned ) ) {
				return new WP_Error( 'ld3_event_taxonomy_failed', __( 'The event was updated, but its event categories could not be assigned. Read back the event before retrying.', 'ld3-connector' ), array( 'status' => 500, 'event_id' => $event_id ) );
			}
		}
		update_post_meta( $event_id, self::VERSION_META, $version_id );
		update_post_meta( $event_id, self::TIMEZONE_META, $args['timezone'] );
		return rest_ensure_response( array( 'updated' => true, 'event' => $this->event_summary( $event_id ) ) );
	}

	public function rest_read_event( $request ) {
		if ( ! $this->available() ) {
			return $this->plugin_error();
		}
		$event_id = absint( $request->get_param( 'event_id' ) );
		$event = $event_id ? get_post( $event_id ) : null;
		if ( ! $event || self::POST_TYPE !== $event->post_type || ! current_user_can( 'edit_post', $event_id ) ) {
			return new WP_Error( 'ld3_event_not_found', __( 'The event could not be read by the connected user.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'event' => $this->event_summary( $event_id ) ) );
	}

	private function event_args( $body ) {
		$title = sanitize_text_field( (string) ( $body['title'] ?? '' ) );
		if ( '' === $title ) {
			return new WP_Error( 'ld3_event_title_required', __( 'An event needs a title.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$status = sanitize_key( (string) ( $body['status'] ?? 'draft' ) );
		if ( ! in_array( $status, array( 'draft', 'pending', 'publish' ), true ) ) {
			return new WP_Error( 'ld3_event_status_invalid', __( 'Event status must be draft, pending or publish.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$timezone = sanitize_text_field( (string) ( $body['timezone'] ?? wp_timezone_string() ) );
		try {
			$zone = new DateTimeZone( $timezone );
		} catch ( Exception $error ) {
			return new WP_Error( 'ld3_event_timezone_invalid', __( 'The event timezone must be a valid IANA timezone.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$all_day = ! empty( $body['all_day'] );
		$start = $this->event_date( $body['start_date'] ?? null, $zone, $all_day );
		$end = $this->event_date( $body['end_date'] ?? null, $zone, $all_day );
		if ( ! $all_day && ( ! $start || ! $end ) ) {
			return new WP_Error( 'ld3_event_dates_required', __( 'Timed events require valid start_date and end_date values.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( $all_day && ! $start ) {
			return new WP_Error( 'ld3_event_dates_required', __( 'All-day events require a valid start_date.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( $start && $end && $end <= $start ) {
			return new WP_Error( 'ld3_event_date_range_invalid', __( 'The event end must be later than its start.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( $all_day && ! $end ) {
			$end = $start->modify( '+1 day' );
		}
		$description = wp_kses_post( (string) ( $body['description'] ?? '' ) );
		$excerpt = sanitize_textarea_field( (string) ( $body['excerpt'] ?? '' ) );
		$start_value = $start ? $start->format( 'Y-m-d H:i:s' ) : null;
		$end_value = $end ? $end->format( 'Y-m-d H:i:s' ) : null;
		$tec_args = array(
			'post_title'     => $title,
			'post_content'   => $description,
			'post_excerpt'   => $excerpt,
			'post_status'    => $status,
			'EventAllDay'    => $all_day,
			'EventStartDate' => $start_value,
			'EventEndDate'   => $end_value,
		);
		$orm_args = array(
			'title'       => $title,
			'description' => $description,
			'excerpt'     => $excerpt,
			'status'      => $status,
			'all_day'     => $all_day,
			'timezone'    => $timezone,
		);
		if ( null !== $start_value ) {
			$orm_args['start_date'] = $start_value;
		}
		if ( null !== $end_value ) {
			$orm_args['end_date'] = $end_value;
		}
		if ( isset( $body['slug'] ) && '' !== (string) $body['slug'] ) {
			$tec_args['post_name'] = sanitize_title( (string) $body['slug'] );
			$orm_args['slug'] = $tec_args['post_name'];
		}
		if ( isset( $body['url'] ) && '' !== (string) $body['url'] ) {
			$url = esc_url_raw( (string) $body['url'], array( 'https' ) );
			if ( '' === $url ) {
				return new WP_Error( 'ld3_event_url_invalid', __( 'The event URL must be an HTTPS URL.', 'ld3-connector' ), array( 'status' => 400 ) );
			}
			$tec_args['EventURL'] = $url;
			$orm_args['url'] = $url;
		}
		if ( isset( $body['cost'] ) && '' !== $body['cost'] ) {
			if ( ! is_numeric( $body['cost'] ) || (float) $body['cost'] < 0 ) {
				return new WP_Error( 'ld3_event_cost_invalid', __( 'Event cost must be a non-negative number.', 'ld3-connector' ), array( 'status' => 400 ) );
			}
			$tec_args['EventCost'] = (string) (float) $body['cost'];
			$orm_args['cost'] = (float) $body['cost'];
		}
		if ( isset( $body['currency_symbol'] ) ) {
			$tec_args['EventCurrencySymbol'] = sanitize_text_field( (string) $body['currency_symbol'] );
			$orm_args['currency_symbol'] = $tec_args['EventCurrencySymbol'];
		}
		if ( isset( $body['featured'] ) ) {
			$tec_args['EventFeatured'] = (bool) $body['featured'];
			$orm_args['featured'] = (bool) $body['featured'];
		}
		if ( isset( $body['image_id'] ) ) {
			$image_id = absint( $body['image_id'] );
			$image = $image_id ? get_post( $image_id ) : null;
			if ( ! $image || 'attachment' !== $image->post_type || ! wp_attachment_is_image( $image_id ) || ! current_user_can( 'edit_post', $image_id ) ) {
				return new WP_Error( 'ld3_event_image_invalid', __( 'The featured image must reference an existing WordPress image attachment.', 'ld3-connector' ), array( 'status' => 400 ) );
			}
			$tec_args['FeaturedImage'] = $image_id;
			$orm_args['image'] = $image_id;
		}
		if ( isset( $body['venue'] ) && is_array( $body['venue'] ) ) {
			$venue_id = $this->resolve_related_entity( 'tribe_venue', $body['venue'], 'tribe_venues', array( 'venue', 'address', 'city', 'state', 'zip', 'country', 'url', 'phone' ) );
			if ( is_wp_error( $venue_id ) ) {
				return $venue_id;
			}
			$tec_args['Venue'] = array( 'VenueID' => $venue_id );
			$orm_args['venue'] = $venue_id;
		}
		if ( isset( $body['organizer'] ) && is_array( $body['organizer'] ) ) {
			$organizer_id = $this->resolve_related_entity( 'tribe_organizer', $body['organizer'], 'tribe_organizers', array( 'organizer', 'email', 'phone', 'url' ) );
			if ( is_wp_error( $organizer_id ) ) {
				return $organizer_id;
			}
			$tec_args['Organizer'] = array( 'OrganizerID' => $organizer_id );
			$orm_args['organizer'] = $organizer_id;
		}
		if ( isset( $body['venue_id'] ) ) {
			$venue_id = absint( $body['venue_id'] );
			$venue = $venue_id ? get_post( $venue_id ) : null;
			if ( ! $venue || 'tribe_venue' !== $venue->post_type || ! current_user_can( 'edit_post', $venue_id ) ) {
				return new WP_Error( 'ld3_event_venue_invalid', __( 'The venue ID must reference an existing Events Calendar venue.', 'ld3-connector' ), array( 'status' => 400 ) );
			}
			$tec_args['Venue'] = array( 'VenueID' => $venue_id );
			$orm_args['venue'] = $venue_id;
		}
		if ( isset( $body['organizer_id'] ) ) {
			$organizer_id = absint( $body['organizer_id'] );
			$organizer = $organizer_id ? get_post( $organizer_id ) : null;
			if ( ! $organizer || 'tribe_organizer' !== $organizer->post_type || ! current_user_can( 'edit_post', $organizer_id ) ) {
				return new WP_Error( 'ld3_event_organizer_invalid', __( 'The organizer ID must reference an existing Events Calendar organizer.', 'ld3-connector' ), array( 'status' => 400 ) );
			}
			$tec_args['Organizer'] = array( 'OrganizerID' => $organizer_id );
			$orm_args['organizer'] = $organizer_id;
		}
		$category_ids = array();
		$category_names = isset( $body['category_names'] ) && is_array( $body['category_names'] ) ? $body['category_names'] : array();
		if ( ! empty( $category_names ) ) {
			if ( ! taxonomy_exists( 'tribe_events_cat' ) || ! current_user_can( 'assign_tribe_events_cat' ) || ! function_exists( 'get_terms' ) ) {
				return new WP_Error( 'ld3_event_categories_forbidden', __( 'The connected user cannot resolve Events Calendar categories.', 'ld3-connector' ), array( 'status' => 403 ) );
			}
			foreach ( array_slice( $category_names, 0, 12 ) as $category_name ) {
				$wanted = sanitize_text_field( (string) $category_name );
				if ( '' === $wanted ) {
					continue;
				}
				$matches = get_terms( array( 'taxonomy' => 'tribe_events_cat', 'hide_empty' => false, 'search' => $wanted ) );
				if ( is_wp_error( $matches ) ) {
					return new WP_Error( 'ld3_event_category_lookup_failed', __( 'The Events Calendar categories could not be read.', 'ld3-connector' ), array( 'status' => 502 ) );
				}
				$exact = array_values( array_filter( (array) $matches, function ( $term ) use ( $wanted ) {
					return isset( $term->name ) && 0 === strcasecmp( (string) $term->name, $wanted );
				} ) );
				if ( 1 !== count( $exact ) ) {
					return new WP_Error( 1 < count( $exact ) ? 'ld3_event_category_ambiguous' : 'ld3_event_category_missing', sprintf( __( 'The Events Calendar category "%s" must exist exactly once before publishing.', 'ld3-connector' ), $wanted ), array( 'status' => 409 ) );
				}
				$category_ids[] = absint( $exact[0]->term_id ?? $exact[0]->id ?? 0 );
			}
		}
		$categories = isset( $body['category_ids'] ) && is_array( $body['category_ids'] ) ? $body['category_ids'] : array();
		if ( ! empty( $categories ) ) {
			if ( ! taxonomy_exists( 'tribe_events_cat' ) || ! current_user_can( 'assign_tribe_events_cat' ) ) {
				return new WP_Error( 'ld3_event_categories_forbidden', __( 'The connected user cannot assign Events Calendar categories.', 'ld3-connector' ), array( 'status' => 403 ) );
			}
			foreach ( $categories as $category_id ) {
				$category_id = absint( $category_id );
				if ( ! $category_id || ! term_exists( $category_id, 'tribe_events_cat' ) ) {
					return new WP_Error( 'ld3_event_category_invalid', __( 'Every event category must already exist in The Events Calendar.', 'ld3-connector' ), array( 'status' => 400 ) );
				}
				$category_ids[] = $category_id;
			}
		}
		$category_ids = array_values( array_unique( array_filter( array_map( 'absint', $category_ids ) ) ) );
		return array( 'tec' => $tec_args, 'orm' => $orm_args, 'timezone' => $timezone, 'category_ids' => $category_ids );
	}

	/**
	 * Resolve or create a Venue/Organizer through its public TEC ORM, reusing an exact name match.
	 * This makes retries safe after a related record was created but the event write did not finish.
	 */
	private function resolve_related_entity( $post_type, $input, $orm_function, $allowed_fields ) {
		$name_field = 'tribe_venue' === $post_type ? 'venue' : 'organizer';
		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'ld3_event_related_name_required', __( 'A venue or organizer needs a name.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$matches = get_posts( array(
			'post_type' => $post_type,
			'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => 10,
			'fields' => 'ids',
			's' => $name,
			'no_found_rows' => true,
		) );
		$exact = array_values( array_filter( array_map( 'absint', (array) $matches ), function ( $id ) use ( $name ) {
			$post = get_post( $id );
			return $post && 0 === strcasecmp( (string) $post->post_title, $name );
		} ) );
		if ( count( $exact ) > 1 ) {
			return new WP_Error( 'ld3_event_related_duplicate', __( 'Multiple Events Calendar venues or organizers have this exact name. Resolve the duplicates before publishing.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		if ( count( $exact ) === 1 ) {
			if ( ! current_user_can( 'edit_post', $exact[0] ) ) {
				return new WP_Error( 'ld3_event_related_forbidden', __( 'The connected user cannot use the matching venue or organizer.', 'ld3-connector' ), array( 'status' => 403 ) );
			}
			return $exact[0];
		}
		if ( ! current_user_can( $this->related_create_capability( $post_type ) ) ) {
			return new WP_Error( 'ld3_event_related_create_forbidden', __( 'The connected user cannot create the requested Events Calendar venue or organizer.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		if ( ! function_exists( $orm_function ) ) {
			return new WP_Error( 'ld3_event_related_creation_unavailable', __( 'The Events Calendar venue/organizer creation API is unavailable.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$orm_args = array( $name_field => $name );
		foreach ( $allowed_fields as $field ) {
			if ( isset( $input[ $field ] ) && '' !== (string) $input[ $field ] ) {
				$value = sanitize_text_field( (string) $input[ $field ] );
				if ( in_array( $field, array( 'url', 'website' ), true ) ) {
					$value = esc_url_raw( $value, array( 'https' ) );
					if ( '' === $value ) {
						return new WP_Error( 'ld3_event_related_url_invalid', __( 'Venue and organizer websites must use HTTPS.', 'ld3-connector' ), array( 'status' => 400 ) );
					}
				}
				$orm_key = ( 'tribe_organizer' === $post_type && 'url' === $field ) ? 'website' : $field;
				$orm_args[ $orm_key ] = $value;
			}
		}
		try {
			$created = call_user_func( $orm_function )->set_args( $orm_args )->create();
		} catch ( Throwable $error ) {
			return new WP_Error( 'ld3_event_related_create_failed', $error->getMessage(), array( 'status' => 422 ) );
		}
		if ( is_wp_error( $created ) ) {
			return new WP_Error( 'ld3_event_related_create_failed', $created->get_error_message(), array( 'status' => 422 ) );
		}
		$id = is_object( $created ) && isset( $created->ID ) ? absint( $created->ID ) : absint( $created );
		if ( ! $id || ! get_post( $id ) || get_post( $id )->post_type !== $post_type ) {
			return new WP_Error( 'ld3_event_related_create_failed', __( 'The Events Calendar did not return a valid venue or organizer ID.', 'ld3-connector' ), array( 'status' => 502 ) );
		}
		return $id;
	}

	private function event_date( $value, $timezone, $all_day ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( $all_day && preg_match( '/^\\d{4}-\\d{2}-\\d{2}$/', $value ) ) {
			$value .= ' 00:00:00';
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, $timezone );
		$errors = DateTimeImmutable::getLastErrors();
		if ( ! $date || ( false !== $errors && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
			return null;
		}
		return $date;
	}

	private function valid_identifier( $value ) {
		return is_string( $value ) && (bool) preg_match( '/^[A-Za-z0-9_.:-]{1,128}$/', $value );
	}

	private function apply_event_timezone( $event_id, $timezone ) {
		try {
			tribe_events()->where( 'id', absint( $event_id ) )->set( 'timezone', $timezone )->save();
		} catch ( Throwable $error ) {
			return false;
		}
		return $this->event_timezone_matches( $event_id, $timezone );
	}

	private function event_timezone_matches( $event_id, $timezone ) {
		return class_exists( 'Tribe__Events__Timezones' )
			&& method_exists( 'Tribe__Events__Timezones', 'get_event_timezone_string' )
			&& Tribe__Events__Timezones::get_event_timezone_string( absint( $event_id ) ) === $timezone;
	}

	private function event_summary( $event_id ) {
		$post = get_post( $event_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$start = function_exists( 'tribe_get_start_date' ) ? tribe_get_start_date( $event_id, false, 'Y-m-d H:i:s' ) : '';
		$end = function_exists( 'tribe_get_end_date' ) ? tribe_get_end_date( $event_id, false, 'Y-m-d H:i:s' ) : '';
		$all_day = function_exists( 'tribe_event_is_all_day' ) ? tribe_event_is_all_day( $event_id ) : false;
		$venue_id = function_exists( 'tribe_get_venue_id' ) ? absint( tribe_get_venue_id( $event_id ) ) : 0;
		$venue_post = $venue_id ? get_post( $venue_id ) : null;
		$organizer_ids = function_exists( 'tribe_get_organizer_ids' ) ? array_values( array_map( 'absint', tribe_get_organizer_ids( $event_id ) ) ) : array();
		$organizers = array();
		foreach ( $organizer_ids as $organizer_id ) {
			$organizer_post = get_post( $organizer_id );
			if ( $organizer_post && 'tribe_organizer' === $organizer_post->post_type ) {
				$organizers[] = array( 'id' => $organizer_id, 'name' => (string) $organizer_post->post_title );
			}
		}
		$event_terms = function_exists( 'get_the_terms' ) ? get_the_terms( $event_id, 'tribe_events_cat' ) : array();
		$category_names = is_array( $event_terms ) ? array_values( array_map( function ( $term ) { return (string) $term->name; }, $event_terms ) ) : array();
		return array(
			'id'         => (int) $post->ID,
			'type'       => self::POST_TYPE,
			'status'     => (string) $post->post_status,
			'title'      => get_the_title( $post ),
			'description'=> (string) $post->post_content,
			'slug'       => (string) $post->post_name,
			'url'        => get_permalink( $post ),
			'event_url'  => function_exists( 'tribe_get_event_website_url' ) ? (string) tribe_get_event_website_url( $event_id ) : '',
			'start_date' => $start,
			'end_date'   => $end,
			'all_day'    => (bool) $all_day,
			'timezone'   => class_exists( 'Tribe__Events__Timezones' ) && method_exists( 'Tribe__Events__Timezones', 'get_event_timezone_string' ) ? Tribe__Events__Timezones::get_event_timezone_string( $event_id ) : (string) get_post_meta( $event_id, self::TIMEZONE_META, true ),
			'package_id' => (string) get_post_meta( $event_id, self::PACKAGE_META, true ),
			'version_id' => (string) get_post_meta( $event_id, self::VERSION_META, true ),
			'cost'       => function_exists( 'tribe_get_event_meta' ) && is_numeric( tribe_get_event_meta( $event_id, '_EventCost', true ) ) ? (float) tribe_get_event_meta( $event_id, '_EventCost', true ) : null,
			'currency_symbol' => function_exists( 'tribe_get_event_meta' ) ? (string) tribe_get_event_meta( $event_id, '_EventCurrencySymbol', true ) : '',
			'featured'   => function_exists( 'tribe_event_is_featured' ) ? (bool) tribe_event_is_featured( $event_id ) : false,
			'image_id'   => (int) get_post_thumbnail_id( $event_id ),
			'venue'      => $venue_post && 'tribe_venue' === $venue_post->post_type ? array( 'id' => $venue_id, 'name' => (string) $venue_post->post_title ) : null,
			'organizers' => $organizers,
			'categories' => $category_names,
		);
	}
}

/**
 * Small request adapter for the idempotency lookup inside a REST callback.
 * Real WordPress uses WP_REST_Request; this object intentionally exposes only the
 * two read methods consumed by rest_publication_lookup().
 */
class LD3_Events_Calendar_Request {
	private $params;
	public function __construct( $package_id, $version_id ) {
		$this->params = array( 'package_id' => $package_id, 'version_id' => $version_id );
	}
	public function get_param( $key ) {
		return $this->params[ $key ] ?? null;
	}
}

/** Request adapter used when a new package version must update its existing event. */
class LD3_Events_Calendar_Update_Request {
	private $event_id;
	private $body;
	public function __construct( $event_id, $body ) {
		$this->event_id = absint( $event_id );
		$this->body = $body;
	}
	public function get_param( $key ) {
		return 'event_id' === $key ? $this->event_id : null;
	}
	public function get_json_params() {
		return $this->body;
	}
}
