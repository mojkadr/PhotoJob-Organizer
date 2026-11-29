<?php
/**
 * Staging `foto.` — stare zamówienia (2.6.0, E2E: tests/e2e/archiwum.e2e.js). Dane zmyślone, źródło `test-e2e.invalid`.
 *   wp eval-file ~/archiwum-staging.php prepare  → w `<katalog domeny>/fotozlecenia-paczki/`: paczka 20990101-000001
 *        (3 zamówienia: A zrealizowane 95 zł, B wstrzymane 40 zł, C zrealizowane 30 zł z FV) i paczka 20990101-000000
 *        z celowo złą sumą kontrolną
 *   wp eval-file ~/archiwum-staging.php wersja2  → ta sama paczka po „zmianie w starym sklepie”: A ma kwotę 120 zł
 *   wp eval-file ~/archiwum-staging.php stan     → wiersze archiwum (numer, kwota, status ze sklepu, status lokalny)
 *        i wiersze raportu księgowego z tego źródła (z generatora, który składa plik raportu)
 *   wp eval-file ~/archiwum-staging.php cleanup  → wiersze archiwum źródła testowego i obie paczki
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage  = (string) ( $args[0] ?? '' );
$folder = FotoZlecenia_Archiwum_Paczki::folder();
$dobra  = $folder . '/20990101-000001';
$zla    = $folder . '/20990101-000000';
$rekord = static function ( int $id, string $status, string $kwota, string $kiedy, string $nazwisko, bool $fv ): array {
	return array(
		'id'          => $id,
		'order'       => array( 'id' => $id, 'status' => $status, 'currency' => 'PLN', 'tax_amount' => '0', 'total_amount' => $kwota, 'billing_email' => strtolower( $nazwisko ) . '@example.invalid', 'date_created_gmt' => $kiedy, 'payment_method' => 'bacs', 'payment_method_title' => 'Przelew', 'customer_note' => $fv ? 'Proszę o fakturę' : '' ),
		'addresses'   => array( array( 'address_type' => 'billing', 'first_name' => 'Rodzic', 'last_name' => $nazwisko, 'email' => '', 'phone' => '500000000' ) ),
		'operational' => array( 'date_paid_gmt' => 'wc-completed' === $status ? $kiedy : null ),
		'items'       => array( array( 'name' => 'IMG_0001_' . $nazwisko, 'type' => 'line_item', 'meta' => array( array( '_qty', '1' ), array( '_line_total', $kwota ), array( '_line_tax', '0' ), array( 'Wydruk odbitki', '15x23' ), array( '_ada_access_password', 'TAJNE-HASLO' ) ) ) ),
		'pjo'         => array( array( 'print_batch' => null, 'wants_invoice' => $fv ? '1' : '0' ) ),
	);
};
$paczka = static function ( string $dir, array $zamowienia, bool $zla_suma ): void {
	wp_mkdir_p( $dir );
	chmod( dirname( $dir ), 0700 );
	file_put_contents( $dir . '/zamowienia.json', wp_json_encode( array( 'zamowienia' => $zamowienia ) ) );
	file_put_contents( $dir . '/manifest.json', wp_json_encode( array( 'source' => array( 'site' => 'https://test-e2e.invalid' ), 'numbers' => array( 'orders' => count( $zamowienia ) ) ) ) );
	$suma = $zla_suma ? str_repeat( '0', 64 ) : hash_file( 'sha256', $dir . '/zamowienia.json' );
	file_put_contents( $dir . '/SUMY.sha256', $suma . "  zamowienia.json\n" );
};
$zestaw = static fn ( string $kwota_a ): array => array(
	$rekord( 990001, 'wc-completed', $kwota_a, '2026-11-20 09:00:00', 'TestowaA', false ),
	$rekord( 990002, 'wc-on-hold', '40.00', '2026-11-21 10:00:00', 'TestowaB', false ),
	$rekord( 990003, 'wc-completed', '30.00', '2026-11-22 11:00:00', 'TestowaC', true ),
);

if ( 'prepare' === $stage ) {
	$paczka( $dobra, $zestaw( '95.00' ), false );
	$paczka( $zla, $zestaw( '95.00' ), true );
	echo 'paczki: ' . implode( ', ', array_keys( FotoZlecenia_Archiwum_Paczki::lista() ) ) . PHP_EOL;
} elseif ( 'wersja2' === $stage ) {
	$paczka( $dobra, $zestaw( '120.00' ), false );
	echo 'paczka 20990101-000001: A = 120 zł' . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT numer, kwota, status, status_lokalny, pozycje FROM ' . FotoZlecenia_Archiwum_Baza::tabela() . ' WHERE zrodlo = %s ORDER BY numer', 'test-e2e.invalid' ), ARRAY_A ) as $r ) {
		echo $r['numer'] . ' | ' . $r['kwota'] . ' gr | ' . $r['status'] . ' | lokalny: ' . ( $r['status_lokalny'] ?? '-' ) . ' | hasło w pozycjach: ' . ( false !== strpos( (string) $r['pozycje'], 'TAJNE' ) ? 'TAK' : 'nie' ) . PHP_EOL;
	}
	$raport = FotoZlecenia_Accounting_Table_Generator::get_instance()->get_orders( '2026-11-01', '2026-11-30' );
	foreach ( $raport as $w ) {
		if ( false !== strpos( (string) $w['payment_method'], 'test-e2e.invalid' ) ) {
			echo 'raport: ' . $w['order_number'] . ' | ' . $w['status'] . ' | ' . $w['revenue_net'] . ' | ' . $w['payment_method'] . PHP_EOL;
		}
	}
} elseif ( 'cleanup' === $stage ) {
	$n = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . FotoZlecenia_Archiwum_Baza::tabela() . ' WHERE zrodlo = %s', 'test-e2e.invalid' ) );
	foreach ( array( $dobra, $zla ) as $dir ) {
		array_map( 'unlink', (array) glob( $dir . '/*' ) );
		@rmdir( $dir );
	}
	echo 'usunięte wiersze: ' . $n . ', paczki testowe: ' . ( is_dir( $dobra ) || is_dir( $zla ) ? 'ZOSTAŁY' : 'usunięte' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | wersja2 | stan | cleanup' . PHP_EOL;
}
