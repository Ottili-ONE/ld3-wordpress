<?php
/** Standalone SEO adapter behavior tests; no WordPress install is required. */
define( 'ABSPATH', __DIR__ . '/../' );

$GLOBALS['ld3_seo_test_options'] = array(
	'active_plugins' => array(
		'seo-by-rank-math/rank-math.php',
		'wordpress-seo/wp-seo.php',
		'all-in-one-seo-pack/all_in_one_seo_pack.php',
		'wp-seopress/seopress.php',
		'autodescription/autodescription.php',
	),
);
$GLOBALS['ld3_seo_meta'] = array();

function __( $message, $domain = '' ) { return $message; }
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ld3_seo_test_options'] )
		? $GLOBALS['ld3_seo_test_options'][ $key ]
		: $default;
}
function get_site_option( $key, $default = false ) { return $default; }
function current_user_can( $capability ) {
	return isset( $GLOBALS['ld3_seo_caps'][ $capability ] ) ? (bool) $GLOBALS['ld3_seo_caps'][ $capability ] : in_array( $capability, array( 'edit_posts', 'edit_pages' ), true );
}
$GLOBALS['ld3_seo_caps'] = array();
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function esc_url_raw( $value, $protocols = array( 'http', 'https' ) ) {
	$value = trim( (string) $value );
	$scheme = parse_url( $value, PHP_URL_SCHEME );
	return in_array( $scheme, $protocols, true ) ? $value : '';
}
function absint( $value ) { return abs( (int) $value ); }
function get_post( $id ) {
	return 7 === (int) $id ? (object) array( 'ID' => 7, 'post_type' => 'post' ) : null;
}
function get_post_type_object( $post_type ) {
	return (object) array( 'show_in_rest' => true, 'rest_base' => 'posts' );
}
function get_post_meta( $post_id, $key, $single = true ) {
	return $GLOBALS['ld3_seo_meta'][ $post_id ][ $key ] ?? '';
}
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['ld3_seo_meta'][ $post_id ][ $key ] = $value;
	return true;
}

class WPSEO_Meta {
	public static function set_value( $key, $value, $post_id ) {
		$GLOBALS['ld3_seo_meta'][ $post_id ][ '_yoast_wpseo_' . $key ] = $value;
	}
	public static function get_value( $key, $post_id ) {
		return $GLOBALS['ld3_seo_meta'][ $post_id ][ '_yoast_wpseo_' . $key ] ?? '';
	}
}

class LD3_Test_TSF_Post_Meta {
	public function get_meta_item( $key, $post_id ) { return $GLOBALS['ld3_tsf_meta'][ $post_id ][ $key ] ?? ''; }
	public function update_single_meta_item( $key, $value, $post_id ) { $GLOBALS['ld3_tsf_meta'][ $post_id ][ $key ] = $value; }
}
class LD3_Test_TSF_Plugin { public function post() { return new LD3_Test_TSF_Post_Meta(); } }
class LD3_Test_TSF_Data { public function plugin() { return new LD3_Test_TSF_Plugin(); } }
class LD3_Test_TSF { public function data() { return new LD3_Test_TSF_Data(); } }

function is_wp_error( $value ) { return $value instanceof WP_Error; }
$GLOBALS['ld3_yoast_abilities_enabled'] = false;
$GLOBALS['ld3_yoast_ability_calls'] = array();
$GLOBALS['ld3_yoast_ability_input_fields'] = array();
$GLOBALS['ld3_yoast_ability_output_fields'] = array();
$GLOBALS['ld3_yoast_ability_data'] = array(
	'seo_title'             => 'Yoast SEO title',
	'seo_title_rendered'    => 'Yoast SEO title | Site name',
	'meta_description'      => 'Yoast description',
	'meta_description_rendered' => 'Yoast description',
	'focus_keyphrase'       => 'Yoast focus phrase',
	'canonical'             => 'https://example.test/yoast',
	'canonical_rendered'    => 'https://example.test/yoast',
	'open_graph_title'      => 'Yoast Open Graph title',
	'open_graph_title_rendered' => 'Yoast Open Graph title',
	'open_graph_description'=> 'Yoast Open Graph description',
	'open_graph_description_rendered' => 'Yoast Open Graph description',
	'twitter_title'         => 'Yoast X title',
	'twitter_title_rendered'=> 'Yoast X title',
	'twitter_description'   => 'Yoast X description',
	'twitter_description_rendered' => null,
	'is_cornerstone'        => true,
	'noindex'               => null,
	'nofollow'              => false,
	'noimageindex'          => false,
	'noarchive'             => false,
	'nosnippet'             => false,
	'schema_page_type'      => 'WebPage',
	'schema_article_type'   => 'NewsArticle',
	'seo_score'             => 'good',
	'readability_score'     => 'ok',
	'inclusive_language_score' => 'good',
);

