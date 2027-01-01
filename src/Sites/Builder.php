<?php
namespace Ottili\LD3\Connector\Sites;

defined( 'ABSPATH' ) || exit;

/** With what was a page built? LD3 Sites changes only pages whose whole content is in the post itself. */
final class Builder {

	/** Can LD3 Sites change this page? An empty one holds nothing that could be lost. */
	public static function editable( string $builder ): bool {
		return in_array( $builder, array( 'blocks', 'classic', 'empty' ), true );
	}

	/** @return string blocks|classic|elementor|divi|siteorigin|other|empty */
	public static function of( \WP_Post $post ): string {
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			return 'elementor';
		}
		if ( 'on' === get_post_meta( $post->ID, '_et_pb_use_builder', true ) || false !== strpos( $post->post_content, '[et_pb_' ) || false !== strpos( $post->post_content, '<!-- wp:divi/' ) ) {
			return 'divi';
		}
		if ( ! empty( get_post_meta( $post->ID, 'panels_data', true ) ) || false !== strpos( $post->post_content, '<!-- wp:siteorigin-panels/' ) ) {
			return 'siteorigin';
		}
		if ( self::foreign( $post ) ) {
			return 'other';
		}
		if ( '' === trim( $post->post_content ) ) {
			return 'empty';
		}
		return has_blocks( $post ) ? 'blocks' : 'classic';
	}

	/** Traces of builders that keep the page somewhere else or in their own shortcodes. */
	private static function foreign( \WP_Post $post ): bool {
		foreach ( array( '_fl_builder_enabled', '_bricks_page_content_2', 'ct_builder_shortcodes', '_breakdance_data', 'brizy_post_uid', '_themify_builder_settings_json' ) as $key ) {
			if ( ! empty( get_post_meta( $post->ID, $key, true ) ) ) {
				return true;
			}
		}
		return (bool) preg_match( '/\[(vc_row|fusion_builder_|av_section|cs_section|mk_page_section)/', $post->post_content );
	}
}
