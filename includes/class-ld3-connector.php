<?php
/**
 * Main LD3 Connector plugin class.
 *
 * A small Settings subpage that connects this WordPress site to LD3. The generated
 * connection token replaces the manual Application Password setup.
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
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_filter( 'determine_current_user', array( $this, 'authenticate_with_token' ), 10, 1 );
		$this->maybe_migrate_legacy_options();
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'ld3-connector', false, dirname( plugin_basename( LD3_CONNECTOR_FILE ) ) . '/languages' );
	}

	/** Migrate option names from earlier plugin builds. */
	private function maybe_migrate_legacy_options() {
		$map = array(
			'ld3_connector_ld3_platform_origin'     => 'ld3_connector_origin',
			'ld3_connector_ld3_platform_company_id' => 'ld3_connector_company_id',
			'ld3_connector_ld3_platform_session_id' => 'ld3_connector_session_id',
			'ld3_connector_activity_log'            => 'ld3_connector_activity',
		);
		foreach ( $map as $old_key => $new_key ) {
			$old = get_option( $old_key, null );
			if ( null === $old || false === $old ) {
				continue;
			}
			$current = get_option( $new_key, null );
			if ( null === $current || false === $current || '' === $current || array() === $current ) {
				update_option( $new_key, $old, false );
			}
		}
	}

	/* -----------------------------------------------------------------
	 * State
	 * --------------------------------------------------------------- */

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

	public function has_token() {
		return '' !== (string) get_option( 'ld3_connector_token_hash', '' );
	}

	public function token_user_id() {
		return (int) get_option( 'ld3_connector_token_user_id', 0 );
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
		update_option( 'ld3_connector_activity', array_slice( $log, 0, 20 ), false );
	}

	/* -----------------------------------------------------------------
	 * Connection token (replaces an Application Password)
	 * --------------------------------------------------------------- */

	/**
	 * Authenticate a REST request that carries the LD3 connection token.
	 *
	 * Header: Authorization: Bearer <token>   (X-LD3-Token: <token> also accepted)
	 * The token is stored only as a WP password hash, bound to the user who created it.
	 *
	 * @param int|null $user_id
	 * @return int|null
	 */
	public function authenticate_with_token( $user_id ) {
		if ( $user_id ) {
			return $user_id;
		}
		$token = $this->request_token();
		if ( '' === $token || strlen( $token ) < 32 ) {
			return $user_id;
		}
		$hash = (string) get_option( 'ld3_connector_token_hash', '' );
		$uid  = $this->token_user_id();
		if ( '' === $hash || $uid <= 0 || ! wp_check_password( $token, $hash, $uid ) ) {
			return $user_id;
		}
		return $uid;
	}

	private function request_token() {
		$header = '';
		if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = (string) $_SERVER['HTTP_AUTHORIZATION'];
		} elseif ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
		}
		if ( '' !== $header && 0 === stripos( $header, 'bearer ' ) ) {
			return trim( sanitize_text_field( substr( $header, 7 ) ) );
		}
		if ( isset( $_SERVER['HTTP_X_LD3_TOKEN'] ) ) {
			return trim( sanitize_text_field( (string) $_SERVER['HTTP_X_LD3_TOKEN'] ) );
		}
		return '';
	}

	private function revoke_token() {
		delete_option( 'ld3_connector_token_hash' );
		delete_option( 'ld3_connector_token_user_id' );
		delete_option( 'ld3_connector_token_created_at' );
		delete_transient( 'ld3_connector_new_token' );
		$this->log_activity( 'token_revoked', __( 'Connection token revoked', 'ld3-connector' ), '' );
	}

	/* -----------------------------------------------------------------
	 * OAuth-like connect flow
	 *
	 * 1. The admin clicks "Connect with LD3". WordPress creates a short-lived
	 *    one-time `state` and sends the browser to LD3's /auth/connect door.
	 * 2. LD3 asks the person to approve and then calls WordPress
	 *    POST /wp-json/ld3/v1/token server-to-server with that state. WordPress
	 *    issues the connection token there; it is never shown or copied by hand.
	 * 3. LD3 redirects the browser back to the settings page with state + result.
	 * --------------------------------------------------------------- */

	private function pending_key( $state ) {
		return 'ld3_connector_pending_' . $state;
	}

	private function valid_state( $state ) {
		return is_string( $state ) && 1 === preg_match( '/^[A-Za-z0-9]{24,64}$/', $state );
	}

	private function pending_of( $state ) {
		if ( ! $this->valid_state( $state ) ) {
			return null;
		}
		$pending = get_transient( $this->pending_key( $state ) );
		return is_array( $pending ) ? $pending : null;
	}

	private function save_pending( $state, $pending ) {
		set_transient( $this->pending_key( $state ), $pending, 10 * MINUTE_IN_SECONDS );
	}

	private function start_connect() {
		$state = wp_generate_password( 32, false, false );
		$this->save_pending(
			$state,
			array(
				'user_id' => get_current_user_id(),
				'status'  => 'pending',
				'started' => gmdate( 'c' ),
			)
		);
		$query = array(
			'site_url'     => get_site_url(),
			'site_name'    => get_bloginfo( 'name' ),
			'redirect_uri' => $this->connect_callback_url( $state ),
			'state'        => $state,
			'version'      => LD3_CONNECTOR_VERSION,
		);
		return $this->get_origin() . '/auth/connect?' . http_build_query( $query );
	}

	private function connect_callback_url( $state ) {
		return add_query_arg(
			array(
				'page'        => LD3_CONNECTOR_SLUG,
				'ld3_connect' => 'callback',
				'ld3_state'   => $state,
			),
			admin_url( 'options-general.php' )
		);
	}

	/** Issue the token from a validated one-time state. Used only by POST /ld3/v1/token. */
	private function issue_pending_token( $user_id ) {
		$token = wp_generate_password( 48, false, false );
		update_option( 'ld3_connector_token_hash', wp_hash_password( $token ), false );
		update_option( 'ld3_connector_token_user_id', (int) $user_id, false );
		update_option( 'ld3_connector_token_created_at', gmdate( 'c' ), false );
		$this->log_activity( 'token_generated', __( 'Connection token issued by LD3 connect flow', 'ld3-connector' ), '' );
		return $token;
	}

	/* -----------------------------------------------------------------
	 * Admin page (Settings → LD3 Connector)
	 * --------------------------------------------------------------- */

	public function register_settings_page() {
		add_options_page(
			__( 'LD3 Connector', 'ld3-connector' ),
			__( 'LD3 Connector', 'ld3-connector' ),
			'manage_options',
			LD3_CONNECTOR_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'ld3_connector_settings',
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
		return $value ? rtrim( $value, '/' ) : LD3_CONNECTOR_DEFAULT_ORIGIN;
	}

	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, LD3_CONNECTOR_SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'ld3-connector-admin', LD3_CONNECTOR_URL . 'assets/css/ld3-admin.css', array(), LD3_CONNECTOR_VERSION );
		wp_enqueue_script( 'ld3-connector-admin', LD3_CONNECTOR_URL . 'assets/js/ld3-admin.js', array(), LD3_CONNECTOR_VERSION, true );
		wp_localize_script(
			'ld3-connector-admin',
			'ld3Connector',
			array(
				'restBase' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'origin'   => $this->get_origin(),
				'i18n'     => array(
					'checking'     => __( 'Checking…', 'ld3-connector' ),
					'connected'    => __( 'Connected to LD3', 'ld3-connector' ),
					'notConnected' => __( 'Not connected', 'ld3-connector' ),
					'unreachable'  => __( 'Could not reach LD3', 'ld3-connector' ),
				),
			)
		);
	}

	public function handle_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['ld3_save_settings'] ) ) {
			check_admin_referer( 'ld3_save_settings', 'ld3_settings_nonce' );
			$origin = isset( $_POST['ld3_connector_origin'] ) ? $this->sanitize_origin( wp_unslash( $_POST['ld3_connector_origin'] ) ) : LD3_CONNECTOR_DEFAULT_ORIGIN;
			update_option( 'ld3_connector_origin', $origin, false );
			$this->log_activity( 'settings_saved', __( 'Settings saved', 'ld3-connector' ), $origin );
			add_settings_error( 'ld3_connector', 'ld3_saved', __( 'Settings saved.', 'ld3-connector' ), 'updated' );
		}

		if ( isset( $_POST['ld3_revoke_token'] ) ) {
			check_admin_referer( 'ld3_revoke_token', 'ld3_revoke_nonce' );
			$this->revoke_token();
			add_settings_error( 'ld3_connector', 'ld3_token_revoked', __( 'The connection token was revoked.', 'ld3-connector' ), 'updated' );
		}

		if ( isset( $_POST['ld3_disconnect'] ) ) {
			check_admin_referer( 'ld3_disconnect', 'ld3_disconnect_nonce' );
			delete_option( 'ld3_connector_company_id' );
			delete_option( 'ld3_connector_session_id' );
			$this->log_activity( 'disconnected', __( 'Disconnected', 'ld3-connector' ), '' );
			add_settings_error( 'ld3_connector', 'ld3_disconnected', __( 'Disconnected from LD3.', 'ld3-connector' ), 'updated' );
		}

		if ( isset( $_POST['ld3_start_connect'] ) ) {
			check_admin_referer( 'ld3_start_connect', 'ld3_connect_nonce' );
			wp_redirect( $this->start_connect() );
			exit;
		}

		// Return from LD3's connect door.
		if ( isset( $_GET['ld3_connect'] ) && 'callback' === sanitize_key( wp_unslash( $_GET['ld3_connect'] ) ) ) {
			$state   = isset( $_GET['ld3_state'] ) ? sanitize_text_field( wp_unslash( $_GET['ld3_state'] ) ) : '';
			$pending = $this->pending_of( $state );
			if ( $this->valid_state( $state ) ) {
				delete_transient( $this->pending_key( $state ) );
			}
			$result = isset( $_GET['ld3_result'] ) ? sanitize_key( wp_unslash( $_GET['ld3_result'] ) ) : '';
			if ( ! $pending || 'issued' !== ( $pending['status'] ?? '' ) || 'connected' !== $result ) {
				add_settings_error( 'ld3_connector', 'ld3_connect_failed', __( 'The LD3 connection was not completed. Please try again.', 'ld3-connector' ) );
				return;
			}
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
			$this->log_activity( 'connected', __( 'Connected via LD3 connect flow', 'ld3-connector' ), $changed ? $this->get_company_id() : '' );
			add_settings_error( 'ld3_connector', 'ld3_connected', __( 'This site is connected to LD3. No Application Password needed.', 'ld3-connector' ), 'updated' );
		}
	}

	public function admin_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, LD3_CONNECTOR_SLUG ) ) {
			return;
		}
		if ( $this->has_token() || get_option( 'ld3_connector_notice_dismissed' ) ) {
			return;
		}
		echo '<div class="notice notice-info is-dismissible"><p>';
		echo esc_html__( 'LD3 Connector: connect this site under', 'ld3-connector' );
		echo ' <a href="' . esc_url( admin_url( 'options-general.php?page=' . LD3_CONNECTOR_SLUG ) ) . '">' . esc_html__( 'Settings → LD3 Connector', 'ld3-connector' ) . '</a>';
		echo ' ' . esc_html__( 'to connect this site without an Application Password.', 'ld3-connector' );
		echo '</p></div>';
	}

	/* -----------------------------------------------------------------
	 * URLs / status
	 * --------------------------------------------------------------- */

	public function get_status() {
		$check    = ( new LD3_Api_Client( $this->get_origin() ) )->check_site();
		$reachable = ! empty( $check['reachable'] );
		$connected = $this->has_token() && ( $reachable || '' !== $this->get_company_id() );
		if ( $connected ) {
			$label = __( 'Connected', 'ld3-connector' );
			$tone  = 'ok';
			$detail = $this->get_company_id()
				? sprintf( /* translators: %s: LD3 company id */ __( 'Company %s · token active', 'ld3-connector' ), $this->get_company_id() )
				: __( 'Connection token active; LD3 is reachable.', 'ld3-connector' );
		} elseif ( $this->has_token() ) {
			$label  = __( 'Token active', 'ld3-connector' );
			$tone   = 'warn';
			$detail = __( 'LD3 could not be reached from this server. Check the base URL.', 'ld3-connector' );
		} else {
			$label  = __( 'Not connected', 'ld3-connector' );
			$tone   = 'err';
			$detail = __( 'Use "Connect with LD3" to replace the Application Password.', 'ld3-connector' );
		}
		return array(
			'origin'    => $this->get_origin(),
			'reachable' => $reachable,
			'connected' => $connected,
			'has_token' => $this->has_token(),
			'label'     => $label,
			'detail'    => $detail,
			'tone'      => $tone,
			'check'     => $check,
		);
	}

	/* -----------------------------------------------------------------
	 * REST API
	 * --------------------------------------------------------------- */

	public function register_rest_routes() {
		$read = array( 'site', 'check', 'verify' );
		foreach ( $read as $route ) {
			register_rest_route(
				self::REST_NAMESPACE,
				'/' . $route,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_' . $route ),
					'permission_callback' => array( $this, 'rest_permission' ),
				)
			);
		}
		$write = array( 'connect', 'disconnect' );
		foreach ( $write as $route ) {
			register_rest_route(
				self::REST_NAMESPACE,
				'/' . $route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_' . $route ),
					'permission_callback' => array( $this, 'rest_permission' ),
				)
			);
		}
		// Plugin capabilities are visible only to an authenticated editor. SEO writes are scoped to one editable post.
		register_rest_route(
			self::REST_NAMESPACE,
			'/seo',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_seo_capabilities' ),
				'permission_callback' => array( $this, 'rest_seo_read_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/posts/(?P<post_id>\d+)/seo',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'rest_seo_write' ),
				'permission_callback' => array( $this, 'rest_seo_post_permission' ),
				'args'                => array(
					'post_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		// Server-to-server leg of the connect flow: the one-time state is the credential.
		register_rest_route(
			self::REST_NAMESPACE,
			'/token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_token' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'state' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	public function rest_permission() {
		return current_user_can( 'manage_options' );
	}

	/** Read plugin capabilities without granting site-management permissions. */
	public function rest_seo_read_permission() {
		return current_user_can( 'edit_posts' );
	}

	/** A connected token can change SEO fields only when its user can edit the exact post. */
	public function rest_seo_post_permission( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new WP_Error( 'ld3_post_not_found', __( 'The WordPress post does not exist.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'ld3_seo_forbidden', __( 'The connected WordPress user cannot edit this post.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public function rest_seo_capabilities() {
		$adapter = new LD3_SEO_Adapter();
		return rest_ensure_response( $adapter->capabilities() );
	}

	public function rest_seo_write( $request ) {
		$adapter = new LD3_SEO_Adapter();
		$post_id = absint( $request->get_param( 'post_id' ) );
		$input   = $request->get_json_params();
		if ( ! is_array( $input ) ) {
			$input = $request->get_body_params();
		}
		$result = $adapter->write( $post_id, $input );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	public function rest_site() {
		return rest_ensure_response(
			array(
				'site_url'   => get_site_url(),
				'site_name'  => get_bloginfo( 'name' ),
				'origin'     => $this->get_origin(),
				'prefix'     => LD3_CONNECTOR_SLUG,
				'connected'  => $this->has_token(),
				'company_id' => $this->get_company_id(),
			)
		);
	}

	public function rest_check() {
		$check              = ( new LD3_Api_Client( $this->get_origin() ) )->check_site();
		$check['has_token'] = $this->has_token();
		$check['connected'] = $this->has_token() && ! empty( $check['reachable'] );
		return rest_ensure_response( $check );
	}

	/** Verification endpoint for LD3: proves the token maps to a WordPress user. */
	public function rest_verify() {
		$user = wp_get_current_user();
		return rest_ensure_response(
			array(
				'connected' => $this->has_token(),
				'user'      => array(
					'id'   => $user->ID,
					'name' => $user->display_name,
				),
				'can'       => array(
					'draft'   => current_user_can( 'edit_posts' ),
					'publish' => current_user_can( 'publish_posts' ),
					'upload'  => current_user_can( 'upload_files' ),
				),
				'site_url'  => get_site_url(),
				'site_name' => get_bloginfo( 'name' ),
			)
		);
	}

	public function rest_connect( $request ) {
		return rest_ensure_response(
			array(
				'connected'  => $this->has_token(),
				'origin'     => $this->get_origin(),
				'connect_url' => $this->get_origin() . '/auth/connect',
			)
		);
	}

	/**
	 * One-time token issuance for the LD3 connect flow.
	 *
	 * Only a `state` created moments ago on the settings page is accepted, and it
	 * can be spent exactly once. The token is returned to LD3 server-to-server;
	 * it never appears in the browser URL or in a copy/paste field.
	 */
	public function rest_token( $request ) {
		$state   = (string) $request->get_param( 'state' );
		$pending = $this->pending_of( $state );
		if ( ! $pending || 'pending' !== ( $pending['status'] ?? '' ) ) {
			return new WP_Error( 'ld3_invalid_state', __( 'Unknown or already used connect state.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$user_id = (int) ( $pending['user_id'] ?? 0 );
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'ld3_invalid_user', __( 'The WordPress user of this connect request no longer exists.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$token             = $this->issue_pending_token( $user_id );
		$pending['status'] = 'issued';
		$this->save_pending( $state, $pending );
		return rest_ensure_response(
			array(
				'token'    => 'ld3:' . $token,
				'site_url' => get_site_url(),
				'state'    => $state,
			)
		);
	}

	public function rest_disconnect() {
		delete_option( 'ld3_connector_company_id' );
		delete_option( 'ld3_connector_session_id' );
		$this->log_activity( 'disconnected', __( 'Disconnected', 'ld3-connector' ), '' );
		return rest_ensure_response( array( 'disconnected' => true ) );
	}

	/* -----------------------------------------------------------------
	 * Rendering
	 * --------------------------------------------------------------- */

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status = $this->get_status();
		settings_errors( 'ld3_connector' );
		?>
		<div class="wrap ld3-wrap">
			<h1><?php esc_html_e( 'LD3 Connector', 'ld3-connector' ); ?></h1>
			<p class="ld3-subtitle"><?php esc_html_e( 'Connect this site to LD3 without an Application Password. This page lives under Settings → LD3 Connector.', 'ld3-connector' ); ?></p>

			<div class="ld3-card <?php echo 'ok' === $status['tone'] ? 'ld3-card-ok' : ( 'warn' === $status['tone'] ? 'ld3-card-warn' : 'ld3-card-err' ); ?>">
				<div class="ld3-card-head"><span class="dashicons dashicons-rest-api ld3-icon"></span><h2><?php esc_html_e( 'Connection', 'ld3-connector' ); ?></h2></div>
				<div class="ld3-card-body">
					<div class="ld3-status-label" data-tone="<?php echo esc_attr( $status['tone'] ); ?>"><?php echo esc_html( $status['label'] ); ?></div>
					<p class="ld3-status-detail"><?php echo esc_html( $status['detail'] ); ?></p>
					<p class="ld3-muted"><?php esc_html_e( 'LD3 base URL:', 'ld3-connector' ); ?> <code><?php echo esc_html( $status['origin'] ); ?></code></p>
					<p>
						<button type="button" class="button ld3-check-btn"><?php esc_html_e( 'Re-check', 'ld3-connector' ); ?></button>
					</p>
				</div>
			</div>

			<div class="ld3-card">
				<div class="ld3-card-head"><span class="dashicons dashicons-admin-network ld3-icon"></span><h2><?php esc_html_e( 'Connect with LD3', 'ld3-connector' ); ?></h2></div>
				<div class="ld3-card-body">
					<p><?php esc_html_e( 'One click, then approve in LD3 — no token to copy, no Application Password to create.', 'ld3-connector' ); ?></p>
					<form method="post">
						<?php wp_nonce_field( 'ld3_start_connect', 'ld3_connect_nonce' ); ?>
						<button type="submit" name="ld3_start_connect" value="1" class="button button-primary">
							<?php echo $this->has_token() ? esc_html__( 'Reconnect with LD3', 'ld3-connector' ) : esc_html__( 'Connect with LD3', 'ld3-connector' ); ?>
						</button>
					</form>
					<?php if ( $this->has_token() ) : ?>
						<p class="ld3-muted">
							<?php
							printf(
								/* translators: %s: creation timestamp */
								esc_html__( 'Token issued: %s', 'ld3-connector' ),
								esc_html( (string) get_option( 'ld3_connector_token_created_at', '' ) )
							);
							?>
						</p>
						<form method="post" style="margin-top:8px;">
							<?php wp_nonce_field( 'ld3_revoke_token', 'ld3_revoke_nonce' ); ?>
							<button type="submit" name="ld3_revoke_token" value="1" class="button button-link-delete"><?php esc_html_e( 'Revoke connection', 'ld3-connector' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</div>

			<div class="ld3-card">
				<div class="ld3-card-head"><span class="dashicons dashicons-admin-generic ld3-icon"></span><h2><?php esc_html_e( 'LD3 base URL', 'ld3-connector' ); ?></h2></div>
				<div class="ld3-card-body">
					<form method="post">
						<?php wp_nonce_field( 'ld3_save_settings', 'ld3_settings_nonce' ); ?>
						<input type="url" name="ld3_connector_origin" id="ld3_connector_origin" class="regular-text code" value="<?php echo esc_attr( $status['origin'] ); ?>" placeholder="<?php echo esc_attr( LD3_CONNECTOR_DEFAULT_ORIGIN ); ?>" />
						<p class="ld3-muted"><?php echo esc_html( sprintf( /* translators: %s: default URL */ __( 'Default: %s', 'ld3-connector' ), LD3_CONNECTOR_DEFAULT_ORIGIN ) ); ?></p>
						<p><button type="submit" name="ld3_save_settings" value="1" class="button button-primary"><?php esc_html_e( 'Save', 'ld3-connector' ); ?></button></p>
					</form>
				</div>
			</div>

			<div class="ld3-card">
				<div class="ld3-card-head"><span class="dashicons dashicons-info ld3-icon"></span><h2><?php esc_html_e( 'How it works', 'ld3-connector' ); ?></h2></div>
				<div class="ld3-card-body">
					<ol class="ld3-steps">
						<li><?php esc_html_e( 'Click "Connect with LD3" here.', 'ld3-connector' ); ?></li>
						<li><?php esc_html_e( 'Confirm the connection in LD3. WordPress issues the token server-to-server.', 'ld3-connector' ); ?></li>
						<li><?php esc_html_e( 'You land back here with the site connected — nothing to paste, no Application Password.', 'ld3-connector' ); ?></li>
					</ol>
				</div>
			</div>
		</div>
		<?php
	}
}
