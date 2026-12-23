<?php
namespace Ottili\LD3\Connector\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * The key LD3 presents to this website. WordPress issues it, keeps only a hash of it, and binds it to the person who
 * connected the site: LD3 can never do more here than that person may.
 *
 * A key is `pending` until LD3 confirms that it has stored it. Only then does it replace the key in use, so a
 * connection attempt that fails halfway leaves the existing connection working.
 */
final class Site_Key {

	const OPTION      = 'ld3_connector_key';
	const PENDING     = 'ld3_connector_key_pending';
	const PENDING_TTL = 600;
	const LENGTH      = 48;

	/** Creates the key in use at once. For the manual way, where a person copies the key into LD3. */
	public function issue( int $user_id ): string {
		$plain = $this->generate();
		update_option( self::OPTION, $this->row( $plain, $user_id, 'manual' ), false );
		delete_option( self::PENDING );
		return $plain;
	}

	public function issue_pending( int $user_id, array $context ): string {
		$plain          = $this->generate();
		$row            = $this->row( $plain, $user_id, 'connect' );
		$row['context'] = $context;
		$row['expires'] = time() + self::PENDING_TTL;
		update_option( self::PENDING, $row, false );
		return $plain;
	}

	/** @return array|null The pending key's row while it is still valid. */
	public function pending(): ?array {
		$row = get_option( self::PENDING, null );
		return is_array( $row ) && (int) ( $row['expires'] ?? 0 ) >= time() ? $row : null;
	}

	/** Makes the pending key the key in use. */
	public function confirm_pending(): bool {
		$row = $this->pending();
		if ( null === $row ) {
			return false;
		}
		unset( $row['context'], $row['expires'] );
		update_option( self::OPTION, $row, false );
		delete_option( self::PENDING );
		return true;
	}

	public function revoke(): void {
		delete_option( self::OPTION );
		delete_option( self::PENDING );
	}

	public function exists(): bool {
		return null !== $this->current();
	}

	/** What may be shown about the key in use. */
	public function describe(): ?array {
		$row = $this->current();
		if ( null === $row ) {
			return null;
		}
		$user = get_userdata( (int) $row['user_id'] );
		return array(
			'source'       => (string) ( $row['source'] ?? 'connect' ),
			'created_at'   => (string) ( $row['created_at'] ?? '' ),
			'last_used_at' => (string) ( $row['last_used_at'] ?? '' ),
			'user'         => $user ? array( 'id' => (int) $user->ID, 'name' => (string) $user->display_name ) : null,
		);
	}

	/**
	 * Which key is this, and whose?
	 *
	 * @return array{state: string, user_id: int}|null
	 */
	public function match( string $presented ): ?array {
		$plain = self::normalize( $presented );
		if ( '' === $plain ) {
			return null;
		}
		$row = $this->current();
		if ( null !== $row && $this->fits( $plain, $row ) ) {
			$this->touch( $plain, $row );
			return array( 'state' => 'active', 'user_id' => (int) $row['user_id'] );
		}
		$pending = $this->pending();
		if ( null !== $pending && $this->fits( $plain, $pending ) ) {
			return array( 'state' => 'pending', 'user_id' => (int) $pending['user_id'] );
		}
		return null;
	}

	/** LD3 stores the key as `ld3:<key>` and may send it either way. */
	public static function normalize( string $presented ): string {
		$plain = trim( $presented );
		if ( 0 === stripos( $plain, 'ld3:' ) ) {
			$plain = substr( $plain, 4 );
		}
		return preg_match( '/^[A-Za-z0-9]{32,128}$/', $plain ) ? $plain : '';
	}

	private function current(): ?array {
		$row = get_option( self::OPTION, null );
		return is_array( $row ) && ! empty( $row['hash'] ) && ! empty( $row['user_id'] ) ? $row : null;
	}

	private function generate(): string {
		return wp_generate_password( self::LENGTH, false, false );
	}

	private function row( string $plain, int $user_id, string $source ): array {
		// The key is 48 random characters, so a fast hash is enough and a flood of requests costs nothing.
		return array(
			'algo'       => 'sha256',
			'hash'       => hash( 'sha256', $plain ),
			'user_id'    => $user_id,
			'source'     => $source,
			'created_at' => gmdate( 'c' ),
		);
	}

	private function fits( string $plain, array $row ): bool {
		if ( 'wp' === ( $row['algo'] ?? '' ) ) {
			return wp_check_password( $plain, (string) $row['hash'], (int) $row['user_id'] );
		}
		return hash_equals( (string) $row['hash'], hash( 'sha256', $plain ) );
	}

	/** Notes the last use, at most every five minutes, and moves a 0.2.0 hash to the current form. */
	private function touch( string $plain, array $row ): void {
		$last = strtotime( (string) ( $row['last_used_at'] ?? '' ) );
		if ( 'wp' !== ( $row['algo'] ?? '' ) && $last && $last > time() - 300 ) {
			return;
		}
		$row['algo']         = 'sha256';
		$row['hash']         = hash( 'sha256', $plain );
		$row['last_used_at'] = gmdate( 'c' );
		update_option( self::OPTION, $row, false );
	}
}
