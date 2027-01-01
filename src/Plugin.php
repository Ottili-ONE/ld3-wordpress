<?php
namespace Ottili\LD3\Connector;

use Ottili\LD3\Connector\Admin\Dashboard_Widget;
use Ottili\LD3\Connector\Admin\Page;
use Ottili\LD3\Connector\Admin\Post_Panel;
use Ottili\LD3\Connector\Admin\Site_Health;
use Ottili\LD3\Connector\Auth\Authenticator;
use Ottili\LD3\Connector\Auth\Site_Key;
use Ottili\LD3\Connector\Bridge\Builder\Site_Origin;
use Ottili\LD3\Connector\Bridge\Events\Events_Calendar;
use Ottili\LD3\Connector\Bridge\Registry;
use Ottili\LD3\Connector\Bridge\Seo\Seo_Bridge;
use Ottili\LD3\Connector\Connect\Handshake;
use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Ld3\Client;
use Ottili\LD3\Connector\Ld3\Control;
use Ottili\LD3\Connector\Rest\Admin_Routes;
use Ottili\LD3\Connector\Rest\Bridge_Routes;
use Ottili\LD3\Connector\Rest\Connection_Routes;
use Ottili\LD3\Connector\Rest\Content_Routes;
use Ottili\LD3\Connector\Sites\Access;
use Ottili\LD3\Connector\Sites\Export;
use Ottili\LD3\Connector\Sites\Preview;
use Ottili\LD3\Connector\Sites\Routes;
use Ottili\LD3\Connector\Support\Activity;
use Ottili\LD3\Connector\Support\Delivery_Meta;
use Ottili\LD3\Connector\Support\Diagnostics;
use Ottili\LD3\Connector\Support\Settings;
use Ottili\LD3\Connector\Support\Upgrade;

defined( 'ABSPATH' ) || exit;

/** Wires the services together. Every service is created once and receives what it needs through its constructor. */
final class Plugin {

	/** @var self|null */
	private static $instance = null;

	/** @var bool */
	private $booted = false;

	/** @var Settings */
	private $settings;
	/** @var Activity */
	private $activity;
	/** @var Site_Key */
	private $keys;
	/** @var Authenticator */
	private $auth;
	/** @var Link */
	private $link;
	/** @var Client */
	private $client;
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
	/** @var Access */
	private $sites;
	/** @var Preview */
	private $preview;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->settings    = new Settings();
		$this->activity    = new Activity();
		$this->keys        = new Site_Key();
		$this->auth        = new Authenticator( $this->keys );
		$this->sites       = new Access();
		$this->preview     = new Preview();
		$this->link        = new Link();
		$this->client      = new Client( $this->settings, $this->link );
		$this->handshake   = new Handshake( $this->settings, $this->keys, $this->link, $this->client, $this->activity );
		$this->control     = new Control( $this->client, $this->link );
		$this->bridges     = new Registry( $this->settings );
		$this->delivery    = new Delivery_Meta();
		$this->diagnostics = new Diagnostics( $this->settings, $this->keys, $this->link, $this->client, $this->bridges );
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		( new Upgrade( $this->settings ) )->run();
		$this->auth->register();
		$this->sites->register();
		$this->preview->register();
		$this->delivery->register();

		$this->bridges->add( new Seo_Bridge() );
		$this->bridges->add( new Events_Calendar() );
		$this->bridges->add( new Site_Origin() );
		( new \Ottili\LD3\Connector\Support\Answer_Engines() )->register_integration_hooks();

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		// Other plugins add their bridge here. Late on `init`, so that they have loaded and registered their post types.
		add_action(
			'init',
			function (): void {
				do_action( 'ld3_connector_register_bridges', $this->bridges );
			},
			50
		);
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		if ( is_admin() ) {
			( new Page( $this->settings, $this->handshake, $this->keys, $this->link ) )->register();
			( new Post_Panel( $this->delivery, $this->link ) )->register();
			( new Dashboard_Widget( $this->control, $this->link, $this->keys ) )->register();
		}
		( new Site_Health( $this->diagnostics ) )->register();
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'ld3-connector', false, dirname( plugin_basename( LD3_CONNECTOR_FILE ) ) . '/languages' );
	}

	public function register_routes(): void {
		( new Connection_Routes( $this->auth, $this->handshake, $this->keys, $this->link, $this->activity ) )->register();
		( new Content_Routes( $this->bridges, $this->delivery, $this->diagnostics ) )->register();
		( new Bridge_Routes( $this->bridges ) )->register();
		( new Routes( $this->sites, $this->preview, $this->activity, new Export( $this->bridges, $this->activity ) ) )->register();
		( new Admin_Routes( $this->auth, $this->settings, $this->keys, $this->link, $this->handshake, $this->control, $this->bridges, $this->delivery, $this->diagnostics, $this->activity, $this->sites ) )->register();
		foreach ( $this->bridges->all() as $bridge ) {
			if ( $this->bridges->is_enabled( $bridge->id() ) ) {
				$bridge->register_routes();
			}
		}
	}

	public function bridges(): Registry {
		return $this->bridges;
	}

	public function link(): Link {
		return $this->link;
	}

	/** The capability a person needs in WordPress to connect the site and to control LD3 from here. */
	public static function capability(): string {
		$capability = apply_filters( 'ld3_connector_capability', 'manage_options' );
		return is_string( $capability ) && '' !== $capability ? $capability : 'manage_options';
	}
}
