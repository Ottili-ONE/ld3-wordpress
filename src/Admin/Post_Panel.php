<?php
namespace Ottili\LD3\Connector\Admin;

use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Support\Delivery_Meta;

defined( 'ABSPATH' ) || exit;

/** Shows where a post came from: a label in the list of posts and a box in the editor. */
final class Post_Panel {

	/** @var Delivery_Meta */
	private $delivery;
	/** @var Link */
	private $link;

	public function __construct( Delivery_Meta $delivery, Link $link ) {
		$this->delivery = $delivery;
		$this->link     = $link;
	}

	public function register(): void {
		add_filter( 'display_post_states', array( $this, 'label' ), 10, 2 );
		add_action( 'add_meta_boxes', array( $this, 'box' ), 10, 2 );
	}

	/**
	 * @param string[] $states
	 * @param \WP_Post $post
	 */
	public function label( $states, $post ): array {
		$states = (array) $states;
		if ( $this->delivery->is_from_ld3( $post->ID ) ) {
			$states['ld3'] = 'LD3';
		}
		return $states;
	}

	/** @param \WP_Post|mixed $post */
	public function box( string $type, $post ): void {
		if ( $post instanceof \WP_Post && $this->delivery->is_from_ld3( $post->ID ) ) {
			add_meta_box( 'ld3-connector', 'LD3', array( $this, 'render' ), $type, 'side', 'default' );
		}
	}

	public function render(): void {
		echo '<p>' . esc_html__( 'This post was delivered by LD3. If LD3 sends a correction, it replaces the text here. Please change the text in LD3 if you want to keep your changes.', 'ld3-connector' ) . '</p>';
		if ( '' !== $this->link->origin() ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( $this->link->origin() . '/articles' ) . '">' . esc_html__( 'Open LD3', 'ld3-connector' ) . '</a></p>';
		}
	}
}
