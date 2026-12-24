<?php

/**
 * Line based log file for sync, image and translation events.
 *
 * Destination, in order of preference:
 *   1. VFD_LOG_FILE constant (wp-config.php), empty string disables the file
 *   2. /data/log/vfd-sync.log when that directory is writable (Seravo keeps
 *      all site logs there and rotates them)
 *   3. PHP error_log() as a last resort
 *
 * The admin page and `wp vfd status` show the short in-database log of the
 * last run; the file is the complete history.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Vfd_Logger {

	public const SERAVO_LOG_DIR = '/data/log';

	private static ?string $resolved = null;

	/** Path of the log file, or '' when only error_log() is used. */
	public static function file(): string {
		if ( self::$resolved !== null ) {
			return self::$resolved;
		}
		if ( defined( 'VFD_LOG_FILE' ) ) {
			self::$resolved = (string) VFD_LOG_FILE;
		} elseif ( is_dir( self::SERAVO_LOG_DIR ) && is_writable( self::SERAVO_LOG_DIR ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- WP_Filesystem may need credentials; the log must never prompt
			self::$resolved = self::SERAVO_LOG_DIR . '/vfd-sync.log';
		} else {
			self::$resolved = '';
		}
		/** Change the log file path. Return '' to log through error_log() only. */
		self::$resolved = (string) apply_filters( 'vfd_log_file', self::$resolved );
		return self::$resolved;
	}

	public static function destination_label(): string {
		$file = self::file();
		return $file !== '' ? $file : 'PHP error_log (' . ( ini_get( 'error_log' ) ?: 'server default' ) . ')';
	}

	/** Append one line. Context values are appended as key=value pairs. */
	public static function log( string $message, array $context = array() ): void {
		$line = gmdate( 'Y-m-d\TH:i:s\Z' ) . ' ' . $message;
		foreach ( $context as $key => $value ) {
			$line .= ' ' . $key . '=' . ( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
		}
		$line = self::clean( $line );

		$file = self::file();
		if ( $file !== '' ) {
			$dir = dirname( $file );
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			// Silence permission errors; fall through to error_log below if the write fails.
			if ( @file_put_contents( $file, $line . "\n", FILE_APPEND | LOCK_EX ) !== false ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an atomic append (LOCK_EX), which WP_Filesystem lacks; a failed write falls back to error_log()
				return;
			}
		}
		error_log( '[circleone-datahub] ' . $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * One line of text without control characters. DataHub values reach the
	 * log (image addresses, error texts), and `wp vfd log` and `wp vfd status`
	 * print it in a terminal, where an escape sequence could rewrite the
	 * screen or hide lines.
	 */
	public static function clean( string $text ): string {
		return preg_replace( '/[\x00-\x1F\x7F\x{80}-\x{9F}]/u', ' ', $text ) ?? (string) preg_replace( '/[\x00-\x1F\x7F]/', ' ', $text );
	}

	/**
	 * Last N lines of the log file, oldest first. Empty when there is no file.
	 * Lines are cleaned again, for lines written before clean() existed.
	 *
	 * @return string[]
	 */
	public static function tail( int $lines = 100 ): array {
		$file = self::file();
		if ( $file === '' || ! is_readable( $file ) ) {
			return array();
		}
		$size = filesize( $file );
		if ( $size === false || $size === 0 ) {
			return array();
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- reads only the end of a possibly large log, which WP_Filesystem cannot do
		$handle = fopen( $file, 'rb' );
		if ( ! $handle ) {
			return array();
		}
		$data = '';
		$pos  = $size;
		while ( $pos > 0 && substr_count( $data, "\n" ) <= $lines ) {
			$read = min( 8192, $pos );
			$pos -= $read;
			fseek( $handle, $pos );
			$data = fread( $handle, $read ) . $data;
		}
		fclose( $handle );
		// phpcs:enable
		return array_map( array( self::class, 'clean' ), array_slice( explode( "\n", rtrim( $data, "\n" ) ), -$lines ) );
	}
}
