<?php
namespace Ottili\LD3\Connector;

defined( 'ABSPATH' ) || exit;

/** Maps `Ottili\LD3\Connector\Foo\Bar` to `src/Foo/Bar.php`. The plugin has no third-party PHP dependencies. */
final class Autoloader {

	public static function register( string $dir ): void {
		spl_autoload_register(
			static function ( string $name ) use ( $dir ): void {
				$prefix = __NAMESPACE__ . '\\';
				if ( 0 !== strpos( $name, $prefix ) ) {
					return;
				}
				$file = $dir . '/' . str_replace( '\\', '/', substr( $name, strlen( $prefix ) ) ) . '.php';
				if ( is_file( $file ) ) {
					require_once $file;
				}
			}
		);
	}
}
