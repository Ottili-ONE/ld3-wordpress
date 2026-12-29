<?php
namespace Ottili\LD3\Connector\Rest;

use Ottili\LD3\Connector\Auth\Authenticator;
use Ottili\LD3\Connector\Auth\Site_Key;
use Ottili\LD3\Connector\Connect\Handshake;
use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Support\Activity;

defined( 'ABSPATH' ) || exit;

/** What LD3 calls to connect, to check the connection and to end it. */
final class Connection_Routes {

	/** @var Authenticator */
	private $auth;
	/** @var Handshake */
	private $handshake;
	/** @var Site_Key */
	private $keys;
	/** @var Link */
	private $link;
	/** @var Activity */
	private $activity;

	public function __construct( Authenticator $auth, Handshake $handshake, Site_Key $keys, Link $link, Activity $activity ) {
		$this->auth      = $auth;
		$this->handshake = $handshake;
		$this->keys      = $keys;
		$this->link      = $link;
		$this->activity  = $activity;
	}

	public function register(): void {
		// The one-time state is the credential here.
		register_rest_route(
			'ld3/v1',
			'/token',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array( 'state' => array( 'type' => 'string', 'required' => true ) ),
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->unkept( $this->handshake->exchange( (string) $request['state'] ) );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			'/link',
			array(
				'methods'             => 'POST',
				'permission_callback' => $this->signed_in_with( 'pending' ),
				'args'                => array(
					'link_token'   => array( 'type' => 'string', 'required' => true ),
					'company_name' => array( 'type' => 'string' ),
					'person_name'  => array( 'type' => 'string' ),
				),
				'callback'            => function ( \WP_REST_Request $request ) {
					$done = $this->handshake->complete( $request->get_params() );
					return is_wp_error( $done ) ? $done : array( 'linked' => true );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			'/verify',
			array(
				'methods'             => 'GET',
				'permission_callback' => $this->signed_in_with( 'active' ),
				'callback'            => array( $this, 'verify' ),
			)
		);
		register_rest_route(
			'ld3/v1',
			'/disconnect',
			array(
				'methods'             => 'POST',
				'permission_callback' => $this->signed_in_with( 'active' ),
				'callback'            => function (): array {
					$this->handshake->forget();
					$this->activity->add( 'disconnected_by_ld3' );
					return array( 'disconnected' => true );
				},
			)
		);
		// For the diagnostics: does the Authorization header arrive? Answers with a hash, so it reveals nothing.
		register_rest_route(
			'ld3/v1',
			'/probe',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function ( \WP_REST_Request $request ) {
					$header = $request->get_header( 'authorization' );
					return $this->unkept( array( 'authorization' => is_string( $header ) && '' !== $header ? hash( 'sha256', $header ) : null ) );
				},
			)
		);
	}

	public function verify(): array {
		$user = wp_get_current_user();
		return array(
			'connected' => $this->keys->exists(),
			'linked'    => $this->link->exists(),
			'plugin'    => LD3_CONNECTOR_VERSION,
			'site_url'  => untrailingslashit( home_url() ),
			'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'user'      => array( 'id' => $user->ID, 'name' => $user->display_name ),
			'can'       => array(
				'draft'   => current_user_can( 'edit_posts' ),
				'publish' => current_user_can( 'publish_posts' ),
				'upload'  => current_user_can( 'upload_files' ),
			),
		);
	}

	private function signed_in_with( string $state ): callable {
		return function () use ( $state ): bool {
			return $state === $this->auth->state();
		};
	}

	/** @param array|\WP_Error $answer */
	private function unkept( $answer ) {
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$response = new \WP_REST_Response( $answer );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
