<?php
namespace Ottili\LD3\Connector\Bridge\Builder;

use Ottili\LD3\Connector\Bridge\Bridge;
use Ottili\LD3\Connector\Support\Delivery_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Articles from LD3 inside a SiteOrigin Page Builder layout.
 *
 * LD3's text goes into the first editor widget of the layout. Every other widget, row and setting stays as it is. The
 * rendered layout is also kept as the post's text, the way SiteOrigin does it, for feeds and search.
 */
final class Site_Origin extends Bridge {

	const LAYOUT = 'panels_data';
	const MARKER = '_ld3_siteorigin_delivery_marker';
	const WIDGET = 'SiteOrigin_Widget_Editor_Widget';

	public function id(): string {
		return 'siteorigin';
	}

	public function label(): string {
		return 'SiteOrigin Page Builder';
	}

	public function kind(): string {
		return 'builder';
	}

	public function description(): string {
		return __( 'LD3 puts its text into the editor widget of your layout and leaves everything else untouched.', 'ld3-connector' );
	}

	public function is_active(): bool {
		return class_exists( 'SiteOrigin_Panels' ) && class_exists( self::WIDGET ) && is_callable( array( 'SiteOrigin_Panels', 'renderer' ) );
	}

	public function version(): string {
		return defined( 'SITEORIGIN_PANELS_VERSION' ) ? (string) constant( 'SITEORIGIN_PANELS_VERSION' ) : '';
	}

