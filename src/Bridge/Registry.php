<?php
namespace Ottili\LD3\Connector\Bridge;

use Ottili\LD3\Connector\Support\Settings;

defined( 'ABSPATH' ) || exit;

/** All bridges of this website, and the one door through which their actions are called. */
final class Registry {

	/** @var Settings */
	private $settings;
	/** @var array<string, Bridge> */
	private $bridges = array();

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/** Adds a bridge. The first one with an id keeps it, so no plugin can replace a built-in bridge. */
	public function add( Bridge $bridge ): bool {
		$id = $bridge->id();
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{1,49}$/', $id ) || isset( $this->bridges[ $id ] ) ) {
			_doing_it_wrong( __METHOD__, esc_html( sprintf( 'The LD3 bridge id "%s" is invalid or already taken.', $id ) ), '1.0.0' );
			return false;
		}
		$this->bridges[ $id ] = $bridge;
		return true;
	}

	/** @return Bridge[] */
	public function all(): array {
		return array_values( $this->bridges );
	}

	public function get( string $id ): ?Bridge {
		return $this->bridges[ $id ] ?? null;
	}

	public function is_enabled( string $id ): bool {
		return isset( $this->bridges[ $id ] ) && ! in_array( $id, $this->settings->bridges_off(), true );
	}

	/** @return array<int, array<string, mixed>> */
	public function describe(): array {
		$out = array();
		foreach ( $this->bridges as $id => $bridge ) {
			$active  = $bridge->is_active();
			$enabled = $this->is_enabled( $id );
			$actions = array();
			foreach ( $active && $enabled ? $bridge->actions() : array() as $name => $action ) {
				$actions[] = array(
					'name'   => (string) $name,
					'label'  => (string) $action['label'],
					'writes' => ! empty( $action['writes'] ),
					'args'   => (object) ( $action['args'] ?? array() ),
				);
			}
			$out[] = array(
				'id'          => $id,
				'label'       => $bridge->label(),
				'kind'        => $bridge->kind(),
				'description' => $bridge->description(),
				'active'      => $active,
				'enabled'     => $enabled,
				'version'     => $active ? $bridge->version() : '',
				'problem'     => $active ? $bridge->problem() : '',
				'actions'     => $actions,
			);
		}
		return $out;
	}

	/** @return array|\WP_Error */
	public function call( string $id, string $name, array $given ) {
		$bridge = $this->get( $id );
		if ( null === $bridge || ! $this->is_enabled( $id ) || ! $bridge->is_active() ) {
			return new \WP_Error( 'ld3_bridge_unavailable', __( 'This bridge is not available on this website.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		$action = $bridge->actions()[ $name ] ?? null;
		if ( ! is_array( $action ) || ! is_callable( $action['callback'] ?? null ) ) {
			return new \WP_Error( 'ld3_bridge_action_unknown', __( 'This bridge does not have this action.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		$args = self::check( $action['args'] ?? array(), $given );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		// An action without a permission check is a mistake in the bridge, not an open door.
		if ( ! is_callable( $action['permission'] ?? null ) || true !== call_user_func( $action['permission'], $args ) ) {
			return new \WP_Error( 'ld3_bridge_forbidden', __( 'The connected WordPress user may not do this.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		try {
			$result = call_user_func( $action['callback'], $args );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'ld3_bridge_failed', __( 'The plugin behind this bridge reported an error.', 'ld3-connector' ), array( 'status' => 502 ) );
		}
		return is_array( $result ) || is_wp_error( $result ) ? $result : array( 'result' => $result );
	}

	/** @return array|\WP_Error The arguments, checked and cleaned against their schema. */
	private static function check( array $schema, array $given ) {
		$unknown = array_diff( array_keys( $given ), array_keys( $schema ) );
		if ( ! empty( $unknown ) ) {
			return new \WP_Error( 'ld3_bridge_args_unknown', __( 'Unknown arguments.', 'ld3-connector' ), array( 'status' => 400, 'arguments' => array_values( $unknown ) ) );
		}
		$out = array();
		foreach ( $schema as $name => $rule ) {
			if ( ! array_key_exists( $name, $given ) ) {
				if ( ! empty( $rule['required'] ) ) {
					return new \WP_Error( 'ld3_bridge_args_missing', __( 'A required argument is missing.', 'ld3-connector' ), array( 'status' => 400, 'argument' => $name ) );
				}
				if ( array_key_exists( 'default', $rule ) ) {
					$out[ $name ] = $rule['default'];
				}
				continue;
			}
			$plain = array_diff_key( $rule, array( 'required' => true ) );
			$valid = rest_validate_value_from_schema( $given[ $name ], $plain, $name );
			if ( is_wp_error( $valid ) ) {
				$valid->add_data( array( 'status' => 400 ) );
				return $valid;
			}
			$out[ $name ] = rest_sanitize_value_from_schema( $given[ $name ], $plain, $name );
		}
		return $out;
	}
}