class LD3_Test_Yoast_Ability {
	private $name;
	public function __construct( $name ) { $this->name = $name; }
	public function get_input_schema() {
		return array( 'type' => 'object', 'properties' => array_fill_keys( $GLOBALS['ld3_yoast_ability_input_fields'], array() ) );
	}
	public function get_output_schema() {
		return array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array_fill_keys( $GLOBALS['ld3_yoast_ability_output_fields'], array() ) ) );
	}
	public function execute( $input = null ) {
		$GLOBALS['ld3_yoast_ability_calls'][] = array( 'name' => $this->name, 'input' => $input );
		if ( ! current_user_can( 'wpseo_edit_advanced_metadata' ) ) {
			return new WP_Error( 'yoast_permission_denied', 'Advanced metadata permission required.', array( 'status' => 403 ) );
		}
		if ( 'yoast-seo/get-post-seo-data' === $this->name ) {
			return array(
				array_merge(
					$GLOBALS['ld3_yoast_ability_data'],
					array(
						'post_id'     => (int) ( $input['post_id'] ?? 0 ),
						'post_title'  => 'Test post',
						'permalink'   => 'https://example.test/post',
						'post_type'   => 'post',
						'post_status' => 'draft',
					)
				),
			);
		}
		foreach ( $input as $field => $value ) {
			if ( 'post_id' !== $field ) {
				$GLOBALS['ld3_yoast_ability_data'][ $field ] = $value;
			}
		}
		return array_merge(
			$GLOBALS['ld3_yoast_ability_data'],
			array(
				'post_id'     => (int) ( $input['post_id'] ?? 0 ),
				'post_title'  => 'Test post',
				'permalink'   => 'https://example.test/post',
				'post_type'   => 'post',
				'post_status' => 'draft',
			)
		);
	}
}
$GLOBALS['ld3_yoast_ability_input_fields'] = array(
	'post_id', 'seo_title', 'meta_description', 'canonical', 'is_cornerstone', 'noindex', 'nofollow',
	'noimageindex', 'noarchive', 'nosnippet', 'open_graph_title', 'open_graph_description',
	'twitter_title', 'twitter_description', 'schema_page_type', 'schema_article_type',
);
$GLOBALS['ld3_yoast_ability_output_fields'] = array(
	'post_id', 'post_title', 'permalink', 'post_type', 'post_status', 'seo_title', 'seo_title_rendered',
	'meta_description', 'meta_description_rendered', 'focus_keyphrase', 'canonical', 'canonical_rendered',
	'is_cornerstone', 'noindex', 'nofollow', 'noimageindex', 'noarchive', 'nosnippet', 'open_graph_title',
	'open_graph_title_rendered', 'open_graph_description', 'open_graph_description_rendered', 'twitter_title',
	'twitter_title_rendered', 'twitter_description', 'twitter_description_rendered', 'schema_page_type', 'schema_article_type',
	'seo_score', 'readability_score', 'inclusive_language_score',
);
function wp_has_ability( $name ) {
	return ! empty( $GLOBALS['ld3_yoast_abilities_enabled'] )
		&& in_array( $name, array( 'yoast-seo/get-post-seo-data', 'yoast-seo/update-post-seo-data' ), true );
}
function wp_get_ability( $name ) {
	return wp_has_ability( $name ) ? new LD3_Test_Yoast_Ability( $name ) : null;
}

class WP_REST_Request {
	private $method;
	private $route;
	private $params = array();
	private $body = array();
	public function __construct( $method, $route ) {
		$this->method = $method;
		$this->route  = $route;
	}
	public function set_param( $key, $value ) { $this->params[ $key ] = $value; }
	public function set_body_params( $value ) { $this->body = $value; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
	public function get_method() { return $this->method; }
	public function get_route() { return $this->route; }
	public function get_body_params() { return $this->body; }
}

class WP_REST_Response {
	private $data;
	private $status;
	public function __construct( $data, $status = 200 ) {
		$this->data = $data;
		$this->status = $status;
	}
	public function get_data() { return $this->data; }
	public function get_status() { return $this->status; }
}

function rest_do_request( $request ) {
	$GLOBALS['ld3_seo_rest_requests'][] = $request;
	$route = $request->get_route();
	$method = $request->get_method();
	if ( isset( $GLOBALS['ld3_seo_rest_failures'][ $route ] ) && in_array( $method, array( 'POST', 'PUT' ), true ) ) {
		return new WP_REST_Response( $GLOBALS['ld3_seo_rest_failures'][ $route ], 403 );
	}
	if ( '/rankmath/v1/updateMeta' === $route && 'POST' === $method ) {
		if ( ! empty( $GLOBALS['ld3_rank_math_denied'] ) ) {
			return new WP_REST_Response( array( 'code' => 'rest_forbidden', 'message' => 'Rank Math permission denied.' ), 403 );
		}
		$payload = $request->get_body_params();
		$post_id = (int) ( $payload['objectID'] ?? 0 );
		foreach ( (array) ( $payload['meta'] ?? array() ) as $key => $value ) {
			$GLOBALS['ld3_seo_meta'][ $post_id ][ $key ] = $value;
		}
		return new WP_REST_Response( array( 'updated' => true, 'objectID' => $post_id ), 200 );
	}
	if ( 'PUT' === $method && false !== strpos( $route, '/seopress/v1/posts/' ) ) {
		$payload = $request->get_body_params();
		$group = substr( $route, strrpos( $route, '/' ) + 1 );
		$GLOBALS['ld3_seopress_meta'][ $group ] = array_merge( $GLOBALS['ld3_seopress_meta'][ $group ] ?? array(), $payload );
	}
	if ( false !== strpos( $route, '/wp/v2/' ) ) {
		if ( 'GET' === $method ) {
			return new WP_REST_Response(
				array( 'id' => 7, 'aioseo_meta_data' => $GLOBALS['ld3_aioseo_meta'] ?? array(), 'aioseo_head_json' => $GLOBALS['ld3_aioseo_head_json'] ?? array() ),
				200
			);
		}
		$body = $request->get_body_params();
		$GLOBALS['ld3_aioseo_meta'] = array_merge( $GLOBALS['ld3_aioseo_meta'] ?? array(), $body['aioseo_meta_data'] ?? array() );
		return new WP_REST_Response( array( 'id' => 7, 'aioseo_meta_data' => $GLOBALS['ld3_aioseo_meta'], 'aioseo_head_json' => $GLOBALS['ld3_aioseo_head_json'] ?? array() ), 200 );
	}
	$data = array();
	if ( false !== strpos( $route, 'title-description-metas' ) ) {
		$data = $GLOBALS['ld3_seopress_meta']['title-description-metas'] ?? array( 'title' => 'SEO title from provider', 'description' => 'SEO description from provider' );
	} elseif ( false !== strpos( $route, 'target-keywords' ) ) {
		$data = $GLOBALS['ld3_seopress_meta']['target-keywords'] ?? array( '_seopress_analysis_target_kw' => 'regional, news' );
	} elseif ( false !== strpos( $route, 'social-settings' ) ) {
		$data = $GLOBALS['ld3_seopress_meta']['social-settings'] ?? array( '_seopress_social_fb_title' => 'Open Graph title' );
	} elseif ( false !== strpos( $route, 'meta-robot-settings' ) ) {
		$data = $GLOBALS['ld3_seopress_meta']['meta-robot-settings'] ?? array( '_seopress_robots_canonical' => 'https://example.test/canonical' );
	}
	return new WP_REST_Response( 'GET' === $method ? array( 'data' => $data ) : array( 'code' => 'success' ), 200 );
}

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

require __DIR__ . '/../includes/class-ld3-seo-integration.php';

$tests = 0;
$failures = array();
function seo_expect( $name, $expected, $actual ) {
	global $tests, $failures;
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
		echo "FAIL {$name}\n";
	} else {
		echo "PASS {$name}\n";
	}
}

