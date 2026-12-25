<?php
/**
 * Just enough of WP-CLI for the plugin's commands: everything a command
 * prints is kept in WP_CLI::$out, table cells included, and error() stops
 * the command with an exception as WP-CLI stops the process.
 */

require_once __DIR__ . '/wp-cli-utils.php';

final class WP_CLI {
	public static array $out = array();
	public static function log( $message ) {
		self::$out[] = (string) $message;
	}
	public static function line( $message = '' ) {
		self::$out[] = (string) $message;
	}
	public static function success( $message ) {
		self::$out[] = 'Success: ' . $message;
	}
	public static function warning( $message ) {
		self::$out[] = 'Warning: ' . $message;
	}
	public static function error( $message ) {
		self::$out[] = 'Error: ' . $message;
		throw new RuntimeException( 'WP_CLI::error' );
	}
}

/** What a command of `wp vfd` printed. */
function cli_output( string $command, array $assoc = array() ): string {
	WP_CLI::$out = array();
	try {
		( new Vfd_Cli() )->$command( array(), $assoc );
	} catch ( RuntimeException $e ) {
		unset( $e ); // the error line is in the output
	}
	return implode( "\n", WP_CLI::$out );
}
