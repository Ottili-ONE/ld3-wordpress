<?php
namespace Ottili\LD3\Connector\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Knows which posts came from LD3.
 *
 * LD3 marks a delivery twice: with the package and version number in post meta, and with a comment at the end of the
 * text (`<!-- ld3:<key> -->`). The comment is noted in a private meta field when a post is saved, so that listing LD3's
 * posts does not have to search every text.
 */
final class Delivery_Meta {

	const PACKAGE = 'ld3_package_id';
	const VERSION = 'ld3_version_id';
	const MARKER  = '_ld3_marker';

	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ), 99 );
		add_action( 'save_post', array( $this, 'note_marker' ), 10, 2 );
	}

	public static function is_identifier( string $value ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_.:-]{1,128}$/', $value );
	}

	public function register_meta(): void {
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $type ) {
			foreach ( array( self::PACKAGE, self::VERSION ) as $key ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => array( self::class, 'clean' ),
						'auth_callback'     => static function ( $allowed, $meta_key, $post_id, $user_id ): bool {
							return user_can( $user_id, 'edit_post', $post_id );
						},
					)
				);
			}
			// WordPress offers `meta` only for types with custom fields. The others get the same field for these two keys.
			if ( ! post_type_supports( $type, 'custom-fields' ) ) {
				register_rest_field(
					$type,
					'meta',
					array(
						'get_callback'    => array( $this, 'read_field' ),
						'update_callback' => array( $this, 'update_field' ),
						'schema'          => array(
							'type'                 => 'object',
							'context'              => array( 'edit' ),
							'additionalProperties' => false,
							'properties'           => array(
								self::PACKAGE => array( 'type' => 'string', 'pattern' => '^$|^[A-Za-z0-9_.:-]{1,128}$' ),
								self::VERSION => array( 'type' => 'string', 'pattern' => '^$|^[A-Za-z0-9_.:-]{1,128}$' ),
							),
						),
					)
				);
			}
		}
	}

	/** @param mixed $value */
	public static function clean( $value ): string {
		return is_scalar( $value ) && self::is_identifier( (string) $value ) ? (string) $value : '';
	}

	public function read_field( array $row ): array {
		$id = (int) ( $row['id'] ?? 0 );
		return array(
			self::PACKAGE => (string) get_post_meta( $id, self::PACKAGE, true ),
			self::VERSION => (string) get_post_meta( $id, self::VERSION, true ),
		);
	}

	/**
	 * @param mixed    $value
	 * @param \WP_Post $post
	 */
	public function update_field( $value, $post ): bool {
		foreach ( array_intersect_key( (array) $value, array( self::PACKAGE => 1, self::VERSION => 1 ) ) as $key => $id ) {
			update_post_meta( $post->ID, $key, self::clean( $id ) );
		}
		return true;
	}

	/** @param \WP_Post $post */
	public function note_marker( int $post_id, $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || false === strpos( $post->post_content, '<!-- ld3:' ) ) {
			return;
		}
		if ( preg_match( '/<!-- ld3:([A-Za-z0-9_.:-]{1,128}) -->/', $post->post_content, $found ) ) {
			update_post_meta( $post_id, self::MARKER, $found[1] );
		}
	}

	public function is_from_ld3( int $post_id ): bool {
		return '' !== (string) get_post_meta( $post_id, self::MARKER, true ) || '' !== (string) get_post_meta( $post_id, self::PACKAGE, true );
	}

	/** The newest posts from LD3 that the current user may edit. @return array<int, array<string, mixed>> */
	public function recent( int $limit = 10 ): array {
		$types = array_values( array_diff( get_post_types( array( 'show_in_rest' => true, 'public' => true ) ), array( 'attachment' ) ) );
		$posts = get_posts(
			array(
				'post_type'   => $types,
				'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts' => $limit,
				'orderby'     => 'modified',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array( 'key' => self::MARKER, 'compare' => 'EXISTS' ),
					array( 'key' => self::PACKAGE, 'compare' => 'EXISTS' ),
				),
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$status = get_post_status_object( $post->post_status );
			$out[]  = array(
				'id'           => $post->ID,
				'title'        => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'ld3-connector' ),
				'status'       => $post->post_status,
				'status_label' => $status ? $status->label : $post->post_status,
				'modified'     => (string) get_post_modified_time( 'c', true, $post ),
				'edit_url'     => (string) get_edit_post_link( $post->ID, 'raw' ),
				'view_url'     => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
			);
		}
		return $out;
	}
}
