<?php
/**
 * LD3 Connector Plugin for WordPress — main plugin class.
 *
 * @package ld3
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LD3_Connector
 *
 * The LD3 Connector Plugin for WordPress. Provides:
 *  - A settings page ("LD3 Dashboard") under Settings with the connection status and settings.
 *  - A publish action that sends a WordPress post as a draft post to LD3 (via the LD3 publishing API).
 *  - A REST endpoint under /wp-json/ld3/v1/ that LD3 calls to hand off and verify the WordPress destination.
 */
class LD3_Connector {

	/**
	 * Singleton instance.
	 *
	 * @var static|null
	 */
	private static $instance = null;

	/**
	 * Plugin slug / text domain.
	 *
	 * @var string
	 */
	const SLUG = 'ld3-connector';

	/**
	 * Plugin prefix used for all settings.
	 *
	 * @var string
	 */
	const OPTION_PREFIX = 'ld3_connector_';

	/**
	 * REST namespace for the LD3-facing endpoints.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'ld3/v1';

	/**
	 * The LD3 platform default origin (dev or prod); always used as a constant here, never stored as an option.
	 *
	 * @var string
	 */
	const LD3_ORIGIN_DEFAULT = 'https://ld3.ottili.dev';

	/**
	 * Option: LD3 Platform origin (the base URL of the ld3 product, e.g. https://ld3.ottili.dev).
	 *
	 * @var string
	 */
	public static $option_platform_origin = 'ld3_platform_origin';

	/**
	 * Option: LD3 Platform session id (from the handoff when authenticating against LD3 via OIDC).
	 *
	 * @var string
	 */
	public static $option_session_id = 'ld3_platform_session_id';

	/**
	 * Option: LD3 company id from the handoff.
	 *
	 * @var string
	 */
	public static $option_company_id = 'ld3_platform_company_id';

	/**
	 * Option: the WordPress URL of the current site as seen by LD3.
	 *
	 * @var string
	 */
	public static $option_wordpress_url = 'ld3_wordpress_url';

	/**
	 * Get or create the plugin instance.
	 *
	 * @return static
	 * @since 1.0.0
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) && is_wp_loaded() ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	/**
	 * Register hooks for the admin dashboard, settings and REST endpoints.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'plugins_loaded', array( $this, 'register_textdomain' ), 15 );

		// Admin: settings page with the mini dashboard.
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_admin_settings' ) );

		// REST endpoint that LD3 uses to check and hand off the WordPress destination.
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// Sidebar notice for connection status.
		add_action( 'admin_notices', array( $this, 'admin_notice' ) );

		// Enqueue admin assets on the settings page.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register the plugin's text domain.
	 *
	 * @since 1.0.0
	 */
	public function register_textdomain() {
		load_plugin_textdomain( self::SLUG, false, plugin_dir_path( __FILE__ ) . 'languages' );
	}

	/**
	 * Register the admin menu under "LD3".
	 *
	 * @since 1.0.0
	 */
	public function register_admin_menu() {
		add_menu_page(
			'LD3 Connector',
			'LD3',
			'ld3_manage_options',
			self::SLUG,
			array( $this, 'render_dashboard' ),
			'dashicons-external',
			30 // near Tools
		);
	}

	/**
	 * Register admin settings (connection, status).
	 *
	 * @since 1.0.0
	 */
	public function register_admin_settings() {
		add_settings_section(
			'ld3_connector_general',
			__( 'LD3 Connection', 'ld3-connector' ),
			array( $this, 'render_connection_notice' ),
			self::SLUG
		);

		add_settings_field(
			'ld3_connector_origin',
			__( 'LD3 Platform origin', 'ld3-connector' ),
			array( $this, 'render_origin_field' ),
			self::SLUG,
			'ld3_connector_general'
		);
	}

