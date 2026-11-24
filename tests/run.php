<?php
/**
 * Testy logiki PhotoJob Organizer — bez WordPressa, bez bazy, bez PHPUnita.
 * Uruchomienie:  php tests/run.php
 * Kod wyjścia 1, gdy którykolwiek test padnie. Wydajność i zgodność wyników na żywym WordPressie:
 * tests/staging/perf-*.php (README → Testy).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' ); // Pozwala załadować klasy wtyczki poza WP.

$GLOBALS['pjo_pass'] = 0;
$GLOBALS['pjo_fail'] = 0;

function t_assert( string $label, mixed $got, mixed $expected ): void {
	if ( $got === $expected ) {
		++$GLOBALS['pjo_pass'];
		echo "  OK   $label\n";

		return;
	}
	++$GLOBALS['pjo_fail'];
	echo "  FAIL $label\n";
	echo '       oczekiwano: ' . var_export( $expected, true ) . "\n";
	echo '       dostano:    ' . var_export( $got, true ) . "\n";
}

foreach ( glob( __DIR__ . '/test-*.php' ) as $test_file ) {
	echo '== ' . basename( $test_file ) . " ==\n";
	require $test_file;
}

printf( "\n%d OK, %d FAIL\n", $GLOBALS['pjo_pass'], $GLOBALS['pjo_fail'] );
exit( $GLOBALS['pjo_fail'] > 0 ? 1 : 0 );