$integration = new LD3_SEO_Integration();
$providers   = $integration->get_providers();
$expected    = array( 'rank_math', 'yoast', 'aioseo', 'seopress', 'the_seo_framework' );
seo_expect( 'all five supported providers are returned', $expected, array_column( $providers, 'id' ) );
seo_expect( 'all configured provider plugins are detected as active', 5, count( $integration->get_active_providers() ) );
seo_expect( 'The SEO Framework is not advertised as writable without its public post API', false, $providers[4]['write'] );

$result = $integration->resolve_provider();
seo_expect( 'automatic selection refuses to guess across several SEO plugins', true, is_wp_error( $result ) );
seo_expect( 'ambiguous provider selection has a stable error code', 'ld3_seo_provider_ambiguous', $result->get_error_code() );

$explicit = $integration->resolve_provider( 'yoast' );
seo_expect( 'explicit selection resolves the Yoast provider', 'yoast', $explicit['id'] );
seo_expect( 'legacy Yoast write mode is identified', 'yoast_meta_api', $providers[1]['write_mode'] );
seo_expect( 'legacy Yoast metadata is read-only without the advanced metadata capability', false, $providers[1]['write'] );
$legacy_denied = $integration->update_post( 7, array( 'title' => 'Denied title' ), 'yoast' );
seo_expect( 'legacy Yoast writes are refused without the advanced metadata capability', true, is_wp_error( $legacy_denied ) );
seo_expect( 'legacy Yoast permission refusal has a stable code', 'ld3_yoast_forbidden', $legacy_denied->get_error_code() );
$GLOBALS['ld3_seo_caps']['wpseo_edit_advanced_metadata'] = true;
$legacy_allowed = $integration->get_providers()[1];
seo_expect( 'legacy Yoast advertises writes when its advanced metadata capability is granted', true, $legacy_allowed['write'] );

$updated = $integration->update_post(
	7,
	array(
		'title'         => '  Example <b>title</b> ',
		'description'   => 'A useful <script>description</script>.',
		'canonical_url' => 'https://example.test/article',
		'unknown_field' => 'ignored',
	),
	'yoast'
);
seo_expect( 'SEO update completes for a supported provider', true, is_array( $updated ) );
seo_expect( 'SEO title is sanitized and mapped to the Yoast key', 'Example title', $GLOBALS['ld3_seo_meta'][7]['_yoast_wpseo_title'] );
seo_expect( 'SEO description is sanitized and mapped to the Yoast key', 'A useful description.', $GLOBALS['ld3_seo_meta'][7]['_yoast_wpseo_metadesc'] );
seo_expect( 'canonical URL is stored only as an HTTP URL', 'https://example.test/article', $GLOBALS['ld3_seo_meta'][7]['_yoast_wpseo_canonical'] );
seo_expect( 'unknown fields are not written', false, isset( $GLOBALS['ld3_seo_meta'][7]['unknown_field'] ) );
seo_expect( 'unknown fields are reported to the caller', array( 'unknown_field' ), $updated['unsupported_fields'] );
$legacy_read = $integration->read_post( 7, 'yoast' );
seo_expect( 'legacy Yoast metadata reads through the plugin metadata API', 'Example title', $legacy_read['metadata']['title'] );

$invalid = $integration->update_post( 7, array( 'canonical_url' => 'javascript:alert(1)' ), 'yoast' );
seo_expect( 'unsafe canonical URLs are refused', true, is_wp_error( $invalid ) );
seo_expect( 'unsafe canonical URLs return the correct error', 'ld3_seo_url_invalid', $invalid->get_error_code() );

$bad_value = $integration->update_post( 7, array( 'title' => array( 'not', 'scalar' ) ), 'yoast' );
seo_expect( 'non-scalar metadata values are refused', true, is_wp_error( $bad_value ) );

$missing = $integration->read_post( 999, 'yoast' );
seo_expect( 'missing posts are refused', true, is_wp_error( $missing ) );
seo_expect( 'missing post errors are stable', 'ld3_seo_post_not_found', $missing->get_error_code() );

$GLOBALS['ld3_seo_test_options']['active_plugins'] = array( 'wordpress-seo/wp-seo.php' );
$GLOBALS['ld3_yoast_abilities_enabled'] = true;
$GLOBALS['ld3_seo_caps'] = array( 'wpseo_edit_advanced_metadata' => false );
$yoast_provider = $integration->get_providers()[1];
seo_expect( 'Yoast Abilities are advertised as the write integration on WordPress 6.9+', 'yoast_abilities_api', $yoast_provider['write_mode'] );
seo_expect( 'Yoast read capability respects its advanced metadata permission', false, $yoast_provider['read'] );
seo_expect( 'Yoast write capability respects its advanced metadata permission', false, $yoast_provider['write'] );

