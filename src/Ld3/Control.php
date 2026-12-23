<?php
namespace Ottili\LD3\Connector\Ld3;

use Ottili\LD3\Connector\Connect\Link;

defined( 'ABSPATH' ) || exit;

/**
 * What a person can do with LD3 from WordPress: see how things stand, start an article, change how LD3 publishes here,
 * and switch the autopilot. Releasing texts stays in LD3, where the review is.
 */
final class Control {

	const CACHE = 'ld3_connector_overview';
	const TTL   = 30;

	/** @var Client */
	private $client;
	/** @var Link */
	private $link;

	public function __construct( Client $client, Link $link ) {
		$this->client = $client;
		$this->link   = $link;
	}

	/** @return array|\WP_Error */
	public function overview( bool $fresh = false ) {
		if ( ! $this->link->exists() ) {
			return new \WP_Error( 'ld3_not_linked', __( 'This website is not linked with LD3.', 'ld3-connector' ), array( 'status' => 409 ) );
		}
		if ( ! $fresh ) {
			$kept = get_transient( self::CACHE );
			if ( is_array( $kept ) ) {
				return $kept;
			}
		}
		$answer = $this->client->call( 'GET', '/overview' );
		if ( ! is_wp_error( $answer ) ) {
			set_transient( self::CACHE, $answer, self::TTL );
		}
		return $answer;
	}

	/**
	 * @param string[] $sources Web pages the research reads first.
	 * @return array|\WP_Error
	 */
	public function start_article( string $project_id, string $topic, array $sources ) {
		return $this->change( 'POST', '/articles', array( 'project_id' => $project_id, 'topic' => $topic, 'sources' => $sources ) );
	}

	/** @return array|\WP_Error */
	public function change_settings( array $settings ) {
		return $this->change( 'PATCH', '/settings', $settings );
	}

	/** @return array|\WP_Error */
	public function set_autopilot( string $project_id, bool $enabled ) {
		return $this->change( 'PUT', '/autopilot', array( 'project_id' => $project_id, 'enabled' => $enabled ) );
	}

	/** @return array|\WP_Error */
	private function change( string $method, string $path, array $body ) {
		$answer = $this->client->call( $method, $path, $body );
		delete_transient( self::CACHE );
		return $answer;
	}
}
