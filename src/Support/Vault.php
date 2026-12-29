<?php
namespace Ottili\LD3\Connector\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts the one secret the plugin must be able to read back: the LD3 link token. The key comes from the salts in
 * wp-config.php, so a copy of the database alone does not reveal the token. WordPress ships sodium since 5.2.
 */
final class Vault {

	public static function seal( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	/** The plain text, or null when the value is damaged or the salts have changed. */
	public static function open( string $sealed ): ?string {
		$raw = base64_decode( $sealed, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		try {
			$plain = sodium_crypto_secretbox_open(
				substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				self::key()
			);
		} catch ( \Exception $error ) {
			return null;
		}
		return false === $plain ? null : $plain;
	}

	private static function key(): string {
		return hash( 'sha256', 'ld3-connector-link|' . wp_salt( 'auth' ), true );
	}
}
