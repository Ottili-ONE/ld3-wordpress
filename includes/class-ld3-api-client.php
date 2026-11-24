<?php
/**
 * LD3 API client for the LD3 Connector plugin.
 *
 * @package ld3-connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LD3_Api_Client {

	/** @var string */
	private $origin;

	/** @var int */
	private $timeout;

	public function __construct( $origin = '', $timeout = 10 ) {
		$this->origin  = rtrim( $origin ? $origin : LD3_CONNECTOR_DEFAULT_ORIGIN, '/' );
		$this->timeout = (int) $timeout;
	}

	/**
	 * Probe the LD3 site endpoint from the WordPress server.
	 *
	 * 200 with has_session => connected.
	 * 401/403 => LD3 reachable but this server-side call is not authenticated (expected).
	 * Other/network => not connected/reachable.
	 *
	 * @return array
	 */
	public function check_site() {
		$url = $this->origin . '/wp-json/ld3/v1/site';
		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => $this->timeout,
				'redirection' => 2,
				'user-agent'  => 'LD3-Connector-WordPress/' . LD3_CONNECTOR_VERSION . '; ' . home_url( '/' ),
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $res ) ) {
			return array(
				'connected'       => false,
				'reachable'       => false,
				'has_session'     => false,
				'company_id'      => '',
				'origin'          => $this->origin,
				'reason'          => 'unreachable',
				'detail'          => $res->get_error_message(),
				'last_checked_at' => gmdate( 'c' ),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $body ) ) {
			$body = array();
		}

		if ( 200 === $code ) {
			$has_session = ! empty( $body['has_session'] );
			return array(
				'connected'       => $has_session,
				'reachable'       => true,
				'has_session'     => $has_session,
				'company_id'      => isset( $body['company_id'] ) ? sanitize_text_field( (string) $body['company_id'] ) : '',
				'origin'          => $this->origin,
				'reason'          => $has_session ? 'ok' : 'reachable_no_session',
				'detail'          => '',
				'last_checked_at' => gmdate( 'c' ),
			);
		}

		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return array(
				'connected'       => false,
				'reachable'       => true,
				'has_session'     => false,
				'company_id'      => '',
				'origin'          => $this->origin,
				'reason'          => 'reachable_auth_required',
				'detail'          => '',
				'last_checked_at' => gmdate( 'c' ),
			);
		}

		return array(
			'connected'       => false,
			'reachable'       => false,
			'has_session'     => false,
			'company_id'      => '',
			'origin'          => $this->origin,
			'reason'          => 'http_' . $code,
			'detail'          => '',
			'last_checked_at' => gmdate( 'c' ),
		);
	}
}
