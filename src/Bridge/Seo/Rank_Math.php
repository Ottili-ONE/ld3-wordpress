<?php
namespace Ottili\LD3\Connector\Bridge\Seo;

defined( 'ABSPATH' ) || exit;

/** Rank Math keeps its data in post meta and lets a role manager decide who may change what. */
final class Rank_Math extends Provider {

	/** Field => meta key and the Rank Math permission it needs. */
	const KEYS = array(
		'title'               => array( 'rank_math_title', 'onpage_general' ),
		'description'         => array( 'rank_math_description', 'onpage_general' ),
		'focus_keyword'       => array( 'rank_math_focus_keyword', 'onpage_general' ),
		'canonical_url'       => array( 'rank_math_canonical_url', 'onpage_advanced' ),
		'og_title'            => array( 'rank_math_facebook_title', 'onpage_social' ),
		'og_description'      => array( 'rank_math_facebook_description', 'onpage_social' ),
		'twitter_title'       => array( 'rank_math_twitter_title', 'onpage_social' ),
		'twitter_description' => array( 'rank_math_twitter_description', 'onpage_social' ),
		'twitter_card'        => array( 'rank_math_twitter_card_type', 'onpage_social' ),
	);

	public function id(): string {
		return 'rank_math';
	}

	public function label(): string {
		return 'Rank Math';
	}

	public function is_active(): bool {
		return defined( 'RANK_MATH_VERSION' );
	}

	public function version(): string {
		return defined( 'RANK_MATH_VERSION' ) ? (string) constant( 'RANK_MATH_VERSION' ) : '';
	}

	/** Until its assistant is finished or skipped, Rank Math prints nothing at all; whatever is saved stays invisible. */
	public function problem(): string {
		return is_callable( array( 'RankMath\Helper', 'is_invalid_registration' ) ) && \RankMath\Helper::is_invalid_registration()
			? __( 'Rank Math shows nothing to visitors until its setup assistant is finished or skipped.', 'ld3-connector' )
			: '';
	}

	public function fields(): array {
		$fields = array();
		foreach ( self::KEYS as $field => $about ) {
			if ( ! is_callable( array( 'RankMath\Helper', 'has_cap' ) ) || \RankMath\Helper::has_cap( $about[1] ) ) {
				$fields[] = $field;
			}
		}
		return $fields;
	}

	public function read( \WP_Post $post ) {
		return self::read_meta( $post->ID, array_map( 'reset', self::KEYS ) );
	}

	public function write( \WP_Post $post, array $values ) {
		foreach ( $values as $field => $value ) {
			self::write_meta( $post->ID, self::KEYS[ $field ][0], $value );
		}
		// Rank Math shows the Facebook texts on X until this is off.
		if ( '' !== implode( '', array_intersect_key( $values, array_flip( array( 'twitter_title', 'twitter_description', 'twitter_card' ) ) ) ) ) {
			update_post_meta( $post->ID, 'rank_math_twitter_use_facebook', 'off' );
		}
		return true;
	}
}
