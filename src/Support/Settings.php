<?php
namespace Ottili\LD3\Connector\Support;

defined( 'ABSPATH' ) || exit;

/** The plugin's own settings: which LD3 it talks to and which bridges are switched off. */
final class Settings {

	const ORIGIN      = 'ld3_connector_origin';
	const BRIDGES_OFF = 'ld3_connector_bridges_off';

	/** The LD3 address, without a trailing slash; empty while nobody has entered one. */
	public function origin(): string {
		if ( defined( 'LD3_CONNECTOR_ORIGIN' ) ) {
			return self::clean_origin( (string) constant( 'LD3_CONNECTOR_ORIGIN' ) );
		}
		return self::clean_origin( (string) get_option( self::ORIGIN, '' ) );
	}

	public function origin_is_fixed(): bool {
		return defined( 'LD3_CONNECTOR_ORIGIN' ) && '' !== $this->origin();
	}

	public function set_origin( string $origin ): void {
		update_option( self::ORIGIN, self::clean_origin( $origin ), false );
	}

	/**
	 * Reduces what a person typed to scheme, host and port. Plain http is only accepted for a local LD3, because
	 * the link token travels in a header.
	 */
	public static function clean_origin( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $value ) ) {
			$value = 'https://' . $value;
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( $parts['host'] );
		if ( 'https' !== $scheme && ! ( 'http' === $scheme && self::is_local_host( $host ) ) ) {
			return '';
		}
		return $scheme . '://' . $host . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
	}

	public static function is_local_host( string $host ): bool {
		$host = strtolower( trim( $host, '[]' ) );
		return 'localhost' === $host || '::1' === $host || 0 === strpos( $host, '127.' ) || (bool) preg_match( '/\.(localhost|local|test)$/', $host );
	}

	/** @return string[] */
	public function bridges_off(): array {
		$off = get_option( self::BRIDGES_OFF, array() );
		return is_array( $off ) ? array_values( array_filter( $off, 'is_string' ) ) : array();
	}

	public function set_bridge( string $id, bool $enabled ): void {
		$off = array_diff( $this->bridges_off(), array( $id ) );
		if ( ! $enabled ) {
			$off[] = $id;
		}
		update_option( self::BRIDGES_OFF, array_values( $off ), false );
	}
}
