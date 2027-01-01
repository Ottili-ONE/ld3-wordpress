<?php
namespace Ottili\LD3\Connector\Rest;

use Ottili\LD3\Connector\Auth\Authenticator;
use Ottili\LD3\Connector\Auth\Site_Key;
use Ottili\LD3\Connector\Bridge\Registry;
use Ottili\LD3\Connector\Connect\Handshake;
use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Ld3\Control;
use Ottili\LD3\Connector\Plugin;
use Ottili\LD3\Connector\Sites\Access;
use Ottili\LD3\Connector\Support\Activity;
use Ottili\LD3\Connector\Support\Delivery_Meta;
use Ottili\LD3\Connector\Support\Diagnostics;
use Ottili\LD3\Connector\Support\Settings;

defined( 'ABSPATH' ) || exit;

/** What the plugin's own page in wp-admin calls. Only for a person signed in to WordPress, never for the LD3 key. */
final class Admin_Routes {

	/** @var Authenticator */
	private $auth;
	/** @var Settings */
	private $settings;
	/** @var Site_Key */
	private $keys;
	/** @var Link */
	private $link;
	/** @var Handshake */
	private $handshake;
	/** @var Control */
	private $control;
	/** @var Registry */
	private $bridges;
	/** @var Delivery_Meta */
	private $delivery;
	/** @var Diagnostics */
	private $diagnostics;
	/** @var Activity */
	private $activity;
	/** @var Access */
	private $sites;

	/** User-scoped first-run setup progress. */
	const ONBOARDING_META = 'ld3_connector_onboarding';

	public function __construct( Authenticator $auth, Settings $settings, Site_Key $keys, Link $link, Handshake $handshake, Control $control, Registry $bridges, Delivery_Meta $delivery, Diagnostics $diagnostics, Activity $activity, Access $sites ) {
		$this->auth        = $auth;
		$this->settings    = $settings;
		$this->keys        = $keys;
		$this->link        = $link;
		$this->handshake   = $handshake;
		$this->control     = $control;
		$this->bridges     = $bridges;
		$this->delivery    = $delivery;
		$this->diagnostics = $diagnostics;
		$this->activity    = $activity;
		$this->sites       = $sites;
	}

