<?php
namespace Ottili\LD3\Connector\Sites;

use Ottili\LD3\Connector\Auth\Site_Key;

defined( 'ABSPATH' ) || exit;

/**
 * The access of LD3 Sites. It has its own key, because LD3 and LD3 Sites can be connected at the same time, and this key
 * opens nothing but `/ld3/v1/sites`.
 */
final class Access {

	const OPTION = 'ld3_connector_sites_key';
	const HEADER = 'HTTP_X_LD3_SITES_TOKEN';

	/** @var int The person who made the key. LD3 Sites can never do more than they may. */
	private $user_id = 0;

	public function register(): void {
		add_filter( 'determine_current_user', array( $this, 'authenticate' ), 14 );
	}

	/** Creates a new key and ends the one before. The plain key is shown once. */
	public function issue( int $user_id ): string {
		$plain = 'sites_' . wp_generate_password( Site_Key::LENGTH, false, false );
		update_option( self::OPTION, array( 'hash' => hash( 'sha256', $plain ), 'user_id' => $user_id, 'created_at' => gmdate( 'c' ) ), false );
		return $plain;
	}

	public function revoke(): void {
		delete_option( self::OPTION );
	}

	public function describe(): ?array {
		$row = $this->row();
		return null === $row ? null : array( 'created_at' => (string) $row['created_at'], 'last_used_at' => (string) ( $row['last_used_at'] ?? '' ) );
	}

	/** Does the current request come from LD3 Sites? */
	public function granted(): bool {
		return 0 !== $this->user_id && get_current_user_id() === $this->user_id;
	}

	/**
	 * @param int|false|null $user_id
	 * @return int|false|null
	 */
	public function authenticate( $user_id ) {
		if ( $user_id || ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || empty( $_SERVER[ self::HEADER ] ) ) {
			return $user_id;
		}
		$route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
		$row   = $this->row();
		if ( null === $row || ! is_string( $route ) || ! preg_match( '#^/ld3/v1/sites(/|$)#', $route ) ) {
			return $user_id;
		}
		$presented = (string) wp_unslash( $_SERVER[ self::HEADER ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared as a secret, never output.
		if ( ! hash_equals( (string) $row['hash'], hash( 'sha256', $presented ) ) || ! get_userdata( (int) $row['user_id'] ) ) {
			return $user_id;
		}
		if ( strtotime( (string) ( $row['last_used_at'] ?? '' ) ) < time() - 300 ) {
			$row['last_used_at'] = gmdate( 'c' );
			update_option( self::OPTION, $row, false );
		}
		$this->user_id = (int) $row['user_id'];
		return $this->user_id;
	}

	private function row(): ?array {
		$row = get_option( self::OPTION, null );
		return is_array( $row ) && ! empty( $row['hash'] ) && ! empty( $row['user_id'] ) ? $row : null;
	}
}
