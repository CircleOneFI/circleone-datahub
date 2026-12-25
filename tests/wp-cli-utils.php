<?php
/**
 * WP_CLI\Utils\format_items() of the WP-CLI stub (tests/wp-cli.php): the
 * header and every row, table cells as they would be printed.
 */

namespace WP_CLI\Utils;

function format_items( $format, $items, $fields ) {
	\WP_CLI::$out[] = implode( ' | ', $fields );
	foreach ( $items as $item ) {
		\WP_CLI::$out[] = implode( ' | ', array_map( static fn( $f ) => (string) ( ( (array) $item )[ $f ] ?? '' ), $fields ) );
	}
}
