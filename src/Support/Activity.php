<?php
namespace Ottili\LD3\Connector\Support;

defined( 'ABSPATH' ) || exit;

/** A short log of what happened to the connection, for the person looking at the diagnostics page. Never holds a secret. */
final class Activity {

	const OPTION = 'ld3_connector_activity';
	const KEEP   = 30;

	/** @param string $kind One of the kinds `label()` knows. */
	public function add( string $kind, string $detail = '' ): void {
		$rows = $this->raw();
		array_unshift(
			$rows,
			array(
				't'      => gmdate( 'c' ),
				'kind'   => sanitize_key( $kind ),
				'detail' => sanitize_text_field( $detail ),
			)
		);
		update_option( self::OPTION, array_slice( $rows, 0, self::KEEP ), false );
	}

	/** @return array<int, array{time: string, label: string, detail: string}> */
	public function recent(): array {
		$out = array();
		foreach ( $this->raw() as $row ) {
			$kind  = (string) ( $row['kind'] ?? '' );
			$label = self::label( $kind );
			// Rows written by 0.2.0 carry their own sentence.
			$out[] = array(
				'time'   => (string) ( $row['t'] ?? '' ),
				'label'  => '' !== $label ? $label : (string) ( $row['label'] ?? $kind ),
				'detail' => (string) ( $row['detail'] ?? '' ),
			);
		}
		return $out;
	}

	private static function label( string $kind ): string {
		switch ( $kind ) {
			case 'connect_started':
				return __( 'Connection started', 'ld3-connector' );
			case 'connected':
				return __( 'Connected to LD3', 'ld3-connector' );
			case 'sites_key_created':
				return __( 'Access key for LD3 Sites created', 'ld3-connector' );
			case 'sites_disconnected':
				return __( 'Access of LD3 Sites ended', 'ld3-connector' );
			case 'sites_export':
				return __( 'Website read by LD3 Sites for a move', 'ld3-connector' );
			case 'sites_page_saved':
				return __( 'Page changed by LD3 Sites', 'ld3-connector' );
			case 'sites_page_created':
				return __( 'Draft created by LD3 Sites', 'ld3-connector' );
			case 'sites_page_published':
				return __( 'Page published by LD3 Sites', 'ld3-connector' );
			case 'sites_page_offline':
				return __( 'Page taken offline by LD3 Sites', 'ld3-connector' );
			case 'sites_menu_changed':
				return __( 'Page added to a menu by LD3 Sites', 'ld3-connector' );
			case 'sites_page_trashed':
				return __( 'Page moved to the trash by LD3 Sites', 'ld3-connector' );
			case 'key_created':
				return __( 'Access key created', 'ld3-connector' );
			case 'disconnected':
				return __( 'Disconnected', 'ld3-connector' );
			case 'disconnected_by_ld3':
				return __( 'Disconnected by LD3', 'ld3-connector' );
			case 'bridge_on':
				return __( 'Bridge switched on', 'ld3-connector' );
			case 'bridge_off':
				return __( 'Bridge switched off', 'ld3-connector' );
			case 'article_started':
				return __( 'Article started in LD3', 'ld3-connector' );
			case 'settings_changed':
				return __( 'Publishing settings changed', 'ld3-connector' );
			case 'autopilot_changed':
				return __( 'Autopilot changed', 'ld3-connector' );
		}
		return '';
	}

	private function raw(): array {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}
}
