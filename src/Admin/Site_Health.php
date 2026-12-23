<?php
namespace Ottili\LD3\Connector\Admin;

use Ottili\LD3\Connector\Support\Diagnostics;

defined( 'ABSPATH' ) || exit;

/** Brings the two checks that break connections most often into Tools > Site Health. */
final class Site_Health {

	/** @var Diagnostics */
	private $diagnostics;

	public function __construct( Diagnostics $diagnostics ) {
		$this->diagnostics = $diagnostics;
	}

	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'tests' ) );
	}

	/** @param array $tests */
	public function tests( $tests ): array {
		foreach ( array( 'address', 'header' ) as $check ) {
			$tests['direct'][ 'ld3_connector_' . $check ] = array(
				'label' => 'LD3 Connector',
				'test'  => function () use ( $check ): array {
					$row = $this->diagnostics->$check();
					return array(
						'label'       => 'LD3: ' . $row['label'],
						'status'      => 'ok' === $row['state'] ? 'good' : 'recommended',
						'badge'       => array( 'label' => 'LD3', 'color' => 'blue' ),
						'description' => '<p>' . esc_html( $row['text'] ) . '</p>',
						'actions'     => '<a href="' . esc_url( Page::url() ) . '">' . esc_html__( 'Open LD3 Connector', 'ld3-connector' ) . '</a>',
						'test'        => 'ld3_connector_' . $check,
					);
				},
			);
		}
		return $tests;
	}
}
