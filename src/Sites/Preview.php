<?php
namespace Ottili\LD3\Connector\Sites;

defined( 'ABSPATH' ) || exit;

/** Shows a page with content that is not saved on it yet. Only who has the address sees it, and only for a while. */
final class Preview {

	const QUERY = 'ld3_sites_preview';
	const TTL   = 900;

	/** @var array|null */
	private $shown = null;

	public function register(): void {
		if ( empty( $_GET[ self::QUERY ] ) || ! is_string( $_GET[ self::QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- the token is the permission.
			return;
		}
		$token = (string) wp_unslash( $_GET[ self::QUERY ] ); // phpcs:ignore WordPress.Security
		$row   = preg_match( '/^[A-Za-z0-9]{40}$/', $token ) ? get_transient( 'ld3_sites_' . hash( 'sha256', $token ) ) : false;
		if ( ! is_array( $row ) ) {
			return;
		}
		$this->shown = $row;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // Page caches must not keep this.
		}
		add_filter( 'posts_results', array( $this, 'swap' ) );
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'redirect_canonical', '__return_false' );
		add_action( 'send_headers', array( $this, 'headers' ) );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	public function address( \WP_Post $post, string $content, string $title ): string {
		$token = wp_generate_password( 40, false, false );
		set_transient( 'ld3_sites_' . hash( 'sha256', $token ), array( 'post_id' => $post->ID, 'content' => $content, 'title' => $title ), self::TTL );
		$base = 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array( 'p' => $post->ID, 'post_type' => $post->post_type );
		return add_query_arg( $base + array( self::QUERY => $token ), home_url( '/' ) );
	}

	/** @param \WP_Post[] $posts */
	public function swap( $posts ) {
		foreach ( (array) $posts as $post ) {
			if ( $post instanceof \WP_Post && $post->ID === (int) $this->shown['post_id'] ) {
				$post->post_content = (string) $this->shown['content'];
				$post->post_title   = (string) $this->shown['title'];
				$post->post_status  = 'publish';
				$post->post_password = ''; // Who has the address may edit the page; the password form would hide the preview.
			}
		}
		return $posts;
	}

	public function headers(): void {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex' );
	}
}
