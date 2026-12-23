<?php
namespace Ottili\LD3\Connector\Bridge\Seo;

use Ottili\LD3\Connector\Bridge\Bridge;

defined( 'ABSPATH' ) || exit;

/**
 * SEO title, description, keyword and social texts, whichever SEO plugin the website uses.
 *
 * Two rules: with more than one SEO plugin active, none is guessed; and every write is read back from the plugin before
 * it counts as done. LD3 relies on `GET /seo/providers` and `PUT /posts/{id}/seo`, so their answers must stay stable.
 */
final class Seo_Bridge extends Bridge {

	const LIMITS = array(
		'title'               => 200,
		'description'         => 320,
		'focus_keyword'       => 200,
		'canonical_url'       => 2048,
		'og_title'            => 200,
		'og_description'      => 320,
		'twitter_title'       => 200,
		'twitter_description' => 320,
	);
	const CHOICES = array(
		'twitter_card' => array( '', 'summary', 'summary_large_image' ),
		'social_image' => array( '', 'featured' ),
	);

	/** @var Provider[] */
	private $providers;

	public function __construct() {
		$this->providers = array( new Rank_Math(), new Yoast(), new Aioseo(), new Seopress(), new Seo_Framework() );
	}

	public function id(): string {
		return 'seo';
	}

	public function label(): string {
		return __( 'SEO', 'ld3-connector' );
	}

	public function kind(): string {
		return 'seo';
	}

	public function description(): string {
		return __( 'LD3 fills in the title, description, focus keyword and social texts in your SEO plugin.', 'ld3-connector' );
	}

	public function is_active(): bool {
		return array() !== $this->active();
	}

	public function problem(): string {
		$active = $this->active();
		if ( count( $active ) > 1 ) {
			return __( 'More than one SEO plugin is active. LD3 writes nothing until only one is left.', 'ld3-connector' );
		}
		return array() === $active ? '' : $active[0]->problem();
	}

	public function version(): string {
		return implode(
			', ',
			array_map(
				static function ( Provider $provider ): string {
					return trim( $provider->label() . ' ' . $provider->version() );
				},
				$this->active()
			)
		);
	}

	public function actions(): array {
		$post = array( 'type' => 'integer', 'minimum' => 1, 'required' => true );
		$may  = static function ( array $args ): bool {
			return current_user_can( 'edit_post', $args['post_id'] );
		};
		return array(
			'read'  => array(
				'label'      => __( 'Read the SEO data of a post', 'ld3-connector' ),
				'args'       => array( 'post_id' => $post ),
				'permission' => $may,
				'callback'   => function ( array $args ) {
					return $this->read( $args['post_id'] );
				},
			),
			'write' => array(
				'label'      => __( 'Write the SEO data of a post', 'ld3-connector' ),
				'writes'     => true,
				'args'       => array( 'post_id' => $post, 'metadata' => array( 'type' => 'object', 'required' => true ) ),
				'permission' => $may,
				'callback'   => function ( array $args ) {
					return $this->write( $args['post_id'], $args['metadata'] );
				},
			),
		);
	}

