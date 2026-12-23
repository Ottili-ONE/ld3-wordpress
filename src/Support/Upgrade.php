<?php
namespace Ottili\LD3\Connector\Support;

use Ottili\LD3\Connector\Auth\Site_Key;

defined( 'ABSPATH' ) || exit;

/** Carries a 0.2.0 installation over, so that updating does not cut an existing connection. */
final class Upgrade {

	const OPTION  = 'ld3_connector_schema';
	const VERSION = 1;

	/** @var Settings */
	private $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	public function run(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}

		// 0.2.0 kept the token as a password hash bound to the person who had connected the site.
		$hash = (string) get_option( 'ld3_connector_token_hash', '' );
		$user = (int) get_option( 'ld3_connector_token_user_id', 0 );
		if ( '' !== $hash && $user > 0 && ! is_array( get_option( Site_Key::OPTION ) ) ) {
			update_option(
				Site_Key::OPTION,
				array(
					'algo'       => 'wp',
					'hash'       => $hash,
					'user_id'    => $user,
					'source'     => 'connect',
					'created_at' => (string) get_option( 'ld3_connector_token_created_at', gmdate( 'c' ) ),
				),
				false
			);
		}
		// The address 0.2.0 shipped with never existed.
		if ( 'wordpress.ld3.ottili.one' === wp_parse_url( $this->settings->origin(), PHP_URL_HOST ) ) {
			delete_option( Settings::ORIGIN );
		}
		foreach ( array( 'token_hash', 'token_user_id', 'token_created_at', 'company_id', 'session_id', 'notice_dismissed' ) as $name ) {
			delete_option( 'ld3_connector_' . $name );
		}
		wp_clear_scheduled_hook( 'ld3_connector_cleanup_claim' );
		update_option( self::OPTION, self::VERSION, true );
	}
}
