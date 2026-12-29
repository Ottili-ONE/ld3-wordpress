<?php
namespace Ottili\LD3\Connector\Bridge\Seo;

defined( 'ABSPATH' ) || exit;

/** One SEO plugin: which fields it has for a post, and how to read and write them the way the plugin itself does. */
abstract class Provider {

	abstract public function id(): string;

	abstract public function label(): string;

	abstract public function is_active(): bool;

	abstract public function version(): string;

	/** @return string[] The LD3 fields the current user may write. Empty when the installed version offers no way. */
	abstract public function fields(): array;

	/** Why this plugin would not show what LD3 writes, although it is active. Empty when all is well. */
	public function problem(): string {
		return '';
	}

	/** @return array<string, string>|\WP_Error */
	abstract public function read( \WP_Post $post );

	/**
	 * @param array<string, string> $values Cleaned values; an empty string clears the field.
	 * @return true|\WP_Error
	 */
	abstract public function write( \WP_Post $post, array $values );

	/** @return array<string, string> */
	protected static function read_meta( int $post_id, array $keys ): array {
		$out = array();
		foreach ( $keys as $field => $key ) {
			$value         = get_post_meta( $post_id, $key, true );
			$out[ $field ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $out;
	}

	protected static function write_meta( int $post_id, string $key, string $value ): void {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
	}
}
