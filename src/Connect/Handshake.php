<?php
namespace Ottili\LD3\Connector\Connect;

use Ottili\LD3\Connector\Auth\Site_Key;
use Ottili\LD3\Connector\Ld3\Client;
use Ottili\LD3\Connector\Support\Activity;
use Ottili\LD3\Connector\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The one-click connection.
 *
 *   1. A person clicks "Connect" here. WordPress remembers a one-time state and sends the browser to LD3.
 *   2. The person approves in LD3. LD3's server spends the state at `POST /ld3/v1/token` and gets a pending site key.
 *   3. LD3 stores the key and calls `POST /ld3/v1/link` with it, bringing its own link token. Now both sides hold a
 *      working credential, and the pending key replaces the old one.
 *   4. LD3 sends the browser back here.
 *
 * No secret passes through the browser. Only one attempt can be open at a time; a new one replaces it.
 */
final class Handshake {

	const OPEN   = 'ld3_connector_handshake';
	const RESULT = 'ld3_connector_handshake_result';
	const TTL    = 900;

	/** @var Settings */
	private $settings;
	/** @var Site_Key */
	private $keys;
	/** @var Link */
	private $link;
	/** @var Client */
	private $client;
	/** @var Activity */
	private $activity;

	public function __construct( Settings $settings, Site_Key $keys, Link $link, Client $client, Activity $activity ) {
		$this->settings = $settings;
		$this->keys     = $keys;
		$this->link     = $link;
		$this->client   = $client;
		$this->activity = $activity;
	}

	/**
	 * Starts an attempt. Asks LD3 first whether it can do this at all, so nobody is sent to a page that does not exist.
	 *
	 * @return string|\WP_Error The LD3 address to send the browser to.
	 */
	public function start( string $origin, int $user_id ) {
		$origin = $this->settings->origin_is_fixed() ? $this->settings->origin() : Settings::clean_origin( $origin );
		if ( '' === $origin ) {
			return new \WP_Error( 'ld3_origin_invalid', __( 'Please enter the address of your LD3, starting with https://.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$offer = $this->client->discover( $origin );
		if ( is_wp_error( $offer ) ) {
			return $offer;
		}
		$this->settings->set_origin( $origin );

		$state = wp_generate_password( 43, false, false );
		update_option(
			self::OPEN,
			array(
				'state'   => hash( 'sha256', $state ),
				'user_id' => $user_id,
				'origin'  => $origin,
				'expires' => time() + self::TTL,
			),
			false
		);
		delete_option( self::RESULT );
		$this->activity->add( 'connect_started', $origin );

		$user    = get_userdata( $user_id );
		$request = array(
			'v'            => 1,
			'site_url'     => untrailingslashit( home_url() ),
			'site_name'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'redirect_uri' => admin_url( 'admin.php?page=ld3-connector' ),
			'state'        => $state,
			'user_name'    => $user ? $user->display_name : '',
			'plugin'       => LD3_CONNECTOR_VERSION,
		);
		// One value without special characters: it survives LD3's sign-in page, which sends the browser on to the address it came from.
		return $origin . $offer['connect_path'] . '?request=' . rtrim( strtr( base64_encode( (string) wp_json_encode( $request ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Step 2: spends the state for a pending key.
	 *
	 * @return array|\WP_Error
	 */
	public function exchange( string $state ) {
		$open    = get_option( self::OPEN, null );
		$invalid = new \WP_Error( 'ld3_invalid_state', __( 'This connection attempt is unknown, has expired or was already used. Please start again in WordPress.', 'ld3-connector' ), array( 'status' => 400 ) );
		if ( ! is_array( $open ) || ! preg_match( '/^[A-Za-z0-9]{32,64}$/', $state ) || (int) $open['expires'] < time() || ! hash_equals( (string) $open['state'], hash( 'sha256', $state ) ) ) {
			return $invalid;
		}
		// Deleting the row is the claim: of two requests arriving together, only one deletes it.
		if ( ! delete_option( self::OPEN ) ) {
			return $invalid;
		}
		$user_id = (int) $open['user_id'];
		$user    = get_userdata( $user_id );
		if ( ! $user || ! user_can( $user, \Ottili\LD3\Connector\Plugin::capability() ) ) {
			return new \WP_Error( 'ld3_invalid_user', __( 'The person who started this connection may no longer connect this website.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$key = $this->keys->issue_pending( $user_id, array( 'origin' => (string) $open['origin'], 'state' => (string) $open['state'] ) );
		return array(
			'token'    => 'ld3:' . $key,
			'state'    => $state,
			'site_url' => untrailingslashit( home_url() ),
			'expires'  => Site_Key::PENDING_TTL,
		);
	}

	/**
	 * Step 3: LD3 confirms with the pending key and brings its link token.
	 *
	 * @return true|\WP_Error
	 */
	public function complete( array $payload ) {
		$pending = $this->keys->pending();
		if ( null === $pending ) {
			return new \WP_Error( 'ld3_no_pending_connection', __( 'There is no open connection attempt.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		$saved = $this->link->save(
			(string) ( $payload['link_token'] ?? '' ),
			array(
				// The address the person chose here, not one the caller names.
				'origin'       => (string) ( $pending['context']['origin'] ?? '' ),
				'company_name' => (string) ( $payload['company_name'] ?? '' ),
				'person_name'  => (string) ( $payload['person_name'] ?? '' ),
			)
		);
		if ( ! $saved ) {
			return new \WP_Error( 'ld3_link_token_invalid', __( 'The link token has an unknown format.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$this->keys->confirm_pending();
		update_option(
			self::RESULT,
			array(
				'state'   => (string) ( $pending['context']['state'] ?? '' ),
				'user_id' => (int) $pending['user_id'],
				'expires' => time() + self::TTL,
			),
			false
		);
		delete_transient( \Ottili\LD3\Connector\Ld3\Control::CACHE );
		$this->activity->add( 'connected', (string) ( $payload['company_name'] ?? '' ) );
		return true;
	}

	/** Step 4: did the attempt this browser returns from succeed? Answers once. */
	public function finished( string $state, int $user_id ): bool {
		$result = get_option( self::RESULT, null );
		if ( ! is_array( $result ) || (int) $result['expires'] < time() || (int) $result['user_id'] !== $user_id || ! hash_equals( (string) $result['state'], hash( 'sha256', $state ) ) ) {
			return false;
		}
		delete_option( self::RESULT );
		return true;
	}

	/** Forgets both credentials, and tells LD3 as far as it can be reached. @return bool whether LD3 confirmed */
	public function disconnect(): bool {
		$told = false;
		if ( $this->link->exists() ) {
			$told = ! is_wp_error( $this->client->call( 'POST', '/disconnect' ) );
		}
		$this->forget();
		$this->activity->add( 'disconnected' );
		return $told;
	}

	public function forget(): void {
		$this->keys->revoke();
		$this->link->clear();
		delete_option( self::OPEN );
		delete_option( self::RESULT );
		delete_transient( \Ottili\LD3\Connector\Ld3\Control::CACHE );
	}
}
