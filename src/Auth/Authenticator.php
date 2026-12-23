<?php
namespace Ottili\LD3\Connector\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * Signs LD3 in for a REST request that carries the site key (`Authorization: Bearer <key>`).
 *
 * The key opens only the routes LD3 needs. For everything else (users, plugins, themes, templates, this plugin's own
 * admin routes) the request is refused before anybody is signed in, whatever the person behind the key may do.
 */
final class Authenticator {

	/** Core settings LD3 may change. Leaves out the site address and the admin e-mail on purpose. */
	const SETTINGS = array(
		'title', 'description', 'timezone', 'date_format', 'time_format', 'start_of_week', 'language', 'use_smilies',
		'default_category', 'default_post_format', 'posts_per_page', 'default_ping_status', 'default_comment_status',
		'show_on_front', 'page_on_front', 'page_for_posts',
	);

	/** @var Site_Key */
	private $keys;
	/** @var string `active`, `pending` or empty when the request does not use the key */
	private $state = '';
	/** @var string */
	private $route = '';
	/** @var \WP_Error|null */
	private $refusal = null;

	public function __construct( Site_Key $keys ) {
		$this->keys = $keys;
	}

	public function register(): void {
		// Before WordPress' own application password check (20), which would answer 401 for the user name `ld3`.
		add_filter( 'determine_current_user', array( $this, 'authenticate' ), 15 );
		add_filter( 'rest_authentication_errors', array( $this, 'errors' ), 5 );
		add_filter( 'rest_pre_dispatch', array( $this, 'guard' ), 1, 3 );
	}

	/** `active`, `pending` or empty: how the current request is signed in. */
	public function state(): string {
		return $this->state;
	}

	/**
	 * @param int|false|null $user_id
	 * @return int|false|null
	 */
	public function authenticate( $user_id ) {
		if ( $user_id || ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return $user_id;
		}
		$presented = $this->presented();
		if ( '' === $presented ) {
			return $user_id;
		}
		$match = $this->keys->match( $presented );
		if ( null === $match || ! get_userdata( $match['user_id'] ) ) {
			return $user_id;
		}
		$route = $this->requested_route();
		if ( ! $this->allows( $match['state'], $route ) ) {
			$this->refusal = new \WP_Error( 'ld3_route_not_allowed', __( 'The LD3 key cannot be used for this route.', 'ld3-connector' ), array( 'status' => 403 ) );
			return $user_id;
		}
		$this->state = $match['state'];
		$this->route = $route;
		return $match['user_id'];
	}

	/**
	 * @param \WP_Error|true|null $result
	 * @return \WP_Error|true|null
	 */
	public function errors( $result ) {
		return null === $result && null !== $this->refusal ? $this->refusal : $result;
	}

	/**
	 * What depends on the parsed request: LD3 never deletes content and changes only the listed settings.
	 *
	 * @param mixed            $result
	 * @param \WP_REST_Server  $server
	 * @param \WP_REST_Request $request
	 * @return mixed
	 */
	public function guard( $result, $server, $request ) {
		// Requests that other plugins make internally while serving LD3 are not LD3's.
		if ( 'active' !== $this->state || null !== $result || untrailingslashit( $request->get_route() ) !== $this->route ) {
			return $result;
		}
		$method = $request->get_method();
		if ( 'DELETE' === $method && 0 !== strpos( $this->route, '/ld3/v1/' ) ) {
			return new \WP_Error( 'ld3_delete_not_allowed', __( 'The LD3 key cannot delete content.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		if ( '/wp/v2/settings' === $this->route && 'GET' !== $method ) {
			$other = array_diff( array_keys( (array) $request->get_params() ), self::SETTINGS, array( 'context', '_locale', '_fields' ) );
			if ( ! empty( $other ) ) {
				return new \WP_Error( 'ld3_setting_not_allowed', __( 'The LD3 key cannot change these settings.', 'ld3-connector' ), array( 'status' => 403, 'settings' => array_values( $other ) ) );
			}
		}
		return $result;
	}

	/** Reads the key from wherever the web server left the header. */
	private function presented(): string {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $name ) {
			if ( empty( $_SERVER[ $name ] ) ) {
				continue;
			}
			$header = trim( (string) wp_unslash( $_SERVER[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared as a secret, never output.
			if ( preg_match( '/^Bearer\s+(\S+)$/i', $header, $found ) ) {
				return $found[1];
			}
			if ( preg_match( '#^Basic\s+([A-Za-z0-9+/=]+)$#i', $header, $found ) ) {
				$pair = explode( ':', (string) base64_decode( $found[1], true ), 2 );
				return 2 === count( $pair ) && 'ld3' === strtolower( $pair[0] ) ? $pair[1] : '';
			}
		}
		if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) && 'ld3' === strtolower( (string) $_SERVER['PHP_AUTH_USER'] ) ) {
			return (string) wp_unslash( $_SERVER['PHP_AUTH_PW'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		// Some hosts drop the Authorization header; LD3 may send the key here as well.
		return isset( $_SERVER['HTTP_X_LD3_TOKEN'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_X_LD3_TOKEN'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	private function requested_route(): string {
		$route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
		$route = is_string( $route ) ? untrailingslashit( $route ) : '';
		return '' === $route ? '/' : $route;
	}

	private function allows( string $state, string $route ): bool {
		if ( 'pending' === $state ) {
			return in_array( $route, array( '/', '/wp/v2/users/me', '/ld3/v1/link' ), true );
		}
		if ( '/' === $route || '/wp/v2/users/me' === $route ) {
			return true;
		}
		if ( 0 === strpos( $route, '/ld3/v1/' ) ) {
			return ! preg_match( '#^/ld3/v1/admin(/|$)#', $route );
		}
		foreach ( $this->open_routes() as $open ) {
			if ( $route === $open || 0 === strpos( $route, $open . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return string[] */
	private function open_routes(): array {
		$routes = array( '/wp/v2/types', '/wp/v2/taxonomies', '/wp/v2/statuses', '/wp/v2/search', '/wp/v2/comments', '/wp/v2/settings', '/wp/v2/media' );
		$kinds  = array_merge(
			get_post_types( array( 'show_in_rest' => true, 'public' => true ), 'objects' ),
			get_taxonomies( array( 'show_in_rest' => true, 'public' => true ), 'objects' )
		);
		foreach ( $kinds as $kind ) {
			$namespace = ! empty( $kind->rest_namespace ) ? $kind->rest_namespace : 'wp/v2';
			$base      = ! empty( $kind->rest_base ) ? $kind->rest_base : $kind->name;
			$routes[]  = '/' . trim( $namespace, '/' ) . '/' . trim( $base, '/' );
		}
		return array_filter( (array) apply_filters( 'ld3_connector_allowed_routes', array_values( array_unique( $routes ) ) ), 'is_string' );
	}
}
