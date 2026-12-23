<?php
/**
 * Builds the translation files without gettext:  php tools/translations.php [--check]
 *
 * Reads every translatable text from the source, writes languages/ld3-connector.pot, and compiles each
 * languages/ld3-connector-<locale>.po to the .mo file WordPress loads. With --check it changes nothing and fails when a
 * text has no translation, a translation has no text any more, or a placeholder differs.
 */

$root  = dirname( __DIR__ );
$check = in_array( '--check', $argv, true );
$found = array();

$files = array( $root . '/ld3-wordpress.php' );
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$files[] = (string) $file;
}
sort( $files );
foreach ( $files as $file ) {
	$tokens = array_values(
		array_filter(
			token_get_all( file_get_contents( $file ) ),
			static function ( $token ) {
				return ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
			}
		)
	);
	foreach ( $tokens as $i => $token ) {
		if ( ! is_array( $token ) || T_STRING !== $token[0] || ! in_array( $token[1], array( '__', '_n', 'esc_html__', 'esc_attr__', 'esc_html_e' ), true ) || '(' !== ( $tokens[ $i + 1 ] ?? '' ) ) {
			continue;
		}
		$text = static function ( $at ) use ( $tokens, $file, $token ): string {
			if ( ! is_array( $tokens[ $at ] ?? null ) || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $at ][0] ) {
				fwrite( STDERR, "Not a plain text: $file:{$token[2]}\n" );
				exit( 1 );
			}
			$raw = $tokens[ $at ][1];
			return "'" === $raw[0] ? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), substr( $raw, 1, -1 ) ) : stripcslashes( substr( $raw, 1, -1 ) );
		};
		$one = $text( $i + 2 );
		$key = '_n' === $token[1] ? $one . "\0" . $text( $i + 4 ) : $one;

		$found[ $key ][] = str_replace( $root . '/', '', $file );
	}
}

$quote = static function ( string $text ): string {
	return '"' . addcslashes( $text, "\"\\\n\t" ) . '"';
};
$entry = static function ( string $key, array $refs ) use ( $quote ): string {
	$parts = explode( "\0", $key );
	$out   = '#: ' . implode( ' ', array_unique( $refs ) ) . "\nmsgid " . $quote( $parts[0] ) . "\n";
	return $out . ( isset( $parts[1] ) ? 'msgid_plural ' . $quote( $parts[1] ) . "\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n" : "msgstr \"\"\n" );
};
$pot   = "# LD3 Connector\nmsgid \"\"\nmsgstr \"\"\n\"Project-Id-Version: LD3 Connector\\n\"\n\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Content-Transfer-Encoding: 8bit\\n\"\n\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n";
foreach ( $found as $key => $refs ) {
	$pot .= "\n" . $entry( (string) $key, $refs );
}

/** @return array<string, string> key => translation, plural forms joined by NUL */
$read_po = static function ( string $file ): array {
	$out = array();
	foreach ( preg_split( '/\n\s*\n/', file_get_contents( $file ) ) as $block ) {
		$fields = array();
		$field  = '';
		foreach ( explode( "\n", $block ) as $line ) {
			if ( preg_match( '/^(msgid_plural|msgid|msgstr\[\d\]|msgstr)\s+(".*")$/', $line, $m ) ) {
				$field            = $m[1];
				$fields[ $field ] = stripcslashes( substr( $m[2], 1, -1 ) );
			} elseif ( '' !== $field && preg_match( '/^(".*")$/', $line, $m ) ) {
				$fields[ $field ] .= stripcslashes( substr( $m[1], 1, -1 ) );
			}
		}
		if ( isset( $fields['msgid'] ) ) {
			$key         = $fields['msgid'] . ( isset( $fields['msgid_plural'] ) ? "\0" . $fields['msgid_plural'] : '' );
			$out[ $key ] = isset( $fields['msgid_plural'] ) ? $fields['msgstr[0]'] . "\0" . $fields['msgstr[1]'] : $fields['msgstr'];
		}
	}
	return $out;
};

$problems = array();
$pot_file = $root . '/languages/ld3-connector.pot';
if ( $check && ( ! is_readable( $pot_file ) || file_get_contents( $pot_file ) !== $pot ) ) {
	$problems[] = 'languages/ld3-connector.pot is out of date: run php tools/translations.php';
} elseif ( ! $check ) {
	file_put_contents( $pot_file, $pot );
}
$placeholders = static function ( string $text ): array {
	preg_match_all( '/%(?:\d+\$)?[sd]|\{\w+\}/', $text, $m );
	sort( $m[0] );
	return array_unique( $m[0] );
};
foreach ( glob( $root . '/languages/ld3-connector-*.po' ) as $po ) {
	$texts = $read_po( $po );
	foreach ( $found as $key => $refs ) {
		$key = (string) $key;
		if ( '' === str_replace( "\0", '', $texts[ $key ] ?? '' ) ) {
			$problems[] = basename( $po ) . ' misses: ' . str_replace( "\0", ' | ', $key );
		} elseif ( $placeholders( $key ) !== $placeholders( $texts[ $key ] ) ) {
			$problems[] = basename( $po ) . ' has other placeholders in: ' . $key;
		}
	}
	foreach ( array_diff( array_map( 'strval', array_keys( $texts ) ), array_map( 'strval', array_keys( $found ) ), array( '' ) ) as $gone ) {
		$problems[] = basename( $po ) . ' translates a text that no longer exists: ' . str_replace( "\0", ' | ', $gone );
	}
	// The .mo format: a header, two tables of (length, offset), then the texts, sorted by original.
	ksort( $texts, SORT_STRING );
	$count   = count( $texts );
	$offset  = 28 + 16 * $count;
	$tables  = array( '', '' );
	$strings = '';
	foreach ( array( array_map( 'strval', array_keys( $texts ) ), array_values( $texts ) ) as $side => $list ) {
		foreach ( $list as $text ) {
			$tables[ $side ] .= pack( 'VV', strlen( $text ), $offset + strlen( $strings ) );
			$strings         .= $text . "\0";
		}
	}
	$mo      = pack( 'V7', 0x950412de, 0, $count, 28, 28 + 8 * $count, 0, 28 + 16 * $count ) . $tables[0] . $tables[1] . $strings;
	$mo_file = substr( $po, 0, -2 ) . 'mo';
	if ( $check && ( ! is_readable( $mo_file ) || file_get_contents( $mo_file ) !== $mo ) ) {
		$problems[] = basename( $mo_file ) . ' is out of date: run php tools/translations.php';
	} elseif ( ! $check ) {
		file_put_contents( $mo_file, $mo );
	}
}
foreach ( $problems as $problem ) {
	echo $problem, "\n";
}
echo count( $found ), ' texts, ', count( $problems ), " problems\n";
exit( array() === $problems ? 0 : 1 );
