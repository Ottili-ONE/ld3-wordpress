<?php
namespace Ottili\LD3\Connector\Bridge\Events;

use Ottili\LD3\Connector\Bridge\Bridge;
use Ottili\LD3\Connector\Support\Delivery_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Events from LD3 in The Events Calendar, through that plugin's own ORM.
 *
 * One LD3 package is one event: sending it again updates the event or answers with the one that is already there, and
 * never makes a second one. The routes and answers are LD3's contract, see docs/events-calendar.md.
 */
final class Events_Calendar extends Bridge {

	const TYPE     = 'tribe_events';
	const CATEGORY = 'tribe_events_cat';
	const PACKAGE  = Delivery_Meta::PACKAGE;
	const VERSION  = Delivery_Meta::VERSION;
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	public function id(): string {
		return 'events-calendar';
	}

	public function label(): string {
		return 'The Events Calendar';
	}

	public function kind(): string {
		return 'events';
	}

	public function description(): string {
		return __( 'LD3 creates and updates events with date, place, organizer, price and picture.', 'ld3-connector' );
	}

	public function is_active(): bool {
		return function_exists( 'tribe_events' ) && class_exists( 'Tribe__Events__Main' ) && post_type_exists( self::TYPE );
	}

	public function version(): string {
		return defined( 'Tribe__Events__Main::VERSION' ) ? (string) constant( 'Tribe__Events__Main::VERSION' ) : '';
	}

	public function actions(): array {
		$text = array( 'type' => 'string', 'required' => true );
		return array(
			'capabilities' => array(
				'label'      => __( 'What the connected user may do with events', 'ld3-connector' ),
				'permission' => array( $this, 'may_look' ),
				'callback'   => array( $this, 'capabilities' ),
			),
			'lookup'       => array(
				'label'      => __( 'Find the event of an LD3 article', 'ld3-connector' ),
				'args'       => array( 'package_id' => $text, 'version_id' => $text ),
				'permission' => array( $this, 'may_create' ),
				'callback'   => function ( array $args ) {
					return $this->lookup( $args['package_id'], $args['version_id'] );
				},
			),
			'save'         => array(
				'label'      => __( 'Create or update an event', 'ld3-connector' ),
				'writes'     => true,
				'args'       => array( 'event' => array( 'type' => 'object', 'required' => true ) ),
				'permission' => array( $this, 'may_create' ),
				'callback'   => function ( array $args ) {
					return $this->save( $args['event'] );
				},
			),
		);
	}

