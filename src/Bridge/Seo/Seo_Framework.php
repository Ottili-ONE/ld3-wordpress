<?php
namespace Ottili\LD3\Connector\Bridge\Seo;

defined( 'ABSPATH' ) || exit;

/** The SEO Framework (5.0 and later), through its public post data class. It has no focus keyword. */
final class Seo_Framework extends Provider {

	const KEYS = array(
		'title'               => '_genesis_title',
		'description'         => '_genesis_description',
		'canonical_url'       => '_genesis_canonical_uri',
		'og_title'            => '_open_graph_title',
		'og_description'      => '_open_graph_description',
		'twitter_title'       => '_twitter_title',
		'twitter_description' => '_twitter_description',
		'twitter_card'        => '_tsf_twitter_card_type',
	);

	public function id(): string {
		return 'the_seo_framework';
	}

	public function label(): string {
		return 'The SEO Framework';
	}

	public function is_active(): bool {
		return defined( 'THE_SEO_FRAMEWORK_VERSION' );
	}

	public function version(): string {
		return defined( 'THE_SEO_FRAMEWORK_VERSION' ) ? (string) constant( 'THE_SEO_FRAMEWORK_VERSION' ) : '';
	}

	public function problem(): string {
		return null === $this->store() ? __( 'This version of The SEO Framework is too old. Please update it to 5.0 or later.', 'ld3-connector' ) : '';
	}

	public function fields(): array {
		return array_keys( self::KEYS );
	}

	public function read( \WP_Post $post ) {
		$store = $this->store();
		$out = array();
		foreach ( self::KEYS as $field => $key ) {
			$value         = $store->get_meta_item( $key, $post->ID );
			$out[ $field ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $out;
	}

	public function write( \WP_Post $post, array $values ) {
		$store = $this->store();
		foreach ( $values as $field => $value ) {
			$store->update_single_meta_item( self::KEYS[ $field ], $value, $post->ID );
		}
		return true;
	}

	/** @return object|null */
	private function store() {
		if ( ! function_exists( 'tsf' ) ) {
			return null;
		}
		try {
			$store = tsf()->data()->plugin()->post();
		} catch ( \Throwable $error ) {
			return null;
		}
		return is_object( $store ) && is_callable( array( $store, 'get_meta_item' ) ) && is_callable( array( $store, 'update_single_meta_item' ) ) ? $store : null;
	}
}
