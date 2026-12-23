<?php
namespace Ottili\LD3\Connector\Support;

use Ottili\LD3\Connector\Auth\Site_Key;
use Ottili\LD3\Connector\Bridge\Registry;
use Ottili\LD3\Connector\Connect\Link;
use Ottili\LD3\Connector\Ld3\Client;

defined( 'ABSPATH' ) || exit;

/** Checks the things that make a connection fail in practice, and says what to do about each. */
final class Diagnostics {

	/** @var Settings */
	private $settings;
	/** @var Site_Key */
	private $keys;
	/** @var Link */
	private $link;
	/** @var Client */
	private $client;
	/** @var Registry */
	private $bridges;

	public function __construct( Settings $settings, Site_Key $keys, Link $link, Client $client, Registry $bridges ) {
		$this->settings = $settings;
		$this->keys     = $keys;
		$this->link     = $link;
		$this->client   = $client;
		$this->bridges  = $bridges;
	}

	/** The facts, without asking anybody. */
	public function facts(): array {
		return array(
			'wordpress_version' => get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
			'plugin_version'    => LD3_CONNECTOR_VERSION,
			'site_url'          => untrailingslashit( home_url() ),
			'rest_api_url'      => rest_url(),
			'https'             => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
			'pretty_permalinks' => '' !== (string) get_option( 'permalink_structure', '' ),
			'token_active'      => $this->keys->exists(),
			'linked'            => $this->link->exists(),
		);
	}

	/**
	 * @return array<int, array{id: string, label: string, state: string, text: string}> `state` is ok, warning or error.
	 */
	public function run(): array {
		return array_values( array_filter( array( $this->address(), $this->header(), $this->ld3(), $this->seo() ) ) );
	}

	/** Can LD3 reach this website at all? */
	public function address(): array {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$label = __( 'Address of this website', 'ld3-connector' );
		if ( Settings::is_local_host( $host ) ) {
			return $this->row( 'address', $label, 'error', __( 'This website only runs on your computer. LD3 cannot reach it there.', 'ld3-connector' ) );
		}
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			return $this->row( 'address', $label, 'error', __( 'LD3 only connects to websites with https. Please switch this website to https first.', 'ld3-connector' ) );
		}
		return $this->row( 'address', $label, 'ok', untrailingslashit( home_url() ) );
	}

	/** Some web servers drop the Authorization header before PHP sees it. Then every request from LD3 looks anonymous. */
	public function header(): array {
		$label    = __( 'Sign-in header', 'ld3-connector' );
		$probe    = wp_generate_password( 24, false, false );
		$response = wp_remote_get(
			rest_url( 'ld3/v1/probe' ),
			array(
				'timeout'   => 8,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'headers'   => array( 'Authorization' => 'Bearer ' . $probe ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $this->row( 'header', $label, 'warning', __( 'This website could not call itself, so this could not be checked. A firewall or security plugin may block the REST API.', 'ld3-connector' ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( hash( 'sha256', 'Bearer ' . $probe ) === ( $body['authorization'] ?? null ) ) {
			return $this->row( 'header', $label, 'ok', __( 'The web server passes the sign-in on.', 'ld3-connector' ) );
		}
		return $this->row( 'header', $label, 'error', __( 'The web server removes the "Authorization" header, so LD3 cannot sign in. Please ask your host to pass it on to PHP.', 'ld3-connector' ) );
	}

	public function ld3(): ?array {
		$label = __( 'LD3', 'ld3-connector' );
		if ( $this->link->exists() ) {
			$answer = $this->client->call( 'GET', '/status' );
			return is_wp_error( $answer )
				? $this->row( 'ld3', $label, 'error', $answer->get_error_message() )
				: $this->row( 'ld3', $label, 'ok', __( 'LD3 answers and accepts this website.', 'ld3-connector' ) );
		}
		$origin = $this->settings->origin();
		if ( '' === $origin ) {
			return null;
		}
		$offer = $this->client->discover( $origin );
		return is_wp_error( $offer )
			? $this->row( 'ld3', $label, 'warning', $offer->get_error_message() )
			: $this->row( 'ld3', $label, 'ok', __( 'LD3 can be reached and is ready to connect.', 'ld3-connector' ) );
	}

	/** LD3 refuses to publish an article whose SEO texts it cannot store. */
	public function seo(): ?array {
		$bridge = $this->bridges->get( 'seo' );
		if ( null === $bridge ) {
			return null;
		}
		$label = __( 'SEO plugin', 'ld3-connector' );
		if ( ! $this->bridges->is_enabled( 'seo' ) ) {
			return $this->row( 'seo', $label, 'warning', __( 'The SEO bridge is switched off. LD3 cannot fill in titles and descriptions.', 'ld3-connector' ) );
		}
		$state = $bridge->rest_capabilities();
		switch ( $state['code'] ) {
			case null:
				return $this->row( 'seo', $label, 'ok', $bridge->version() );
			case 'seo_plugin_conflict':
				return $this->row( 'seo', $label, 'error', __( 'More than one SEO plugin is active. Please keep only one.', 'ld3-connector' ) );
			case 'seo_plugin_not_found':
				return $this->row( 'seo', $label, 'warning', __( 'No supported SEO plugin is active. LD3 needs one to publish articles with SEO texts: Yoast SEO, Rank Math, All in One SEO, SEOPress or The SEO Framework.', 'ld3-connector' ) );
		}
		return $this->row( 'seo', $label, 'warning', __( 'The connected WordPress user may not change SEO data, or the SEO plugin is too old.', 'ld3-connector' ) );
	}

	private function row( string $id, string $label, string $state, string $text ): array {
		return array( 'id' => $id, 'label' => $label, 'state' => $state, 'text' => $text );
	}
}
