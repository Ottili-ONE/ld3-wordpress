<?php
namespace Ottili\LD3\Connector\Bridge\Seo;

defined( 'ABSPATH' ) || exit;

/** SEOPress keeps its data in post meta. Roles can be shut out of its two boxes, which is respected here. */
final class Seopress extends Provider {

	const GENERAL  = array(
		'title'               => '_seopress_titles_title',
		'description'         => '_seopress_titles_desc',
		'canonical_url'       => '_seopress_robots_canonical',
		'og_title'            => '_seopress_social_fb_title',
		'og_description'      => '_seopress_social_fb_desc',
		'twitter_title'       => '_seopress_social_twitter_title',
		'twitter_description' => '_seopress_social_twitter_desc',
	);
	const ANALYSIS = array( 'focus_keyword' => '_seopress_analysis_target_kw' );

	public function id(): string {
		return 'seopress';
	}

	public function label(): string {
		return 'SEOPress';
	}

	public function is_active(): bool {
		return defined( 'SEOPRESS_VERSION' );
	}

	public function version(): string {
		return defined( 'SEOPRESS_VERSION' ) ? (string) constant( 'SEOPRESS_VERSION' ) : '';
	}

	public function fields(): array {
		return array_merge(
			$this->blocked( 'GLOBAL' ) ? array() : array_keys( self::GENERAL ),
			$this->blocked( 'CONTENT_ANALYSIS' ) ? array() : array_keys( self::ANALYSIS )
		);
	}

	public function read( \WP_Post $post ) {
		return self::read_meta( $post->ID, self::GENERAL + self::ANALYSIS );
	}

	public function write( \WP_Post $post, array $values ) {
		$keys = self::GENERAL + self::ANALYSIS;
		foreach ( $values as $field => $value ) {
			self::write_meta( $post->ID, $keys[ $field ], $value );
		}
		return true;
	}

	private function blocked( string $box ): bool {
		return function_exists( 'seopress_metabox_role_is_blocked' ) && seopress_metabox_role_is_blocked( $box );
	}
}
