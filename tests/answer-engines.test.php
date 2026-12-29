<?php
/** Standalone tests for the answer-engine data: REST write, JSON-LD in the head and llms.txt. */
define( 'ABSPATH', __DIR__ . '/../' );

$GLOBALS['ld3_meta']    = array();
$GLOBALS['ld3_routes']  = array();
$GLOBALS['ld3_seo']     = array();
$GLOBALS['ld3_can']     = true;
$GLOBALS['ld3_options'] = array( 'blog_public' => '1' );

class WP_Error {
	public $code;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; }
}
class LD3_SEO_Integration {
	public function get_providers() { return $GLOBALS['ld3_seo']; }
}
class LD3_Test_Request {
	private $body;
	public function __construct( $body ) { $this->body = $body; }
	public function get_param( $key ) { return 'post_id' === $key ? 7 : null; }
	public function get_json_params() { return $this->body; }
}
function add_action() {}
function register_rest_route( $ns, $route, $definition ) { $GLOBALS['ld3_routes'][ $ns . $route ] = $definition; }
function __( $message ) { return $message; }
function absint( $value ) { return abs( (int) $value ); }
function current_user_can( $capability, $id = 0 ) { return $GLOBALS['ld3_can'] && 'edit_post' === $capability && 7 === $id; }
function sanitize_text_field( $value ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $value ) ) ); }
function wp_strip_all_tags( $value ) { return trim( strip_tags( (string) $value ) ); }
function esc_url_raw( $value, $protocols = array() ) { return preg_match( '#^https?://#', $value ) ? $value : ''; }
function rest_ensure_response( $value ) { return $value; }
function wp_slash( $value ) { return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value ); }
function ld3_unslash( $value ) { return is_array( $value ) ? array_map( 'ld3_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
function update_post_meta( $id, $key, $value ) { $GLOBALS['ld3_meta'][ $id ][ $key ] = ld3_unslash( $value ); }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['ld3_meta'][ $id ][ $key ] ?? ''; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['ld3_meta'][ $id ][ $key ] ); }
function get_post( $id ) { return (object) array( 'ID' => $id, 'post_author' => 3 ); }
function get_permalink( $id ) { return "https://site.example/a-$id/"; }
function get_the_title( $id ) { return 'Title ' . $id; }
function get_the_date( $format, $id ) { return '2026-12-23T10:00:00+01:00'; }
function get_the_modified_date( $format, $id ) { return '2026-12-23T11:00:00+01:00'; }
function get_the_author_meta() { return 'Alex Example'; }
function get_the_post_thumbnail_url() { return false; }
function get_bloginfo( $what ) { return array( 'name' => 'Site [Example]', 'description' => 'News from the valley', 'language' => 'de-DE' )[ $what ]; }
function home_url( $path = '' ) { return 'https://site.example' . $path; }
function get_locale() { return 'de_DE'; }
function get_option( $key, $default = false ) { return $GLOBALS['ld3_options'][ $key ] ?? $default; }
function get_posts( $args ) {
	$GLOBALS['ld3_query'] = $args;
	return array( (object) array( 'ID' => 7, 'post_excerpt' => 'Excerpt 7' ), (object) array( 'ID' => 8, 'post_excerpt' => "Excerpt\n8" ) );
}
function is_singular() { return true; }
function get_queried_object_id() { return 7; }
function post_password_required( $id ) { return $GLOBALS['ld3_password'] ?? false; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }

require __DIR__ . '/../includes/class-ld3-answer-engines.php';

$failures = 0;
function check( $condition, $label ) {
	global $failures;
	if ( ! $condition ) { $failures++; echo "FAIL: $label\n"; }
}

$engine = new LD3_Answer_Engines();
$engine->register_rest_routes();
$route = $GLOBALS['ld3_routes']['ld3/v1/posts/(?P<post_id>\d+)/answers'] ?? null;
check( null !== $route && 'PUT' === $route['methods'], 'the route is registered' );

$body = array(
	'type'    => 'BlogPosting',
	'summary' => 'He said "yes" </script><b>today</b>',
	'faq'     => array( array( 'question' => 'What?', 'answer' => 'That.' ), array( 'question' => 'No answer', 'answer' => '' ) ),
	'sources' => array( array( 'url' => 'https://source.example/1', 'title' => 'One', 'publisher' => 'Paper' ), array( 'url' => 'javascript:alert(1)', 'title' => 'Bad' ) ),
	'about'   => array( 'Tegernsee', 'Tegernsee', 5 ),
	'extra'   => 'ignored',
);
check( true === $engine->rest_permission( new LD3_Test_Request( $body ) ), 'an editor of the post may write' );
$GLOBALS['ld3_can'] = false;
check( false === $engine->rest_permission( new LD3_Test_Request( $body ) ), 'nobody else may write' );

$answer = $engine->rest_update( new LD3_Test_Request( $body ) );
check( true === $answer['verified'] && 1 === $answer['faq'] && 1 === $answer['sources'], 'the write is read back, incomplete entries and unsafe addresses are dropped' );
$stored = $GLOBALS['ld3_meta'][7]['_ld3_answers'];
check( ! isset( $stored['extra'] ) && array( 'Tegernsee' ) === $stored['about'], 'only known fields are kept, each subject once' );
check( 'He said "yes" today' === $stored['summary'], 'plain text, quotation marks intact' );

$graph = $engine->graph_of( 7 )['@graph'];
check( 'BlogPosting' === $graph[0]['@type'] && 'Title 7' === $graph[0]['headline'] && 'Alex Example' === $graph[0]['author']['name'], 'without an SEO plugin the article is described completely' );
check( 'https://source.example/1' === $graph[0]['citation'][0]['url'], 'the sources are citations' );
check( 'FAQPage' === $graph[1]['@type'] && 'That.' === $graph[1]['mainEntity'][0]['acceptedAnswer']['text'], 'the questions are a FAQPage' );

$GLOBALS['ld3_seo'] = array( array( 'id' => 'aioseo', 'active' => true ) );
$graph = $engine->graph_of( 7 )['@graph'];
check( 'WebPage' === $graph[0]['@type'] && ! isset( $graph[0]['headline'] ), 'beside an SEO plugin no second article is described' );

ob_start();
$engine->print_structured_data();
$html = ob_get_clean();
check( 1 === substr_count( $html, '</script>' ) && 0 === strpos( $html, '<script type="application/ld+json"' ), 'the head carries one closed element' );
$GLOBALS['ld3_password'] = true;
ob_start();
$engine->print_structured_data();
check( '' === ob_get_clean(), 'a protected post says nothing' );

$text = $engine->llms_txt();
check( 0 === strpos( $text, "# Site (Example)\n\n> News from the valley\n" ), 'llms.txt starts with name and description' );
check( false !== strpos( $text, '- [Title 7](https://site.example/a-7/): He said "yes" today' ), 'an LD3 article is listed with its answer' );
check( false !== strpos( $text, '- [Title 8](https://site.example/a-8/): Excerpt 8' ), 'any other article with its excerpt' );
check( false === $GLOBALS['ld3_query']['has_password'] && 'publish' === $GLOBALS['ld3_query']['post_status'], 'only public posts are listed' );

$engine->rest_update( new LD3_Test_Request( array() ) );
check( null === $engine->graph_of( 7 ), 'an empty write removes the data' );

echo $failures ? "answer-engines: $failures failed\n" : "answer-engines: ok\n";
exit( $failures ? 1 : 0 );
