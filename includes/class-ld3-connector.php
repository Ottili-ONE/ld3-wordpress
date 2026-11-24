<?php
/**
 * LD3 Connector Plugin for WordPress — main plugin class.
 *
 * The "LD3 Connector" of connection + mini dashboard for settings, connection status
 * and the one-click "Connect to LD3" (OAuth2 redirect through the LD3 OIDC door).
 *
 * @package ld3
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LD3_Connector
 */
class LD3_Connector {

	/** @var static|null */
	private static $instance = null;

	const SLUG = 'ld3-connector';
	const OPTION_PREFIX = 'ld3_connector_';

	// Plugin-side state options (never the LD3 credentials — the LD3 side keeps those in its secret store).
	public static $option_platform_origin  = 'ld3_platform_origin';
	public static $option_session_id        = 'ld3_platform_session_id';
	public static $option_company_id        = 'ld3_platform_company_id';
	public static $option_wordpress_url     = 'ld3_wordpress_url';
	public static $option_dismissed_notices = 'ld3_dismissed_notices';

	const LD3_ORIGIN_DEFAULT = 'https://ld3.ottili.dev';
	const REST_NAMESPACE     = 'ld3/v1';

	/**
	 * Get or create the plugin instance.
	 * @return static
	 */
	public static function get_instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	/**
	 * Register the hooks.
	 */
	public function init() {
		add_action( 'plugins_loaded', array( $this, 'register_textdomain' ), 15 );
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_admin_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_admin_actions' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		// Map custom capability directly (init() already runs at plugins_loaded; adding another plugins_loaded hook would be too late).
		add_filter( 'map_meta_cap', array( $this, 'map_ld3_cap' ), 10, 4 );
		add_filter( 'user_has_cap', array( $this, 'filter_ld3_cap' ), 10, 4 );
	}

	/** Register a dynamic capability so the Connect button can use its own permission. */
	public function hook_capabilities() {
		add_filter( 'map_meta_cap', array( $this, 'map_ld3_cap' ), 10, 2 );
		add_filter( 'user_has_cap', array( $this, 'filter_ld3_cap' ) );
	}

	public function map_ld3_cap( $caps, $cap, $user_id = 0, $args = array() ) {
		if ( 'ld3_manage_options' === $cap ) {
			return array( 'manage_options' );
		}
		return $caps;
	}