$yoast_denied = $integration->read_post( 7, 'yoast' );
seo_expect( 'Yoast ability read is rejected without the advanced metadata capability', true, is_wp_error( $yoast_denied ) );
seo_expect( 'Yoast ability writes are refused before provider execution when advanced metadata access is missing', 'ld3_yoast_forbidden', $yoast_denied->get_error_code() );

$GLOBALS['ld3_seo_caps']['wpseo_edit_advanced_metadata'] = true;
$yoast_provider = $integration->get_providers()[1];
seo_expect( 'Yoast read capability is reported after the advanced metadata permission is granted', true, $yoast_provider['read'] );
seo_expect( 'Yoast write capability is reported after the advanced metadata permission is granted', true, $yoast_provider['write'] );
seo_expect( 'Yoast modern Ability exposes focus keyword as read-only', false, in_array( 'focus_keyword', $yoast_provider['write_fields'], true ) );
seo_expect( 'Yoast modern Ability retains focus keyword read support', true, in_array( 'focus_keyword', $yoast_provider['read_fields'], true ) );
foreach ( array( 'noindex', 'nofollow', 'noimageindex', 'noarchive', 'nosnippet', 'is_cornerstone', 'schema_page_type', 'schema_article_type' ) as $technical_field ) {
	seo_expect( 'Yoast modern Ability advertises ' . $technical_field . ' as writable', true, in_array( $technical_field, $yoast_provider['write_fields'], true ) );
}
foreach ( array( 'title_rendered', 'description_rendered', 'canonical_url_rendered', 'og_title_rendered', 'og_description_rendered', 'twitter_title_rendered', 'twitter_description_rendered' ) as $rendered_field ) {
	seo_expect( 'Yoast ' . $rendered_field . ' is read-only', false, in_array( $rendered_field, $yoast_provider['write_fields'], true ) );
	seo_expect( 'Yoast ' . $rendered_field . ' is readable', true, in_array( $rendered_field, $yoast_provider['read_fields'], true ) );
}
foreach ( array( 'seo_score', 'readability_score', 'inclusive_language_score' ) as $score_field ) {
	seo_expect( 'Yoast ' . $score_field . ' is read-only', false, in_array( $score_field, $yoast_provider['write_fields'], true ) );
	seo_expect( 'Yoast ' . $score_field . ' is readable', true, in_array( $score_field, $yoast_provider['read_fields'], true ) );
}

$GLOBALS['ld3_yoast_ability_calls'] = array();
$yoast_read = $integration->read_post( 7, 'yoast' );
seo_expect( 'Yoast SEO reads through the native post SEO Ability', 'Yoast SEO title', $yoast_read['metadata']['title'] );
seo_expect( 'Yoast focus keyphrase is normalized to LD3 focus_keyword', 'Yoast focus phrase', $yoast_read['metadata']['focus_keyword'] );
seo_expect( 'Yoast canonical metadata is normalized to LD3 canonical_url', 'https://example.test/yoast', $yoast_read['metadata']['canonical_url'] );
seo_expect( 'Yoast nullable noindex state is preserved', null, $yoast_read['metadata']['noindex'] );
seo_expect( 'Yoast boolean cornerstone state is preserved', true, $yoast_read['metadata']['is_cornerstone'] );
seo_expect( 'Yoast schema page type is exposed', 'WebPage', $yoast_read['metadata']['schema_page_type'] );
seo_expect( 'Yoast rendered SEO title includes the active title template', 'Yoast SEO title | Site name', $yoast_read['metadata']['title_rendered'] );
seo_expect( 'Yoast rendered description is exposed', 'Yoast description', $yoast_read['metadata']['description_rendered'] );
seo_expect( 'Yoast rendered canonical URL is exposed', 'https://example.test/yoast', $yoast_read['metadata']['canonical_url_rendered'] );
seo_expect( 'Yoast null rendered social output remains distinct from an empty override', null, $yoast_read['metadata']['twitter_description_rendered'] );
seo_expect( 'Yoast SEO score is exposed as read-only quality metadata', 'good', $yoast_read['metadata']['seo_score'] );
seo_expect( 'Yoast readability score is exposed as read-only quality metadata', 'ok', $yoast_read['metadata']['readability_score'] );
seo_expect( 'Yoast inclusive language score is exposed as read-only quality metadata', 'good', $yoast_read['metadata']['inclusive_language_score'] );
seo_expect( 'Yoast read response field inventory matches returned metadata', true, in_array( 'seo_score', $yoast_read['fields'], true ) );
seo_expect( 'Yoast read invokes the exact post ID ability input', 7, $GLOBALS['ld3_yoast_ability_calls'][0]['input']['post_id'] );

