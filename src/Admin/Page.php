<?php
namespace Ottili\LD3\Connector\Admin;

use Ottili\LD3\Connector\Auth\Site_Key;
use Ottili\LD3\Connector\Connect\Handshake;
use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Plugin;
use Ottili\LD3\Connector\Support\Settings;

defined( 'ABSPATH' ) || exit;

/** The "LD3" page in wp-admin. PHP hands over the texts and the first state; `assets/admin.js` draws the page. */
final class Page {

	const SLUG = 'ld3-connector';

	/** @var Settings */
	private $settings;
	/** @var Handshake */
	private $handshake;
	/** @var Site_Key */
	private $keys;
	/** @var Link */
	private $link;
	/** @var string */
	private $hook = '';

	public function __construct( Settings $settings, Handshake $handshake, Site_Key $keys, Link $link ) {
		$this->settings  = $settings;
		$this->handshake = $handshake;
		$this->keys      = $keys;
		$this->link      = $link;
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'onboarding_notice' ) );
		add_action( 'admin_page_access_denied', array( $this, 'old_address' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LD3_CONNECTOR_FILE ), array( $this, 'plugin_link' ) );
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	public function menu(): void {
		$icon       = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M3 3h3v11h6v3H3zM9 3h3.5a5 5 0 0 1 4.6 7H13.500a2 2 0 0 0-1-4H9z"/></svg>' );
		$this->hook = (string) add_menu_page( __( 'LD3', 'ld3-connector' ), __( 'LD3', 'ld3-connector' ), Plugin::capability(), self::SLUG, array( $this, 'render' ), $icon, 25 );
	}

	/** Version 0.2.0 lived under Settings. */
	public function old_address(): void {
		global $pagenow;
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/** @param string[] $links */
	public function plugin_link( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open', 'ld3-connector' ) . '</a>' );
		return $links;
	}

	public function render(): void {
		echo '<div class="wrap ld3-app"><h1 class="ld3-title">LD3</h1><hr class="wp-header-end"><div id="ld3-app"><p>' . esc_html__( 'Loading…', 'ld3-connector' ) . '</p></div></div>';
	}

	/** Reminds administrators to finish first-run setup until the server records completion. */
	public function onboarding_notice(): void {
		global $pagenow;
		if ( 'index.php' !== $pagenow || ! current_user_can( Plugin::capability() ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( self::SLUG === $page ) {
			return;
		}

		$saved = get_user_option( 'ld3_connector_onboarding', get_current_user_id() );
		if ( is_array( $saved ) ) {
			if ( ! empty( $saved['completed'] ) ) {
				return;
			}
		} else {
			$link = $this->link->describe();
			$key  = $this->keys->describe();
			if ( ( is_array( $link ) && ! empty( $link['readable'] ) ) || ( is_array( $key ) && ! empty( $key['last_used_at'] ) ) ) {
				return;
			}
		}

		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Connect this website to LD3', 'ld3-connector' ) . '</strong> ';
		echo esc_html__( 'LD3 then publishes articles here, fills in the SEO data, and you can start articles right from WordPress.', 'ld3-connector' ) . ' ';
		echo '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open', 'ld3-connector' ) . '</a></p></div>';
	}

	public function assets( string $hook ): void {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'ld3-connector', LD3_CONNECTOR_URL . 'assets/admin.css', array( 'wp-components' ), LD3_CONNECTOR_VERSION );
		wp_enqueue_script( 'ld3-connector', LD3_CONNECTOR_URL . 'assets/admin.js', array( 'wp-element', 'wp-components', 'wp-api-fetch' ), LD3_CONNECTOR_VERSION, true );

		$categories = array();
		foreach ( get_categories( array( 'hide_empty' => false, 'number' => 500 ) ) as $category ) {
			$categories[] = array( 'id' => (int) $category->term_id, 'name' => wp_specialchars_decode( $category->name, ENT_QUOTES ) );
		}
		$state = rest_do_request( new \WP_REST_Request( 'GET', '/ld3/v1/admin/state' ) );
		$boot  = array(
			'state'      => $state->is_error() ? null : rest_get_server()->response_to_data( $state, false ),
			'categories' => $categories,
			'returned'   => $this->returned(),
			'pageUrl'    => self::url(),
			'locale'     => str_replace( '_', '-', get_user_locale() ),
			't'          => Texts::all(),
		);
		wp_add_inline_script( 'ld3-connector', 'window.ld3Connector = ' . wp_json_encode( $boot, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/** Did this browser just come back from LD3, and how did it go? */
	private function returned(): ?string {
		// The one-time state stands in for a nonce here: it only matches for the person who started the attempt.
		if ( ! isset( $_GET['ld3_state'] ) || ! is_string( $_GET['ld3_state'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return null;
		}
		$state  = sanitize_text_field( wp_unslash( $_GET['ld3_state'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$result = isset( $_GET['ld3_result'] ) && is_string( $_GET['ld3_result'] ) ? sanitize_key( $_GET['ld3_result'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $this->handshake->finished( $state, get_current_user_id() ) ) {
			return 'connected';
		}
		return 'cancelled' === $result ? 'cancelled' : 'failed';
	}
}