	public function filter_ld3_cap( $allcaps, $caps = array(), $args = array(), $user = null ) {
		// Grant ld3_manage_options to anyone who can manage_options.
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps['ld3_manage_options'] = true;
		}
		return $allcaps;
	}

	public function register_textdomain() {
		load_plugin_textdomain( self::SLUG, false, plugin_dir_path( __FILE__ ) . 'languages' );
	}

	/**
	 * Admin menu under "LD3".
	 */
	public function register_admin_menu() {
		$hook = add_menu_page(
			'LD3 Connector',
			'LD3 Connector',
			'ld3_manage_options',
			self::SLUG,
			array( $this, 'render_dashboard' ),
			'dashicons-database',
			30
		);
		add_submenu_page(
			self::SLUG,
			'LD3 Connector Settings',
			'Settings',
			'ld3_manage_options',
			self::SLUG . '-settings',
			array( $this, 'render_dashboard' )
		);
		add_submenu_page(
			self::SLUG,
			'LD3 Connector Activity',
			'Activity',
			'ld3_manage_options',
			self::SLUG . '-activity',
			array( $this, 'render_activity_page' )
		);
		add_submenu_page(
			self::SLUG,
			'About LD3 Connector',
			'About',
			'ld3_manage_options',
			self::SLUG . '-about',
			array( $this, 'render_about_page' )
		);
	}

	/**
	 * Admin settings (wizard + connection status).
	 */
	public function register_admin_settings() {
		if ( ! current_user_can( 'ld3_manage_options' ) ) {
			return;
		}
		register_setting( 'ld3_connector_settings', self::OPTION_PREFIX . self::$option_platform_origin, array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_origin' ),
			'default'           => self::LD3_ORIGIN_DEFAULT,
		) );
		add_settings_section(
			'ld3_connector_wizard',
			__( 'LD3 Connect wizard', 'ld3-connector' ),
			array( $this, 'render_wizard_intro' ),
			self::SLUG
		);
		add_settings_field(
			'ld3_connector_origin',
			__( 'LD3 Platform origin', 'ld3-connector' ),
			array( $this, 'render_origin_field' ),
			self::SLUG,
			'ld3_connector_wizard'
		);
		add_settings_field(
			'ld3_connector_connect',
			__( 'Connect to LD3', 'ld3-connector' ),
			array( $this, 'render_connect_field' ),
			self::SLUG,
			'ld3_connector_wizard'
		);
		if ( ! get_option( self::OPTION_PREFIX . 'first_visit', '0' ) ) {
			update_option( self::OPTION_PREFIX . 'first_visit', '1' );
		}
	}

	public function sanitize_origin( $value ) {
		$value = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
		return $value ? $value : self::LD3_ORIGIN_DEFAULT;
	}

	/**
	 * Handle admin form actions: save settings, disconnect, clear log.
	 */
	public function handle_admin_actions() {
		if ( ! is_admin() || ! current_user_can( 'ld3_manage_options' ) ) {
			return;
		}
		// Save settings.
		if ( isset( $_POST['ld3_save_settings'] ) && check_admin_referer( 'ld3_save_settings', 'ld3_settings_nonce' ) ) {
			$origin = isset( $_POST['ld3_connector_origin'] ) ? $this->sanitize_origin( wp_unslash( $_POST['ld3_connector_origin'] ) ) : self::LD3_ORIGIN_DEFAULT;
			update_option( self::OPTION_PREFIX . self::$option_platform_origin, $origin );
			$this->log_activity( 'settings_saved', __( 'Settings saved', 'ld3-connector' ), $origin );
			add_settings_error( 'ld3_connector', 'ld3_saved', __( 'Settings saved.', 'ld3-connector' ), 'updated' );
		}
		// Disconnect.
		if ( isset( $_POST['ld3_disconnect'] ) && check_admin_referer( 'ld3_disconnect', 'ld3_disconnect_nonce' ) ) {
			delete_option( self::OPTION_PREFIX . self::$option_session_id );
			delete_option( self::OPTION_PREFIX . self::$option_company_id );
			$this->log_activity( 'disconnected', __( 'Disconnected', 'ld3-connector' ), __( 'Local session cleared.', 'ld3-connector' ) );
			add_settings_error( 'ld3_connector', 'ld3_disconnected', __( 'Disconnected from LD3 (local session cleared).', 'ld3-connector' ), 'updated' );
		}
		// Handle return from LD3 OIDC (best-effort: store company_id/session_id if passed as safe query params).
		if ( isset( $_GET['page'] ) && strpos( sanitize_key( $_GET['page'] ), self::SLUG ) === 0 ) {
			$company = isset( $_GET['ld3_company_id'] ) ? sanitize_text_field( wp_unslash( $_GET['ld3_company_id'] ) ) : '';
			$session = isset( $_GET['ld3_session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['ld3_session_id'] ) ) : '';
			if ( $company && preg_match( '/^[A-Za-z0-9_.:-]{1,64}$/', $company ) ) {
				update_option( self::OPTION_PREFIX . self::$option_company_id, $company );
			}
			if ( $session && preg_match( '/^[A-Za-z0-9_.:-]{1,256}$/', $session ) ) {
				update_option( self::OPTION_PREFIX . self::$option_session_id, $session );
				$this->log_activity( 'connected', __( 'Connected', 'ld3-connector' ), $company );
			}
		}
	}

	/** Append an event to the small activity log (capped). */
	public function log_activity( $kind, $label, $detail = '' ) {
		$log = (array) get_option( self::OPTION_PREFIX . 'activity_log', array() );
		array_unshift( $log, array( 't' => gmdate( 'c' ), 'kind' => sanitize_key( $kind ), 'label' => (string) $label, 'detail' => (string) $detail ) );
		update_option( self::OPTION_PREFIX . 'activity_log', array_slice( $log, 0, 50 ) );
	}

	/** Admin notices: first-visit nudge. */
	public function admin_notices() {
		if ( ! current_user_can( 'ld3_manage_options' ) ) return;
		$screen = get_current_screen();
		if ( $screen && strpos( $screen->id, self::SLUG ) !== false ) return;
		if ( get_option( self::OPTION_PREFIX . 'welcome_dismissed' ) ) return;
		if ( $this->has_session() ) return;
		$url = esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'options-general.php' ) ) );
		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'LD3 Connector is active. ', 'ld3-connector' );
		echo '<a href="' . $url . '">' . esc_html__( 'Open the LD3 dashboard', 'ld3-connector' ) . '</a>';
		echo '</p></div>';
	}

	public function render_wizard_intro() {
		?>
		<p class="description"><?php esc_html_e( 'Three steps: 1) enter the LD3 Platform origin below, 2) connect with LD3 via OAuth2, 3) start publishing through the LD3 Connector.', 'ld3-connector' ); ?></p>
		<?php
	}

	public function render_origin_field() {
		$value = $this->get_platform_origin();
		?>
		<input type="url" name="ld3_connector_origin" id="ld3_connector_origin"
			class="regular-text code" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( self::LD3_ORIGIN_DEFAULT ); ?>" />
		<p class="description"><?php esc_html_e( 'Base URL of the LD3 product. Leave empty for the default.', 'ld3-connector' ); ?></p>
		<?php
	}

	public function render_connect_field() {
		$connected = $this->has_session();
		if ( $connected ) {
			echo '<p class="ld3-ok">' . esc_html__( 'Connected with LD3 — press „Disconnect“ to sign out at LD3.', 'ld3-connector' ) . '</p>';
		}
		?>
		<button type="button" id="ld3-connect-btn" class="button button-primary ld3-connect-btn" data-origin="<?php echo esc_attr( $this->get_platform_origin() ); ?>">
			<?php esc_html_e( 'Connect to LD3', 'ld3-connector' ); ?>
		</button>
		<button type="button" id="ld3-disconnect-btn" class="button button-secondary ld3-disconnect-btn" style="display:<?php echo $connected ? 'inline' : 'none'; ?>">
			<?php esc_html_e( 'Disconnect from LD3', 'ld3-connector' ); ?>
		</button>
		<p class="description"><?php esc_html_e( 'The connection is authenticated via LD3’s OAuth2 door. Disconnect deletes the local session id.', 'ld3-connector' ); ?></p>
		<?php
	}

	/** REST namespace for the LD3 product + dashboard. */
	public function register_rest_routes() {
		register_rest_route( self::REST_NAMESPACE, '/site', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'rest_site' ),
			'permission_callback' => array( $this, 'rest_permissions_check' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/check', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'rest_check' ),
			'permission_callback' => array( $this, 'rest_permissions_check' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/connect', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'rest_connect' ),
			'permission_callback' => array( $this, 'rest_connect_permissions_check' ),
		) );
		register_rest_route( self::REST_NAMESPACE, '/disconnect', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'rest_disconnect' ),
			'permission_callback' => array( $this, 'rest_permissions_check' ),
		) );
	}

	public function rest_permissions_check() {
		return current_user_can( 'ld3_manage_options' );
	}

	public function rest_connect_permissions_check() {
		return current_user_can( 'ld3_manage_options' );
	}

	/** POST /ld3/v1/site — register the site as LD3-reachable. */
	public function rest_site() {
		$origin    = $this->get_platform_origin();
		$available = ( new LD3_API_Client( $origin ) )->site_available();
		return new WP_REST_Response( array(
			'site_url'    => get_site_url(),
			'site_name'   => get_bloginfo( 'name' ),
			'prefix'      => self::SLUG,
			'origin'      => $origin,
			'connected'   => ! empty( $available['connected'] ),
			'company_id'  => $this->get_company_id(),
			'session_id'  => $this->get_session_id(),
		), 200 );
	}

	/** GET /ld3/v1/check — probe the LD3 origin. */
	public function rest_check() {
		$available = ( new LD3_API_Client( $this->get_platform_origin() ) )->site_available();
		return new WP_REST_Response( array_merge( array( 'origin' => $this->get_platform_origin() ), $available ), 200 );
	}

	/** POST /ld3/v1/connect — store the LD3 site URL; LD3 calls it back on OAuth success. */
	public function rest_connect( $request ) {
		$site_url = $request->get_param( 'site_url' );
		if ( $site_url && is_string( $site_url ) ) {
			update_option( self::OPTION_PREFIX . self::$option_wordpress_url, esc_url_raw( $site_url ) );
		}
		return new WP_REST_Response( array( 'connected' => true ), 200 );
	}

	/** POST /ld3/v1/disconnect — end the local session id. */
	public function rest_disconnect() {
		delete_option( self::OPTION_PREFIX . self::$option_session_id );
		delete_option( self::OPTION_PREFIX . self::$option_company_id );
		return new WP_REST_Response( array( 'disconnected' => true ), 200 );
	}

	/**
	 * The mini dashboard.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'ld3_manage_options' ) ) return;
		$status = $this->get_connection_status();
		settings_errors( 'ld3_connector' );
		?>
		<div class="wrap ld3-wrap">
			<h1><?php esc_html_e( 'LD3 Connector', 'ld3-connector' ); ?></h1>
			<p class="ld3-subtitle"><?php esc_html_e( 'Connect your WordPress to LD3 (Ottili). Mini dashboard for settings and one-click redirect to LD3.', 'ld3-connector' ); ?></p>
			<?php $this->render_status_cards( $status ); ?>
			<?php $this->render_wizard( $status ); ?>
			<?php $this->render_settings_card( $status ); ?>
			<?php $this->render_activity( $status ); ?>
		</div>
		<?php
	}

	/**
	 * Status cards: connection status + steps.
	 */
	private function render_status_cards( $status ) {
		$connected = $status['connected'];
		?>
		<div class="ld3-dashboard ld3-grid">
			<div class="ld3-card <?php echo $connected ? 'ld3-card-ok' : 'ld3-card-warn'; ?>">
				<div class="ld3-card-head">
					<span class="ld3-icon dashicons-screenoptions"></span>
					<h2><?php esc_html_e( 'Connection status', 'ld3-connector' ); ?></h2>
				</div>
				<div class="ld3-card-body">
					<div class="ld3-status-label"><?php echo esc_html( $status['status_label'] ); ?></div>
					<p class="ld3-status-detail"><?php echo esc_html( $status['status_detail'] ); ?></p>
					<p>
						<button type="button" class="button ld3-check-btn ld3-poll"><?php esc_html_e( 'Re-check', 'ld3-connector' ); ?></button>
						<a href="<?php echo esc_url( $status['origin'] ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open LD3', 'ld3-connector' ); ?></a>
					</p>
				</div>
			</div>

			<div class="ld3-card">
				<div class="ld3-card-head"><span class="ld3-icon dashicons-chart-bar"></span><h2><?php esc_html_e( 'Settings', 'ld3-connector' ); ?></h2></div>
				<div class="ld3-card-body">
					<p class="ld3-muted"><?php esc_html_e( 'Update the LD3 Platform origin and the path to your LD3 install.', 'ld3-connector' ); ?></p>
					<a href="<?php echo esc_url( add_query_arg( 'page', self::SLUG . '-settings', admin_url( 'options-general.php' ) ) ); ?>" class="button"><?php esc_html_e( 'Edit settings', 'ld3-connector' ); ?></a>
				</div>
			</div>

			<div class="ld3-card">
				<div class="ld3-card-head"><span class="ld3-icon dashicons-admin-tools"></span><h2><?php esc_html_e( 'How it works', 'ld3-connector' ); ?></h2></div>
				<div class="ld3-card-body">
					<ol class="ld3-steps">
						<li><span class="ld3-step-dot" aria-hidden="true"></span><span><?php esc_html_e( 'Settings: enter the LD3 origin and connect.', 'ld3-connector' ); ?></span></li>
						<li><span class="ld3-step-dot" aria-hidden="true"></span><span><?php esc_html_e( 'Connect: you get redirected to LD3’s OAuth2 door (full-page redirect).', 'ld3-connector' ); ?></span></li>
						<li><span class="ld3-step-dot" aria-hidden="true"></span><span><?php esc_html_e( 'Back here: the page shows the live status via an AJAX poller.', 'ld3-connector' ); ?></span></li>
					</ol>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Wizard: guided onboarding steps.
	 */
	private function render_wizard( $status ) {
		?>
		<div class="ld3-card">
			<div class="ld3-card-head"><span class="ld3-icon dashicons-welcome-learn-more"></span><h2><?php esc_html_e( 'Connect in 3 steps', 'ld3-connector' ); ?></h2></div>
			<div class="ld3-card-body">
				<div class="ld3-wizard">
					<ol class="ld3-wizard-steps" aria-label="<?php esc_html_e( 'Onboarding steps', 'ld3-connector' ); ?>">
						<li class="<?php echo ( $status['has_origin'] ? 'ld3-wiz-done' : 'ld3-wiz-active' ); ?>">
							<span class="ld3-wiz-num">1</span><span class="ld3-wiz-text"><?php esc_html_e( 'Origin set', 'ld3-connector' ); ?><small><?php echo esc_html( $status['origin'] ); ?></small></span>
						</li>
						<li class="<?php echo ( $status['has_session'] ? 'ld3-wiz-done' : 'ld3-wiz-active' ); ?>">
							<span class="ld3-wiz-num">2</span><span class="ld3-wiz-text"><?php esc_html_e( 'Connected via LD3 OAuth2', 'ld3-connector' ); ?><small><?php echo $status['company_id'] ? esc_html( $status['company_id'] ) : esc_html__( 'no company id yet', 'ld3-connector' ); ?></small></span>
						</li>
						<li class="<?php echo ( $status['connected'] ? 'ld3-wiz-done' : 'ld3-wiz-active' ); ?>">
							<span class="ld3-wiz-num">3</span><span class="ld3-wiz-text"><?php esc_html_e( 'Status verified', 'ld3-connector' ); ?><small><?php echo esc_html( $status['status_label'] ); ?></small></span>
						</li>
					</ol>
					<p class="ld3-muted"><?php esc_html_e( 'Click “Connect to LD3” — you’ll be redirected through the LD3 OIDC door. After you authorize, land back here and the status refreshes.', 'ld3-connector' ); ?></p>
					<p>
						<a href="<?php echo esc_url( $this->connect_to_ld3_url() ); ?>" class="button button-primary ld3-connect-btn" data-origin="<?php echo esc_attr( $status['origin'] ); ?>">
							<?php esc_html_e( 'Connect to LD3', 'ld3-connector' ); ?>
						</a>
						<?php if ( $status['has_session'] ) : ?>
						<form method="post" style="display:inline;margin-left:8px;">
							<?php wp_nonce_field( 'ld3_disconnect', 'ld3_disconnect_nonce' ); ?>
							<button type="submit" name="ld3_disconnect" value="1" class="button"><?php esc_html_e( 'Disconnect', 'ld3-connector' ); ?></button>
						</form>
						<?php endif; ?>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/** Settings form card. */
	private function render_settings_card( $status ) {
		?>
		<div class="ld3-card">
			<div class="ld3-card-head"><span class="ld3-icon dashicons-admin-generic"></span><h2><?php esc_html_e( 'Settings', 'ld3-connector' ); ?></h2></div>
			<div class="ld3-card-body">
				<form method="post">
					<?php wp_nonce_field( 'ld3_save_settings', 'ld3_settings_nonce' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="ld3_connector_origin"><?php esc_html_e( 'LD3 Platform origin', 'ld3-connector' ); ?></label></th>
							<td>
								<input type="url" name="ld3_connector_origin" id="ld3_connector_origin" class="regular-text code" value="<?php echo esc_attr( $status['origin'] ); ?>" placeholder="<?php echo esc_attr( self::LD3_ORIGIN_DEFAULT ); ?>" />
								<p class="description"><?php esc_html_e( 'Base URL of the LD3 product. Default: https://ld3.ottili.dev', 'ld3-connector' ); ?></p>
							</td>
						</tr>
					</table>
					<p><button type="submit" name="ld3_save_settings" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'ld3-connector' ); ?></button></p>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Activity timeline: this installation's recent LD3-relevant events.
	 */
	private function render_activity( $status ) {
		$events = $this->get_activity_events();
		?>
		<div class="ld3-card">
			<div class="ld3-card-head"><span class="ld3-icon dashicons-admin-post"></span><h2><?php esc_html_e( 'Activity', 'ld3-connector' ); ?></h2></div>
			<div class="ld3-card-body">
				<?php if ( empty( $events ) ) : ?>
					<p class="ld3-muted"><?php esc_html_e( 'No LD3 activity yet — events appear after you connect via LD3.', 'ld3-connector' ); ?></p>
				<?php else : ?>
					<table class="ld3-activity">
						<thead><tr><th><?php esc_html_e( 'Time', 'ld3-connector' ); ?></th><th><?php esc_html_e( 'Event', 'ld3-connector' ); ?></th><th><?php esc_html_e( 'Detail', 'ld3-connector' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $events as $event ) : ?>
							<tr><td class="ld3-time"><?php echo esc_html( $event['time'] ); ?></td><td><span class="ld3-activity-kind <?php echo esc_attr( $event['kind'] ); ?>"><?php echo esc_html( $event['label'] ); ?></span></td><td><?php echo esc_html( $event['detail'] ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Activity events (small, in-memory log, capped).
	 * @return array
	 */
	public function get_activity_events() {
		$log = (array) get_option( self::OPTION_PREFIX . 'activity_log', array() );
		usort( $log, function ( $a, $b ) {
			$ta = isset( $a['t'] ) ? (string) $a['t'] : '';
			$tb = isset( $b['t'] ) ? (string) $b['t'] : '';
			return strcmp( $tb, $ta );
		} );
		$log = array_slice( $log, 0, 20 );
		return array_map( array( $this, 'activity_row' ), $log );
	}

	/** @param array $row @return array */
	public function activity_row( $row ) {
		$ts = isset( $row['t'] ) ? strtotime( $row['t'] ) : time();
		return array(
			'time'   => date_i18n( 'Y-m-d H:i', $ts ),
			't'      => date_i18n( 'Y-m-d H:i', $ts ),
			'kind'   => isset( $row['kind'] ) ? (string) $row['kind'] : 'info',
			'label'  => isset( $row['label'] ) ? (string) $row['label'] : '',
			'detail' => isset( $row['detail'] ) ? (string) $row['detail'] : '',
		);
	}

	/**
	 * Activity page: full activity list.
	 */
	public function render_activity_page() {
		$events = $this->get_activity_events();
		?>
		<div class="wrap ld3-wrap">
			<h1><?php esc_html_e( 'LD3 Connector — Activity', 'ld3-connector' ); ?></h1>
			<p><a href="<?php echo esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'options-general.php' ) ) ); ?>" class="button"><?php esc_html_e( 'Back to dashboard', 'ld3-connector' ); ?></a></p>
			<table class="ld3-activity">
				<thead><tr><th><?php esc_html_e( 'Time', 'ld3-connector' ); ?></th><th><?php esc_html_e( 'Event', 'ld3-connector' ); ?></th><th><?php esc_html_e( 'Detail', 'ld3-connector' ); ?></th></tr></thead>
				<tbody>
					<?php if ( empty( $events ) ) : ?>
						<tr><td colspan="3"><?php esc_html_e( 'No events yet.', 'ld3-connector' ); ?></td></tr>
					<?php else : foreach ( $events as $event ) : ?>
						<tr><td class="ld3-time"><?php echo esc_html( $event['t'] ); ?></td><td><span class="ld3-activity-kind <?php echo esc_attr( $event['kind'] ); ?>"><?php echo esc_html( $event['label'] ); ?></span></td><td><?php echo esc_html( $event['detail'] ); ?></td></tr>
					<?php endforeach; endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * About page.
	 */
	public function render_about_page() {
		?>
		<div class="wrap ld3-wrap">
			<h1><?php esc_html_e( 'About LD3 Connector', 'ld3-connector' ); ?></h1>
			<p><?php esc_html_e( 'The LD3 Connector for WordPress connects your site with the LD3 product (Ottili-ONE).', 'ld3-connector' ); ?></p>
			<p><?php esc_html_e( 'Features: mini dashboard, connection status, one-click OAuth2 connect, activity log, REST namespace ld3/v1 for LD3.', 'ld3-connector' ); ?></p>
			<p><?php esc_html_e( 'License: GPLv2 or later. Translated strings come from the ld3-connector text domain.', 'ld3-connector' ); ?></p>
			<p><a href="https://github.com/Ottili-One/ld3-wordpress" class="button" target="_blank" rel="noopener"><?php esc_html_e( 'GitHub repository', 'ld3-connector' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Enqueue admin assets.
	 */
	public function enqueue_admin_assets( $page ) {
		$slug = self::SLUG;
		if ( strpos( (string) $page, $slug ) === false ) return;
		$base = defined( 'LD3_CONNECTOR_DIR' ) ? LD3_CONNECTOR_DIR : plugin_dir_path( dirname( __DIR__ ) . '/ld3-wordpress.php' );
		$url  = defined( 'LD3_CONNECTOR_URL' ) ? LD3_CONNECTOR_URL : plugin_dir_url( dirname( __DIR__ ) . '/ld3-wordpress.php' );
		$js  = $base . 'assets/js/ld3-admin.js';
		$css = $base . 'assets/css/ld3-admin.css';
		$ver = file_exists( $js ) ? (string) filemtime( $js ) : LD3_CONNECTOR_VERSION;
		wp_enqueue_style( $slug . '-css', $url . 'assets/css/ld3-admin.css', array(), $ver );
		wp_enqueue_script( $slug, $url . 'assets/js/ld3-admin.js', array(), $ver, true );
		wp_localize_script( $slug, 'ld3Connector', array(
			'restBase' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'origin'   => $this->get_platform_origin(),
			'connectUrl' => $this->connect_to_ld3_url(),
			'i18n'     => array(
				'checking'     => __( 'Checking…', 'ld3-connector' ),
				'connected'    => __( 'Connected', 'ld3-connector' ),
				'notConnected' => __( 'Not connected', 'ld3-connector' ),
				'unreachable'  => __( 'Could not reach LD3', 'ld3-connector' ),
			),
		) );
	}

	/** Connection status data. */
	public function get_connection_status() {
		$origin = $this->get_platform_origin();
		$api    = new LD3_API_Client( $origin );
		$available = $api->site_available();

		$has_session = $this->has_session();
		$connected   = ! empty( $available['connected'] );
		$company_id  = $this->get_company_id();

		$label = $connected ? __( 'Connected', 'ld3-connector' ) : __( 'Not connected', 'ld3-connector' );
		$detail = $connected
			? sprintf( __( 'We can reach %s — your WordPress is a valid LD3 destination.', 'ld3-connector' ), esc_url( $origin ) )
			: sprintf( __( 'Not yet connected. Click “Connect to LD3” below, or check the wizard.', 'ld3-connector' ) );

		return array(
			'origin'        => $origin,
			'connected'     => $connected,
			'company_id'    => $company_id,
			'has_session'   => $has_session,
			'has_origin'    => true,
			'status_label'  => $label,
			'status_detail' => $detail,
		);
	}

	public function get_platform_origin() {
		$origin = get_option( self::OPTION_PREFIX . self::$option_platform_origin, '' );
		if ( ! $origin ) {
			$origin = self::LD3_ORIGIN_DEFAULT;
		}
		return esc_url_raw( $origin, array( 'http', 'https' ) );
	}

	public function has_session() {
		return (bool) $this->get_session_id();
	}

	public function get_session_id() {
		return (string) get_option( self::OPTION_PREFIX . self::$option_session_id, '' );
	}

	public function get_company_id() {
		return (string) get_option( self::OPTION_PREFIX . self::$option_company_id, '' );
	}

	/** One-click connect: redirect to LD3 OIDC login. */
	public function connect_to_ld3_url() {
		$origin = $this->get_platform_origin();
		$admin = function_exists( 'get_admin_url' ) ? get_admin_url( null, 'options-general.php?page=' . self::SLUG ) : admin_url( 'options-general.php?page=' . self::SLUG );
		return $origin . '/v2/auth/oidc/login?return_to=' . rawurlencode( $admin );
	}
}