	public function register_routes(): void {
		$reads = static function (): bool {
			return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
		};
		$edits = static function ( \WP_REST_Request $request ): bool {
			return current_user_can( 'edit_post', (int) $request['post_id'] );
		};
		register_rest_route( 'ld3/v1', '/seo/providers', array( 'methods' => 'GET', 'callback' => array( $this, 'rest_providers' ), 'permission_callback' => $reads ) );
		register_rest_route( 'ld3/v1', '/seo', array( 'methods' => 'GET', 'callback' => array( $this, 'rest_capabilities' ), 'permission_callback' => $reads ) );
		register_rest_route( 'ld3/v1', '/posts/(?P<post_id>\d+)/seo', array( 'methods' => 'PUT', 'callback' => array( $this, 'rest_put' ), 'permission_callback' => $edits ) );
		register_rest_route(
			'ld3/v1',
			'/seo/posts/(?P<post_id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'rest_read' ), 'permission_callback' => $edits ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'rest_write' ), 'permission_callback' => $edits ),
			)
		);
	}

	/** Every known SEO plugin with its state. LD3 reads `id`, `active`, `read`, `write` and `fields`. */
	public function rest_providers(): array {
		$out = array();
		foreach ( $this->providers as $provider ) {
			$active = $provider->is_active();
			$fields = $active && '' === $provider->problem() ? $provider->fields() : array();
			$out[]  = array(
				'id'           => $provider->id(),
				'name'         => $provider->label(),
				'active'       => $active,
				'version'      => $active ? $provider->version() : '',
				'read'         => array() !== $fields,
				'write'        => array() !== $fields,
				'fields'       => $fields,
				'read_fields'  => $fields,
				'write_fields' => $fields,
				'problem'      => $active ? $provider->problem() : '',
			);
		}
		return $out;
	}

	public function rest_capabilities(): array {
		$active = $this->active();
		$fields = 1 === count( $active ) && '' === $active[0]->problem() ? $active[0]->fields() : array();
		$code   = null;
		if ( array() === $active ) {
			$code = 'seo_plugin_not_found';
		} elseif ( count( $active ) > 1 ) {
			$code = 'seo_plugin_conflict';
		} elseif ( '' !== $active[0]->problem() ) {
			$code = 'seo_setup_unfinished';
		} elseif ( array() === $fields ) {
			$code = 'seo_provider_read_only';
		}
		return array(
			'ok'        => true,
			'available' => null === $code,
			'plugin'    => null === $code ? $active[0]->id() : null,
			'conflict'  => count( $active ) > 1,
			'detected'  => $this->ids( $active ),
			'fields'    => (object) array_fill_keys( $fields, true ),
			'code'      => $code,
		);
	}

	/** @return array|\WP_Error */
	public function rest_put( \WP_REST_Request $request ) {
		$result = $this->write( (int) $request['post_id'], $request->get_json_params() );
		return is_wp_error( $result ) ? $result : array(
			'ok'       => true,
			'verified' => true,
			'plugin'   => $result['provider'],
			'fields'   => $result['updated_fields'],
			'metadata' => $result['metadata'],
		);
	}

	/** @return array|\WP_Error */
	public function rest_read( \WP_REST_Request $request ) {
		return $this->read( (int) $request['post_id'], sanitize_key( (string) $request->get_param( 'provider' ) ) );
	}

	/** @return array|\WP_Error */
	public function rest_write( \WP_REST_Request $request ) {
		return $this->write( (int) $request['post_id'], $request->get_param( 'metadata' ), sanitize_key( (string) $request->get_param( 'provider' ) ) );
	}

	/** @return array|\WP_Error */
	public function read( int $post_id, string $wanted = '' ) {
		$post     = get_post( $post_id );
		$provider = $this->choose( $wanted );
		if ( ! $post ) {
			return $this->no_post();
		}
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$usable = $this->usable( $provider );
		if ( is_wp_error( $usable ) ) {
			return $usable;
		}
		$metadata = $provider->read( $post );
		return is_wp_error( $metadata ) ? $metadata : array(
			'post_id'  => $post->ID,
			'provider' => $provider->id(),
			'metadata' => $metadata,
			'fields'   => array_keys( $metadata ),
		);
	}

	/**
	 * Writes all given fields or none, then reads them back.
	 *
	 * @param mixed $metadata
	 * @return array|\WP_Error
	 */
	public function write( int $post_id, $metadata, string $wanted = '' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return $this->no_post();
		}
		if ( ! is_array( $metadata ) || array() === $metadata ) {
			return new \WP_Error( 'ld3_seo_metadata_invalid', __( 'Please provide at least one SEO field.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$provider = $this->choose( $wanted );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		$usable = $this->usable( $provider );
		if ( is_wp_error( $usable ) ) {
			return $usable;
		}
		$fields = $provider->fields();
		if ( array() === $fields ) {
			return new \WP_Error( 'ld3_seo_forbidden', __( 'The connected WordPress user may not change SEO data.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		$unsupported = array_values( array_diff( array_keys( $metadata ), $fields ) );
		if ( array() !== $unsupported ) {
			return new \WP_Error( 'ld3_seo_fields_unsupported', __( 'The active SEO plugin does not have every requested field.', 'ld3-connector' ), array( 'status' => 400, 'unsupported_fields' => $unsupported ) );
		}
		$values = array();
		foreach ( $metadata as $field => $value ) {
			$clean = self::clean( $field, $value );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$values[ $field ] = $clean;
		}
		$written = $provider->write( $post, $values );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		$stored = $provider->read( $post );
		foreach ( $values as $field => $value ) {
			if ( is_wp_error( $stored ) || ! self::same( $value, (string) ( $stored[ $field ] ?? '' ) ) ) {
				return new \WP_Error( 'ld3_seo_verify_failed', __( 'The SEO plugin did not keep a value. Please read the SEO data before trying again.', 'ld3-connector' ), array( 'status' => 502, 'provider' => $provider->id(), 'field' => $field ) );
			}
		}
		return array(
			'post_id'            => $post->ID,
			'provider'           => $provider->id(),
			'updated_fields'     => array_keys( $values ),
			'unsupported_fields' => array(),
			'metadata'           => $stored,
		);
	}

	/** @return string|\WP_Error */
	private static function clean( string $field, $value ) {
		if ( ! is_string( $value ) ) {
			return new \WP_Error( 'ld3_seo_value_invalid', __( 'SEO values must be text.', 'ld3-connector' ), array( 'status' => 400, 'field' => $field ) );
		}
		if ( isset( self::CHOICES[ $field ] ) ) {
			return in_array( $value, self::CHOICES[ $field ], true ) ? $value : new \WP_Error( 'ld3_seo_value_invalid', __( 'This value is not one of the allowed choices.', 'ld3-connector' ), array( 'status' => 400, 'field' => $field ) );
		}
		if ( 'canonical_url' === $field ) {
			$url = trim( $value );
			if ( '' === $url ) {
				return '';
			}
			$clean = strlen( $url ) <= self::LIMITS[ $field ] ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
			return '' !== $clean ? $clean : new \WP_Error( 'ld3_seo_url_invalid', __( 'The canonical address must be a valid web address.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		// Not `sanitize_text_field()`: it eats "%de" and the like, which SEO plugins use as placeholders (`%%description%%`).
		$text = wp_check_invalid_utf8( $value );
		$text = trim( (string) preg_replace( '/[\x00-\x20\x7F]+/', ' ', wp_strip_all_tags( $text ) ) );
		return mb_substr( $text, 0, self::LIMITS[ $field ] );
	}

	/** @return true|\WP_Error */
	private function usable( Provider $provider ) {
		$problem = $provider->problem();
		return '' === $problem ? true : new \WP_Error( 'ld3_seo_setup_unfinished', $problem, array( 'status' => 424, 'provider' => $provider->id() ) );
	}

	/** The same text? Some plugins store `&` as `&amp;`, and The SEO Framework sets typographic quotes and dashes. */
	private static function same( string $wanted, string $stored ): bool {
		$plain = static function ( string $text ): string {
			$text = html_entity_decode( wptexturize( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		};
		return $plain( $wanted ) === $plain( $stored );
	}

	/** @return Provider[] */
	private function active(): array {
		return array_values(
			array_filter(
				$this->providers,
				static function ( Provider $provider ): bool {
					return $provider->is_active();
				}
			)
		);
	}

	/** @return Provider|\WP_Error */
	private function choose( string $wanted ) {
		$active = $this->active();
		foreach ( $active as $provider ) {
			if ( $wanted === $provider->id() ) {
				return $provider;
			}
		}
		if ( '' !== $wanted ) {
			return new \WP_Error( 'ld3_seo_provider_inactive', __( 'The requested SEO plugin is not active.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		if ( 1 === count( $active ) ) {
			return $active[0];
		}
		return new \WP_Error(
			'ld3_seo_provider_ambiguous',
			array() === $active ? __( 'No supported SEO plugin is active.', 'ld3-connector' ) : __( 'More than one SEO plugin is active. Please keep only one.', 'ld3-connector' ),
			array( 'status' => 409, 'providers' => $this->ids( $active ) )
		);
	}

	/** @return string[] */
	private function ids( array $providers ): array {
		return array_map(
			static function ( Provider $provider ): string {
				return $provider->id();
			},
			$providers
		);
	}

	private function no_post(): \WP_Error {
		return new \WP_Error( 'ld3_seo_post_not_found', __( 'This post does not exist.', 'ld3-connector' ), array( 'status' => 404 ) );
	}
}
