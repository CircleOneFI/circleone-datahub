<?php
declare(strict_types=1);

error_reporting( E_ALL );
set_error_handler(
	static function ( int $severity, string $message, string $file, int $line ): bool {
		throw new ErrorException( $message, 0, $severity, $file, $line ); // deprecations and notices fail the test
	}
);

require __DIR__ . '/bootstrap.php';

foreach ( glob( __DIR__ . '/test-*.php' ) as $file ) {
	echo basename( $file ) . "\n";
	require $file;
}

$r = $GLOBALS['vfd_tests'];
echo "\n{$r['passed']} passed, {$r['failed']} failed\n";
exit( $r['failed'] > 0 ? 1 : 0 );