$yoast_update = $integration->update_post(
	7,
	array(
		'title'               => 'Updated Yoast title',
		'description'         => 'Updated Yoast description',
		'focus_keyword'       => 'updated keyphrase',
		'canonical_url'       => 'https://example.test/new-canonical',
		'og_title'             => 'New Open Graph title',
		'twitter_description'  => 'New X description',
		'is_cornerstone'        => true,
		'noindex'               => true,
		'nofollow'              => true,
		'noimageindex'          => true,
		'noarchive'             => false,
		'nosnippet'             => true,
		'schema_page_type'      => 'WebPage',
		'schema_article_type'   => 'NewsArticle',
	),
	'yoast'
);
seo_expect( 'Yoast SEO updates through the native post SEO Ability', true, is_array( $yoast_update ) );
$yoast_write = $GLOBALS['ld3_yoast_ability_calls'][1];
seo_expect( 'Yoast SEO title maps to seo_title', 'Updated Yoast title', $yoast_write['input']['seo_title'] );
seo_expect( 'Yoast description maps to meta_description', 'Updated Yoast description', $yoast_write['input']['meta_description'] );
seo_expect( 'Yoast focus keyword is not sent to the modern write Ability', false, array_key_exists( 'focus_keyphrase', $yoast_write['input'] ) );
seo_expect( 'Yoast focus keyword is reported as unsupported for modern writes', array( 'focus_keyword' ), $yoast_update['unsupported_fields'] );
seo_expect( 'Yoast canonical URL maps to canonical', 'https://example.test/new-canonical', $yoast_write['input']['canonical'] );
seo_expect( 'Yoast Open Graph title maps to open_graph_title', 'New Open Graph title', $yoast_write['input']['open_graph_title'] );
seo_expect( 'Yoast X description maps to twitter_description', 'New X description', $yoast_write['input']['twitter_description'] );
seo_expect( 'Yoast noindex flag preserves boolean type', true, $yoast_write['input']['noindex'] );
seo_expect( 'Yoast nofollow flag preserves boolean type', true, $yoast_write['input']['nofollow'] );
seo_expect( 'Yoast noarchive false value is not converted to null', false, $yoast_write['input']['noarchive'] );
seo_expect( 'Yoast cornerstone flag maps to the native Ability field', true, $yoast_write['input']['is_cornerstone'] );
seo_expect( 'Yoast schema page type maps to the native Ability field', 'WebPage', $yoast_write['input']['schema_page_type'] );
seo_expect( 'Yoast schema article type maps to the native Ability field', 'NewsArticle', $yoast_write['input']['schema_article_type'] );
seo_expect( 'Yoast update response includes a verified read-back', 'Updated Yoast title', $yoast_update['metadata']['title'] );
seo_expect( 'Yoast update verifies boolean flags without string coercion', true, $yoast_update['metadata']['noindex'] && $yoast_update['metadata']['nofollow'] );
seo_expect( 'Yoast update verifies schema type values', 'NewsArticle', $yoast_update['metadata']['schema_article_type'] );
$yoast_null_update = $integration->update_post( 7, array( 'noindex' => null, 'schema_page_type' => null ), 'yoast' );
seo_expect( 'Yoast noindex null clears the override and preserves the default', true, is_array( $yoast_null_update ) && null === $yoast_null_update['metadata']['noindex'] );
seo_expect( 'Yoast schema null clears the custom schema page type', true, is_array( $yoast_null_update ) && null === $yoast_null_update['metadata']['schema_page_type'] );
$yoast_force_index = $integration->update_post( 7, array( 'noindex' => false ), 'yoast' );
seo_expect( 'Yoast noindex false explicitly forces indexing rather than clearing the override', true, is_array( $yoast_force_index ) && false === $yoast_force_index['metadata']['noindex'] );
$yoast_bad_flag = $integration->update_post( 7, array( 'noindex' => 'true' ), 'yoast' );
seo_expect( 'Yoast technical flags reject string booleans', true, is_wp_error( $yoast_bad_flag ) );
seo_expect( 'Yoast technical flag type errors identify the stable validation code', 'ld3_seo_value_invalid', $yoast_bad_flag->get_error_code() );
$yoast_score_write = $integration->update_post( 7, array( 'seo_score' => 'good' ), 'yoast' );
seo_expect( 'Yoast analysis scores cannot be written by callers', true, is_wp_error( $yoast_score_write ) );
seo_expect( 'Yoast score write attempts are reported as unsupported fields', array( 'seo_score' ), $yoast_score_write->get_error_data()['unsupported_fields'] );
$yoast_rendered_write = $integration->update_post( 7, array( 'title_rendered' => 'Forged rendered title' ), 'yoast' );
seo_expect( 'Yoast rendered output cannot be written by callers', true, is_wp_error( $yoast_rendered_write ) );
seo_expect( 'Yoast rendered output write attempts are reported as unsupported fields', array( 'title_rendered' ), $yoast_rendered_write->get_error_data()['unsupported_fields'] );

