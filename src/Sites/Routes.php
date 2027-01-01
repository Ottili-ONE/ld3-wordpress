<?php
namespace Ottili\LD3\Connector\Sites;

use Ottili\LD3\Connector\Support\Activity;

defined( 'ABSPATH' ) || exit;

/**
 * What LD3 Sites calls. WordPress stays the master here: every change names the content it was based on, and is refused
 * when that is not what the page holds any more.
 */
final class Routes {

	/** @var Access */
	private $access;
	/** @var Preview */
	private $preview;
	/** @var Activity */
	private $activity;
	/** @var Export */
	private $export;

	public function __construct( Access $access, Preview $preview, Activity $activity, Export $export ) {
		$this->access   = $access;
		$this->preview  = $preview;
		$this->activity = $activity;
		$this->export   = $export;
	}

	public function register(): void {
		$text = array( 'type' => 'string', 'required' => true );
		$page = '/pages/(?P<id>\d+)';
		$this->route( 'GET', '', array( $this, 'site' ) );
		$this->route( 'GET', '/pages', array( $this, 'pages' ), array( 'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ) ) );
		$this->route( 'GET', $page, array( $this, 'page' ) );
		$this->route( 'PUT', $page, array( $this, 'save' ), array( 'expected' => $text, 'content' => $text, 'title' => array( 'type' => 'string' ) ) );
		$this->route( 'POST', $page . '/preview', array( $this, 'preview' ), array( 'content' => $text, 'title' => array( 'type' => 'string' ) ) );
		$this->route( 'GET', '/menus', array( $this, 'menus' ) );
		$this->route( 'POST', '/media', array( $this, 'media' ), array( 'name' => $text, 'alt' => array( 'type' => 'string', 'default' => '' ), 'data' => $text ) );
		$part = array(
			'after' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
			'limit' => array( 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200 ),
			// Without the work of page builders and shortcodes, for a page that breaks the answer otherwise.
			'plain' => array( 'type' => 'boolean', 'default' => false ),
		);
		$this->route( 'GET', '/export', array( $this->export, 'overview' ) );
		$this->route( 'GET', '/export/(?P<kind>page|post)', array( $this->export, 'entries' ), $part );
		$this->route( 'GET', '/export/(?P<kind>category|tag)', array( $this->export, 'terms' ), $part );
		$this->route( 'GET', '/export/media', array( $this->export, 'media' ), $part );
		$this->route( 'GET', '/export/redirects', array( $this->export, 'redirects' ) );
		$this->route(
			'POST',
			'/disconnect',
			function (): array {
				$this->access->revoke();
				$this->activity->add( 'sites_disconnected' );
				return array( 'disconnected' => true );
			}
		);
	}

	public function site(): array {
		return array(
			'name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'tagline'    => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'url'        => home_url( '/' ),
			'locale'     => str_replace( '_', '-', get_locale() ),
			'timezone'   => wp_timezone_string(),
			'front_page' => 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0,
			'posts_page' => (int) get_option( 'page_for_posts' ),
			'logo'       => (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' ),
			'plugin'     => LD3_CONNECTOR_VERSION,
			'wordpress'  => get_bloginfo( 'version' ),
			'theme'      => wp_get_theme()->get( 'Name' ),
			'can'        => array( 'edit' => current_user_can( 'edit_others_pages' ), 'publish' => current_user_can( 'publish_pages' ), 'upload' => current_user_can( 'upload_files' ) ),
		);
	}

	public function pages( \WP_REST_Request $request ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page' => 100,
				'paged'          => (int) $request['page'],
				'orderby'        => array( 'post_type' => 'ASC', 'menu_order' => 'ASC', 'ID' => 'ASC' ),
				// Without this WordPress puts sticky posts before the pages and repeats them on the first part.
				'ignore_sticky_posts' => true,
			)
		);
		$rows  = array_filter( $query->posts, static function ( \WP_Post $post ): bool { return current_user_can( 'edit_post', $post->ID ); } );
		return array( 'pages' => array_values( array_map( array( $this, 'describe' ), $rows ) ), 'more' => (int) $request['page'] < (int) $query->max_num_pages );
	}

	/** @return array|\WP_Error */
	public function page( \WP_REST_Request $request ) {
		$post = $this->find( (int) $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return $this->describe( $post ) + array(
			'content'    => $post->post_content,
			'rendered'   => self::rendered( $post ),
			'excerpt'    => $post->post_excerpt,
			'image'      => (string) get_the_post_thumbnail_url( $post, 'full' ),
			'categories' => wp_get_post_terms( $post->ID, 'category', array( 'fields' => 'names' ) ),
			'tags'       => wp_get_post_terms( $post->ID, 'post_tag', array( 'fields' => 'names' ) ),
		);
	}

	/** @return array|\WP_Error */
	public function save( \WP_REST_Request $request ) {
		$post = $this->find( (int) $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! in_array( Builder::of( $post ), array( 'blocks', 'classic' ), true ) ) {
			return new \WP_Error( 'ld3_page_read_only', __( 'This page was made with a page builder and cannot be changed here.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		if ( 'publish' === $post->post_status && ! current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts ) ) {
			return new \WP_Error( 'ld3_not_allowed', __( 'You are not allowed to publish here.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		if ( ! hash_equals( self::hash( $post ), (string) $request['expected'] ) ) {
			return new \WP_Error( 'ld3_page_changed', __( 'The page has been changed in the meantime.', 'ld3-connector' ), array( 'status' => 409, 'hash' => self::hash( $post ) ) );
		}
		$before = array( 'post_content' => $post->post_content, 'post_title' => $post->post_title );
		$wanted = array( 'post_content' => (string) $request['content'], 'post_title' => null === $request['title'] ? $post->post_title : (string) $request['title'] );
		// Asked before writing, so the filtered version never goes online or into the revisions.
		if ( ! self::accepted( $wanted['post_content'], $wanted['post_title'] ) ) {
			return self::filtered();
		}
		wp_save_post_revision( $post->ID ); // The state before, also if it was written without a revision.
		// An empty template leaves the stored one alone. One the theme no longer has would fail the call after the write.
		$done = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'page_template' => '' ) + $wanted ), true );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		clean_post_cache( $post->ID );
		$after = get_post( $post->ID );
		// WordPress removes HTML that the person may not write. Half a change is none, so the page goes back as it was.
		if ( $after->post_content !== $wanted['post_content'] || $after->post_title !== $wanted['post_title'] ) {
			global $wpdb;
			$wpdb->update( $wpdb->posts, $before, array( 'ID' => $post->ID ) );
			clean_post_cache( $post->ID );
			return self::filtered();
		}
		$this->activity->add( 'sites_page_saved', $after->post_title );
		return $this->describe( $after );
	}

	/** @return array|\WP_Error */
	public function preview( \WP_REST_Request $request ) {
		$post = $this->find( (int) $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$title = null === $request['title'] ? $post->post_title : (string) $request['title'];
		// A preview runs in the visitor's browser like the page itself, so it takes nothing a save would not.
		if ( ! self::accepted( (string) $request['content'], $title ) ) {
			return self::filtered();
		}
		return array(
			'url'        => $this->preview->address( $post, (string) $request['content'], $title ),
			'expires_in' => Preview::TTL,
		);
	}

	/** Would WordPress store this as it is for the connected person? */
	private static function accepted( string $content, string $title ): bool {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return true;
		}
		return wp_unslash( apply_filters( 'content_save_pre', wp_slash( $content ) ) ) === $content // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter.
			&& wp_unslash( apply_filters( 'title_save_pre', wp_slash( $title ) ) ) === $title; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	private static function filtered(): \WP_Error {
		return new \WP_Error( 'ld3_content_filtered', __( 'WordPress does not accept this content from the connected person.', 'ld3-connector' ), array( 'status' => 422 ) );
	}

	/** The menus as trees, and the theme locations that show them. */
	public function menus(): array {
		$menus = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = array();
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				$items[] = array(
					'id'      => (int) $item->ID,
					'parent'  => (int) $item->menu_item_parent,
					'label'   => wp_specialchars_decode( wp_strip_all_tags( $item->title ), ENT_QUOTES ),
					'url'     => (string) $item->url,
					'page_id' => 'post_type' === $item->type ? (int) $item->object_id : 0,
				);
			}
			$menus[] = array( 'name' => wp_specialchars_decode( $menu->name, ENT_QUOTES ), 'locations' => array_keys( array_filter( get_nav_menu_locations(), static function ( $id ) use ( $menu ): bool { return (int) $id === $menu->term_id; } ) ), 'items' => $items );
		}
		// Block themes keep their menus as posts.
		foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 10 ) ) as $navigation ) {
			$items = array();
			$this->links( parse_blocks( $navigation->post_content ), 0, $items );
			$menus[] = array( 'name' => $navigation->post_title, 'locations' => array(), 'items' => $items );
		}
		return array( 'menus' => $menus );
	}

	private function links( array $blocks, int $parent, array &$items ): void {
		foreach ( $blocks as $block ) {
			if ( 'core/page-list' === $block['blockName'] ) {
				foreach ( get_pages( array( 'parent' => 0, 'sort_column' => 'menu_order,post_title', 'number' => 20 ) ) as $page ) {
					$items[] = array( 'id' => count( $items ) + 1, 'parent' => $parent, 'label' => $page->post_title, 'url' => get_permalink( $page ), 'page_id' => $page->ID );
				}
			}
			if ( ! in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true ) ) {
				continue;
			}
			$id      = count( $items ) + 1;
			$items[] = array(
				'id'      => $id,
				'parent'  => $parent,
				'label'   => wp_specialchars_decode( wp_strip_all_tags( (string) ( $block['attrs']['label'] ?? '' ) ), ENT_QUOTES ),
				'url'     => (string) ( $block['attrs']['url'] ?? '' ),
				'page_id' => 'post-type' === ( $block['attrs']['kind'] ?? '' ) ? (int) ( $block['attrs']['id'] ?? 0 ) : 0,
			);
			$this->links( $block['innerBlocks'], $id, $items );
		}
	}

	/** @return array|\WP_Error */
	public function media( \WP_REST_Request $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'ld3_not_allowed', __( 'You are not allowed to upload files here.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$bytes = base64_decode( (string) $request['data'], true );
		$kinds = array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' );
		$info  = false === $bytes ? false : getimagesizefromstring( $bytes );
		$kind  = is_array( $info ) ? array_search( $info['mime'], $kinds, true ) : false;
		if ( false === $kind ) {
			return new \WP_Error( 'ld3_not_an_image', __( 'This is not an image that can be used here.', 'ld3-connector' ), array( 'status' => 422 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$stored = wp_upload_bits( sanitize_file_name( pathinfo( (string) $request['name'], PATHINFO_FILENAME ) ) . '.' . $kind, null, $bytes );
		if ( ! empty( $stored['error'] ) ) {
			return new \WP_Error( 'ld3_upload_failed', $stored['error'], array( 'status' => 500 ) );
		}
		$id = wp_insert_attachment( array( 'post_mime_type' => $kinds[ $kind ], 'post_title' => sanitize_text_field( pathinfo( (string) $request['name'], PATHINFO_FILENAME ) ), 'post_status' => 'inherit' ), $stored['file'], 0, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $stored['file'] ) );
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( (string) $request['alt'] ) ) );
		return array( 'id' => $id, 'url' => (string) wp_get_attachment_url( $id ), 'width' => $info[0], 'height' => $info[1] );
	}

	private function describe( \WP_Post $post ): array {
		$builder = Builder::of( $post );
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'title'    => $post->post_title,
			'slug'     => $post->post_name,
			'parent'   => $post->post_parent,
			'url'      => (string) get_permalink( $post ),
			'status'   => $post->post_status,
			'modified' => (string) get_post_modified_time( 'c', true, $post ),
			'builder'  => $builder,
			'editable' => in_array( $builder, array( 'blocks', 'classic' ), true ),
			'hash'     => self::hash( $post ),
		);
	}

	private static function hash( \WP_Post $post ): string {
		return hash( 'sha256', $post->post_title . "\0" . $post->post_content );
	}

	/** What a visitor sees as the content of the page, also for page builders. */
	public static function rendered( \WP_Post $post ): string {
		$before          = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- builders look here, put back below.
		setup_postdata( $post );
		$level = ob_get_level();
		ob_start();
		try {
			return (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		} finally {
			// Also when a shortcode of another plugin fails half-way.
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			$GLOBALS['post'] = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			if ( $before instanceof \WP_Post ) {
				setup_postdata( $before );
			}
		}
	}

	/** @return \WP_Post|\WP_Error */
	private function find( int $id ) {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'ld3_page_missing', __( 'This page does not exist.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	private function route( string $method, string $path, callable $callback, array $args = array() ): void {
		register_rest_route(
			'ld3/v1',
			'/sites' . $path,
			array(
				'methods'             => $method,
				'callback'            => $callback,
				'args'                => $args,
				'permission_callback' => function (): bool {
					return $this->access->granted() && current_user_can( 'edit_pages' );
				},
			)
		);
	}
}
