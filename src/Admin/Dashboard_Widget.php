<?php
namespace Ottili\LD3\Connector\Admin;

use Ottili\LD3\Connector\Auth\Site_Key;
use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Ld3\Control;
use Ottili\LD3\Connector\Plugin;

defined( 'ABSPATH' ) || exit;

/** A few lines on the WordPress dashboard. Shows only what is already known, so LD3 never slows the dashboard down. */
final class Dashboard_Widget {

	/** @var Control */
	private $control;
	/** @var Link */
	private $link;
	/** @var Site_Key */
	private $keys;

	public function __construct( Control $control, Link $link, Site_Key $keys ) {
		$this->control = $control;
		$this->link    = $link;
		$this->keys    = $keys;
	}

	public function register(): void {
		add_action(
			'wp_dashboard_setup',
			function (): void {
				if ( current_user_can( Plugin::capability() ) ) {
					wp_add_dashboard_widget( 'ld3_connector', 'LD3', array( $this, 'render' ) );
				}
			}
		);
	}

	public function render(): void {
		$link = $this->link->describe();
		if ( null !== $link ) {
			/* translators: %s: company name */
			echo '<p>' . esc_html( '' !== $link['company_name'] ? sprintf( __( 'Connected with %s.', 'ld3-connector' ), $link['company_name'] ) : __( 'Connected to LD3', 'ld3-connector' ) ) . '</p>';
			$known = get_transient( Control::CACHE );
			$runs  = 0;
			foreach ( is_array( $known ) ? (array) ( $known['projects'] ?? array() ) : array() as $project ) {
				$runs += count( (array) ( $project['runs'] ?? array() ) );
			}
			if ( $runs > 0 ) {
				/* translators: %d: number of articles */
				echo '<p>' . esc_html( sprintf( _n( '%d article is in progress.', '%d articles are in progress.', $runs, 'ld3-connector' ), $runs ) ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html( $this->keys->exists() ? __( 'LD3 can publish here', 'ld3-connector' ) : __( 'This website is not linked with LD3.', 'ld3-connector' ) ) . '</p>';
		}
		echo '<p><a class="button button-primary" href="' . esc_url( Page::url() ) . '">' . esc_html( null !== $link ? __( 'New article', 'ld3-connector' ) : __( 'Connect with LD3', 'ld3-connector' ) ) . '</a></p>';
	}
}