$GLOBALS['ld3_yoast_abilities_enabled'] = true;
$GLOBALS['ld3_seo_caps'] = array( 'wpseo_edit_advanced_metadata' => true );
$GLOBALS['ld3_yoast_ability_input_fields'] = array( 'post_id', 'seo_title', 'meta_description', 'canonical' );
$GLOBALS['ld3_yoast_ability_output_fields'] = array( 'post_id', 'seo_title', 'meta_description', 'canonical' );
$older_yoast_provider = $integration->get_providers()[1];
seo_expect( 'Older Yoast Ability schemas do not advertise technical fields they do not accept', false, in_array( 'noindex', $older_yoast_provider['write_fields'], true ) );
seo_expect( 'Older Yoast Ability schemas do not advertise unavailable quality scores', false, in_array( 'seo_score', $older_yoast_provider['read_fields'], true ) );
seo_expect( 'Older Yoast Ability schemas do not advertise fields missing from the installed read schema', false, in_array( 'focus_keyword', $older_yoast_provider['read_fields'], true ) );
$older_yoast_write = $integration->update_post( 7, array( 'noindex' => true ), 'yoast' );
seo_expect( 'Older Yoast Ability schemas refuse technical fields absent from the write schema', true, is_wp_error( $older_yoast_write ) );
seo_expect( 'Older Yoast Ability unsupported field response is stable', 'ld3_seo_fields_unsupported', $older_yoast_write->get_error_code() );
$GLOBALS['ld3_yoast_ability_input_fields'] = array(
	'post_id', 'seo_title', 'meta_description', 'canonical', 'is_cornerstone', 'noindex', 'nofollow',
	'noimageindex', 'noarchive', 'nosnippet', 'open_graph_title', 'open_graph_description',
	'twitter_title', 'twitter_description', 'schema_page_type', 'schema_article_type',
);
$GLOBALS['ld3_yoast_ability_output_fields'] = array(
	'post_id', 'post_title', 'permalink', 'post_type', 'post_status', 'seo_title', 'seo_title_rendered',
	'meta_description', 'meta_description_rendered', 'focus_keyphrase', 'canonical', 'canonical_rendered',
	'is_cornerstone', 'noindex', 'nofollow', 'noimageindex', 'noarchive', 'nosnippet', 'open_graph_title',
	'open_graph_title_rendered', 'open_graph_description', 'open_graph_description_rendered', 'twitter_title',
	'twitter_title_rendered', 'twitter_description', 'twitter_description_rendered', 'schema_page_type', 'schema_article_type',
	'seo_score', 'readability_score', 'inclusive_language_score',
);
$GLOBALS['ld3_yoast_abilities_enabled'] = false;
$legacy_yoast_provider = $integration->get_providers()[1];
seo_expect( 'Legacy Yoast adapter does not advertise modern-only noindex controls', false, in_array( 'noindex', $legacy_yoast_provider['write_fields'], true ) );
seo_expect( 'Legacy Yoast adapter does not advertise modern-only quality scores', false, in_array( 'seo_score', $legacy_yoast_provider['read_fields'], true ) );
$legacy_yoast_technical_write = $integration->update_post( 7, array( 'noindex' => true ), 'yoast' );
seo_expect( 'Legacy Yoast adapter refuses modern-only technical fields', true, is_wp_error( $legacy_yoast_technical_write ) );
seo_expect( 'Legacy Yoast unsupported field response is stable', 'ld3_seo_fields_unsupported', $legacy_yoast_technical_write->get_error_code() );
$GLOBALS['ld3_yoast_abilities_enabled'] = true;

$GLOBALS['ld3_seo_test_options']['active_plugins'] = array( 'wp-seopress/seopress.php' );
$GLOBALS['ld3_seo_rest_requests'] = array();
$seopress_baseline = $integration->read_post( 7, 'seopress' );
seo_expect( 'SEOPress baseline metadata can be read before any update', true, is_array( $seopress_baseline ) );
seo_expect( 'SEOPress baseline title is normalized from provider response', 'SEO title from provider', $seopress_baseline['metadata']['title'] );
seo_expect( 'SEOPress baseline target keyword is normalized from provider response', 'regional, news', $seopress_baseline['metadata']['focus_keyword'] );
seo_expect( 'SEOPress baseline social title is normalized from provider response', 'Open Graph title', $seopress_baseline['metadata']['og_title'] );
seo_expect( 'SEOPress baseline canonical URL is normalized from provider response', 'https://example.test/canonical', $seopress_baseline['metadata']['canonical_url'] );
$seopress_update = $integration->update_post(
	7,
	array(
		'title'         => 'SEOPress title',
		'description'   => 'SEOPress description',
		'focus_keyword' => 'regional news',
		'og_title'      => 'Social title',
		'canonical_url' => 'https://example.test/seo-canonical',
	),
	'seopress'
);
seo_expect( 'SEOPress metadata update succeeds through its native REST API', true, is_array( $seopress_update ) );
$put_requests = array_values(
	array_filter(
		$GLOBALS['ld3_seo_rest_requests'],
		function ( $request ) { return 'PUT' === $request->get_method(); }
	)
);
seo_expect( 'SEOPress fields are grouped into four provider endpoints', 4, count( $put_requests ) );
seo_expect( 'SEOPress title and description use the title-description route', '/seopress/v1/posts/7/title-description-metas', $put_requests[0]->get_route() );
seo_expect( 'SEOPress title uses the provider field name', 'SEOPress title', $put_requests[0]->get_body_params()['title'] );
seo_expect( 'SEOPress target keywords use the provider field name', 'regional news', $put_requests[1]->get_body_params()['_seopress_analysis_target_kw'] );
seo_expect( 'SEOPress social metadata uses its social-settings endpoint', '/seopress/v1/posts/7/social-settings', $put_requests[2]->get_route() );
seo_expect( 'SEOPress canonical metadata uses its robots endpoint', '/seopress/v1/posts/7/meta-robot-settings', $put_requests[3]->get_route() );

$GLOBALS['ld3_seo_rest_requests'] = array();
$seopress_read = $integration->read_post( 7, 'seopress' );
seo_expect( 'SEOPress metadata can be read through provider endpoints', true, is_array( $seopress_read ) );
seo_expect( 'SEOPress title read-back reflects the saved metadata', 'SEOPress title', $seopress_read['metadata']['title'] );
seo_expect( 'SEOPress keyword read-back reflects the saved metadata', 'regional news', $seopress_read['metadata']['focus_keyword'] );
seo_expect( 'SEOPress social title read-back reflects the saved metadata', 'Social title', $seopress_read['metadata']['og_title'] );
seo_expect( 'SEOPress canonical URL read-back reflects the saved metadata', 'https://example.test/seo-canonical', $seopress_read['metadata']['canonical_url'] );

$GLOBALS['ld3_seo_rest_requests'] = array();
$GLOBALS['ld3_seo_rest_failures'] = array(
	'/seopress/v1/posts/7/target-keywords' => array( 'code' => 'rest_forbidden', 'message' => 'SEO role restriction.' ),
);
$partial = $integration->update_post( 7, array( 'title' => 'Will save', 'focus_keyword' => 'blocked' ), 'seopress' );
seo_expect( 'SEOPress partial provider failures are not reported as full success', true, is_wp_error( $partial ) );
seo_expect( 'SEOPress partial writes have a reconciliation error code', 'ld3_seopress_partial_update', $partial->get_error_code() );
seo_expect( 'SEOPress partial writes retain successful field information', array( 'title' ), $partial->get_error_data()['updated_fields'] );
unset( $GLOBALS['ld3_seo_rest_failures'] );

