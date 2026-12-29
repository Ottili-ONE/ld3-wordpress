<?php
/**
 * LD3 WordPress REST discovery, publication metadata and SEO routes.
 *
 * @package ld3-connector
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LD3_WordPress_API {

	const REST_NAMESPACE = 'ld3/v1';

	public function register_integration_hooks() {
		add_action( 'init', array( $this, 'register_delivery_meta' ), 99 );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		if ( class_exists( 'LD3_SiteOrigin_Integration' ) ) {
			$siteorigin = new LD3_SiteOrigin_Integration();
			add_action( 'rest_api_init', array( $siteorigin, 'register_rest_routes' ) );
		}
	}

	public function register_delivery_meta() {
		if ( ! function_exists( 'register_post_meta' ) ) {
			return;
		}
		$post_types = get_post_types( array( 'show_in_rest' => true ), 'names' );
		foreach ( $post_types as $post_type ) {
			foreach ( array( 'ld3_package_id', 'ld3_version_id' ) as $meta_key ) {
				register_post_meta(
					$post_type,
					$meta_key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => 'sanitize_text_field',
						'auth_callback'     => function ( $allowed, $key, $post_id, $user_id ) use ( $post_type ) {
							$user_id = (int) $user_id;
							if ( $post_id ) {
								return user_can( $user_id, 'edit_post', (int) $post_id );
							}
						$type = get_post_type_object( $post_type );
						$capability = $type && isset( $type->cap->create_posts ) ? $type->cap->create_posts : 'edit_posts';
						return user_can( $user_id, $capability );
					},
					)
				);
			}

			// WordPress only adds its native REST `meta` object when a type supports
			// `custom-fields`. Add a restricted REST field for LD3's two keys instead
			// of changing a third-party post type's editor supports or exposing arbitrary meta.
			if ( ! post_type_supports( $post_type, 'custom-fields' ) && function_exists( 'register_rest_field' ) ) {
				register_rest_field(
					$post_type,
					'meta',
					array(
						'get_callback' => function ( $object ) use ( $post_type ) {
							return $this->read_delivery_meta_field( $object, $post_type );
						},
						'update_callback' => function ( $value, $object ) use ( $post_type ) {
							return $this->update_delivery_meta_field( $value, $object, $post_type );
						},
						'schema' => array(
							'type'                 => 'object',
							'context'              => array( 'view', 'edit' ),
							'additionalProperties' => false,
							'properties'           => array(
								'ld3_package_id' => array( 'type' => 'string', 'context' => array( 'view', 'edit' ) ),
								'ld3_version_id' => array( 'type' => 'string', 'context' => array( 'view', 'edit' ) ),
							),
						),
					)
				);
			}
		}
	}

	/** The public LD3 meta subset for a REST post type without native custom-fields support. */
	private function read_delivery_meta_field( $object, $post_type ) {
		$post_id = is_array( $object ) ? absint( $object['id'] ?? 0 ) : ( is_object( $object ) ? absint( $object->ID ?? 0 ) : 0 );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post || $post->post_type !== $post_type || ! current_user_can( 'edit_post', $post_id ) ) {
			return array();
		}
		return array(
			'ld3_package_id' => (string) get_post_meta( $post_id, 'ld3_package_id', true ),
			'ld3_version_id' => (string) get_post_meta( $post_id, 'ld3_version_id', true ),
		);
	}

	/** Persist only the two correlation fields and only for the post type/current post the REST request already created or edited. */
	private function update_delivery_meta_field( $value, $object, $post_type ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'ld3_meta_invalid', __( 'LD3 publication metadata must be an object.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$post_id = is_object( $object ) ? absint( $object->ID ?? 0 ) : ( is_array( $object ) ? absint( $object['ID'] ?? $object['id'] ?? 0 ) : 0 );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post || $post->post_type !== $post_type || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'ld3_meta_forbidden', __( 'The connected WordPress user cannot edit this publication metadata.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$allowed = array( 'ld3_package_id', 'ld3_version_id' );
		$clean = array();
		foreach ( $value as $key => $raw_value ) {
			if ( ! in_array( $key, $allowed, true ) || ! is_string( $raw_value ) ) {
				return new WP_Error( 'ld3_meta_invalid', __( 'Only LD3 package and version identifiers may be changed.', 'ld3-connector' ), array( 'status' => 400 ) );
			}
			$clean_value = sanitize_text_field( $raw_value );
			if ( '' !== $clean_value && ! preg_match( '/^[A-Za-z0-9_.:-]{1,128}$/', $clean_value ) ) {
				return new WP_Error( 'ld3_meta_invalid', __( 'LD3 publication identifiers have an invalid format.', 'ld3-connector' ), array( 'status' => 400 ) );
			}
			$clean[ $key ] = $clean_value;
		}
		// Validate the full patch before the first write; an invalid second field must not leave the first one changed.
		foreach ( $clean as $key => $clean_value ) {
			update_post_meta( $post_id, $key, $clean_value );
		}
		return true;
	}

	public function register_rest_routes() {
		$routes = array(
			'/capabilities' => array( 'methods' => WP_REST_Server::READABLE, 'callback' => 'rest_capabilities', 'permission_callback' => 'rest_content_permission' ),
			'/content-types' => array( 'methods' => WP_REST_Server::READABLE, 'callback' => 'rest_content_types', 'permission_callback' => 'rest_content_permission' ),
			'/taxonomies' => array( 'methods' => WP_REST_Server::READABLE, 'callback' => 'rest_taxonomies', 'permission_callback' => 'rest_content_permission' ),
			'/authors' => array( 'methods' => WP_REST_Server::READABLE, 'callback' => 'rest_authors', 'permission_callback' => 'rest_content_permission' ),
			'/seo/providers' => array( 'methods' => WP_REST_Server::READABLE, 'callback' => 'rest_seo_providers', 'permission_callback' => 'rest_content_permission' ),
			'/diagnostics' => array( 'methods' => WP_REST_Server::READABLE, 'callback' => 'rest_diagnostics', 'permission_callback' => 'rest_admin_permission' ),
		);

		foreach ( $routes as $route => $definition ) {
			$definition['callback'] = array( $this, $definition['callback'] );
			$definition['permission_callback'] = array( $this, $definition['permission_callback'] );
			register_rest_route( self::REST_NAMESPACE, $route, $definition );
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/publications/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_publication_lookup' ),
				'permission_callback' => array( $this, 'rest_content_permission' ),
				'args'                => array(
					'package_id' => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/seo/posts/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_seo_post' ),
				'permission_callback' => array( $this, 'rest_seo_post_permission' ),
				'args'                => array(
					'provider' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/seo/posts/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_seo_update_post' ),
				'permission_callback' => array( $this, 'rest_seo_post_permission' ),
				'args'                => array(
					'provider' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
					'metadata' => array( 'required' => true, 'type' => 'object' ),
				),
			)
		);

		// Compact companion contract used by LD3's publishing adapter: one active provider,
		// provider-owned fields and a provider-verified write.
		register_rest_route(
			self::REST_NAMESPACE,
			'/seo',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_seo_capabilities' ),
				'permission_callback' => array( $this, 'rest_content_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/posts/(?P<post_id>\\d+)/seo',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'rest_seo_update_meta' ),
				'permission_callback' => array( $this, 'rest_seo_post_permission' ),
			)
		);
	}

	private function user_can_edit_any_type( $user_id = 0 ) {
		$types = get_post_types( array( 'show_in_rest' => true ), 'objects' );
		foreach ( $types as $type ) {
			$capability = isset( $type->cap->edit_posts ) ? $type->cap->edit_posts : 'edit_posts';
			$allowed = $user_id > 0
				? user_can( $user_id, $capability )
				: current_user_can( $capability );
			if ( $allowed ) {
				return true;
			}
		}
		return false;
	}

	public function rest_content_permission() {
		return $this->user_can_edit_any_type();
	}

	public function rest_admin_permission() {
		return current_user_can( 'manage_options' );
	}

	public function rest_seo_post_permission( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	private function content_types() {
		$types = get_post_types( array( 'show_in_rest' => true ), 'objects' );
		$result = array();

		foreach ( $types as $type ) {
			$edit_cap = isset( $type->cap->edit_posts ) ? $type->cap->edit_posts : 'edit_posts';
			if ( ! current_user_can( $edit_cap ) ) {
				continue;
			}
			$supports = array();
			foreach ( array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields', 'revisions' ) as $feature ) {
				if ( post_type_supports( $type->name, $feature ) ) {
					$supports[] = $feature;
				}
			}
			$cap = $type->cap;
			$capability = function ( $key, $fallback ) use ( $cap ) {
				$name = isset( $cap->$key ) ? $cap->$key : $fallback;
				return current_user_can( $name );
			};
			$result[] = array(
				'slug'         => $type->name,
				'label'        => $type->labels->name,
				'singular'     => $type->labels->singular_name,
				'rest_base'    => ! empty( $type->rest_base ) ? $type->rest_base : $type->name,
				'hierarchical' => (bool) $type->hierarchical,
				'public'       => (bool) $type->public,
				'supports'     => $supports,
				'can'          => array(
					'create'      => $capability( 'create_posts', $edit_cap ),
					'edit'        => current_user_can( $edit_cap ),
					'edit_others' => $capability( 'edit_others_posts', 'edit_others_posts' ),
					'publish'     => $capability( 'publish_posts', 'publish_posts' ),
					'delete'      => $capability( 'delete_posts', 'delete_posts' ),
				),
			);
		}
		return $result;
	}

	private function taxonomies() {
		$types = array_column( $this->content_types(), 'slug' );
		$taxonomies = get_taxonomies( array( 'show_in_rest' => true ), 'objects' );
		$result = array();

		foreach ( $taxonomies as $taxonomy ) {
			$object_types = array_values( array_intersect( (array) $taxonomy->object_type, $types ) );
			if ( empty( $object_types ) ) {
				continue;
			}
			$assign_cap = isset( $taxonomy->cap->assign_terms ) ? $taxonomy->cap->assign_terms : 'edit_posts';
			// Return the term catalogue for every editable content type, including read-only taxonomies.
			// `can.assign_terms` is the authoritative capability; `edit_posts` must not override a custom taxonomy cap.
			$result[] = array(
				'slug'         => $taxonomy->name,
				'label'        => $taxonomy->labels->name,
				'rest_base'    => ! empty( $taxonomy->rest_base ) ? $taxonomy->rest_base : $taxonomy->name,
				'hierarchical' => (bool) $taxonomy->hierarchical,
				'object_types' => $object_types,
				'can'          => array(
					'assign_terms' => current_user_can( $assign_cap ),
				),
			);
		}
		return $result;
	}

	public function rest_content_types() {
		return rest_ensure_response( $this->content_types() );
	}

	public function rest_taxonomies() {
		return rest_ensure_response( $this->taxonomies() );
	}

	public function rest_authors() {
		$current = wp_get_current_user();
		$own_types = array();
		$assignable_types = array();
		foreach ( $this->content_types() as $content_type ) {
			if ( ! in_array( 'author', $content_type['supports'], true ) ) {
				continue;
			}
			$own_types[] = $content_type['slug'];
			$type = get_post_type_object( $content_type['slug'] );
			$capability = $type && isset( $type->cap->edit_others_posts ) ? $type->cap->edit_others_posts : 'edit_others_posts';
			if ( current_user_can( $capability ) ) {
				$assignable_types[] = $content_type['slug'];
			}
		}

		$result = array();
		if ( isset( $current->ID ) && (int) $current->ID > 0 && ! empty( $own_types ) ) {
			$result[] = array(
				'id'             => (int) $current->ID,
				'name'           => (string) $current->display_name,
				'slug'           => (string) $current->user_nicename,
				'is_current'     => true,
				'assignable_for' => $own_types,
			);
		}

		// WordPress only permits a different author when the connected user has the post type's
		// edit_others_posts capability. Listing user records additionally requires list_users.
		if ( ! empty( $assignable_types ) && current_user_can( 'list_users' ) ) {
			$users = get_users(
				array(
					'fields' => array( 'ID', 'display_name', 'user_nicename' ),
					'number' => 100,
					'who'    => 'authors',
				)
			);
			foreach ( $users as $user ) {
				if ( ! isset( $user->ID ) || (int) $user->ID === (int) $current->ID || (int) $user->ID <= 0 ) {
					continue;
				}
				$result[] = array(
					'id'             => (int) $user->ID,
					'name'           => (string) $user->display_name,
					'slug'           => (string) $user->user_nicename,
					'is_current'     => false,
					'assignable_for' => $assignable_types,
				);
			}
		}
		return rest_ensure_response( $result );
	}

	public function rest_capabilities() {
		$user = wp_get_current_user();
		return rest_ensure_response(
			array(
				'connector' => array(
					'name'      => 'LD3 Connector',
					'version'   => LD3_CONNECTOR_VERSION,
					'namespace' => self::REST_NAMESPACE,
				),
				'wordpress' => array(
					'version'        => get_bloginfo( 'version' ),
					'php_version'    => PHP_VERSION,
					'site_url'       => get_site_url(),
					'home_url'       => home_url( '/' ),
					'site_name'      => get_bloginfo( 'name' ),
					'locale'         => get_locale(),
					'timezone'       => wp_timezone_string(),
					'permalinks'     => (string) get_option( 'permalink_structure', '' ),
					'rest_url'       => esc_url_raw( rest_url( 'wp/v2/' ) ),
					'https'          => is_ssl(),
				),
				'user' => array(
					'id'   => (int) $user->ID,
					'name' => (string) $user->display_name,
					'can'  => array(
						'edit_posts'        => current_user_can( 'edit_posts' ),
						'edit_pages'        => current_user_can( 'edit_pages' ),
						'edit_others_posts' => current_user_can( 'edit_others_posts' ),
						'publish_posts'     => current_user_can( 'publish_posts' ),
						'upload_files'      => current_user_can( 'upload_files' ),
						'manage_options'    => current_user_can( 'manage_options' ),
					),
				),
				'content_types' => $this->content_types(),
				'taxonomies'    => $this->taxonomies(),
				'seo_providers' => ( new LD3_SEO_Integration() )->get_providers(),
				'features'      => array(
					'posts'                => true,
					'pages'                => true,
					'custom_post_types'    => true,
					'taxonomies'           => true,
					'authors'              => true,
					'media'                => current_user_can( 'upload_files' ),
					'seo_metadata'         => true,
					'publication_readback' => true,
					'ld3_correlation_meta' => true,
				),
				'api' => array(
					'posts'         => rest_url( 'wp/v2/posts' ),
					'pages'         => rest_url( 'wp/v2/pages' ),
					'media'         => rest_url( 'wp/v2/media' ),
					'content_types' => rest_url( self::REST_NAMESPACE . '/content-types' ),
					'taxonomies'    => rest_url( self::REST_NAMESPACE . '/taxonomies' ),
					'authors'       => rest_url( self::REST_NAMESPACE . '/authors' ),
					'seo'           => rest_url( self::REST_NAMESPACE . '/seo/providers' ),
				),
			)
		);
	}

	public function rest_publication_lookup( $request ) {
		$package_id = sanitize_text_field( (string) $request->get_param( 'package_id' ) );
		if ( ! preg_match( '/^[A-Za-z0-9_.:-]{1,128}$/', $package_id ) ) {
			return new WP_Error( 'ld3_package_id_invalid', __( 'The package ID format is invalid.', 'ld3-connector' ), array( 'status' => 400 ) );
		}

		$other_author_types = array();
		$own_author_types = array();
		foreach ( $this->content_types() as $content_type ) {
			if ( 'attachment' === $content_type['slug'] ) {
				continue;
			}
			$type = get_post_type_object( $content_type['slug'] );
			$capability = $type && isset( $type->cap->edit_others_posts ) ? $type->cap->edit_others_posts : 'edit_others_posts';
			if ( current_user_can( $capability ) ) {
				$other_author_types[] = $content_type['slug'];
			} else {
				$own_author_types[] = $content_type['slug'];
			}
		}
		if ( empty( $other_author_types ) && empty( $own_author_types ) ) {
			return rest_ensure_response( array( 'found' => false, 'package_id' => $package_id ) );
		}

		// Only two matching IDs are needed to distinguish a unique publication from a duplicate.
		// Author scope is evaluated per post type because custom post types may define distinct capabilities.
		$query = array(
			'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page'   => 2,
			'fields'           => 'ids',
			'meta_key'         => 'ld3_package_id',
			'meta_value'       => $package_id,
			'no_found_rows'    => true,
			'suppress_filters' => false,
		);
		$ids = array();
		if ( ! empty( $other_author_types ) ) {
			$other_query = $query;
			$other_query['post_type'] = $other_author_types;
			$ids = array_merge( $ids, (array) get_posts( $other_query ) );
		}
		if ( ! empty( $own_author_types ) ) {
			$own_query = $query;
			$own_query['post_type'] = $own_author_types;
			$own_query['author'] = get_current_user_id();
			$ids = array_merge( $ids, (array) get_posts( $own_query ) );
		}
		$ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $ids ),
					function ( $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					}
			)
		)
		);

		if ( count( $ids ) > 1 ) {
			return new WP_Error(
				'ld3_publication_duplicate',
				__( 'Multiple posts claim this LD3 package ID. Reconciliation is required before retrying publication.', 'ld3-connector' ),
				array( 'status' => 409, 'post_ids' => $ids )
			);
		}
		if ( empty( $ids ) ) {
			return rest_ensure_response( array( 'found' => false, 'package_id' => $package_id ) );
		}

		$post = get_post( $ids[0] );
		return rest_ensure_response(
			array(
				'found'      => true,
				'package_id' => $package_id,
				'version_id' => (string) get_post_meta( $post->ID, 'ld3_version_id', true ),
				'post'       => array(
					'id'       => (int) $post->ID,
					'type'     => $post->post_type,
					'status'   => $post->post_status,
					'slug'     => $post->post_name,
					'title'    => get_the_title( $post ),
					'link'     => get_permalink( $post ),
					'modified' => get_post_modified_time( 'c', true, $post ),
				),
			)
		);
	}

	public function rest_seo_providers() {
		return rest_ensure_response( ( new LD3_SEO_Integration() )->get_providers() );
	}

	/** Capabilities contract consumed by LD3's publishing adapter. It refuses to pick between multiple SEO providers. */
	public function rest_seo_capabilities() {
		$providers = ( new LD3_SEO_Integration() )->get_providers();
		$active = array_values(
			array_filter(
				$providers,
				function ( $provider ) { return ! empty( $provider['active'] ); }
			)
		);
		$detected = array_values( array_map( function ( $provider ) { return $provider['id']; }, $active ) );
		$provider = 1 === count( $active ) ? $active[0] : null;
		$fields = array();
		if ( $provider ) {
			foreach ( (array) $provider['fields'] as $field ) {
				$fields[ (string) $field ] = true;
			}
		}
		$available = $provider && ! empty( $provider['read'] ) && ! empty( $provider['write'] );
		$code = 0 === count( $active ) ? 'seo_plugin_not_found'
			: ( count( $active ) > 1 ? 'seo_plugin_conflict'
				: ( empty( $provider['read'] ) ? 'seo_provider_read_forbidden'
					: ( empty( $provider['write'] ) ? 'seo_provider_read_only' : null ) ) );
		return rest_ensure_response(
			array(
				'ok'        => true,
				'available' => (bool) $available,
				'plugin'    => $available ? $provider['id'] : null,
				'conflict'  => count( $active ) > 1,
				'detected'  => $detected,
				'fields'    => $fields,
				'code'      => $code,
			)
		);
	}

	/** Provider-verified SEO write contract consumed by LD3 publishing. The active provider is never guessed. */
	public function rest_seo_update_meta( $request ) {
		$metadata = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : null;
		if ( ! is_array( $metadata ) || empty( $metadata ) ) {
			return new WP_Error( 'ld3_seo_metadata_invalid', __( 'Provide a non-empty JSON object of SEO fields.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$integration = new LD3_SEO_Integration();
		$provider = $integration->resolve_provider( '' );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$unsupported = array_values( array_diff( array_keys( $metadata ), array_keys( $provider['definition']['fields'] ) ) );
		if ( ! empty( $unsupported ) ) {
			return new WP_Error(
				'ld3_seo_fields_unsupported',
				__( 'The active SEO provider cannot write every requested field.', 'ld3-connector' ),
				array( 'status' => 400, 'unsupported_fields' => $unsupported )
			);
		}
		$result = $integration->update_post(
			absint( $request->get_param( 'post_id' ) ),
			$metadata,
			''
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! empty( $result['unsupported_fields'] ) ) {
			return new WP_Error(
				'ld3_seo_fields_unsupported',
				__( 'The active SEO provider cannot write every requested field.', 'ld3-connector' ),
				array( 'status' => 400, 'unsupported_fields' => $result['unsupported_fields'], 'updated_fields' => $result['updated_fields'] )
			);
		}
		return rest_ensure_response(
			array(
				'ok'       => true,
				'verified' => true,
				'plugin'   => $result['provider'],
				'fields'   => $result['updated_fields'],
				'metadata' => $result['metadata'],
			)
		);
	}

	public function rest_seo_post( $request ) {
		$result = ( new LD3_SEO_Integration() )->read_post(
			absint( $request->get_param( 'post_id' ) ),
			(string) $request->get_param( 'provider' )
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function rest_seo_update_post( $request ) {
		$result = ( new LD3_SEO_Integration() )->update_post(
			absint( $request->get_param( 'post_id' ) ),
			$request->get_param( 'metadata' ),
			(string) $request->get_param( 'provider' )
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public function rest_diagnostics() {
		return rest_ensure_response(
			array(
				'wordpress_version' => get_bloginfo( 'version' ),
				'php_version'       => PHP_VERSION,
				'plugin_version'    => LD3_CONNECTOR_VERSION,
				'site_url'           => get_site_url(),
				'rest_api_url'       => rest_url(),
				'https'              => is_ssl(),
				'pretty_permalinks'  => '' !== (string) get_option( 'permalink_structure', '' ),
				'token_active'       => function_exists( 'ld3_connector' ) && ld3_connector()->has_token(),
				'seo_providers'      => ( new LD3_SEO_Integration() )->get_providers(),
			)
		);
	}
}
