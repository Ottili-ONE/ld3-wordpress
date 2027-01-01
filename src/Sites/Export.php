<?php
namespace Ottili\LD3\Connector\Sites;

use Ottili\LD3\Connector\Bridge\Registry;
use Ottili\LD3\Connector\Bridge\Seo\Seo_Bridge;
use Ottili\LD3\Connector\Support\Activity;

defined( 'ABSPATH' ) || exit;

/**
 * What LD3 Sites reads to move this website: everything the person who made the key may edit, also drafts and private
 * pages. Nothing here changes the website.
 *
 * Lists go by ID and not by page number, so that nothing is lost or read twice when somebody works here meanwhile. A list
 * may end early, because page builders take their time; `next` says where to go on, and null that there is no more.
 */
final class Export {

	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );
	const SECONDS  = 8;

	/** @var Registry */
	private $bridges;
	/** @var Activity */
	private $activity;

	public function __construct( Registry $bridges, Activity $activity ) {
		$this->bridges  = $bridges;
		$this->activity = $activity;
	}

	/** How much there is, and what this website does that LD3 Sites does not know. */
	public function overview(): array {
		$counts = array();
		foreach ( array( 'page', 'post' ) as $type ) {
			$all             = (array) wp_count_posts( $type );
			$counts[ $type ] = array_map( 'intval', array_intersect_key( $all, array_flip( self::STATUSES ) ) );
		}
		$types = array();
		foreach ( get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' ) as $type ) {
			$number = (int) ( wp_count_posts( $type->name )->publish ?? 0 );
			if ( $number > 0 ) {
				$types[] = array( 'type' => $type->name, 'label' => wp_specialchars_decode( (string) $type->labels->name, ENT_QUOTES ), 'count' => $number );
			}
		}
		$images = 0;
		foreach ( (array) wp_count_attachments( 'image' ) as $status => $number ) {
			$images += 'trash' === $status ? 0 : (int) $number;
		}
		$this->activity->add( 'sites_export' );
		return array(
			'counts'     => $counts,
			'images'     => $images,
			'categories' => (int) wp_count_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) ),
			'tags'       => (int) wp_count_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false ) ),
			'comments'   => (int) wp_count_comments()->approved,
			'types'      => $types,
			'namespaces' => array_values( rest_get_server()->get_namespaces() ),
		);
	}

	public function entries( \WP_REST_Request $request ): array {
		global $wpdb;
		$until = microtime( true ) + self::SECONDS;
		$limit = (int) $request['limit'];
		$marks = implode( ', ', array_fill( 0, count( self::STATUSES ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery -- only placeholders are put together.
		$ids   = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ($marks) AND ID > %d ORDER BY ID LIMIT %d", array_merge( array( $request['kind'] ), self::STATUSES, array( (int) $request['after'], $limit ) ) ) ) );
		_prime_post_caches( $ids );
		$items = array();
		$last  = 0;
		foreach ( $ids as $id ) {
			if ( $last && microtime( true ) >= $until ) {
				break;
			}
			$last = $id;
			$post = get_post( $id );
			if ( $post instanceof \WP_Post && current_user_can( 'edit_post', $id ) ) {
				$items[] = $this->entry( $post, (bool) $request['plain'] );
			}
		}
		return self::part( $items, $last, $ids, $limit );
	}

	public function media( \WP_REST_Request $request ): array {
		global $wpdb;
		$limit = (int) $request['limit'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids   = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ('inherit', 'private') AND ID > %d ORDER BY ID LIMIT %d", (int) $request['after'], $limit ) ) );
		_prime_post_caches( $ids );
		$items = array();
		foreach ( $ids as $id ) {
			$url = (string) wp_get_attachment_url( $id );
			if ( '' === $url || ! current_user_can( 'read_post', $id ) ) {
				continue;
			}
			$sizes = array();
			foreach ( array_keys( (array) ( wp_get_attachment_metadata( $id )['sizes'] ?? array() ) ) as $size ) {
				$image = wp_get_attachment_image_src( $id, $size );
				if ( $image && $image[0] !== $url ) {
					$sizes[] = $image[0];
				}
			}
			$items[] = array(
				'id'    => $id,
				'url'   => $url,
				'alt'   => self::text( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
				'mime'  => (string) get_post_mime_type( $id ),
				'sizes' => array_values( array_unique( $sizes ) ),
			);
		}
		return self::part( $items, $ids ? end( $ids ) : 0, $ids, $limit );
	}

	public function terms( \WP_REST_Request $request ): array {
		global $wpdb;
		$limit    = (int) $request['limit'];
		$taxonomy = 'tag' === $request['kind'] ? 'post_tag' : 'category';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids      = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND term_id > %d ORDER BY term_id LIMIT %d", $taxonomy, (int) $request['after'], $limit ) ) );
		$items    = array();
		foreach ( $ids as $id ) {
			$term = get_term( $id, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$url     = get_term_link( $term );
				$items[] = array( 'id' => $id, 'name' => self::text( $term->name ), 'slug' => rawurldecode( $term->slug ), 'url' => is_wp_error( $url ) ? '' : $url, 'parent' => (int) $term->parent );
			}
		}
		return self::part( $items, $ids ? end( $ids ) : 0, $ids, $limit );
	}

	/** Old addresses that lead somewhere else today. Rules with patterns or conditions are only counted. */
	public function redirects(): array {
		global $wpdb;
		$rules = array();
		$other = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( current_user_can( 'manage_options' ) ) {
			$table = $wpdb->prefix . 'redirection_items';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
				foreach ( $wpdb->get_results( "SELECT url, action_data, action_type, match_type, regex FROM `$table` WHERE status = 'enabled' ORDER BY position, id LIMIT 5000" ) as $rule ) { // phpcs:ignore WordPress.DB.PreparedSQL
					if ( $rule->regex || 'url' !== $rule->match_type || 'url' !== $rule->action_type || ! is_string( $rule->action_data ) ) {
						++$other;
						continue;
					}
					$rules[] = array( 'from' => (string) $rule->url, 'to' => $rule->action_data );
				}
			}
			$table = $wpdb->prefix . 'rank_math_redirections';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
				foreach ( $wpdb->get_results( "SELECT sources, url_to FROM `$table` WHERE status = 'active' ORDER BY id LIMIT 5000" ) as $rule ) { // phpcs:ignore WordPress.DB.PreparedSQL
					$sources = is_serialized( $rule->sources ) ? unserialize( $rule->sources, array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
					foreach ( is_array( $sources ) ? $sources : array() as $source ) {
						if ( 'exact' !== ( $source['comparison'] ?? '' ) || '' === (string) $rule->url_to ) {
							++$other;
							continue;
						}
						$rules[] = array( 'from' => '/' . ltrim( (string) $source['pattern'], '/' ), 'to' => (string) $rule->url_to );
					}
				}
			}
		}
		// WordPress itself remembers the addresses an article had before.
		foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_value AS slug FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_wp_old_slug' AND m.meta_value <> '' AND p.post_type = 'post' AND p.post_status = 'publish' ORDER BY m.meta_id LIMIT 5000" ) as $old ) {
			$now  = (string) get_permalink( (int) $old->post_id );
			$path = (string) wp_parse_url( $now, PHP_URL_PATH );
			$slug = (string) get_post_field( 'post_name', (int) $old->post_id );
			$from = preg_replace( '#(^|/)' . preg_quote( $slug, '#' ) . '(/?)$#', '${1}' . addcslashes( $old->slug, '\\$' ) . '${2}', $path );
			if ( '' !== $slug && is_string( $from ) && $from !== $path ) {
				$rules[] = array( 'from' => rawurldecode( $from ), 'to' => $now );
			}
		}
		// phpcs:enable
		return array( 'redirects' => $rules, 'other' => $other );
	}

	private function entry( \WP_Post $post, bool $plain ): array {
		$content = null;
		if ( ! $plain ) {
			try {
				$content = Routes::rendered( $post );
			} catch ( \Throwable $error ) {
				$content = null; // A broken shortcode of another plugin. The text of the page is still worth having.
			}
		}
		$terms = static function ( string $taxonomy ) use ( $post ): array {
			$found = 'post' === $post->post_type ? wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) ) : array();
			return is_wp_error( $found ) ? array() : array_map( 'intval', $found );
		};
		$time  = static function ( string $gmt ): string {
			return 0 === strpos( $gmt, '0000' ) ? '' : mysql2date( 'Y-m-d\TH:i:s\Z', $gmt, false );
		};
		return array(
			'id'         => $post->ID,
			'type'       => $post->post_type,
			'status'     => $post->post_status,
			'protected'  => '' !== $post->post_password,
			'title'      => self::text( $post->post_title ),
			'slug'       => rawurldecode( $post->post_name ),
			'parent'     => $post->post_parent,
			'url'        => (string) get_permalink( $post ),
			'builder'    => Builder::of( $post ),
			'content'    => $content ?? wpautop( strip_shortcodes( $post->post_content ) ),
			'rendered'   => null !== $content,
			'excerpt'    => self::text( $post->post_excerpt ),
			'published'  => $time( $post->post_date_gmt ),
			'modified'   => $time( $post->post_modified_gmt ),
			'image'      => (int) get_post_thumbnail_id( $post ),
			'categories' => $terms( 'category' ),
			'tags'       => $terms( 'post_tag' ),
			'seo'        => $this->seo( $post ),
		);
	}

	/** The texts somebody wrote for this page. What the SEO plugin makes up by a pattern is left to LD3 Sites. */
	private function seo( \WP_Post $post ): array {
		$none   = array( 'title' => '', 'description' => '', 'noindex' => false );
		$bridge = $this->bridges->get( 'seo' );
		$found  = $bridge instanceof Seo_Bridge ? $bridge->read( $post->ID ) : null;
		if ( ! is_array( $found ) ) {
			return $none;
		}
		$text = static function ( string $field ) use ( $found, $post ): string {
			$value = (string) ( $found['metadata'][ $field ] ?? '' );
			if ( '' === $value ) {
				return '';
			}
			if ( 'yoast' === $found['provider'] && function_exists( 'wpseo_replace_vars' ) ) {
				$value = (string) wpseo_replace_vars( $value, $post );
			} elseif ( 'rank_math' === $found['provider'] && is_callable( array( 'RankMath\Helper', 'replace_vars' ) ) ) {
				$value = (string) \RankMath\Helper::replace_vars( $value, $post );
			} elseif ( 'aioseo' === $found['provider'] && function_exists( 'aioseo' ) && is_callable( array( aioseo()->tags ?? null, 'replaceTags' ) ) ) {
				$value = (string) aioseo()->tags->replaceTags( $value, $post->ID );
			}
			$value = self::text( $value );
			return preg_match( '/%%?[a-z_]+%%?|(?:^|\s)#(?:post|site|separator|tagline|author|taxonomy|current|custom)_/', $value ) ? '' : $value;
		};
		$robots = get_post_meta( $post->ID, 'rank_math_robots', true );
		$hidden = 'yoast' === $found['provider'] ? '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true )
			: 'rank_math' === $found['provider'] && is_array( $robots ) && in_array( 'noindex', $robots, true );
		if ( 'aioseo' === $found['provider'] && is_callable( array( 'AIOSEO\Plugin\Common\Models\Post', 'getPost' ) ) ) {
			$row    = \AIOSEO\Plugin\Common\Models\Post::getPost( $post->ID );
			$hidden = empty( $row->robots_default ) && ! empty( $row->robots_noindex );
		}
		return array( 'title' => $text( 'title' ), 'description' => $text( 'description' ), 'noindex' => $hidden );
	}

	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** @param int[] $ids What was found for this part, of which everything up to `$last` is in it. */
	private static function part( array $items, int $last, array $ids, int $limit ): array {
		return array( 'items' => $items, 'next' => $ids && ( end( $ids ) !== $last || count( $ids ) === $limit ) ? $last : null );
	}
}