$GLOBALS['ld3_seo_test_options']['active_plugins'] = array( 'seo-by-rank-math/rank-math.php' );
$GLOBALS['ld3_seo_rest_requests'] = array();
$rank_math = $integration->get_providers()[0];
seo_expect( 'Rank Math writes through its native REST API', 'rankmath_rest_api', $rank_math['write_mode'] );
$rank_math_update = $integration->update_post(
	7,
	array(
		'title' => 'Rank Math title',
		'description' => 'Rank Math description',
		'focus_keyword' => 'Rank Math keyword',
		'canonical_url' => 'https://example.test/rank-math',
		'og_title' => 'Rank Math social title',
	),
	'rank_math'
);
seo_expect( 'Rank Math metadata is written and verified through its REST endpoint', true, is_array( $rank_math_update ) );
$rank_math_requests = array_values( array_filter( $GLOBALS['ld3_seo_rest_requests'], function ( $request ) { return '/rankmath/v1/updateMeta' === $request->get_route(); } ) );
seo_expect( 'Rank Math uses the native updateMeta endpoint exactly once', 1, count( $rank_math_requests ) );
seo_expect( 'Rank Math receives the exact WordPress object ID and type', array( 'objectType' => 'post', 'objectID' => 7 ), array_intersect_key( $rank_math_requests[0]->get_body_params(), array_flip( array( 'objectType', 'objectID' ) ) ) );
seo_expect( 'Rank Math metadata fields use the plugin field names', 'Rank Math title', $rank_math_requests[0]->get_body_params()['meta']['rank_math_title'] );
seo_expect( 'Rank Math read-back verifies the saved canonical URL', 'https://example.test/rank-math', $rank_math_update['metadata']['canonical_url'] );
$GLOBALS['ld3_rank_math_denied'] = true;
$rank_math_denied = $integration->update_post( 7, array( 'title' => 'No access' ), 'rank_math' );
seo_expect( 'Rank Math capability refusals are preserved', true, is_wp_error( $rank_math_denied ) );
seo_expect( 'Rank Math permission refusal includes the REST response status', 403, $rank_math_denied->get_error_data()['status'] );
unset( $GLOBALS['ld3_rank_math_denied'] );

$GLOBALS['ld3_seo_test_options']['active_plugins'] = array( 'all-in-one-seo-pack/all_in_one_seo_pack.php' );
$GLOBALS['ld3_aioseo_meta'] = array( 'title' => 'AIOSEO title', 'description' => 'AIOSEO description' );
$GLOBALS['ld3_aioseo_head_json'] = array(
	'title' => 'AIOSEO rendered title',
	'description' => 'AIOSEO rendered description',
	'open_graph' => array( 'title' => 'AIOSEO social title' ),
	'schema' => array( array( '@type' => 'Article' ) ),
);
$GLOBALS['ld3_seo_caps'] = array(
	'aioseo_page_general_settings' => false,
	'aioseo_page_social_settings'  => false,
	'aioseo_page_schema_settings'  => false,
	'aioseo_page_advanced_settings'=> false,
);
$aioseo_provider = $integration->get_providers()[2];
seo_expect( 'AIOSEO reports its opaque rendered head JSON as a read-only output', array( 'rendered_output' ), $aioseo_provider['read_outputs'] );
seo_expect( 'AIOSEO does not advertise rendered head JSON as a writable metadata field', false, in_array( 'rendered_output', $aioseo_provider['write_fields'], true ) );
seo_expect( 'AIOSEO plugin detection does not grant writes without any provider capability', false, $aioseo_provider['write'] );
seo_expect( 'AIOSEO post metadata can be read with WordPress post access without a plugin-specific setting capability', true, $aioseo_provider['read'] );
$aioseo_read_allowed = $integration->read_post( 7, 'aioseo' );
seo_expect( 'AIOSEO metadata reads use the native REST response', true, is_array( $aioseo_read_allowed ) );
seo_expect( 'AIOSEO rendered head JSON is returned unchanged', $GLOBALS['ld3_aioseo_head_json'], $aioseo_read_allowed['rendered_output'] );
$aioseo_get_request = end( $GLOBALS['ld3_seo_rest_requests'] );
seo_expect( 'AIOSEO read requests include the official rendered head JSON field', 'id,aioseo_meta_data,aioseo_head_json', $aioseo_get_request->get_param( '_fields' ) );
$aioseo_write_denied = $integration->update_post( 7, array( 'title' => 'Denied write' ), 'aioseo' );
seo_expect( 'AIOSEO metadata writes are refused when all four provider capabilities are absent', true, is_wp_error( $aioseo_write_denied ) );
seo_expect( 'AIOSEO denied writes return a stable permission error', 'ld3_aioseo_forbidden', $aioseo_write_denied->get_error_code() );
$GLOBALS['ld3_seo_caps']['aioseo_page_social_settings'] = true;
$aioseo_provider = $integration->get_providers()[2];
seo_expect( 'AIOSEO social capability independently enables REST updates', true, $aioseo_provider['write'] );
seo_expect( 'AIOSEO permission inventory preserves the social grant', true, $aioseo_provider['write_permissions']['social'] );
$GLOBALS['ld3_seo_caps']['aioseo_page_general_settings'] = true;
$aioseo_provider = $integration->get_providers()[2];
seo_expect( 'AIOSEO general metadata capability enables provider writes', true, $aioseo_provider['write'] );
$GLOBALS['ld3_seo_caps']['aioseo_page_general_settings'] = false;
$GLOBALS['ld3_seo_caps']['aioseo_page_social_settings'] = false;
$GLOBALS['ld3_seo_caps']['aioseo_page_schema_settings'] = true;
$aioseo_provider = $integration->get_providers()[2];
seo_expect( 'AIOSEO schema permission independently enables REST updates', true, $aioseo_provider['write'] );
$GLOBALS['ld3_seo_caps']['aioseo_page_schema_settings'] = false;
$GLOBALS['ld3_seo_caps']['aioseo_page_advanced_settings'] = true;
$aioseo_provider = $integration->get_providers()[2];
seo_expect( 'AIOSEO advanced permission independently enables REST updates', true, $aioseo_provider['write'] );
$GLOBALS['ld3_seo_caps']['aioseo_page_advanced_settings'] = false;
$GLOBALS['ld3_seo_caps']['aioseo_page_general_settings'] = true;
$GLOBALS['ld3_aioseo_meta']['keyphrases'] = json_encode( array( 'focus' => array( 'keyphrase' => 'old word', 'score' => 70 ), 'additional' => array( array( 'keyphrase' => 'kept word', 'score' => 40 ) ) ) );
$aioseo_keyword = $integration->update_post( 7, array( 'title' => 'With keyword', 'focus_keyword' => 'new word' ), 'aioseo' );
seo_expect( 'AIOSEO takes the focus keyword and reads it back', 'new word', is_array( $aioseo_keyword ) ? $aioseo_keyword['metadata']['focus_keyword'] : $aioseo_keyword->get_error_code() );
seo_expect( 'AIOSEO keeps the additional keyphrases of the site', 'kept word', $GLOBALS['ld3_aioseo_meta']['keyphrases']['additional'][0]['keyphrase'] );
seo_expect( 'AIOSEO drops the score of the old keyword', 0, $GLOBALS['ld3_aioseo_meta']['keyphrases']['focus']['score'] );
seo_expect( 'AIOSEO write mode uses its native REST metadata field', 'aioseo_rest_api', $aioseo_provider['write_mode'] );

