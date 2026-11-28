<?php
/**
 * SiteOrigin Page Builder publishing adapter.
 *
 * The adapter writes only the Page Builder layout and its post-content mirror.
 * It deliberately leaves every non-editor widget and its placement untouched.
 *
 * @package ld3-connector
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LD3_SiteOrigin_Integration {

	const META_KEY = 'panels_data';
	const EDITOR_WIDGET = 'SiteOrigin_Widget_Editor_Widget';


	const REST_NAMESPACE = 'ld3/v1';

	/** Register the narrow authenticated publishing surface. */
	public function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/siteorigin',
			array(
				'methods' => WP_REST_Server::READABLE,
				'callback' => array( $this, 'rest_status' ),
				'permission_callback' => array( $this, 'rest_read_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/siteorigin/posts',
			array(
				'methods' => WP_REST_Server::CREATABLE,
				'callback' => array( $this, 'rest_create_post' ),
				'permission_callback' => array( $this, 'rest_create_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/siteorigin/posts/(?P<post_id>[0-9]+)',
			array(
				'methods' => WP_REST_Server::CREATABLE,
				'callback' => array( $this, 'rest_update_post' ),
				'permission_callback' => array( $this, 'rest_update_permission' ),
			)
		);
	}

	public function rest_read_permission() {
		return current_user_can( 'edit_posts' );
	}

	public function rest_create_permission( $request ) {
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		return current_user_can( 'edit_posts' ) && ( 'publish' !== $status || current_user_can( 'publish_posts' ) );
	}

	public function rest_update_permission( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	public function rest_status() {
		return rest_ensure_response(
			array(
				'available' => $this->is_available(),
				'plugin' => 'siteorigin-panels',
				'widget' => self::EDITOR_WIDGET,
			)
		);
	}

	/** Create a post as a draft, save the builder layout and fallback, then set the requested status. */
	public function rest_create_post( $request ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'ld3_siteorigin_unavailable', __( 'SiteOrigin Page Builder and the SiteOrigin Editor widget must both be active.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$fields = $this->post_fields( $request );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$post_fields = array(
			'post_type' => 'post',
			'post_author' => get_current_user_id(),
			'post_title' => $fields['title'],
			'post_name' => $fields['slug'],
			'post_excerpt' => $fields['excerpt'],
			'post_status' => 'draft',
			'post_content' => '',
		);
		$post_id = wp_insert_post( function_exists( 'wp_slash' ) ? wp_slash( $post_fields ) : $post_fields, true );
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return is_wp_error( $post_id ) ? $post_id : new WP_Error( 'ld3_siteorigin_create_failed', __( 'WordPress could not create the post.', 'ld3-connector' ), array( 'status' => 500 ) );
		}
		$saved = $this->save_layout( $post_id, $fields['content'], $fields['marker'] );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $post_id, true );
			return $saved;
		}
		$updated = wp_update_post(
			function_exists( 'wp_slash' )
				? wp_slash( array( 'ID' => $post_id, 'post_status' => $fields['status'] ) )
				: array( 'ID' => $post_id, 'post_status' => $fields['status'] ),
			true
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			wp_delete_post( $post_id, true );
			return is_wp_error( $updated ) ? $updated : new WP_Error( 'ld3_siteorigin_publish_failed', __( 'WordPress could not set the requested post status.', 'ld3-connector' ), array( 'status' => 500 ) );
		}
		$this->assign_terms( $post_id, $fields );
		return $this->post_response( $post_id, 201 );
	}

	/** Update the editor widget only; preserve every unrelated widget and layout setting. */
	public function rest_update_post( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return new WP_Error( 'ld3_siteorigin_post_missing', __( 'The WordPress post no longer exists.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'ld3_siteorigin_forbidden', __( 'You cannot edit this WordPress post.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		if ( 'publish' === sanitize_key( (string) $request->get_param( 'status' ) ) && ! current_user_can( 'publish_posts' ) ) {
			return new WP_Error( 'ld3_siteorigin_publish_forbidden', __( 'The connected WordPress user cannot publish posts.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$fields = $this->post_fields( $request );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$previous_post = array(
			'ID' => $post_id,
			'post_title' => $post->post_title,
			'post_name' => $post->post_name,
			'post_excerpt' => $post->post_excerpt,
			'post_status' => $post->post_status,
			'post_content' => $post->post_content,
		);
		$previous_layout = get_post_meta( $post_id, self::META_KEY, true );
		$saved = $this->save_layout( $post_id, $fields['content'], $fields['marker'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$updated = wp_update_post(
			function_exists( 'wp_slash' )
				? wp_slash( array(
					'ID' => $post_id,
					'post_title' => $fields['title'],
					'post_name' => $fields['slug'],
					'post_excerpt' => $fields['excerpt'],
					'post_status' => $fields['status'],
				) )
				: array(
					'ID' => $post_id,
					'post_title' => $fields['title'],
					'post_name' => $fields['slug'],
					'post_excerpt' => $fields['excerpt'],
					'post_status' => $fields['status'],
				),
			true
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			wp_update_post( function_exists( 'wp_slash' ) ? wp_slash( $previous_post ) : $previous_post );
			$this->restore_layout( $post_id, $previous_layout );
			return is_wp_error( $updated ) ? $updated : new WP_Error( 'ld3_siteorigin_update_failed', __( 'WordPress could not update the post.', 'ld3-connector' ), array( 'status' => 500 ) );
		}
		$this->assign_terms( $post_id, $fields );
		return $this->post_response( $post_id, 200 );
	}

	private function post_fields( $request ) {
		$title = $request->get_param( 'title' );
		$content = $request->get_param( 'content' );
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( ! is_string( $title ) || '' === trim( $title ) || ! is_string( $content ) ) {
			return new WP_Error( 'ld3_siteorigin_payload_invalid', __( 'A post title and HTML content are required.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( $status, array( 'draft', 'pending', 'private', 'publish' ), true ) ) {
			return new WP_Error( 'ld3_siteorigin_status_invalid', __( 'The requested WordPress post status is not supported.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$categories = $request->get_param( 'categories' );
		$tags = $request->get_param( 'tags' );
		return array(
			'title' => sanitize_text_field( $title ),
			'slug' => sanitize_title( (string) $request->get_param( 'slug' ) ),
			'excerpt' => sanitize_textarea_field( (string) $request->get_param( 'excerpt' ) ),
			'status' => $status,
			'content' => $content,
			'marker' => (string) $request->get_param( 'marker' ),
			'categories' => is_array( $categories ) ? array_values( array_unique( array_filter( array_map( 'absint', $categories ) ) ) ) : array(),
			'tags' => is_array( $tags ) ? array_values( array_unique( array_filter( array_map( 'absint', $tags ) ) ) ) : array(),
			'featured_media' => absint( $request->get_param( 'featured_media' ) ),
		);
	}

	private function assign_terms( $post_id, $fields ) {
		if ( ! empty( $fields['categories'] ) && function_exists( 'wp_set_post_categories' ) ) {
			wp_set_post_categories( $post_id, $fields['categories'], false );
		}
		if ( ! empty( $fields['tags'] ) && function_exists( 'wp_set_post_terms' ) ) {
			wp_set_post_terms( $post_id, $fields['tags'], 'post_tag', false );
		}
		if ( ! empty( $fields['featured_media'] ) && function_exists( 'set_post_thumbnail' ) ) {
			set_post_thumbnail( $post_id, $fields['featured_media'] );
		}
	}

	private function post_response( $post_id, $status ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'ld3_siteorigin_readback_failed', __( 'WordPress could not read the saved post back.', 'ld3-connector' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response(
			array(
				'id' => (int) $post->ID,
				'status' => (string) $post->post_status,
				'link' => get_permalink( $post_id ),
				'slug' => (string) $post->post_name,
				'title' => array( 'raw' => (string) $post->post_title, 'rendered' => (string) $post->post_title ),
				'content' => array( 'raw' => (string) $post->post_content, 'rendered' => (string) $post->post_content ),
				'excerpt' => array( 'raw' => (string) $post->post_excerpt, 'rendered' => (string) $post->post_excerpt ),
				'modified_gmt' => isset( $post->post_modified_gmt ) ? (string) $post->post_modified_gmt : '',
				'featured_media' => function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $post_id ) : 0,
			),
			$status
		);
	}

	/**
	 * SiteOrigin Page Builder and the SiteOrigin Editor widget must both be registered.
	 *
	 * @return bool
	 */
	public function is_available() {
		return class_exists( 'SiteOrigin_Panels' )
			&& class_exists( self::EDITOR_WIDGET )
			&& is_callable( array( 'SiteOrigin_Panels', 'renderer' ) );
	}

	/**
	 * Build a layout or update the first SiteOrigin Editor widget in an existing layout.
	 *
	 * @param string     $html       Sanitized article HTML.
	 * @param array|null $panels_data Existing layout, or null for a new post.
	 * @param string     $marker     LD3 retry marker without HTML comment delimiters.
	 * @return array|WP_Error
	 */
	public function layout_with_content( $html, $panels_data = null, $marker = '' ) {
		if ( ! $this->is_available() ) {
			return new WP_Error(
				'ld3_siteorigin_unavailable',
				__( 'SiteOrigin Page Builder and the SiteOrigin Editor widget must both be active.', 'ld3-connector' ),
				array( 'status' => 409 )
			);
		}

		$html = wp_kses_post( (string) $html );
		$marker = $this->clean_marker( $marker );
		if ( '' !== $marker ) {
			$html = rtrim( $html ) . "\n<!-- " . $marker . ' -->';
		}

		if ( null === $panels_data || false === $panels_data || array() === $panels_data ) {
			$panels_data = array(
				'widgets'    => array(),
				'grids'      => array(
					array(
						'cells' => 1,
						'style' => array(),
					),
				),
				'grid_cells' => array(
					array(
						'grid'   => 0,
						'index'  => 0,
						'weight' => 1,
						'style'  => array(),
					),
				),
			);
		} else {
			if ( ! isset( $panels_data['widgets'] ) ) {
				$panels_data['widgets'] = array();
			}
			if ( ! $this->valid_layout( $panels_data ) ) {
				return new WP_Error(
				'ld3_siteorigin_layout_invalid',
				__( 'The existing SiteOrigin layout is incomplete or invalid; it was not changed.', 'ld3-connector' ),
					array( 'status' => 409 )
				);
			}
		}

		$target = null;
		foreach ( $panels_data['widgets'] as $index => $widget ) {
			$info = $widget['panels_info'] ?? $widget['info'] ?? array();
			if ( isset( $info['class'] ) && self::EDITOR_WIDGET === $info['class'] ) {
				$target = $index;
				break;
			}
		}

		if ( null !== $target ) {
			$widget = $panels_data['widgets'][ $target ];
			$widget['title'] = isset( $widget['title'] ) ? $widget['title'] : '';
			$widget['text'] = $html;
			$widget['text_selected_editor'] = isset( $widget['text_selected_editor'] ) ? $widget['text_selected_editor'] : 'tinymce';
			$widget['autop'] = false;
			$widget['_sow_form_id'] = isset( $widget['_sow_form_id'] ) && is_string( $widget['_sow_form_id'] ) && '' !== $widget['_sow_form_id']
				? $widget['_sow_form_id']
				: $this->form_id();
			$widget['_sow_form_timestamp'] = (int) round( microtime( true ) * 1000 );
			$info = isset( $widget['panels_info'] ) && is_array( $widget['panels_info'] )
				? $widget['panels_info']
				: ( isset( $widget['info'] ) && is_array( $widget['info'] ) ? $widget['info'] : array() );
			unset( $widget['info'] );
			$info['class'] = self::EDITOR_WIDGET;
			$info['raw'] = isset( $info['raw'] ) ? (bool) $info['raw'] : false;
			$info['widget_id'] = isset( $info['widget_id'] ) && is_string( $info['widget_id'] ) && '' !== $info['widget_id']
				? $info['widget_id']
				: $this->uuid();
			$widget['panels_info'] = $info;
			$panels_data['widgets'][ $target ] = $widget;
			return $panels_data;
		}

		// If a valid builder layout exists but has no editor widget, append one to its first cell.
		// Existing HTML, ad, embed and other widgets are preserved byte-for-byte in the layout array.
		if ( empty( $panels_data['grid_cells'] ) ) {
			$grid_index = count( $panels_data['grids'] );
			$panels_data['grids'][] = array( 'cells' => 1, 'style' => array() );
			$panels_data['grid_cells'][] = array(
				'grid'   => $grid_index,
				'index'  => 0,
				'weight' => 1,
				'style'  => array(),
			);
			$cell_index = 0;
		} else {
			$cell_index = 0;
		}
		$cell = $panels_data['grid_cells'][ $cell_index ];
		$grid = (int) $cell['grid'];
		$cell_in_grid = 0;
		foreach ( array_slice( $panels_data['grid_cells'], 0, $cell_index ) as $previous_cell ) {
			if ( (int) $previous_cell['grid'] === $grid ) {
				++$cell_in_grid;
			}
		}
		$widget_id = count( $panels_data['widgets'] );
		$used_ids = array();
		foreach ( $panels_data['widgets'] as $existing_widget ) {
			$existing_info = $existing_widget['panels_info'] ?? $existing_widget['info'] ?? array();
			if ( isset( $existing_info['id'] ) ) {
				$used_ids[] = (int) $existing_info['id'];
			}
		}
		while ( in_array( $widget_id, $used_ids, true ) ) {
			++$widget_id;
		}
		$panels_data['widgets'][] = array(
			'title'                  => '',
			'text'                   => $html,
			'text_selected_editor'   => 'tinymce',
			'autop'                  => false,
			'_sow_form_id'           => $this->form_id(),
			'_sow_form_timestamp'    => (int) round( microtime( true ) * 1000 ),
			'panels_info'             => array(
				'class'     => self::EDITOR_WIDGET,
				'raw'       => false,
				'grid'      => $grid,
				'cell'      => $cell_in_grid,
				'id'        => $widget_id,
				'widget_id' => $this->uuid(),
				'style'     => array(),
			),
		);

		return $panels_data;
	}

	/**
	 * Store the Page Builder layout and the rendered fallback post_content mirror.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $html    Article HTML.
	 * @param string $marker  LD3 marker.
	 * @return true|WP_Error
	 */
	public function save_layout( $post_id, $html, $marker = '' ) {
		$post_id = absint( $post_id );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'ld3_siteorigin_forbidden', __( 'You cannot edit this WordPress post.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$previous = get_post_meta( $post_id, self::META_KEY, true );
		$existing = is_array( $previous ) && ! empty( $previous ) ? $previous : null;
		$layout = $this->layout_with_content( $html, $existing, $marker );
		if ( is_wp_error( $layout ) ) {
			return $layout;
		}

		$stored = update_post_meta( $post_id, self::META_KEY, function_exists( 'wp_slash' ) ? wp_slash( $layout ) : $layout );
		if ( false === $stored && $layout !== get_post_meta( $post_id, self::META_KEY, true ) ) {
			return new WP_Error( 'ld3_siteorigin_store_failed', __( 'WordPress did not store the SiteOrigin layout.', 'ld3-connector' ), array( 'status' => 500 ) );
		}

		$rendered = $this->render( $post_id, $layout );
		if ( is_wp_error( $rendered ) ) {
			$this->restore_layout( $post_id, $previous );
			return $rendered;
		}
		$updated = wp_update_post(
			function_exists( 'wp_slash' )
				? wp_slash( array( 'ID' => $post_id, 'post_content' => $rendered ) )
				: array( 'ID' => $post_id, 'post_content' => $rendered ),
			true
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			$this->restore_layout( $post_id, $previous );
			return is_wp_error( $updated )
				? $updated
				: new WP_Error( 'ld3_siteorigin_content_failed', __( 'WordPress did not store the rendered SiteOrigin fallback.', 'ld3-connector' ), array( 'status' => 500 ) );
		}
		return true;
	}

	/**
	 * Render with SiteOrigin's own renderer, then include its optional copied CSS just as its editor does.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $layout Canonical layout.
	 * @return string|WP_Error
	 */
	private function render( $post_id, $layout ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'ld3_siteorigin_unavailable', __( 'The SiteOrigin renderer is unavailable.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'ld3_siteorigin_post_missing', __( 'The WordPress post no longer exists.', 'ld3-connector' ), array( 'status' => 404 ) );
		}

		global $post;
		$previous_post = isset( $post ) ? $post : null;
		$post = get_post( $post_id );
		try {
			$renderer = SiteOrigin_Panels::renderer();
			$layout_data = array();
			$html = $renderer->render( $post_id, false, $layout, $layout_data );
			if ( ! is_string( $html ) || '' === trim( $html ) ) {
				return new WP_Error( 'ld3_siteorigin_render_failed', __( 'SiteOrigin could not render the saved layout.', 'ld3-connector' ), array( 'status' => 500 ) );
			}
			if ( function_exists( 'siteorigin_panels_setting' ) && siteorigin_panels_setting( 'copy-styles' ) && method_exists( $renderer, 'generate_css' ) ) {
				$css = $renderer->generate_css( $post_id, $layout, $layout_data );
				if ( is_string( $css ) && '' !== trim( $css ) && method_exists( 'SiteOrigin_Panels', 'front_css_url' ) ) {
					$html .= "\n\n<style type=\"text/css\" class=\"panels-style\" data-panels-style-for-post=\"" . (int) $post_id . "\">";
					$html .= '@import url(' . esc_url( SiteOrigin_Panels::front_css_url() ) . '); ' . $css;
					$html .= '</style>';
				}
			}
			return $html;
		} catch ( Throwable $error ) {
			return new WP_Error( 'ld3_siteorigin_render_failed', __( 'SiteOrigin could not render the saved layout.', 'ld3-connector' ), array( 'status' => 500 ) );
		} finally {
			$post = $previous_post;
		}
	}

	private function restore_layout( $post_id, $previous ) {
		if ( is_array( $previous ) && ! empty( $previous ) ) {
			update_post_meta( $post_id, self::META_KEY, function_exists( 'wp_slash' ) ? wp_slash( $previous ) : $previous );
		} else {
			delete_post_meta( $post_id, self::META_KEY );
		}
	}

	/**
	 * WordPress stores row/cell/widget references by index. Refuse malformed layouts rather than replacing them.
	 */
	private function valid_layout( $layout ) {
		if ( ! is_array( $layout ) || ! isset( $layout['grids'], $layout['grid_cells'], $layout['widgets'] )
			|| ! is_array( $layout['grids'] ) || ! is_array( $layout['grid_cells'] ) || ! is_array( $layout['widgets'] ) ) {
			return false;
		}
		foreach ( array( $layout['grids'], $layout['grid_cells'], $layout['widgets'] ) as $list ) {
			if ( ! $this->is_list( $list ) ) {
				return false;
			}
		}
		$row_count = count( $layout['grids'] );
		$cells_per_row = array_fill( 0, max( $row_count, 1 ), 0 );
		foreach ( $layout['grids'] as $row ) {
			if ( ! is_array( $row ) ) {
				return false;
			}
		}
		foreach ( $layout['grid_cells'] as $cell ) {
			if ( ! is_array( $cell ) || ! isset( $cell['grid'] ) || ! is_numeric( $cell['grid'] ) ) {
				return false;
			}
			$grid = (int) $cell['grid'];
			if ( $grid < 0 || $grid >= $row_count ) {
				return false;
			}
			++$cells_per_row[ $grid ];
		}
		foreach ( $layout['widgets'] as $widget ) {
			$info = is_array( $widget ) ? ( $widget['panels_info'] ?? $widget['info'] ?? null ) : null;
			if ( ! is_array( $info ) || ! isset( $info['grid'], $info['cell'] ) || ! is_numeric( $info['grid'] ) || ! is_numeric( $info['cell'] ) ) {
				return false;
			}
			$grid = (int) $info['grid'];
			$cell = (int) $info['cell'];
			if ( $grid < 0 || $grid >= $row_count || $cell < 0 || $cell >= $cells_per_row[ $grid ] ) {
				return false;
			}
		}
		return true;
	}

	private function is_list( $value ) {
		return is_array( $value ) && ( empty( $value ) || array_keys( $value ) === range( 0, count( $value ) - 1 ) );
	}

	private function clean_marker( $marker ) {
		$marker = sanitize_text_field( (string) $marker );
		return preg_match( '/^ld3:[A-Za-z0-9_.:-]{1,128}$/', $marker ) ? $marker : '';
	}

	private function form_id() {
		return bin2hex( random_bytes( 16 ) );
	}

	private function uuid() {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}
		$bytes = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		$hex = bin2hex( $bytes );
		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
	}
}
