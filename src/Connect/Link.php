<?php
namespace Ottili\LD3\Connector\Connect;

use Ottili\LD3\Connector\Support\Vault;

defined( 'ABSPATH' ) || exit;

/** What this website knows about its connection in LD3, and the token it presents there. */
final class Link {

	const OPTION = 'ld3_connector_link';

	/** `ld3:<company>.<connection>.<nonce>.<signature>`, as LD3 mints it. */
	const TOKEN_SHAPE = '/^ld3:([A-Za-z0-9_-]{1,80})\.([A-Za-z0-9_-]{1,80})\.([0-9a-f]{16,64})\.([0-9a-f]{64})$/';

	public function save( string $token, array $about ): bool {
		if ( ! preg_match( self::TOKEN_SHAPE, $token, $parts ) ) {
			return false;
		}
		update_option(
			self::OPTION,
			array(
				'token'         => Vault::seal( $token ),
				'company_id'    => $parts[1],
				'connection_id' => $parts[2],
				'origin'        => (string) ( $about['origin'] ?? '' ),
				'company_name'  => sanitize_text_field( (string) ( $about['company_name'] ?? '' ) ),
				'person_name'   => sanitize_text_field( (string) ( $about['person_name'] ?? '' ) ),
				'linked_at'     => gmdate( 'c' ),
			),
			false
		);
		return true;
	}

	public function exists(): bool {
		return null !== $this->row();
	}

	public function clear(): void {
		delete_option( self::OPTION );
	}

	/** The token for a request to LD3, or null when it cannot be read any more (the salts were changed). */
	public function token(): ?string {
		$row = $this->row();
		return null === $row ? null : Vault::open( (string) $row['token'] );
	}

	public function origin(): string {
		$row = $this->row();
		return null === $row ? '' : (string) $row['origin'];
	}

	/** What may be shown about the link. Never the token. */
	public function describe(): ?array {
		$row = $this->row();
		if ( null === $row ) {
			return null;
		}
		return array(
			'connection_id' => (string) $row['connection_id'],
			'company_name'  => (string) $row['company_name'],
			'person_name'   => (string) $row['person_name'],
			'origin'        => (string) $row['origin'],
			'linked_at'     => (string) $row['linked_at'],
			'readable'      => null !== $this->token(),
		);
	}

	private function row(): ?array {
		$row = get_option( self::OPTION, null );
		return is_array( $row ) && ! empty( $row['token'] ) && ! empty( $row['connection_id'] ) ? $row : null;
	}
}