foreach ( array( 'general', 'social', 'schema', 'advanced' ) as $permission ) {
	$GLOBALS['ld3_seo_caps'] = array(
		'aioseo_page_general_settings'  => false,
		'aioseo_page_social_settings'   => false,
		'aioseo_page_schema_settings'   => false,
		'aioseo_page_advanced_settings' => false,
	);
	$GLOBALS['ld3_seo_caps'][ 'aioseo_page_' . $permission . '_settings' ] = true;
	$permission_update = $integration->update_post(
		7,
		array( 'title' => 'AIOSEO ' . $permission . ' permission' ),
		'aioseo'
	);
	seo_expect(
		'AIOSEO ' . $permission . ' capability authorizes a real REST update and read-back',
		true,
		is_array( $permission_update ) && 'AIOSEO ' . $permission . ' permission' === $permission_update['metadata']['title']
	);
seo_expect( 'AIOSEO update returns the refreshed rendered head JSON', $GLOBALS['ld3_aioseo_head_json'], $permission_update['rendered_output'] );
}
$GLOBALS['ld3_seo_caps'] = array( 'aioseo_page_general_settings' => true );

$GLOBALS['ld3_seo_rest_requests'] = array();
$aioseo_update = $integration->update_post(
	7,
	array(
		'title'       => 'AIOSEO article title',
		'description' => 'AIOSEO article description',
	),
	'aioseo'
);
seo_expect( 'AIOSEO update returns a successful provider read-back', true, is_array( $aioseo_update ) );
seo_expect( 'AIOSEO title is sent through aioseo_meta_data', 'AIOSEO article title', $GLOBALS['ld3_aioseo_meta']['title'] ?? null );
seo_expect( 'AIOSEO description is sent through aioseo_meta_data', 'AIOSEO article description', $GLOBALS['ld3_aioseo_meta']['description'] ?? null );
seo_expect( 'AIOSEO read-back reports its saved title', 'AIOSEO article title', $aioseo_update['metadata']['title'] );
$aioseo_routes = array_map( function ( $request ) { return $request->get_route(); }, $GLOBALS['ld3_seo_rest_requests'] );
seo_expect( 'AIOSEO uses native WordPress post endpoints rather than custom-table writes', true, in_array( '/wp/v2/posts/7', $aioseo_routes, true ) );

$GLOBALS['ld3_seo_test_options']['active_plugins'] = array();
$none = $integration->resolve_provider();
seo_expect( 'no active SEO provider is not mistaken for a supported provider', true, is_wp_error( $none ) );

eval( 'function tsf() { return new LD3_Test_TSF(); }' );
$GLOBALS['ld3_seo_test_options']['active_plugins'] = array( 'autodescription/autodescription.php' );
$GLOBALS['ld3_tsf_meta'] = array();
$tsf_provider = $integration->get_providers()[4];
seo_expect( 'The SEO Framework exposes writes only when its public post API is present', true, $tsf_provider['write'] );
seo_expect( 'The SEO Framework advertises its native post API write mode', 'tsf_post_api', $tsf_provider['write_mode'] );
$tsf_update = $integration->update_post( 7, array( 'title' => 'TSF title', 'description' => 'TSF description', 'canonical_url' => 'https://example.test/tsf' ), 'the_seo_framework' );
seo_expect( 'The SEO Framework writes through its public post metadata API', true, is_array( $tsf_update ) );
seo_expect( 'The SEO Framework title is verified from its metadata API', 'TSF title', $tsf_update['metadata']['title'] );
seo_expect( 'The SEO Framework description is verified from its metadata API', 'TSF description', $tsf_update['metadata']['description'] );
seo_expect( 'The SEO Framework canonical URL is verified from its metadata API', 'https://example.test/tsf', $tsf_update['metadata']['canonical_url'] );

if ( ! empty( $failures ) ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$tests} tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$tests} SEO integration tests passed.\n";
