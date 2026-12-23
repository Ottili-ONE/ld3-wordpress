<?php
namespace Ottili\LD3\Connector\Bridge\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * All in One SEO, through the `aioseo_meta_data` field it adds to the REST API of every post type (since 4.9.8). It
 * keeps its data in a table of its own and checks the permission itself.
 */
final class Aioseo extends Provider {

	const FIELDS = array( 'title', 'description', 'focus_keyword', 'canonical_url', 'og_title', 'og_description', 'twitter_title', 'twitter_description', 'twitter_card', 'social_image' );
	const CAPS   = array( 'aioseo_page_general_settings', 'aioseo_page_social_settings', 'aioseo_page_schema_settings', 'aioseo_page_advanced_settings' );

	public function id(): string {
		return 'aioseo';
	}

	public function label(): string {
		return 'All in One SEO';
	}

	public function is_active(): bool {
		return defined( 'AIOSEO_VERSION' );
	}

	public function version(): string {
		return defined( 'AIOSEO_VERSION' ) ? (string) constant( 'AIOSEO_VERSION' ) : '';
	}

	public function problem(): string {
		return version_compare( $this->version(), '4.9.8', '<' ) ? __( 'This version of All in One SEO is too old. Please update it to 4.9.8 or later.', 'ld3-connector' ) : '';
	}

	public function fields(): array {
		foreach ( self::CAPS as $capability ) {
			if ( current_user_can( $capability ) ) {
				return self::FIELDS;
			}
		}
		return array();
	}

	public function read( \WP_Post $post ) {
		$answer = $this->request( 'GET', $post );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$data    = is_array( $answer['aioseo_meta_data'] ?? null ) ? $answer['aioseo_meta_data'] : array();
		$text    = static function ( string $key ) use ( $data ): string {
			return is_scalar( $data[ $key ] ?? null ) ? (string) $data[ $key ] : '';
		};
		$keyword = $text( 'focus_keyword' );
		if ( '' === $keyword && is_array( $data['keyphrases'] ?? null ) ) {
			$keyword = (string) ( $data['keyphrases']['focus']['keyphrase'] ?? '' );
		}
		// AIOSEO shows the Facebook texts on X while `twitter_use_og` is on; what counts is what a reader gets.
		$own_x = empty( $data['twitter_use_og'] );
		$card  = $text( 'twitter_card' );
		return array(
			'title'               => $text( 'title' ),
			'description'         => $text( 'description' ),
			'focus_keyword'       => $keyword,
			'canonical_url'       => $text( 'canonical_url' ),
			'og_title'            => $text( 'og_title' ),
			'og_description'      => $text( 'og_description' ),
			'twitter_title'       => $own_x ? $text( 'twitter_title' ) : $text( 'og_title' ),
			'twitter_description' => $own_x ? $text( 'twitter_description' ) : $text( 'og_description' ),
			'twitter_card'        => 'default' === $card ? '' : $card,
			'social_image'        => 'featured' === $text( 'og_image_type' ) ? 'featured' : '',
		);
	}

	public function write( \WP_Post $post, array $values ) {
		$data = array_intersect_key( $values, array_flip( array( 'title', 'description', 'canonical_url', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ) ) );
		if ( isset( $values['focus_keyword'] ) ) {
			// The dedicated column (5.x) and the older structure, which AIOSEO still keeps side by side.
			$data['focus_keyword'] = $values['focus_keyword'];
			$data['keyphrases']    = array( 'focus' => array( 'keyphrase' => $values['focus_keyword'] ), 'additional' => array() );
			$before                = $this->request( 'GET', $post );
			if ( is_array( $before ) && is_array( $before['aioseo_meta_data']['keyphrases']['additional'] ?? null ) ) {
				$data['keyphrases']['additional'] = $before['aioseo_meta_data']['keyphrases']['additional'];
			}
		}
		if ( isset( $values['twitter_title'] ) || isset( $values['twitter_description'] ) ) {
			$data['twitter_use_og'] = false;
		}
		if ( isset( $values['twitter_card'] ) ) {
			$data['twitter_card'] = '' === $values['twitter_card'] ? 'default' : $values['twitter_card'];
		}
		if ( isset( $values['social_image'] ) ) {
			$source                     = '' === $values['social_image'] ? 'default' : $values['social_image'];
			$data['og_image_type']      = $source;
			$data['twitter_image_type'] = $source;
		}
		$answer = $this->request( 'POST', $post, $data );
		return is_wp_error( $answer ) ? $answer : true;
	}

	/** @return array|\WP_Error */
	private function request( string $method, \WP_Post $post, array $data = array() ) {
		$route = rest_get_route_for_post( $post );
		if ( '' === $route ) {
			return new \WP_Error( 'ld3_aioseo_post_type_unsupported', __( 'All in One SEO cannot be reached for this content type.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$request = new \WP_REST_Request( $method, $route );
		$request->set_param( 'context', 'edit' );
		if ( 'GET' === $method ) {
			$request->set_param( '_fields', 'id,aioseo_meta_data' );
		} else {
			$request->set_body_params( array( 'aioseo_meta_data' => $data ) );
		}
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			$error = $response->as_error();
			return new \WP_Error( 'ld3_aioseo_request_failed', $error->get_error_message(), array( 'status' => $response->get_status() ) );
		}
		// AIOSEO decodes nested values as objects.
		return (array) json_decode( (string) wp_json_encode( $response->get_data() ), true );
	}
}
