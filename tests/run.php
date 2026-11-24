<?php
/**
 * Testy logiki FotoZlecenia — bez WordPressa, bez bazy, bez PHPUnita.
 * Uruchomienie:  php tests/run.php
 * Kod wyjścia 1, gdy którykolwiek test padnie. Wydajność i zgodność wyników na żywym WordPressie:
 * tests/staging/perf-*.php (README → Testy).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' ); // Pozwala załadować klasy wtyczki poza WP.

$GLOBALS['fotozlecenia_pass'] = 0;
$GLOBALS['fotozlecenia_fail'] = 0;

function t_assert( string $label, mixed $got, mixed $expected ): void {
	if ( $got === $expected ) {
		++$GLOBALS['fotozlecenia_pass'];
		echo "  OK   $label\n";

		return;
	}
	++$GLOBALS['fotozlecenia_fail'];
	echo "  FAIL $label\n";
	echo '       oczekiwano: ' . var_export( $expected, true ) . "\n";
	echo '       dostano:    ' . var_export( $got, true ) . "\n";
}

foreach ( glob( __DIR__ . '/test-*.php' ) as $test_file ) {
	echo '== ' . basename( $test_file ) . " ==\n";
	require $test_file;
}

printf( "\n%d OK, %d FAIL\n", $GLOBALS['fotozlecenia_pass'], $GLOBALS['fotozlecenia_fail'] );
exit( $GLOBALS['fotozlecenia_fail'] > 0 ? 1 : 0 );
