<?php
namespace Ottili\LD3\Connector\Rest;

use Ottili\LD3\Connector\Bridge\Registry;
use Ottili\LD3\Connector\Support\Delivery_Meta;
use Ottili\LD3\Connector\Support\Diagnostics;

defined( 'ABSPATH' ) || exit;

/** Tells LD3 what this website has: content types, taxonomies, authors, and where an article already stands. */
final class Content_Routes {

	/** @var Registry */
	private $bridges;
	/** @var Delivery_Meta */
	private $delivery;
	/** @var Diagnostics */
	private $diagnostics;

	public function __construct( Registry $bridges, Delivery_Meta $delivery, Diagnostics $diagnostics ) {
		$this->bridges     = $bridges;
		$this->delivery    = $delivery;
		$this->diagnostics = $diagnostics;
	}

	public function register(): void {
		$reads  = function (): bool {
			return array() !== $this->content_types();
		};
		$routes = array(
			'/capabilities'  => 'capabilities',
			'/content-types' => 'content_types',
			'/taxonomies'    => 'taxonomies',
			'/authors'       => 'authors',
		);
		foreach ( $routes as $route => $method ) {
			register_rest_route( 'ld3/v1', $route, array( 'methods' => 'GET', 'callback' => array( $this, $method ), 'permission_callback' => $reads ) );
		}
		register_rest_route(
			'ld3/v1',
			'/publications/lookup',
			array(
				'methods'             => 'GET',
				'permission_callback' => $reads,
				'args'                => array( 'package_id' => array( 'type' => 'string', 'required' => true ) ),
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->lookup( (string) $request['package_id'] );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			'/diagnostics',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
				'callback'            => function (): array {
					return $this->diagnostics->facts() + array( 'seo_providers' => $this->seo_providers() );
				},
			)
		);
	}

	public function capabilities(): array {
		$user = wp_get_current_user();
		$can  = array();
		foreach ( array( 'edit_posts', 'edit_pages', 'edit_others_posts', 'publish_posts', 'upload_files', 'manage_options' ) as $capability ) {
			$can[ $capability ] = current_user_can( $capability );
		}
		return array(
			'connector'     => array( 'name' => 'LD3 Connector', 'version' => LD3_CONNECTOR_VERSION, 'namespace' => 'ld3/v1' ),
			'wordpress'     => array(
				'version'     => get_bloginfo( 'version' ),
				'php_version' => PHP_VERSION,
				'site_url'    => site_url(),
				'home_url'    => home_url( '/' ),
				'site_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'locale'      => get_locale(),
				'timezone'    => wp_timezone_string(),
				'permalinks'  => (string) get_option( 'permalink_structure', '' ),
				'rest_url'    => rest_url( 'wp/v2/' ),
				'https'       => is_ssl(),
			),
			'user'          => array( 'id' => $user->ID, 'name' => $user->display_name, 'can' => $can ),
			'content_types' => $this->content_types(),
			'taxonomies'    => $this->taxonomies(),
			'seo_providers' => $this->seo_providers(),
			'bridges'       => $this->bridges->describe(),
			'features'      => array(
				'posts'                => true,
				'pages'                => true,
				'custom_post_types'    => true,
				'taxonomies'           => true,
				'authors'              => true,
				'media'                => current_user_can( 'upload_files' ),
				'seo_metadata'         => $this->bridges->is_enabled( 'seo' ),
				'publication_readback' => true,
				'ld3_correlation_meta' => true,
				'bridges'              => true,
			),
		);
	}

