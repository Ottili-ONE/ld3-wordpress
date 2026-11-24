<?php
/**
 * Main LD3 Connector plugin class.
 *
 * @package ld3-connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LD3_Connector {

	const REST_NAMESPACE = 'ld3/v1';

	/** @var LD3_Connector|null */
	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	private function init() {
		$this->maybe_migrate_legacy_options();
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_filter( 'map_meta_cap', array( $this, 'map_meta_cap' ), 10, 2 );
		add_filter( 'user_has_cap', array( $this, 'grant_ld3_cap' ) );
	}

	/** Migrate option names from older plugin builds. */
	private function maybe_migrate_legacy_options() {
		$map = array(
			'ld3_connector_ld3_platform_origin'     => 'ld3_connector_origin',
			'ld3_connector_ld3_platform_company_id' => 'ld3_connector_company_id',
			'ld3_connector_ld3_platform_session_id' => 'ld3_connector_session_id',
			'ld3_connector_activity_log'            => 'ld3_connector_activity',
		);
		foreach ( $map as $old_key => $new_key ) {
			$old_val = get_option( $old_key, null );
			if ( null === $old_val || false === $old_val ) {
				continue;
			}
			$new_val = get_option( $new_key, null );
			if ( null === $new_val || false === $new_val || '' === $new_val || array() === $new_val ) {
				update_option( $new_key, $old_val, false );
			}
		}
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'ld3-connector', false, dirname( plugin_basename( LD3_CONNECTOR_FILE ) ) . '/languages' );
	}

	/* ---------------------------------------------------------------------
	 * Capabilities
	 * ------------------------------------------------------------------ */

	public function map_meta_cap( $caps, $cap ) {
		if ( 'ld3_manage_options' === $cap ) {
			return array( 'manage_options' );
		}
		return $caps;
	}

	public function grant_ld3_cap( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps['ld3_manage_options'] = true;
		}
		return $allcaps;
	}

	/* ---------------------------------------------------------------------
	 * Options / state
	 * ------------------------------------------------------------------ */

	public function get_origin() {
		$origin = get_option( 'ld3_connector_origin', LD3_CONNECTOR_DEFAULT_ORIGIN );
		$origin = esc_url_raw( trim( (string) $origin ), array( 'http', 'https' ) );
		return $origin ? rtrim( $origin, '/' ) : LD3_CONNECTOR_DEFAULT_ORIGIN;
	}

	public function get_company_id() {
		return sanitize_text_field( (string) get_option( 'ld3_connector_company_id', '' ) );
	}

	public function get_session_id() {
		return sanitize_text_field( (string) get_option( 'ld3_connector_session_id', '' ) );
	}

	public function has_local_session() {
		return '' !== $this->get_session_id() || '' !== $this->get_company_id();
	}

	private function get_activity() {
		$log = get_option( 'ld3_connector_activity', array() );
		return is_array( $log ) ? $log : array();
	}

	public function log_activity( $kind, $label, $detail = '' ) {
		$log = $this->get_activity();
		array_unshift(
			$log,
			array(
				't'      => gmdate( 'c' ),
				'kind'   => sanitize_key( (string) $kind ),
				'label'  => sanitize_text_field( (string) $label ),
				'detail' => sanitize_text_field( (string) $detail ),
			)
		);
		update_option( 'ld3_connector_activity', array_slice( $log, 0, 50 ), false );
	}

	/* ---------------------------------------------------------------------
	 * Admin menu / assets
	 * ------------------------------------------------------------------ */

	public function register_menu() {
		add_menu_page(
			__( 'LD3 Connector', 'ld3-connector' ),
			__( 'LD3 Connector', 'ld3-connector' ),
			'ld3_manage_options',
			LD3_CONNECTOR_SLUG,
			array( $this, 'render_dashboard_page' ),
			'dashicons-rest-api',
			58
		);

		add_submenu_page(
			LD3_CONNECTOR_SLUG,
			__( 'LD3 Dashboard', 'ld3-connector' ),
			__( 'Dashboard', 'ld3-connector' ),
			'ld3_manage_options',
			LD3_CONNECTOR_SLUG,
			array( $this, 'render_dashboard_page' )
		);

		add_submenu_page(
			LD3_CONNECTOR_SLUG,
			__( 'LD3 Settings', 'ld3-connector' ),
			__( 'Settings', 'ld3-connector' ),
			'ld3_manage_options',
			LD3_CONNECTOR_SLUG . '-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, LD3_CONNECTOR_SLUG ) ) {
			return;
		}
		$css = LD3_CONNECTOR_DIR . 'assets/css/ld3-admin.css';
		$js  = LD3_CONNECTOR_DIR . 'assets/js/ld3-admin.js';
		$ver = LD3_CONNECTOR_VERSION;
		if ( file_exists( $css ) ) {
			wp_enqueue_style( 'ld3-connector-admin', LD3_CONNECTOR_URL . 'assets/css/ld3-admin.css', array(), $ver );
		}
		if ( file_exists( $js ) ) {
			wp_enqueue_script( 'ld3-connector-admin', LD3_CONNECTOR_URL . 'assets/js/ld3-admin.js', array(), $ver, true );
			wp_localize_script(
				'ld3-connector-admin',
				'ld3Connector',
				array(
					'restBase'   => esc_url_raw( rest_url( self::REST_NAMESPACE . '/' ) ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'origin'     => $this->get_origin(),
					'connectUrl' => $this->get_connect_url(),
					'i18n'       => array(
						'checking'     => __( 'Checking…', 'ld3-connector' ),
						'connected'    => __( 'Connected', 'ld3-connector' ),
						'notConnected' => __( 'Not connected', 'ld3-connector' ),
						'reachable'    => __( 'LD3 reachable (login required)', 'ld3-connector' ),
						'unreachable'  => __( 'Could not reach LD3', 'ld3-connector' ),
					),
				)
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public function register_settings() {
		register_setting(
			'ld3_connector_settings_group',
			'ld3_connector_origin',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_origin' ),
				'default'           => LD3_CONNECTOR_DEFAULT_ORIGIN,
			)
		);
	}

	public function sanitize_origin( $value ) {
		$value = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
		if ( ! $value ) {
			return LD3_CONNECTOR_DEFAULT_ORIGIN;
		}
		return rtrim( $value, '/' );
	}

	public function handle_actions() {
		if ( ! is_admin() || ! current_user_can( 'ld3_manage_options' ) ) {
			return;
		}

		// Save settings (plain POST, not settings_fields, for simple reliable handling).
		if ( isset( $_POST['ld3_save_settings'] ) ) {
			check_admin_referer( 'ld3_save_settings', 'ld3_settings_nonce' );
			$origin = isset( $_POST['ld3_connector_origin'] ) ? $this->sanitize_origin( wp_unslash( $_POST['ld3_connector_origin'] ) ) : LD3_CONNECTOR_DEFAULT_ORIGIN;
			update_option( 'ld3_connector_origin', $origin, false );
			$this->log_activity( 'settings_saved', __( 'Settings saved', 'ld3-connector' ), $origin );
			add_settings_error( 'ld3_connector', 'ld3_saved', __( 'Settings saved.', 'ld3-connector' ), 'updated' );
		}

		// Disconnect.
		if ( isset( $_POST['ld3_disconnect'] ) ) {
			check_admin_referer( 'ld3_disconnect', 'ld3_disconnect_nonce' );
			delete_option( 'ld3_connector_session_id' );
			delete_option( 'ld3_connector_company_id' );
			$this->log_activity( 'disconnected', __( 'Disconnected', 'ld3-connector' ), __( 'Local session cleared.', 'ld3-connector' ) );
			add_settings_error( 'ld3_connector', 'ld3_disconnected', __( 'Disconnected from LD3.', 'ld3-connector' ), 'updated' );
		}

		// Handle return from LD3 OIDC.
		if ( isset( $_GET['page'] ) && false !== strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), LD3_CONNECTOR_SLUG ) ) {
			$changed = false;
			if ( isset( $_GET['ld3_company_id'] ) ) {
				$company = sanitize_text_field( wp_unslash( $_GET['ld3_company_id'] ) );
				if ( $company && preg_match( '/^[A-Za-z0-9_.:-]{1,128}$/', $company ) ) {
					update_option( 'ld3_connector_company_id', $company, false );
					$changed = true;
				}
			}
			if ( isset( $_GET['ld3_session_id'] ) ) {
				$session = sanitize_text_field( wp_unslash( $_GET['ld3_session_id'] ) );
				if ( $session && preg_match( '/^[A-Za-z0-9_.:-]{1,256}$/', $session ) ) {
					update_option( 'ld3_connector_session_id', $session, false );
					$changed = true;
				}
			}
			if ( $changed ) {
				$this->log_activity( 'connected', __( 'Returned from LD3', 'ld3-connector' ), $this->get_company_id() );
				add_settings_error( 'ld3_connector', 'ld3_connected', __( 'Returned from LD3. Connection details updated.', 'ld3-connector' ), 'updated' );
			}
		}
	}

	public function admin_notices() {
		if ( ! current_user_can( 'ld3_manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, LD3_CONNECTOR_SLUG ) ) {
			return;
		}
		if ( $this->has_local_session() ) {
			return;
		}
		if ( get_option( 'ld3_connector_notice_dismissed' ) ) {
			return;
		}
		$url = admin_url( 'admin.php?page=' . LD3_CONNECTOR_SLUG );
		echo '<div class="notice notice-info is-dismissible"><p>';
		echo esc_html__( 'LD3 Connector is active. ', 'ld3-connector' );
		echo '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open the LD3 dashboard', 'ld3-connector' ) . '</a>';
		echo '</p></div>';
	}

	/* ---------------------------------------------------------------------
	 * Connect URL
	 * ------------------------------------------------------------------ */

	public function get_connect_url() {
		$origin = $this->get_origin();
		$return = admin_url( 'admin.php?page=' . LD3_CONNECTOR_SLUG );
		return $origin . '/v2/auth/oidc/login?return_to=' . rawurlencode( $return );
	}

	/* ---------------------------------------------------------------------
	 * REST API
	 * ------------------------------------------------------------------ */

	public function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/site',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_site' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/check',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_check' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/connect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_connect' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/disconnect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_disconnect' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
	}

	public function rest_permission() {
		return current_user_can( 'ld3_manage_options' );
	}

	public function rest_site() {
		$check = ( new LD3_Api_Client( $this->get_origin() ) )->check_site();
		return rest_ensure_response(
			array(
				'site_url'   => get_site_url(),
				'site_name'  => get_bloginfo( 'name' ),
				'origin'     => $this->get_origin(),
				'prefix'     => LD3_CONNECTOR_SLUG,
				'connected'  => ! empty( $check['connected'] ) || $this->has_local_session(),
				'reachable'  => ! empty( $check['reachable'] ),
				'company_id' => $this->get_company_id(),
			)
		);
	}

	public function rest_check() {
		$check = ( new LD3_Api_Client( $this->get_origin() ) )->check_site();
		// Augment with local state.
		$check['local_connected'] = $this->has_local_session();
		$check['company_id']      = $this->get_company_id() ? $this->get_company_id() : $check['company_id'];
		return rest_ensure_response( $check );
	}

	public function rest_connect( $request ) {
		$params = $request instanceof WP_REST_Request ? $request->get_json_params() : array();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$site_url = isset( $params['site_url'] ) ? esc_url_raw( (string) $params['site_url'] ) : get_site_url();
		$this->log_activity( 'connect_requested', __( 'Connect requested', 'ld3-connector' ), $site_url );
		return rest_ensure_response(
			array(
				'connected'   => $this->has_local_session(),
				'connect_url' => $this->get_connect_url(),
				'origin'      => $this->get_origin(),
			)
		);
	}

	public function rest_disconnect() {
		delete_option( 'ld3_connector_session_id' );
		delete_option( 'ld3_connector_company_id' );
		$this->log_activity( 'disconnected', __( 'Disconnected', 'ld3-connector' ), __( 'Local session cleared.', 'ld3-connector' ) );
		return rest_ensure_response( array( 'disconnected' => true ) );
	}

	/* ---------------------------------------------------------------------
	 * Status / view model
	 * ------------------------------------------------------------------ */

	public function get_status() {
		$check = ( new LD3_Api_Client( $this->get_origin() ) )->check_site();
		$local = $this->has_local_session();
		$reachable = ! empty( $check['reachable'] );
		$connected = $local || ! empty( $check['connected'] );

		if ( $connected ) {
			$label  = __( 'Connected', 'ld3-connector' );
			$detail = $this->get_company_id()
				? sprintf( /* translators: %s: company id */ __( 'Company: %s', 'ld3-connector' ), $this->get_company_id() )
				: __( 'LD3 session is active.', 'ld3-connector' );
			$tone = 'ok';
		} elseif ( $reachable ) {
			$label  = __( 'LD3 reachable', 'ld3-connector' );
			$detail = __( 'LD3 is reachable. Click “Connect to LD3” to authorize this site.', 'ld3-connector' );
			$tone   = 'warn';
		} else {
			$label  = __( 'Not connected', 'ld3-connector' );
			$detail = ! empty( $check['detail'] ) ? (string) $check['detail'] : __( 'Could not reach LD3. Check the origin URL and try again.', 'ld3-connector' );
			$tone   = 'err';
		}

		return array(
			'origin'      => $this->get_origin(),
			'connected'   => $connected,
			'reachable'   => $reachable,
			'local'       => $local,
			'company_id'  => $this->get_company_id(),
			'session_id'  => $this->get_session_id(),
			'label'       => $label,
			'detail'      => $detail,
			'tone'        => $tone,
			'check'       => $check,
		);
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------ */

	public function render_dashboard_page() {
		if ( ! current_user_can( 'ld3_manage_options' ) ) {
			return;
		}
		$status = $this->get_status();
		$log    = array_slice( $this->get_activity(), 0, 10 );
		settings_errors( 'ld3_connector' );
		?>
		<div class="wrap ld3-wrap">
			<h1><?php esc_html_e( 'LD3 Connector', 'ld3-connector' ); ?></h1>
			<p class="ld3-subtitle"><?php esc_html_e( 'Connect this WordPress site to LD3. Manage settings and jump to LD3 from one small dashboard.', 'ld3-connector' ); ?></p>

			<div class="ld3-grid">
				<div class="ld3-card <?php echo 'ok' === $status['tone'] ? 'ld3-card-ok' : ( 'warn' === $status['tone'] ? 'ld3-card-warn' : 'ld3-card-err' ); ?>">
					<div class="ld3-card-head">
						<span class="dashicons dashicons-rest-api ld3-icon"></span>
						<h2><?php esc_html_e( 'Connection', 'ld3-connector' ); ?></h2>
					</div>
					<div class="ld3-card-body">
						<div class="ld3-status-label" data-tone="<?php echo esc_attr( $status['tone'] ); ?>"><?php echo esc_html( $status['label'] ); ?></div>
						<p class="ld3-status-detail"><?php echo esc_html( $status['detail'] ); ?></p>
						<p class="ld3-muted"><?php esc_html_e( 'Origin:', 'ld3-connector' ); ?> <code><?php echo esc_html( $status['origin'] ); ?></code></p>
						<p>
							<a href="<?php echo esc_url( $this->get_connect_url() ); ?>" class="button button-primary ld3-connect-btn"><?php esc_html_e( 'Connect to LD3', 'ld3-connector' ); ?></a>
							<button type="button" class="button ld3-check-btn"><?php esc_html_e( 'Re-check', 'ld3-connector' ); ?></button>
							<a href="<?php echo esc_url( $status['origin'] ); ?>" class="button" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open LD3', 'ld3-connector' ); ?></a>
						</p>
						<?php if ( $status['local'] ) : ?>
						<form method="post" style="margin-top:8px;">
							<?php wp_nonce_field( 'ld3_disconnect', 'ld3_disconnect_nonce' ); ?>
							<button type="submit" name="ld3_disconnect" value="1" class="button button-link-delete"><?php esc_html_e( 'Disconnect', 'ld3-connector' ); ?></button>
						</form>
						<?php endif; ?>
					</div>
				</div>

				<div class="ld3-card">
					<div class="ld3-card-head">
						<span class="dashicons dashicons-admin-generic ld3-icon"></span>
						<h2><?php esc_html_e( 'Quick settings', 'ld3-connector' ); ?></h2>
					</div>
					<div class="ld3-card-body">
						<form method="post">
							<?php wp_nonce_field( 'ld3_save_settings', 'ld3_settings_nonce' ); ?>
							<p>
								<label for="ld3_connector_origin"><strong><?php esc_html_e( 'LD3 Platform origin', 'ld3-connector' ); ?></strong></label><br>
								<input type="url" id="ld3_connector_origin" name="ld3_connector_origin" class="regular-text code" value="<?php echo esc_attr( $status['origin'] ); ?>" placeholder="<?php echo esc_attr( LD3_CONNECTOR_DEFAULT_ORIGIN ); ?>" />
							</p>
							<p class="ld3-muted"><?php esc_html_e( 'Default: https://ld3.ottili.dev', 'ld3-connector' ); ?></p>
							<p><button type="submit" name="ld3_save_settings" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'ld3-connector' ); ?></button></p>
						</form>
					</div>
				</div>
			</div>

			<div class="ld3-card">
				<div class="ld3-card-head">
					<span class="dashicons dashicons-list-view ld3-icon"></span>
					<h2><?php esc_html_e( 'Recent activity', 'ld3-connector' ); ?></h2>
				</div>
				<div class="ld3-card-body">
					<?php if ( empty( $log ) ) : ?>
						<p class="ld3-muted"><?php esc_html_e( 'No activity yet.', 'ld3-connector' ); ?></p>
					<?php else : ?>
						<table class="ld3-activity">
							<thead><tr><th><?php esc_html_e( 'Time', 'ld3-connector' ); ?></th><th><?php esc_html_e( 'Event', 'ld3-connector' ); ?></th><th><?php esc_html_e( 'Detail', 'ld3-connector' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $log as $row ) : ?>
								<tr>
									<td class="ld3-time"><?php echo esc_html( $this->format_time( isset( $row['t'] ) ? $row['t'] : '' ) ); ?></td>
									<td><span class="ld3-activity-kind <?php echo esc_attr( isset( $row['kind'] ) ? $row['kind'] : 'info' ); ?>"><?php echo esc_html( isset( $row['label'] ) ? $row['label'] : '' ); ?></span></td>
									<td><?php echo esc_html( isset( $row['detail'] ) ? $row['detail'] : '' ); ?></td>
								</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'ld3_manage_options' ) ) {
			return;
		}
		$origin = $this->get_origin();
		settings_errors( 'ld3_connector' );
		?>
		<div class="wrap ld3-wrap">
			<h1><?php esc_html_e( 'LD3 Connector Settings', 'ld3-connector' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'ld3_save_settings', 'ld3_settings_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ld3_connector_origin"><?php esc_html_e( 'LD3 Platform origin', 'ld3-connector' ); ?></label></th>
						<td>
							<input type="url" id="ld3_connector_origin" name="ld3_connector_origin" class="regular-text code" value="<?php echo esc_attr( $origin ); ?>" placeholder="<?php echo esc_attr( LD3_CONNECTOR_DEFAULT_ORIGIN ); ?>" />
							<p class="description"><?php esc_html_e( 'Base URL of your LD3 instance. Default: https://ld3.ottili.dev', 'ld3-connector' ); ?></p>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" name="ld3_save_settings" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'ld3-connector' ); ?></button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . LD3_CONNECTOR_SLUG ) ); ?>" class="button"><?php esc_html_e( 'Back to dashboard', 'ld3-connector' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	private function format_time( $iso ) {
		$ts = strtotime( (string) $iso );
		if ( ! $ts ) {
			return '';
		}
		return date_i18n( 'Y-m-d H:i:s', $ts );
	}
}
