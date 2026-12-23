<?php
namespace Ottili\LD3\Connector\Bridge\Seo;

defined( 'ABSPATH' ) || exit;

/** Yoast SEO, through `WPSEO_Meta`. Pages are rendered from Yoast's own index, which has to be rebuilt after a write. */
final class Yoast extends Provider {

	const KEYS = array(
		'title'               => 'title',
		'description'         => 'metadesc',
		'focus_keyword'       => 'focuskw',
		'canonical_url'       => 'canonical',
		'og_title'            => 'opengraph-title',
		'og_description'      => 'opengraph-description',
		'twitter_title'       => 'twitter-title',
		'twitter_description' => 'twitter-description',
	);

	public function id(): string {
		return 'yoast';
	}

	public function label(): string {
		return 'Yoast SEO';
	}

	public function is_active(): bool {
		return defined( 'WPSEO_VERSION' );
	}

	public function version(): string {
		return defined( 'WPSEO_VERSION' ) ? (string) constant( 'WPSEO_VERSION' ) : '';
	}

	public function fields(): array {
		if ( ! is_callable( array( 'WPSEO_Meta', 'get_value' ) ) || ! is_callable( array( 'WPSEO_Meta', 'set_value' ) ) ) {
			return array();
		}
		$fields = array_keys( self::KEYS );
		// The canonical address sits behind Yoast's "advanced" permission.
		return current_user_can( 'wpseo_edit_advanced_metadata' ) || current_user_can( 'wpseo_manage_options' ) ? $fields : array_values( array_diff( $fields, array( 'canonical_url' ) ) );
	}

	public function read( \WP_Post $post ) {
		$out = array();
		foreach ( self::KEYS as $field => $key ) {
			$value         = \WPSEO_Meta::get_value( $key, $post->ID );
			$out[ $field ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $out;
	}

	public function write( \WP_Post $post, array $values ) {
		foreach ( $values as $field => $value ) {
			\WPSEO_Meta::set_value( self::KEYS[ $field ], $value, $post->ID );
		}
		if ( ! function_exists( 'YoastSEO' ) || ! class_exists( 'Yoast\WP\SEO\Builders\Indexable_Builder' ) ) {
			return true;
		}
		try {
			$classes   = YoastSEO()->classes;
			$indexable = $classes->get( 'Yoast\WP\SEO\Repositories\Indexable_Repository' )->find_by_id_and_type( $post->ID, 'post', false );
			$classes->get( 'Yoast\WP\SEO\Builders\Indexable_Builder' )->build_for_id_and_type( $post->ID, 'post', $indexable );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'ld3_yoast_index_failed', __( 'Yoast SEO saved the data but could not update its index.', 'ld3-connector' ), array( 'status' => 502 ) );
		}
		return true;
	}
}
