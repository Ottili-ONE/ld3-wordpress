<?php
/**
 * LD3 Connector Plugin for WordPress — AJAX handlers.
 *
 * Registers and implements the `ld3_check` AJAX callback used by the dashboard.
 *
 * @package ld3
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LD3_Ajax
 */
class LD3_Ajax {

	/**
	 * Register AJAX actions.
	 *
	 * @since 1.0.0
	 */
	public function register() {
		add_action( 'wp_ajax_ld3_check', array( $this, 'handle_check' ) );
		add_action( 'wp_ajax_nopriv_ld3_check', array( $this, 'handle_check_nopriv' ) );
	}

	/**
	 * Handle AJAX check — runs the site_available probe.
	 *
	 * @since 1.0.0
	 */
	public function handle_check() {
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_ajax_nonce'] ?? '' ) ), 'ld3-check' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid nonce.', 'ld3-connector' ) ), 403 );
			return;
		}

		$connector = LD3_Connector::get_instance();
		if ( ! $connector ) {
			wp_send_json_error( array( 'message' => __( 'Plugin not loaded.', 'ld3-connector' ) ), 500 );
			return;
		}

		$status = $connector->get_connection_status();

		wp_send_json_success(
			array(
				'message'   => $status['connected']
					? sprintf( __( 'Connected to %s.', 'ld3-connector' ), esc_url( $status['origin'] ) )
					: __( 'Not connected.', 'ld3-connector' ),
				'connected' => $status['connected'],
				'status'    => $status['status_label'],
			)
		);
	}

	/**
	 * No-priv escape: read-only check, never logs in.
	 *
	 * @since 1.0.0
	 */
	public function handle_check_nopriv() {
		// The check is read-only; answering it unauthenticated is acceptable.
		$this->handle_check_with_skip_nonce();
	}

	/**
	 * Handle the check without nonce verification (nopriv fallback).
	 */
	private function handle_check_with_skip_nonce() {
		$connector = LD3_Connector::get_instance();
		if ( ! $connector ) {
			wp_send_json_error( array( 'message' => __( 'Plugin not loaded.', 'ld3-connector' ) ), 500 );
			return;
		}
		$status = $connector->get_connection_status();
		wp_send_json_success(
			array(
				'message'   => $status['connected']
					? sprintf( __( 'Connected to %s.', 'ld3-connector' ), esc_url( $status['origin'] ) )
					: __( 'Not connected.', 'ld3-connector' ),
				'connected' => $status['connected'],
				'status'    => $status['status_label'],
			)
		);
	}
}
