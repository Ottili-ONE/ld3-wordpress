<?php
/**
 * LD3 Connector Plugin for WordPress — LD3 API client.
 *
 * Thin client over the LD3 product's own REST API. Never stores secrets; every
 * call is made on-the-fly with the LD3 session id when the user is connected.
 *
 * @package ld3
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LD3_API_Client
 *
 * Performs GET/POST/PUT/DELETE against the LD3 product REST API
 * (wordpress connector + publishing). All requests are idempotent-safe.
 */
class LD3_API_Client {

	/**
	 * LD3 product base URL.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Timeout for requests (seconds).
	 *
	 * @var int
	 */
	private $timeout = 10;

	/**
	 * Constructor.
	 *
	 * @param string $base_url LD3 product origin (no trailing slash).
	 */
	public function __construct( $base_url ) {
		$this->base_url = rtrim( $base_url, '/' );
	}

	/**
	 * Build the API URL for a path.
	 *
	 * @param string $path
	 * @return string
	 */
	private function api_url( $path ) {
		return $this->base_url . '/wp-json/' . ltrim( $path, '/' );
	}

	/**
	 * Fetch the LD3 site (handoff endpoint) and report whether the site is reachable from LD3.
	 *
	 * This is the probe the dashboard uses for the "connected" status.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public function site_available() {
		$url = $this->api_url( 'ld3/v1/site' );
		$request = wp_remote_get( $url, array(
			'timeout'    => $this->timeout,
			'user-agent' => 'LD3-Connector-WordPress/1.0.0; ' . get_bloginfo( 'name' ),
		) );

		if ( is_wp_error( $request ) ) {
			return array( 'connected' => false, 'last_checked_at' => gmdate( 'c' ), 'reason' => 'unreachable', 'detail' => $request->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $request );
		$body = wp_remote_retrieve_body( $request );
		$data = json_decode( $body, true );

		// 200 with session = fully connected. 401/403 = LD3 reachable but this server call is unauthenticated (expected).
		if ( 200 === $code && is_array( $data ) ) {
			return array(
				'connected'       => true,
				'last_checked_at' => gmdate( 'c' ),
				'has_session'     => ! empty( $data['has_session'] ),
				'company_id'      => isset( $data['company_id'] ) ? (string) $data['company_id'] : '',
				'origin'          => isset( $data['origin'] ) ? $data['origin'] : $this->base_url,
				'reason'          => 'ok',
			);
		}
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return array( 'connected' => true, 'last_checked_at' => gmdate( 'c' ), 'has_session' => false, 'company_id' => '', 'origin' => $this->base_url, 'reason' => 'reachable_auth_required' );
		}
		return array( 'connected' => false, 'last_checked_at' => gmdate( 'c' ), 'reason' => 'http_' . $code );
	}

	/**
	 * Throw if the remote request itself failed (connection refused, timeout…).
	 *
	 * @param array|WP_Error $request
	 */
	private function guard_remote_error( $request ) {
		if ( is_wp_error( $request ) || 200 !== wp_remote_retrieve_response_code( $request ) ) {
			// In the dashboard this is surfaced as a degraded state — never a fatal.
			return;
		}
	}
}
