<?php
namespace Ottili\LD3\Connector\Ld3;

use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Support\Settings;

defined( 'ABSPATH' ) || exit;

/** Talks to LD3's connector API. Every failure becomes a `WP_Error` with a sentence a person can act on. */
final class Client {

	const API = '/wp-json/ld3/v1/connector';

	/** @var Settings */
	private $settings;
	/** @var Link */
	private $link;

	public function __construct( Settings $settings, Link $link ) {
		$this->settings = $settings;
		$this->link     = $link;
	}

	/**
	 * Is there an LD3 at this address, and does it offer the one-click connection?
	 *
	 * @return array{connect_path: string}|\WP_Error
	 */
	public function discover( string $origin ) {
		$answer = $this->send( 'GET', $origin . self::API );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$path = $answer['body']['connect_path'] ?? null;
		if ( 200 === $answer['status'] && 'ld3' === ( $answer['body']['service'] ?? null ) && is_string( $path ) && preg_match( '#^/[a-z0-9/_-]{1,100}$#', $path ) ) {
			return array( 'connect_path' => $path );
		}
		return new \WP_Error(
			'ld3_connect_not_offered',
			__( 'This LD3 does not offer the one-click connection yet. You can connect with an access key instead.', 'ld3-connector' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * A call for the linked connection.
	 *
	 * @return array|\WP_Error The decoded answer.
	 */
	public function call( string $method, string $path, ?array $body = null ) {
		$token = $this->link->token();
		if ( null === $token ) {
			return $this->link->exists()
				? new \WP_Error( 'ld3_link_unreadable', __( 'The stored LD3 access can no longer be read, probably because the security keys in wp-config.php were changed. Please connect again.', 'ld3-connector' ), array( 'status' => 409 ) )
				: new \WP_Error( 'ld3_not_linked', __( 'This website is not linked with LD3.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$answer = $this->send( $method, $this->link->origin() . self::API . $path, $body, $token );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return $answer['status'] >= 200 && $answer['status'] < 300 ? $answer['body'] : self::refusal( $answer );
	}

	/** @return array{status: int, body: array}|\WP_Error */
	private function send( string $method, string $url, ?array $body = null, string $token = '' ) {
		$headers = array( 'Accept' => 'application/json' );
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$args = array(
			'method'              => $method,
			'timeout'             => 15,
			// A redirect could carry the token to another host.
			'redirection'         => 0,
			'limit_response_size' => 1048576,
			'user-agent'          => 'LD3-Connector/' . LD3_CONNECTOR_VERSION,
			'headers'             => $headers,
		);
		if ( 'GET' !== $method ) {
			$args['headers']['Content-Type']    = 'application/json';
			$args['headers']['Idempotency-Key'] = 'wp-' . wp_generate_uuid4();
			$args['body']                       = (string) wp_json_encode( (object) ( $body ?? array() ) );
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'ld3_unreachable', __( 'LD3 cannot be reached at this address. Please check the address and try again.', 'ld3-connector' ), array( 'status' => 502, 'cause' => $response->get_error_message() ) );
		}
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => is_array( $decoded ) ? $decoded : array(),
		);
	}

	private static function refusal( array $answer ): \WP_Error {
		$reason = $answer['body']['reason_code'] ?? $answer['body']['code'] ?? '';
		$reason = is_string( $reason ) ? sanitize_key( $reason ) : '';
		$status = (int) $answer['status'];
		$known  = array(
			'wordpress_token_missing'             => __( 'LD3 no longer accepts this website. Please connect again.', 'ld3-connector' ),
			'wordpress_token_invalid'             => __( 'LD3 no longer accepts this website. Please connect again.', 'ld3-connector' ),
			'wordpress_token_revoked'             => __( 'The connection was removed in LD3. Please connect again.', 'ld3-connector' ),
			'ld3_sign_in_required'                => __( 'Please sign in to LD3 once. LD3 only works for you while you are signed in there.', 'ld3-connector' ),
			'platform_company_admin_required'     => __( 'Only an owner or administrator of the company in LD3 may do this.', 'ld3-connector' ),
			'permission_denied'                   => __( 'The person who connected this website may not do this in LD3.', 'ld3-connector' ),
			'preference_required'                 => __( 'This project has no writing guide yet. Please create it in LD3 first.', 'ld3-connector' ),
			'wordpress_categories_unavailable'    => __( 'LD3 could not read the categories of this website. Please try again.', 'ld3-connector' ),
			'autopilot_not_set_up'                => __( 'The autopilot of this project has not been set up yet. Please set it up in LD3 first.', 'ld3-connector' ),
			'validation_failed'                   => __( 'LD3 did not accept this input.', 'ld3-connector' ),
		);
		if ( isset( $known[ $reason ] ) ) {
			$message = $known[ $reason ];
		} elseif ( 404 === $status || 405 === $status ) {
			$message = __( 'This LD3 does not support this function yet.', 'ld3-connector' );
		} elseif ( $status >= 500 ) {
			$message = __( 'LD3 is not available right now. Please try again in a moment.', 'ld3-connector' );
		} else {
			$message = __( 'LD3 refused the request.', 'ld3-connector' );
		}
		// LD3's 401 is about the link, not about the person in WordPress: passing it on would look like an expired login here.
		return new \WP_Error( '' !== $reason ? $reason : 'ld3_refused', $message, array( 'status' => $status >= 500 ? 502 : ( 422 === $status ? 422 : 409 ), 'ld3_status' => $status ) );
	}
}