	/** The content types the connected user may write. */
	public function content_types(): array {
		$out = array();
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			if ( ! current_user_can( $type->cap->edit_posts ) ) {
				continue;
			}
			$out[] = array(
				'slug'         => $type->name,
				'label'        => $type->labels->name,
				'singular'     => $type->labels->singular_name,
				'rest_base'    => $type->rest_base ? $type->rest_base : $type->name,
				'hierarchical' => (bool) $type->hierarchical,
				'public'       => (bool) $type->public,
				'supports'     => array_values(
					array_filter(
						array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields', 'revisions' ),
						static function ( string $feature ) use ( $type ): bool {
							return post_type_supports( $type->name, $feature );
						}
					)
				),
				'can'          => array(
					'create'      => current_user_can( $type->cap->create_posts ),
					'edit'        => true,
					'edit_others' => current_user_can( $type->cap->edit_others_posts ),
					'publish'     => current_user_can( $type->cap->publish_posts ),
					'delete'      => false, // The LD3 key cannot delete, whatever its user may do.
				),
			);
		}
		return $out;
	}

	public function taxonomies(): array {
		$types = array_column( $this->content_types(), 'slug' );
		$out   = array();
		foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $taxonomy ) {
			$used_by = array_values( array_intersect( (array) $taxonomy->object_type, $types ) );
			if ( array() === $used_by ) {
				continue;
			}
			$out[] = array(
				'slug'         => $taxonomy->name,
				'label'        => $taxonomy->labels->name,
				'rest_base'    => $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name,
				'hierarchical' => (bool) $taxonomy->hierarchical,
				'object_types' => $used_by,
				'can'          => array( 'assign_terms' => current_user_can( $taxonomy->cap->assign_terms ) ),
			);
		}
		return $out;
	}

	/** The connected user, and whoever else they may name as the author. */
	public function authors(): array {
		$own    = array();
		$others = array();
		foreach ( $this->content_types() as $type ) {
			if ( in_array( 'author', $type['supports'], true ) ) {
				$own[] = $type['slug'];
				if ( $type['can']['edit_others'] ) {
					$others[] = $type['slug'];
				}
			}
		}
		$me  = wp_get_current_user();
		$row = static function ( $user, array $types ) use ( $me ): array {
			return array( 'id' => (int) $user->ID, 'name' => $user->display_name, 'slug' => $user->user_nicename, 'is_current' => (int) $user->ID === $me->ID, 'assignable_for' => $types );
		};
		$out = array() !== $own ? array( $row( $me, $own ) ) : array();
		if ( array() !== $others && current_user_can( 'list_users' ) ) {
			foreach ( get_users( array( 'capability' => 'edit_posts', 'exclude' => array( $me->ID ), 'number' => 100, 'fields' => array( 'ID', 'display_name', 'user_nicename' ) ) ) as $user ) {
				$out[] = $row( $user, $others );
			}
		}
		return $out;
	}

	/** @return array|\WP_Error */
	public function lookup( string $package_id ) {
		if ( ! Delivery_Meta::is_identifier( $package_id ) ) {
			return new \WP_Error( 'ld3_package_id_invalid', __( 'The package number is invalid.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$ids = get_posts(
			array(
				'post_type'   => array_values( array_diff( array_column( $this->content_types(), 'slug' ), array( 'attachment' ) ) ),
				'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts' => 10,
				'fields'      => 'ids',
				'meta_key'    => Delivery_Meta::PACKAGE, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $package_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$ids = array_values(
			array_filter(
				array_map( 'intval', $ids ),
				static function ( int $id ): bool {
					return current_user_can( 'edit_post', $id );
				}
			)
		);
		if ( count( $ids ) > 1 ) {
			return new \WP_Error( 'ld3_publication_duplicate', __( 'More than one post belongs to this LD3 article. Please remove the extra one first.', 'ld3-connector' ), array( 'status' => 409, 'post_ids' => $ids ) );
		}
		if ( array() === $ids ) {
			return array( 'found' => false, 'package_id' => $package_id );
		}
		$post = get_post( $ids[0] );
		return array(
			'found'      => true,
			'package_id' => $package_id,
			'version_id' => (string) get_post_meta( $post->ID, Delivery_Meta::VERSION, true ),
			'post'       => array(
				'id'       => $post->ID,
				'type'     => $post->post_type,
				'status'   => $post->post_status,
				'slug'     => $post->post_name,
				'title'    => $post->post_title,
				'link'     => (string) get_permalink( $post ),
				'modified' => (string) get_post_modified_time( 'c', true, $post ),
			),
		);
	}

	private function seo_providers(): array {
		$seo = $this->bridges->get( 'seo' );
		return null !== $seo && $this->bridges->is_enabled( 'seo' ) ? $seo->rest_providers() : array();
	}
}