	/**
	 * Render the connection notice (status) inside the settings section.
	 *
	 * @since 1.0.0
	 */
	public function render_connection_notice() {
		?>
		<p class="description">
			<?php esc_html_e( 'Status: the LD3 dashboard shows the live connection status for this site.', 'ld3-connector' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the platform origin field.
	 *
	 * @since 1.0.0
	 */
	public function render_origin_field() {
		$value = get_option( self::OPTION_PREFIX . self::$option_platform_origin, '' );
		if ( ! $value ) {
			$value = self::LD3_ORIGIN_DEFAULT;
		}
		?>
		<input type="url" name="ld3_connector_origin" id="ld3_connector_origin"
			class="regular-text code" value="<?php echo esc_attr( $value ); ?>"
			placeholder="<?php echo esc_attr( self::LD3_ORIGIN_DEFAULT ); ?>" />
		<p class="description">
			<?php esc_html_e( 'Base URL of the LD3 product that manages publishing for this site. Leave empty to use the default.', 'ld3-connector' ); ?>
		</p>
		<?php
	}

	/**
	 * Register REST routes for the LD3-facing endpoints.
	 *
	 * @since 1.0.0
	 */
	public function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/check',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_check' ),
				'permission_callback' => array( $this, 'rest_permissions_check' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/site',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_site' ),
				'permission_callback' => array( $this, 'rest_permissions_check' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/connect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_connect' ),
				'permission_callback' => array( $this, 'rest_connect_permissions_check' ),
			)
		);
	}

	/**
	 * Permission callback for read-only REST routes.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function rest_permissions_check() {
		return current_user_can( 'ld3_manage_options' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Permission callback for the connect (write) route — owner-level users only.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function rest_connect_permissions_check() {
		return current_user_can( 'ld3_manage_options' );
	}

	/**
	 * REST route: POST /wp-json/ld3/v1/connect
	 *
	 * LD3 calls this when it wants the WordPress side to accept the destination.
	 *
	 * @return WP_REST_Response
	 * @since 1.0.0
	 */
	public function rest_connect( $request ) {
		// Accept the connection: write the WordPress URL for LD3.
		$site_url = $request->get_param( 'site_url' );
		if ( $site_url && is_string( $site_url ) ) {
			update_option( self::OPTION_PREFIX . self::$option_wordpress_url, esc_url_raw( $site_url ) );
		}
		return new WP_REST_Response( array( 'connected' => true ), 200 );
	}

	/**
	 * REST route: GET /wp-json/ld3/v1/site
	 *
	 * @return WP_REST_Response
	 * @since 1.0.0
	 */
	public function rest_site() {
		return new WP_REST_Response( array(
			'site_url'    => get_site_url(),
			'home_url'    => get_home_url(),
			'wp_url'      => get_site_url( '', 'admin' ),
			'site_name'   => get_bloginfo( 'name' ),
			'prefix'      => self::SLUG,
			'has_session' => $this->has_session(),
			'company_id'  => $this->get_company_id(),
			'origin'      => $this->get_platform_origin(),
		), 200 );
	}

	/**
	 * REST route: GET /wp-json/ld3/v1/check
	 *
	 * @return WP_REST_Response
	 * @since 1.0.0
	 */
	public function rest_check() {
		$origin = $this->get_platform_origin();
		$status = array( 'origin' => $origin, 'connected' => false );

		$conn = new LD3_API_Client( $origin );
		$available = $conn->site_available();
		if ( $available['connected'] ) {
			$status = array_merge( $status, $available );
		}

		return new WP_REST_Response( $status, 200 );
	}

	/**
	 * Render the mini dashboard.
	 *
	 * @since 1.0.0
	 */
	public function render_dashboard() {
		$status = $this->get_connection_status();
		?>
		<div class="wrap ld3-wrap">
			<h1><?php esc_html_e( 'LD3 Connector', 'ld3-connector' ); ?></h1>

			<div class="ld3-status-card">
				<h2><?php esc_html_e( 'Connection status', 'ld3-connector' ); ?></h2>
				<div class="ld3-status-summary">
					<?php echo $status['connected'] ? $status['status_label'] : $status['status_label']; ?>
				</div>
				<div class="ld3-status-details">
					<?php if ( $status['last_check'] ) : ?>
						<p><?php esc_html_e( 'Last checked:', 'ld3-connector' ); ?>
						<?php echo esc_html( date_i18n( 'M d, Y H:i', $status['last_check'] ) ); ?></p>
					<?php endif; ?>
					<?php if ( $status['company_id'] ) : ?>
						<p><?php esc_html_e( 'Company:', 'ld3-connector' ); ?>
						<?php echo esc_html( $status['company_id'] ); ?></p>
					<?php endif; ?>
				</div>
				<button type="button" class="button button-primary ld3-check-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'ld3-check' ) ); ?>" />
					<?php esc_html_e( 'Check connection', 'ld3-connector' ); ?>
				</button>

				<p class="ld3-connect-area">
					<?php if ( $status['connected'] ) : ?>
						<span class="ld3-status-ok"><?php esc_html_e( 'LD3 connected — your WordPress is reachable.', 'ld3-connector' ); ?></span>
					<?php else : ?>
						<a href="<?php echo esc_url( $this->connect_to_ld3_url() ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Connect to LD3', 'ld3-connector' ); ?>
						</a>
						<span class="description"><?php esc_html_e( 'Sign in through LD3 via OAuth2 to establish the session.', 'ld3-connector' ); ?></span>
					<?php endif; ?>
				</p>
			</div>

			<form method="post" class="ld3-settings-form">
				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="ld3_connector_origin"><?php esc_html_e( 'LD3 Platform origin', 'ld3-connector' ); ?></label>
						</th>
						<td>
							<input type="url" name="ld3_connector_origin" id="ld3_connector_origin"
								class="regular-text code" value="<?php echo esc_attr( $status['origin'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"></th>
						<td>
							<?php submit_button( esc_html__( 'Save settings', 'ld3-connector' ) ); ?>
						</td>
					</tr>
				</table>
			</form>
		</div>
		<?php
	}

	/**
	 * Enqueue admin assets for the dashboard.
	 *
	 * @param string $page Current page slug.
	 * @since 1.0.0
	 */
	public function enqueue_admin_assets( $page ) {
		if ( $page !== self::SLUG ) {
			return;
		}
		$version = filemtime( plugin_dir_path( __FILE__ ) . 'assets/css/ld3-admin.css' );
		wp_enqueue_style( self::SLUG, plugins_url( 'assets/css/ld3-admin.css', __FILE__ ), array(), $version );
		$script_version = filemtime( plugin_dir_path( __FILE__ ) . 'assets/js/ld3-admin.js' );
		wp_enqueue_script( self::SLUG, plugins_url( 'assets/js/ld3-admin.js', __FILE__ ), array( 'jquery' ), $script_version, true );
	}

	/**
	 * Admin notice showing connection status.
	 *
	 * @since 1.0.0
	 */
	public function admin_notice() {
		// Only on the dashboard itself — elsewhere, keep it quiet.
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== self::SLUG ) {
			return;
		}
		$status = $this->get_connection_status();
		if ( $status['connected'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'LD3 connected — your WordPress is reachable from LD3.', 'ld3-connector' ) . '</p></div>';
		} elseif ( ! $this->has_session() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'WordPress is ready to receive LD3 deliveries; connect from LD3 to proceed.', 'ld3-connector' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'LD3 session exists, but the connection status could not be verified.', 'ld3-connector' ) . '</p></div>';
		}
	}

	/**
	 * Get the connection status (label, company id, last checked, reachable?).
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public function get_connection_status() {
		$origin = $this->get_platform_origin();
		$client = new LD3_API_Client( $origin );
		$res = $client->site_available();
		return array(
			'origin'       => $origin,
			'connected'    => ! empty( $res['connected'] ),
			'company_id'   => $this->get_company_id(),
			'status_label' => $this->status_label( $res ),
			'last_check'   => ( $res['last_checked_at'] ) ? strtotime( $res['last_checked_at'] ) : null,
			'result'       => $res,
		);
	}

	/**
	 * Human-readable status label from the API result.
	 *
	 * @param array $res
	 * @return string
	 * @since 1.0.0
	 */
	private function status_label( $res ) {
		return empty( $res['connected'] )
			? __( 'Not connected', 'ld3-connector' )
			: __( 'Connected', 'ld3-connector' );
	}

	/**
	 * The one-click "Connect to LD3" URL.
	 *
	 * Redirects the current browser through LD3's OAuth2 door.
	 * `{origin}/v2/auth/oidc/login` is the platform's standard sign-in entry point; the callback
	 * returns to this WP install, whose REST route `POST /wp-json/ld3/v1/connect` registers the site.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function connect_to_ld3_url() {
		$origin = $this->get_platform_origin();
		$redirect = get_admin_url( null, 'options-general.php?page=' . self::SLUG );
		return $origin . '/v2/auth/oidc/login?return_to=' . rawurlencode( $redirect );
	}

	/**
	 * Store the LD3 session id and company id when LD3 redirects back.
	 *
	 * @since 1.0.0
	 */
	public function store_session_from_redirect() {
		$site_url = get_site_url();
		update_option( self::OPTION_PREFIX . self::$option_wordpress_url, $site_url );
	}

	/**
	 * Get the configured LD3 origin.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_platform_origin() {
		$origin = get_option( self::OPTION_PREFIX . self::$option_platform_origin, '' );
		if ( ! $origin ) {
			$origin = self::LD3_ORIGIN_DEFAULT;
		}
		return esc_url_raw( $origin, array( 'http', 'https' ) );
	}

	/**
	 * Does the current install have an LD3 session?
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_session() {
		return (bool) $this->get_session_id();
	}

	/**
	 * Get the stored LD3 session id.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_session_id() {
		return (string) get_option( self::OPTION_PREFIX . self::$option_session_id, '' );
	}

	/**
	 * Get the stored LD3 company id.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function get_company_id() {
		return (string) get_option( self::OPTION_PREFIX . self::$option_company_id, '' );
	}
}