	public function register(): void {
		$text = array( 'type' => 'string', 'required' => true );
		$bool = array( 'type' => 'boolean', 'required' => true );

		$this->route( 'GET', '/state', array( $this, 'state' ) );

		$this->route(
			'POST',
			'/onboarding/progress',
			function ( \WP_REST_Request $request ): array {
				$current = $this->onboarding_state();
				if ( $current['completed'] ) {
					return array( 'onboarding' => $current );
				}
				$step = max( 0, min( 4, (int) $request['step'] ) );
				update_user_option( get_current_user_id(), self::ONBOARDING_META, array( 'step' => $step, 'completed' => false ) );
				return array( 'onboarding' => $this->onboarding_state() );
			},
			array( 'step' => array( 'type' => 'integer', 'required' => true, 'minimum' => 0, 'maximum' => 4 ) )
		);
		$this->route(
			'POST',
			'/onboarding/complete',
			function () {
				$link = $this->link->describe();
				$key  = $this->keys->describe();
				$link_ready = is_array( $link ) && ! empty( $link['readable'] );
				$key_used   = is_array( $key ) && ! empty( $key['last_used_at'] );
				if ( ! $link_ready && ! $key_used ) {
					return $this->control->overview();
				}
				update_user_option(
					get_current_user_id(),
					self::ONBOARDING_META,
					array( 'step' => 5, 'completed' => true, 'completed_at' => time() )
				);
				return array( 'onboarding' => $this->onboarding_state() );
			}
		);
		$this->route(
			'POST',
			'/connect',
			function ( \WP_REST_Request $request ) {
				$url = $this->handshake->start( (string) $request['origin'], get_current_user_id() );
				return is_wp_error( $url ) ? $url : array( 'url' => $url );
			},
			array( 'origin' => $text )
		);
		$this->route(
			'POST',
			'/key',
			function (): array {
				$onboarding = $this->onboarding_state();
				$key        = $this->keys->issue( get_current_user_id() );
				// A key made by hand belongs to a connection LD3 sets up itself; an older link no longer fits it.
				$this->link->clear();
				if ( ! $onboarding['completed'] ) {
					update_user_option( get_current_user_id(), self::ONBOARDING_META, array( 'step' => max( 1, (int) $onboarding['step'] ), 'completed' => false ) );
				}
				$this->activity->add( 'key_created' );
				return array( 'site_url' => untrailingslashit( home_url() ), 'user' => 'ld3', 'key' => $key, 'state' => $this->state() );
			}
		);
		$this->route(
			'POST',
			'/sites-key',
			function (): array {
				$key = $this->sites->issue( get_current_user_id() );
				$this->activity->add( 'sites_key_created' );
				return array( 'site_url' => untrailingslashit( home_url() ), 'key' => $key, 'state' => $this->state() );
			}
		);
		$this->route(
			'POST',
			'/sites-key/end',
			function (): array {
				$this->sites->revoke();
				$this->activity->add( 'sites_disconnected' );
				return array( 'state' => $this->state() );
			}
		);
		$this->route(
			'POST',
			'/disconnect',
			function (): array {
				$linked = $this->link->exists();
				$told   = $this->handshake->disconnect();
				return array( 'told_ld3' => $told, 'was_linked' => $linked, 'state' => $this->state() );
			}
		);
		$this->route(
			'GET',
			'/overview',
			function ( \WP_REST_Request $request ) {
				return $this->control->overview( (bool) $request['fresh'] );
			},
			array( 'fresh' => array( 'type' => 'boolean', 'default' => false ) )
		);
		$this->route(
			'POST',
			'/articles',
			function ( \WP_REST_Request $request ) {
				$topic   = sanitize_text_field( (string) $request['topic'] );
				$sources = array();
				foreach ( (array) preg_split( '/[\s,]+/', (string) $request['sources'], -1, PREG_SPLIT_NO_EMPTY ) as $address ) {
					$clean = esc_url_raw( $address, array( 'https' ) );
					// `esc_url_raw()` adds a scheme of its own, so the typed text has to carry it.
					if ( 0 !== stripos( $address, 'https://' ) || '' === $clean || ! wp_http_validate_url( $clean ) ) {
						/* translators: %s: what the person typed */
						return new \WP_Error( 'ld3_source_invalid', sprintf( __( '"%s" is not a public web address with https://.', 'ld3-connector' ), sanitize_text_field( $address ) ), array( 'status' => 400 ) );
					}
					$sources[] = $clean;
				}
				if ( count( $sources ) > 10 ) {
					return new \WP_Error( 'ld3_too_many_sources', __( 'LD3 reads at most 10 sources per article.', 'ld3-connector' ), array( 'status' => 400 ) );
				}
				return $this->noted( 'article_started', $topic, $this->control->start_article( (string) $request['project_id'], $topic, $sources ) );
			},
			array( 'project_id' => $text, 'topic' => $text + array( 'minLength' => 3, 'maxLength' => 300 ), 'sources' => array( 'type' => 'string', 'default' => '', 'maxLength' => 20000 ) )
		);
		$this->route(
			'POST',
			'/settings',
			function ( \WP_REST_Request $request ) {
				return $this->noted(
					'settings_changed',
					'',
					$this->control->change_settings(
						array(
							'mode'                => $request['mode'],
							'default_status'      => $request['default_status'],
							'default_category_id' => $request['default_category_id'] > 0 ? $request['default_category_id'] : null,
						)
					)
				);
			},
			array(
				'mode'                => $text + array( 'enum' => array( 'draft_first', 'direct' ) ),
				'default_status'      => $text + array( 'enum' => array( 'publish', 'draft', 'pending', 'private' ) ),
				'default_category_id' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
			)
		);
		$this->route(
			'POST',
			'/autopilot',
			function ( \WP_REST_Request $request ) {
				return $this->noted( 'autopilot_changed', $request['enabled'] ? __( 'on', 'ld3-connector' ) : __( 'off', 'ld3-connector' ), $this->control->set_autopilot( (string) $request['project_id'], $request['enabled'] ) );
			},
			array( 'project_id' => $text, 'enabled' => $bool )
		);
		$this->route(
			'POST',
			'/bridges/(?P<bridge>[a-z0-9-]+)',
			function ( \WP_REST_Request $request ) {
				$bridge = $this->bridges->get( (string) $request['bridge'] );
				if ( null === $bridge ) {
					return new \WP_Error( 'ld3_bridge_unavailable', __( 'This bridge is not available on this website.', 'ld3-connector' ), array( 'status' => 404 ) );
				}
				$this->settings->set_bridge( $bridge->id(), $request['enabled'] );
				$this->activity->add( $request['enabled'] ? 'bridge_on' : 'bridge_off', $bridge->label() );
				return array( 'bridges' => $this->bridges->describe() );
			},
			array( 'enabled' => $bool )
		);
		$this->route(
			'GET',
			'/preflight',
			function (): array {
				return array(
					'checks' => array(
						$this->diagnostics->address(),
						$this->diagnostics->header(),
					),
				);
			}
		);
		$this->route(
			'GET',
			'/diagnostics',
			function (): array {
				return array( 'checks' => $this->diagnostics->run(), 'facts' => $this->diagnostics->facts(), 'activity' => $this->activity->recent() );
			}
		);
	}