	public function register_routes(): void {
		$base   = '/events-calendar';
		$create = array( $this, 'may_create' );
		$edit   = function ( \WP_REST_Request $request ): bool {
			return $this->is_active() && self::TYPE === get_post_type( (int) $request['event_id'] ) && current_user_can( 'edit_post', (int) $request['event_id'] );
		};
		register_rest_route( 'ld3/v1', $base . '/capabilities', array( 'methods' => 'GET', 'callback' => array( $this, 'capabilities' ), 'permission_callback' => array( $this, 'may_look' ) ) );
		register_rest_route(
			'ld3/v1',
			$base . '/publications/lookup',
			array(
				'methods'             => 'GET',
				'permission_callback' => $create,
				'args'                => array( 'package_id' => array( 'type' => 'string', 'required' => true ), 'version_id' => array( 'type' => 'string', 'required' => true ) ),
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->lookup( (string) $request['package_id'], (string) $request['version_id'] );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			$base . '/events',
			array(
				'methods'             => 'POST',
				'permission_callback' => $create,
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->save( $request->get_json_params() );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			$base . '/events/(?P<event_id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $edit,
					'callback'            => function ( \WP_REST_Request $request ) {
						return array( 'event' => $this->summary( (int) $request['event_id'] ) );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $edit,
					'callback'            => function ( \WP_REST_Request $request ) {
						return $this->update( (int) $request['event_id'], $request->get_json_params() );
					},
				),
			)
		);
	}

	public function may_look(): bool {
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
	}

	public function may_create(): bool {
		return $this->is_active() && $this->can( self::TYPE, 'create_posts' );
	}

	/** @return array|\WP_Error */
	public function capabilities() {
		if ( ! $this->is_active() ) {
			return new \WP_Error( 'ld3_events_calendar_unavailable', __( 'The Events Calendar is not active on this website.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$categories = taxonomy_exists( self::CATEGORY );
		return array(
			'available'     => true,
			'plugin'        => 'the-events-calendar',
			'version'       => $this->version(),
			'namespace'     => 'tribe/events/v1',
			'post_type'     => self::TYPE,
			'site_timezone' => wp_timezone_string(),
			'can'           => array(
				'create'            => $this->can( self::TYPE, 'create_posts' ),
				'edit'              => $this->can( self::TYPE, 'edit_posts' ),
				'publish'           => $this->can( self::TYPE, 'publish_posts' ),
				'venue_create'      => $this->can( 'tribe_venue', 'create_posts' ),
				'organizer_create'  => $this->can( 'tribe_organizer', 'create_posts' ),
				'assign_categories' => $this->can_assign_categories(),
				'assign_tags'       => $this->can_assign_tags(),
				'upload_media'      => current_user_can( 'upload_files' ),
			),
			'features'      => array_fill_keys( array( 'events', 'create', 'update', 'read_back', 'lookup', 'all_day', 'timezone', 'venue', 'organizer', 'venue_create', 'organizer_create', 'cost', 'external_url', 'featured_media', 'idempotency' ), true ) + array( 'categories' => $categories, 'tags' => is_object_in_taxonomy( self::TYPE, 'post_tag' ) ),
		);
	}

	/** @return array|\WP_Error */
	public function lookup( string $package_id, string $version_id ) {
		if ( ! Delivery_Meta::is_identifier( $package_id ) || ! Delivery_Meta::is_identifier( $version_id ) ) {
			return $this->bad( 'ld3_event_correlation_invalid', __( 'The package and version numbers are invalid.', 'ld3-connector' ) );
		}
		$ids = get_posts(
			array(
				'post_type'        => self::TYPE,
				'post_status'      => self::STATUSES,
				'numberposts'      => 2,
				'fields'           => 'ids',
				'meta_key'         => self::PACKAGE, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'       => $package_id, // phpcs:ignore WordPress.DB.SlowDBQuery
				'suppress_filters' => true,
			)
		);
		if ( count( $ids ) > 1 ) {
			return new \WP_Error( 'ld3_event_publication_duplicate', __( 'More than one event belongs to this LD3 article. Please remove the extra one first.', 'ld3-connector' ), array( 'status' => 409, 'event_ids' => array_map( 'intval', $ids ) ) );
		}
		if ( array() === $ids ) {
			return array( 'found' => false, 'package_id' => $package_id, 'version_id' => $version_id );
		}
		if ( ! current_user_can( 'edit_post', $ids[0] ) ) {
			return new \WP_Error( 'ld3_event_forbidden', __( 'The event of this article exists, but the connected user may not edit it.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$event = $this->summary( (int) $ids[0] );
		return array( 'found' => true, 'package_id' => $package_id, 'version_id' => $event['version_id'], 'event' => $event );
	}

	/**
	 * Creates the event of a package, or brings the existing one up to date.
	 *
	 * @param mixed $body
	 * @return array|\WP_Error
	 */
	public function save( $body ) {
		if ( ! is_array( $body ) ) {
			return $this->bad( 'ld3_event_payload_invalid', __( 'The event must be a JSON object.', 'ld3-connector' ) );
		}
		$version_id = (string) ( $body['version_id'] ?? '' );
		$existing   = $this->lookup( (string) ( $body['package_id'] ?? '' ), $version_id );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( $existing['found'] ) {
			if ( $existing['version_id'] === $version_id ) {
				return array( 'created' => false, 'resumed' => true, 'event' => $existing['event'] );
			}
			$updated = $this->update( $existing['event']['id'], $body );
			return is_wp_error( $updated ) ? $updated : array( 'created' => false ) + $updated;
		}

		$fields = $this->fields( $body );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		try {
			$created = tribe_events()->set_args( $fields['orm'] )->create();
		} catch ( \Throwable $error ) {
			$created = null;
		}
		$id = is_object( $created ) && isset( $created->ID ) ? (int) $created->ID : 0;
		if ( $id < 1 ) {
			return new \WP_Error( 'ld3_event_create_failed', __( 'The Events Calendar did not create the event.', 'ld3-connector' ), array( 'status' => 422 ) );
		}
		// First of all: from here on a retry finds this event instead of making another one.
		update_post_meta( $id, self::PACKAGE, (string) $body['package_id'] );
		$finished = $this->finish( $id, $fields, $version_id );
		return is_wp_error( $finished ) ? $finished : array( 'created' => true, 'event' => $this->summary( $id ) );
	}

	/**
	 * @param mixed $body
	 * @return array|\WP_Error
	 */
	public function update( int $event_id, $body ) {
		if ( ! is_array( $body ) ) {
			return $this->bad( 'ld3_event_payload_invalid', __( 'The event must be a JSON object.', 'ld3-connector' ) );
		}
		$package_id = (string) ( $body['package_id'] ?? '' );
		$version_id = (string) ( $body['version_id'] ?? '' );
		if ( ! Delivery_Meta::is_identifier( $package_id ) || ! Delivery_Meta::is_identifier( $version_id ) ) {
			return $this->bad( 'ld3_event_correlation_invalid', __( 'The package and version numbers are invalid.', 'ld3-connector' ) );
		}
		if ( get_post_meta( $event_id, self::PACKAGE, true ) !== $package_id ) {
			return new \WP_Error( 'ld3_event_ownership_conflict', __( 'This event does not belong to this LD3 article.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$fields = $this->fields( $body );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		try {
			$saved = tribe_events()->where( 'id', $event_id )->where( 'post_status', self::STATUSES )->set_args( $fields['orm'] )->save();
		} catch ( \Throwable $error ) {
			$saved = array();
		}
		if ( true !== ( $saved[ $event_id ] ?? null ) ) {
			return new \WP_Error( 'ld3_event_update_failed', __( 'The Events Calendar did not save the event.', 'ld3-connector' ), array( 'status' => 422, 'event_id' => $event_id ) );
		}
		$finished = $this->finish( $event_id, $fields, $version_id );
		return is_wp_error( $finished ) ? $finished : array( 'updated' => true, 'event' => $this->summary( $event_id ) );
	}

	/**
	 * What the ORM does not do: categories, and the version number that marks the event as complete.
	 *
	 * @return true|\WP_Error
	 */
	private function finish( int $id, array $fields, string $version_id ) {
		if ( \Tribe__Events__Timezones::get_event_timezone_string( $id ) !== $fields['timezone'] ) {
			return new \WP_Error( 'ld3_event_timezone_unconfirmed', __( 'The event was saved, but not with the requested time zone. Please read it before trying again.', 'ld3-connector' ), array( 'status' => 500, 'event_id' => $id ) );
		}
		if ( array() !== $fields['categories'] && is_wp_error( wp_set_object_terms( $id, $fields['categories'], self::CATEGORY ) ) ) {
			return new \WP_Error( 'ld3_event_taxonomy_failed', __( 'The event was saved, but its categories were not.', 'ld3-connector' ), array( 'status' => 500, 'event_id' => $id ) );
		}
		if ( $fields['tags_requested'] && is_wp_error( wp_set_object_terms( $id, $fields['tags'], 'post_tag' ) ) ) {
			return new \\WP_Error( 'ld3_event_tags_failed', __( 'The event was saved, but its tags were not.', 'ld3-connector' ), array( 'status' => 500, 'event_id' => $id ) );
		}
		update_post_meta( $id, self::VERSION, $version_id );
		return true;
	}

	/** @return array{orm: array, timezone: string, categories: int[]}|\WP_Error */
	private function fields( array $body ) {
		$title = sanitize_text_field( (string) ( $body['title'] ?? '' ) );
		if ( '' === $title ) {
			return $this->bad( 'ld3_event_title_required', __( 'An event needs a title.', 'ld3-connector' ) );
		}
		$status = (string) ( $body['status'] ?? 'draft' );
		if ( ! in_array( $status, array( 'draft', 'pending', 'publish' ), true ) ) {
			return $this->bad( 'ld3_event_status_invalid', __( 'The status must be draft, pending or publish.', 'ld3-connector' ) );
		}
		if ( 'publish' === $status && ! $this->can( self::TYPE, 'publish_posts' ) ) {
			return new \WP_Error( 'ld3_event_publish_forbidden', __( 'The connected user may not publish events.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$timezone = (string) ( $body['timezone'] ?? wp_timezone_string() );
		try {
			$zone = new \DateTimeZone( $timezone );
		} catch ( \Exception $error ) {
			return $this->bad( 'ld3_event_timezone_invalid', __( 'The time zone is unknown.', 'ld3-connector' ) );
		}
		$all_day = ! empty( $body['all_day'] );
		$start   = $this->date( $body['start_date'] ?? null, $zone, $all_day );
		// An all-day event without an end lasts one day.
		$end = $this->date( $body['end_date'] ?? ( $all_day ? $body['start_date'] ?? null : null ), $zone, $all_day );
		if ( null === $start || null === $end ) {
			return $this->bad( 'ld3_event_dates_required', __( 'An event needs a valid start and end.', 'ld3-connector' ) );
		}
		if ( $end < $start || ( ! $all_day && $end == $start ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- compares two moments, not two objects.
			return $this->bad( 'ld3_event_date_range_invalid', __( 'The event must end after it starts.', 'ld3-connector' ) );
		}
		$orm = array(
			'title'       => $title,
			'description' => wp_kses_post( (string) ( $body['description'] ?? '' ) ),
			'excerpt'     => sanitize_textarea_field( (string) ( $body['excerpt'] ?? '' ) ),
			'status'      => $status,
			'all_day'     => $all_day,
			'timezone'    => $timezone,
			'start_date'  => $start->format( 'Y-m-d H:i:s' ),
			'end_date'    => $end->format( $all_day ? 'Y-m-d 23:59:59' : 'Y-m-d H:i:s' ),
		);
		if ( ! empty( $body['slug'] ) ) {
			$orm['slug'] = sanitize_title( (string) $body['slug'] );
		}
		if ( ! empty( $body['url'] ) ) {
			$orm['url'] = esc_url_raw( (string) $body['url'], array( 'https' ) );
			if ( '' === $orm['url'] ) {
				return $this->bad( 'ld3_event_url_invalid', __( 'The event address must start with https://.', 'ld3-connector' ) );
			}
		}
		if ( isset( $body['cost'] ) && '' !== $body['cost'] ) {
			if ( ! is_numeric( $body['cost'] ) || (float) $body['cost'] < 0 ) {
				return $this->bad( 'ld3_event_cost_invalid', __( 'The price must be a number.', 'ld3-connector' ) );
			}
			$orm['cost'] = (string) (float) $body['cost'];
		}
		if ( isset( $body['currency_symbol'] ) ) {
			$orm['currency_symbol'] = sanitize_text_field( (string) $body['currency_symbol'] );
		}
		if ( isset( $body['featured'] ) ) {
			$orm['featured'] = (bool) $body['featured'];
		}
		if ( isset( $body['image_id'] ) ) {
			$image = (int) $body['image_id'];
			if ( ! wp_attachment_is_image( $image ) || ! current_user_can( 'edit_post', $image ) ) {
				return $this->bad( 'ld3_event_image_invalid', __( 'The picture is not in the media library.', 'ld3-connector' ) );
			}
			$orm['image'] = $image;
		}
		foreach ( array( 'venue' => 'tribe_venue', 'organizer' => 'tribe_organizer' ) as $name => $type ) {
			$related = null;
			if ( isset( $body[ $name . '_id' ] ) ) {
				$related = (int) $body[ $name . '_id' ];
				if ( get_post_type( $related ) !== $type || ! current_user_can( 'edit_post', $related ) ) {
					return $this->bad( 'ld3_event_' . $name . '_invalid', __( 'The place or organizer does not exist.', 'ld3-connector' ) );
				}
			} elseif ( is_array( $body[ $name ] ?? null ) ) {
				$related = $this->related( $type, $body[ $name ] );
				if ( is_wp_error( $related ) ) {
					return $related;
				}
			}
			if ( null !== $related ) {
				$orm[ $name ] = $related;
			}
		}
		$categories = $this->categories( $body );
		if ( is_wp_error( $categories ) ) { return $categories; }
		$tags = $this->tags( $body );
		return is_wp_error( $tags ) ? $tags : array( 'orm' => $orm, 'timezone' => $timezone, 'categories' => $categories, 'tags' => $tags, 'tags_requested' => array_key_exists( 'tag_names', $body ) || array_key_exists( 'tag_ids', $body ) );
	}

	/**
	 * The place or organizer with exactly this name, created if there is none yet.
	 *
	 * @return int|\WP_Error
	 */
	private function related( string $type, array $given ) {
		$name = sanitize_text_field( (string) ( $given['name'] ?? '' ) );
		if ( '' === $name ) {
			return $this->bad( 'ld3_event_related_name_required', __( 'A place or organizer needs a name.', 'ld3-connector' ) );
		}
		$same = array_values(
			array_filter(
				get_posts( array( 'post_type' => $type, 'post_status' => self::STATUSES, 'numberposts' => 3, 'title' => $name, 'suppress_filters' => true ) ),
				static function ( $post ) use ( $name ): bool {
					return 0 === strcasecmp( $post->post_title, $name );
				}
			)
		);
		if ( count( $same ) > 1 ) {
			return new \WP_Error( 'ld3_event_related_duplicate', __( 'More than one place or organizer has this name. Please remove the duplicates first.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		if ( 1 === count( $same ) ) {
			return current_user_can( 'edit_post', $same[0]->ID ) ? (int) $same[0]->ID : new \WP_Error( 'ld3_event_related_forbidden', __( 'The connected user may not use this place or organizer.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		if ( ! $this->can( $type, 'create_posts' ) ) {
			return new \WP_Error( 'ld3_event_related_create_forbidden', __( 'The connected user may not create places or organizers.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$is_venue = 'tribe_venue' === $type;
		$args     = array( $is_venue ? 'venue' : 'organizer' => $name, 'status' => 'publish' );
		foreach ( $is_venue ? array( 'address', 'city', 'state', 'zip', 'country', 'phone' ) : array( 'email', 'phone' ) as $field ) {
			if ( ! empty( $given[ $field ] ) ) {
				$args[ $field ] = sanitize_text_field( (string) $given[ $field ] );
			}
		}
		if ( ! empty( $given['url'] ) ) {
			$args['website'] = esc_url_raw( (string) $given['url'], array( 'https' ) );
			if ( '' === $args['website'] ) {
				return $this->bad( 'ld3_event_related_url_invalid', __( 'The website of a place or organizer must start with https://.', 'ld3-connector' ) );
			}
		}
		try {
			$created = ( $is_venue ? tribe_venues() : tribe_organizers() )->set_args( $args )->create();
		} catch ( \Throwable $error ) {
			$created = null;
		}
		return is_object( $created ) && isset( $created->ID ) ? (int) $created->ID : new \WP_Error( 'ld3_event_related_create_failed', __( 'The Events Calendar did not create the place or organizer.', 'ld3-connector' ), array( 'status' => 422 ) );
	}

	/** Existing categories only: LD3 files an event, it does not invent the website's categories. @return int[]|\WP_Error */
	private function categories( array $body ) {
		$names = array_filter( array_map( 'strval', array_filter( (array) ( $body['category_names'] ?? array() ), 'is_scalar' ) ) );
		$ids   = array_filter( array_map( 'intval', array_filter( (array) ( $body['category_ids'] ?? array() ), 'is_scalar' ) ) );
		if ( array() === $names && array() === $ids ) {
			return array();
		}
		if ( ! $this->can_assign_categories() ) {
			return new \WP_Error( 'ld3_event_categories_forbidden', __( 'The connected user may not assign event categories.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		foreach ( $ids as $id ) {
			if ( ! term_exists( $id, self::CATEGORY ) ) {
				return $this->bad( 'ld3_event_category_invalid', __( 'An event category does not exist.', 'ld3-connector' ) );
			}
		}
		foreach ( array_slice( $names, 0, 12 ) as $name ) {
			$terms = get_terms( array( 'taxonomy' => self::CATEGORY, 'hide_empty' => false, 'name' => $name, 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) || 1 !== count( $terms ) ) {
				/* translators: %s: name of an event category */
				return new \WP_Error( ! is_wp_error( $terms ) && count( $terms ) > 1 ? 'ld3_event_category_ambiguous' : 'ld3_event_category_missing', sprintf( __( 'The event category "%s" must exist exactly once.', 'ld3-connector' ), $name ), array( 'status' => 409 ) );
			}
			$ids[] = (int) $terms[0];
		}
		return array_values( array_unique( $ids ) );
	}

	private function date( $value, \DateTimeZone $zone, bool $all_day ): ?\DateTimeImmutable {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( $all_day ) {
			$value = substr( $value, 0, 10 ) . ' 00:00:00';
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, $zone );
		return $date && $date->format( 'Y-m-d H:i:s' ) === $value ? $date : null;
	}

	private function summary( int $id ): array {
		$post       = get_post( $id );
		$venue_id   = (int) tribe_get_venue_id( $id );
		$cost       = get_post_meta( $id, '_EventCost', true );
		$terms      = get_the_terms( $id, self::CATEGORY );
		$organizers = array();
		foreach ( (array) tribe_get_organizer_ids( $id ) as $organizer_id ) {
			$organizers[] = array( 'id' => (int) $organizer_id, 'name' => get_post_field( 'post_title', $organizer_id, 'raw' ) );
		}
		return array(
			'id'              => $id,
			'type'            => self::TYPE,
			'status'          => $post->post_status,
			'title'           => $post->post_title,
			'description'     => $post->post_content,
			'slug'            => $post->post_name,
			'url'             => (string) get_permalink( $post ),
			'event_url'       => (string) get_post_meta( $id, '_EventURL', true ),
			'start_date'      => (string) get_post_meta( $id, '_EventStartDate', true ),
			'end_date'        => (string) get_post_meta( $id, '_EventEndDate', true ),
			'all_day'         => (bool) tribe_event_is_all_day( $id ),
			'timezone'        => (string) \Tribe__Events__Timezones::get_event_timezone_string( $id ),
			'package_id'      => (string) get_post_meta( $id, self::PACKAGE, true ),
			'version_id'      => (string) get_post_meta( $id, self::VERSION, true ),
			'cost'            => is_numeric( $cost ) ? (float) $cost : null,
			'currency_symbol' => (string) get_post_meta( $id, '_EventCurrencySymbol', true ),
			'featured'        => (bool) get_post_meta( $id, '_tribe_featured', true ),
			'image_id'        => (int) get_post_thumbnail_id( $id ),
			'venue'           => 'tribe_venue' === get_post_type( $venue_id ) ? array( 'id' => $venue_id, 'name' => get_post_field( 'post_title', $venue_id, 'raw' ) ) : null,
			'organizers'      => $organizers,
			'categories'      => is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array(),
			'tags'            => $this->summary_terms( $id, 'post_tag' ),
		);
	}

	/** Asks the post type which capability it uses, instead of assuming one. */
	private function can( string $type, string $what ): bool {
		$object = get_post_type_object( $type );
		return null !== $object && current_user_can( $object->cap->$what ?? 'do_not_allow' );
	}

	/** Event tags are optional: they are usable only when WordPress attaches post_tag to tribe_events. */
	private function tags( array $body ) {
		$requested = array_key_exists( 'tag_names', $body ) || array_key_exists( 'tag_ids', $body );
		$names = array_filter( array_map( 'strval', array_filter( (array) ( $body['tag_names'] ?? array() ), 'is_scalar' ) ) );
		$ids   = array_filter( array_map( 'intval', array_filter( (array) ( $body['tag_ids'] ?? array() ), 'is_scalar' ) ) );
		if ( ! $requested ) { return array(); }
		if ( ! is_object_in_taxonomy( self::TYPE, 'post_tag' ) ) {
			return new \\WP_Error( 'ld3_event_tags_unavailable', __( 'This WordPress site does not enable post tags for events.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		if ( ! $this->can_assign_tags() ) {
			return new \\WP_Error( 'ld3_event_tags_forbidden', __( 'The connected user may not assign event tags.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		foreach ( $ids as $id ) {
			if ( ! term_exists( $id, 'post_tag' ) ) { return $this->bad( 'ld3_event_tag_invalid', __( 'An event tag does not exist.', 'ld3-connector' ) ); }
		}
		foreach ( array_slice( $names, 0, 12 ) as $name ) {
			$terms = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'name' => $name, 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) || 1 !== count( $terms ) ) {
				/* translators: %s: name of an event tag */
				return new \\WP_Error( ! is_wp_error( $terms ) && count( $terms ) > 1 ? 'ld3_event_tag_ambiguous' : 'ld3_event_tag_missing', sprintf( __( 'The event tag "%s" must exist exactly once.', 'ld3-connector' ), $name ), array( 'status' => 409 ) );
			}
			$ids[] = (int) $terms[0];
		}
		return array_values( array_unique( $ids ) );
	}

	private function can_assign_tags(): bool {
		$taxonomy = get_taxonomy( 'post_tag' );
		return is_object_in_taxonomy( self::TYPE, 'post_tag' ) && false !== $taxonomy && current_user_can( $taxonomy->cap->assign_terms );
	}

	private function summary_terms( int $id, string $taxonomy ): array {
		$terms = get_the_terms( $id, $taxonomy );
		return is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array();
	}

	private function can_assign_categories(): bool {
		$taxonomy = get_taxonomy( self::CATEGORY );
		return false !== $taxonomy && current_user_can( $taxonomy->cap->assign_terms );
	}

	private function bad( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => 400 ) );
	}
}
