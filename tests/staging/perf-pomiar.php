<?php
/**
 * Staging `foto.` — pomiar ekranów FotoZleceń w procesie WordPressa (bez sieci):  wp eval-file ~/perf-pomiar.php
 * Każdy pomiar 5×, wynik = mediana czasu i liczby zapytań do bazy. Przed każdym przebiegiem pusta pamięć podręczna
 * obiektów (jak na początku zwykłego żądania na hostingu bez trwałego cache). „Zimne” = bez transientu dubli.
 * Mierzone: lista zamówień (bieżący miesiąc / 2 lata / 200 na stronę / szukanie), wykrywanie dubli, raport
 * księgowy za 12 miesięcy, rozwinięcie wiersza (AJAX pozycji). Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
// Ekrany FotoZleceń ładują się tylko w kokpicie (is_admin()); w CLI dołączamy je ręcznie.
foreach ( array( 'class-admin-menu', 'class-accounting-report-page', 'class-pjo-settings', 'class-pjo-orders-dashboard' ) as $plik ) {
	require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/' . $plik . '.php';
}
require_once ABSPATH . 'wp-admin/includes/template.php';
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
$teraz = (int) current_time( 'timestamp' );
$N     = 5;

$mierz = static function ( string $nazwa, callable $fn, ?callable $przed = null ) use ( $wpdb, $N ): void {
	$czasy = array();
	$zap   = array();
	$out   = '';
	for ( $i = 0; $i < $N; $i++ ) {
		wp_cache_flush();
		if ( null !== $przed ) {
			$przed();
		}
		$q0 = $wpdb->num_queries;
		$t0 = hrtime( true );
		ob_start();
		try {
			$fn();
		} catch ( \Throwable $e ) {
			if ( 'koniec-ajax' !== $e->getMessage() ) {
				ob_end_clean();
				echo $nazwa . ': BŁĄD ' . $e->getMessage() . PHP_EOL;
				return;
			}
		}
		$out     = (string) ob_get_clean();
		$czasy[] = ( hrtime( true ) - $t0 ) / 1e6;
		$zap[]   = $wpdb->num_queries - $q0;
	}
	sort( $czasy );
	sort( $zap );
	// Suma kontrolna wyniku: ta sama przed i po zmianie = ekran pokazuje to samo (wynik ma być szybszy, nie inny).
	printf( "%-52s %7.0f ms %6d zapytań  %7d B  md5 %s  (min %.0f, max %.0f)\n", $nazwa, $czasy[ intdiv( $N, 2 ) ], $zap[ intdiv( $N, 2 ) ], strlen( $out ), substr( md5( $out ), 0, 10 ), $czasy[0], $czasy[ $N - 1 ] );
};

$lista = static function ( array $get ): callable {
	return static function () use ( $get ): void {
		$_GET = $get + array( 'page' => 'fotozlecenia-orders' );
		FotoZlecenia_Orders_Dashboard::get_instance()->render_page();
	};
};
$bez_dubli = static function (): void {
	delete_transient( 'fotozlecenia_dup_clusters' );
};
$dwa_lata = gmdate( 'Y-m-d', $teraz - 730 * DAY_IN_SECONDS );
$dzis     = gmdate( 'Y-m-d', $teraz );

echo 'FotoZlecenia ' . FOTOZLECENIA_VERSION . ' | zamówień w bazie: ' . count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'status' => array_keys( wc_get_order_statuses() ) ) ) ) . ' | PHP ' . PHP_VERSION . PHP_EOL;
$mierz( 'Lista: bieżący miesiąc, zimne (bez transientu dubli)', $lista( array() ), $bez_dubli );
$mierz( 'Lista: bieżący miesiąc, z transientem dubli', $lista( array() ) );
$mierz( 'Lista: 2 lata, 30/stronę, zimne', $lista( array( 'date_from' => $dwa_lata, 'date_to' => $dzis ) ), $bez_dubli );
$mierz( 'Lista: 2 lata, strona 20 z 30/stronę, zimne', $lista( array( 'date_from' => $dwa_lata, 'date_to' => $dzis, 'paged' => '20' ) ), $bez_dubli );
$mierz( 'Lista: 2 lata, 200/stronę, zimne', $lista( array( 'date_from' => $dwa_lata, 'date_to' => $dzis, 'per_page' => '200' ) ), $bez_dubli );
$mierz( 'Lista: 2 lata, szukaj „Nowak”, zimne', $lista( array( 'date_from' => $dwa_lata, 'date_to' => $dzis, 'search' => 'Nowak' ) ), $bez_dubli );
$mierz( 'Duble: wykrywanie od zera', static function (): void {
	echo serialize( FotoZlecenia_Duplicates::get_clusters( true ) );
} );
$mierz( 'Raport księgowy: 12 miesięcy', static function () use ( $teraz ): void {
	echo serialize( FotoZlecenia_Accounting_Table_Generator::get_instance()->generate_table_data( gmdate( 'Y-m-d', $teraz - 365 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $teraz ) ) );
} );
foreach ( array( 'seasons' => 'sezony', 'facilities' => 'placówki' ) as $tab => $opis ) {
	$mierz( "Ustawienia: zakładka {$opis}, zimne (bez cache inspektora)", static function () use ( $tab ): void {
		$_GET = array( 'page' => 'fotozlecenia-settings', 'tab' => $tab );
		FotoZlecenia_Settings::get_instance()->render_page();
	}, static function (): void {
		FotoZlecenia_WC_Inspector::clear_cache();
	} );
}
$ido = (int) $wpdb->get_var( 'SELECT order_id FROM ' . $wpdb->prefix . "woocommerce_order_items WHERE order_item_type='line_item' GROUP BY order_id ORDER BY COUNT(*) DESC, order_id DESC LIMIT 1" );
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', static fn () => static function (): void {
	throw new \RuntimeException( 'koniec-ajax' );
} );
$mierz( 'Rozwinięcie wiersza (AJAX pozycji, ' . count( wc_get_order( $ido )->get_items() ) . ' poz.)', static function () use ( $ido ): void {
	$_POST    = array( 'order_id' => (string) $ido );
	$_REQUEST = array( 'nonce' => wp_create_nonce( 'fotozlecenia_dashboard' ), 'order_id' => (string) $ido );
	FotoZlecenia_Orders_Dashboard::get_instance()->ajax_get_line_items();
} );
