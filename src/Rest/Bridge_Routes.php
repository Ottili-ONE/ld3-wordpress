<?php
namespace Ottili\LD3\Connector\Rest;

use Ottili\LD3\Connector\Bridge\Registry;

defined( 'ABSPATH' ) || exit;

/** Lists the bridges and calls their actions. */
final class Bridge_Routes {

	/** @var Registry */
	private $bridges;

	public function __construct( Registry $bridges ) {
		$this->bridges = $bridges;
	}

	public function register(): void {
		$signed_in = static function (): bool {
			return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
		};
		register_rest_route(
			'ld3/v1',
			'/bridges',
			array(
				'methods'             => 'GET',
				'permission_callback' => $signed_in,
				'callback'            => function (): array {
					return array( 'version' => 1, 'bridges' => $this->bridges->describe() );
				},
			)
		);
		register_rest_route(
			'ld3/v1',
			'/bridges/(?P<bridge>[a-z0-9-]+)/(?P<action>[a-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				// Each action checks its own permission as well.
				'permission_callback' => $signed_in,
				'callback'            => function ( \WP_REST_Request $request ) {
					return $this->bridges->call( (string) $request->get_url_params()['bridge'], (string) $request->get_url_params()['action'], (array) $request->get_json_params() );
				},
			)
		);
	}
}
