<?php
namespace Ottili\LD3\Connector\Bridge;

defined( 'ABSPATH' ) || exit;

/**
 * A bridge lets LD3 use another WordPress plugin through that plugin's own functions.
 *
 * Most bridges only describe actions; the registry checks the arguments and the permission before it calls them. See
 * docs/bridges.md for how a third-party plugin adds its own.
 */
abstract class Bridge {

	/** Lowercase letters, digits and dashes; stays the same for ever. */
	abstract public function id(): string;

	abstract public function label(): string;

	/** What it is about, e.g. `seo`, `events`, `builder`, `commerce`. */
	abstract public function kind(): string;

	/** Is the plugin behind this bridge active on this website? */
	abstract public function is_active(): bool;

	public function description(): string {
		return '';
	}

	/** Why the bridge cannot do its work although the other plugin is active, in a sentence for the administrator. */
	public function problem(): string {
		return '';
	}

	/** The version of the plugin behind the bridge, if known. */
	public function version(): string {
		return '';
	}

	/**
	 * The actions LD3 may call.
	 *
	 * @return array<string, array{label: string, writes?: bool, args?: array, permission: callable, callback: callable}>
	 *   `args` is a JSON schema `properties` list with `required` flags, as for `register_rest_route()`. `permission`
	 *   and `callback` receive the checked arguments; the callback returns an array or a `WP_Error`.
	 */
	public function actions(): array {
		return array();
	}

	/** For bridges with routes of their own. */
	public function register_routes(): void {}
}