	public function register_routes(): void {
		$reads = static function (): bool {
			return current_user_can( 'edit_posts' );
		};
		register_rest_route(
			'ld3/v1',
			'/siteorigin',
			array(
				'methods'             => 'GET',
				'permission_callback' => $reads,
				'callback'            => function (): array {
					return array( 'available' => $this->is_active(), 'plugin' => 'siteorigin-panels', 'widget' => self::WIDGET );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			'/siteorigin/lookup',
			array(
				'methods'             => 'GET',
				'permission_callback' => $reads,
				'args'                => array( 'marker' => array( 'type' => 'string', 'required' => true ) ),
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->lookup( (string) $request['marker'] );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			'/siteorigin/posts',
			array(
				'methods'             => 'POST',
				'permission_callback' => $reads,
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->save( 0, $request );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			'/siteorigin/posts/(?P<post_id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function ( \WP_REST_Request $request ): bool {
					return 'post' === get_post_type( (int) $request['post_id'] ) && current_user_can( 'edit_post', (int) $request['post_id'] );
				},
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->save( (int) $request['post_id'], $request );
				},
			)
		);
	}

	/** Finds the post of an earlier attempt whose answer was lost. @return array|\WP_Error */
	private function lookup( string $marker ) {
		if ( ! $this->is_marker( $marker ) ) {
			return new \WP_Error( 'ld3_siteorigin_marker_invalid', __( 'The LD3 marker is invalid.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$ids = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts' => 2,
				'fields'      => 'ids',
				'meta_key'    => self::MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $marker, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( count( $ids ) > 1 ) {
			return new \WP_Error( 'ld3_siteorigin_marker_conflict', __( 'More than one post carries this LD3 marker.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		if ( array() === $ids ) {
			return array( 'found' => false );
		}
		if ( ! current_user_can( 'edit_post', $ids[0] ) ) {
			return new \WP_Error( 'ld3_siteorigin_forbidden', __( 'The connected user may not edit this post.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		return array( 'found' => true, 'post' => $this->describe( (int) $ids[0] ) );
	}

	/** Creates or updates a post completely, or leaves everything as it was. @return \WP_REST_Response|\WP_Error */
	private function save( int $post_id, \WP_REST_Request $request ) {
		if ( ! $this->is_active() ) {
			return new \WP_Error( 'ld3_siteorigin_unavailable', __( 'SiteOrigin Page Builder and the SiteOrigin Widgets Bundle must both be active.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$fields = $this->fields( $request );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$old    = $post_id > 0 ? get_post_meta( $post_id, self::LAYOUT, true ) : '';
		$layout = $this->layout( $fields['content'], is_array( $old ) && array() !== $old ? $old : null );
		if ( is_wp_error( $layout ) ) {
			return $layout;
		}

		$created = 0 === $post_id;
		if ( $created ) {
			$post_id = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => $fields['title'], 'post_author' => get_current_user_id() ) ), true );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
		}
		$html = $this->render( $post_id, $layout );
		if ( '' === $html ) {
			if ( $created ) {
				wp_delete_post( $post_id, true );
			}
			return new \WP_Error( 'ld3_siteorigin_render_failed', __( 'SiteOrigin could not build the page from this layout.', 'ld3-connector' ), array( 'status' => 500 ) );
		}

		// All checks are done. The text, its layout and its assignments are saved with one call.
		$post = array(
			'ID'           => $post_id,
			'post_title'   => $fields['title'],
			'post_excerpt' => $fields['excerpt'],
			'post_status'  => $fields['status'],
			'post_content' => $html,
			'meta_input'   => array( self::LAYOUT => $layout )
				+ ( '' !== $fields['marker'] ? array( self::MARKER => $fields['marker'] ) : array() )
				+ ( '' !== $fields['package_id'] ? array( Delivery_Meta::PACKAGE => $fields['package_id'], Delivery_Meta::VERSION => $fields['version_id'] ) : array() ),
		);
		if ( '' !== $fields['slug'] ) {
			$post['post_name'] = $fields['slug'];
		}
		if ( array() !== $fields['categories'] ) {
			$post['post_category'] = $fields['categories'];
		}
		if ( array() !== $fields['tags'] ) {
			$post['tags_input'] = $fields['tags'];
		}
		if ( $fields['featured_media'] > 0 ) {
			$post['_thumbnail_id'] = $fields['featured_media'];
		}
		$saved = wp_update_post( wp_slash( $post ), true );
		if ( is_wp_error( $saved ) ) {
			if ( $created ) {
				wp_delete_post( $post_id, true );
			}
			return $saved;
		}
		return new \WP_REST_Response( $this->describe( $post_id ), $created ? 201 : 200 );
	}

	/** @return array|\WP_Error */
	private function fields( \WP_REST_Request $request ) {
		$title   = $request->get_param( 'title' );
		$content = $request->get_param( 'content' );
		$status  = (string) $request->get_param( 'status' );
		$marker  = (string) $request->get_param( 'marker' );
		$package_id = (string) $request->get_param( 'package_id' );
		$version_id = (string) $request->get_param( 'version_id' );
		if ( ! is_string( $title ) || '' === trim( $title ) || ! is_string( $content ) ) {
			return new \WP_Error( 'ld3_siteorigin_payload_invalid', __( 'A title and a text are required.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( $status, array( 'draft', 'pending', 'private', 'publish' ), true ) ) {
			return new \WP_Error( 'ld3_siteorigin_status_invalid', __( 'This status is not supported.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( 'publish_posts' ) ) {
			return new \WP_Error( 'ld3_siteorigin_publish_forbidden', __( 'The connected user may not publish posts.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		if ( '' !== $marker && ! $this->is_marker( $marker ) ) {
			return new \WP_Error( 'ld3_siteorigin_marker_invalid', __( 'The LD3 marker is invalid.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( ( '' !== $package_id || '' !== $version_id ) && ( ! Delivery_Meta::is_identifier( $package_id ) || ! Delivery_Meta::is_identifier( $version_id ) ) ) {
			return new \WP_Error( 'ld3_siteorigin_package_invalid', __( 'The LD3 package and version numbers must both be valid.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$ids        = static function ( $list ): array {
			return is_array( $list ) ? array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) ) : array();
		};
		$categories = $ids( $request->get_param( 'categories' ) );
		$tags       = $ids( $request->get_param( 'tags' ) );
		foreach ( array( 'category' => $categories, 'post_tag' => $tags ) as $taxonomy => $terms ) {
			if ( array() !== $terms && ! current_user_can( get_taxonomy( $taxonomy )->cap->assign_terms ) ) {
				return new \WP_Error( 'ld3_siteorigin_terms_forbidden', __( 'The connected user may not assign categories or tags.', 'ld3-connector' ), array( 'status' => 403 ) );
			}
		}
		$media = absint( $request->get_param( 'featured_media' ) );
		if ( $media > 0 && ( 'attachment' !== get_post_type( $media ) || ! current_user_can( 'edit_post', $media ) ) ) {
			return new \WP_Error( 'ld3_siteorigin_media_forbidden', __( 'The connected user may not use this picture.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$html = rtrim( wp_kses_post( $content ) );
		return array(
			'title'          => sanitize_text_field( $title ),
			'slug'           => sanitize_title( (string) $request->get_param( 'slug' ) ),
			'excerpt'        => sanitize_textarea_field( (string) $request->get_param( 'excerpt' ) ),
			'status'         => $status,
			'content'        => '' === $marker ? $html : $html . "\n<!-- " . $marker . ' -->',
			'marker'         => $marker,
			'package_id'     => $package_id,
			'version_id'     => $version_id,
			'categories'     => $categories,
			'tags'           => $tags,
			'featured_media' => $media,
		);
	}

	/** The layout with LD3's text in it. @return array|\WP_Error */
	private function layout( string $html, ?array $layout ) {
		if ( null === $layout ) {
			$layout = array(
				'widgets'    => array(),
				'grids'      => array( array( 'cells' => 1, 'style' => array() ) ),
				'grid_cells' => array( array( 'grid' => 0, 'index' => 0, 'weight' => 1, 'style' => array() ) ),
			);
		}
		if ( ! $this->is_sound( $layout ) ) {
			return new \WP_Error( 'ld3_siteorigin_layout_invalid', __( 'The existing layout is damaged and was not changed.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		foreach ( $layout['widgets'] as $index => $widget ) {
			if ( self::WIDGET === ( $widget['panels_info']['class'] ?? '' ) ) {
				$layout['widgets'][ $index ]['text']  = $html;
				$layout['widgets'][ $index ]['autop'] = false;
				return $layout;
			}
		}
		$layout['widgets'][] = array(
			'title'                => '',
			'text'                 => $html,
			'text_selected_editor' => 'tinymce',
			'autop'                => false,
			'_sow_form_id'         => wp_generate_password( 32, false ),
			'panels_info'          => array(
				'class'     => self::WIDGET,
				'raw'       => false,
				'grid'      => 0,
				'cell'      => 0,
				'id'        => count( $layout['widgets'] ),
				'widget_id' => wp_generate_uuid4(),
				'style'     => array(),
			),
		);
		return $layout;
	}

	/** Rows, cells and widgets refer to each other by number; a layout where these do not fit is not touched. */
	private function is_sound( array $layout ): bool {
		foreach ( array( 'widgets', 'grids', 'grid_cells' ) as $part ) {
			if ( ! is_array( $layout[ $part ] ?? null ) || array_values( $layout[ $part ] ) !== $layout[ $part ] ) {
				return false;
			}
		}
		$cells = array_fill( 0, count( $layout['grids'] ), 0 );
		foreach ( $layout['grid_cells'] as $cell ) {
			$grid = $cell['grid'] ?? null;
			if ( ! is_numeric( $grid ) || ! isset( $cells[ (int) $grid ] ) ) {
				return false;
			}
			++$cells[ (int) $grid ];
		}
		foreach ( $layout['widgets'] as $widget ) {
			$grid = $widget['panels_info']['grid'] ?? null;
			$cell = $widget['panels_info']['cell'] ?? null;
			if ( ! is_numeric( $grid ) || ! is_numeric( $cell ) || (int) $cell < 0 || (int) $cell >= ( $cells[ (int) $grid ] ?? 0 ) ) {
				return false;
			}
		}
		return ( $cells[0] ?? 0 ) > 0;
	}

	private function render( int $post_id, array $layout ): string {
		$before = $GLOBALS['post'] ?? null;
		// The widgets read the global post while they render.
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		try {
			$used = array();
			$html = \SiteOrigin_Panels::renderer()->render( $post_id, false, $layout, $used, true );
			return is_string( $html ) ? trim( $html ) : '';
		} catch ( \Throwable $error ) {
			return '';
		} finally {
			$GLOBALS['post'] = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}

	private function describe( int $post_id ): array {
		$post = get_post( $post_id );
		$categories = wp_get_post_terms( $post_id, 'category', array( 'fields' => 'ids' ) );
		$tags       = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'ids' ) );
		$text = static function ( string $value ): array {
			return array( 'raw' => $value, 'rendered' => $value );
		};
		return array(
			'id'             => $post_id,
			'status'         => $post->post_status,
			'link'           => (string) get_permalink( $post ),
			'slug'           => $post->post_name,
			'title'          => $text( $post->post_title ),
			'content'        => $text( $post->post_content ),
			'excerpt'        => $text( $post->post_excerpt ),
			'modified_gmt'   => $post->post_modified_gmt,
			'featured_media' => (int) get_post_thumbnail_id( $post_id ),
			'categories'     => is_wp_error( $categories ) ? array() : array_map( 'intval', $categories ),
			'tags'           => is_wp_error( $tags ) ? array() : array_map( 'intval', $tags ),
		);
	}

	private function is_marker( string $marker ): bool {
		return 1 === preg_match( '/^ld3:[A-Za-z0-9_.:-]{1,128}$/', $marker );
	}
}