	/** Everything the page needs to draw itself, without asking LD3. */
	public function state(): array {
		$address = $this->diagnostics->address();
		return array(
			'origin'       => $this->settings->origin(),
			'origin_fixed' => $this->settings->origin_is_fixed(),
			'site_url'     => untrailingslashit( home_url() ),
			'key'          => $this->keys->describe(),
			'sites'        => $this->sites->describe(),
			'link'         => $this->link->describe(),
			'address'      => 'ok' === $address['state'] ? null : $address['text'],
			'bridges'      => $this->bridges->describe(),
			'posts'        => $this->delivery->recent(),
			'onboarding'   => $this->onboarding_state(),
		);
	}

	/** Progress is per administrator; existing installations are treated as already configured. */
	private function onboarding_state(): array {
		$saved = get_user_option( self::ONBOARDING_META, get_current_user_id() );
		if ( ! is_array( $saved ) ) {
			$link     = $this->link->describe();
			$key      = $this->keys->describe();
			$existing = ( is_array( $link ) && ! empty( $link['readable'] ) ) || ( is_array( $key ) && ! empty( $key['last_used_at'] ) );
			return array(
				'step'         => $existing ? 5 : 0,
				'completed'    => $existing,
				'completed_at' => null,
			);
		}
		return array(
			'step'         => max( 0, min( 5, (int) ( $saved['step'] ?? 0 ) ) ),
			'completed'    => ! empty( $saved['completed'] ),
			'completed_at' => isset( $saved['completed_at'] ) ? (int) $saved['completed_at'] : null,
		);
	}

	private function route( string $method, string $path, callable $callback, array $args = array() ): void {
		register_rest_route(
			'ld3/v1',
			'/admin' . $path,
			array(
				'methods'             => $method,
				'callback'            => $callback,
				'args'                => $args,
				'permission_callback' => function (): bool {
					return '' === $this->auth->state() && current_user_can( Plugin::capability() );
				},
			)
		);
	}

	/**
	 * @param array|\WP_Error $answer
	 * @return array|\WP_Error
	 */
	private function noted( string $kind, string $detail, $answer ) {
		if ( ! is_wp_error( $answer ) ) {
			$this->activity->add( $kind, $detail );
		}
		return $answer;
	}
}
