<?php
/**
 * TYLKO ODCZYT — pomiar PhotoJoba na stronie z prawdziwymi zamówieniami (np. sesje.mojkadr.eu), bez instalowania
 * czegokolwiek:  wp eval-file ~/perf-produkcja.php <katalog z plikami nowej wersji>
 * - Blokada zapisu: filtr `query` przepuszcza wyłącznie SELECT/SHOW, każde inne zapytanie jest zatrzymane i policzone
 *   (raport na końcu). Poczta zablokowana. Żadnych kont, ciasteczek ani plików na stronie.
 * - Nowa wersja (pliki z katalogu z argumentu) ładowana pod zmienionymi nazwami klas obok zainstalowanej — te same
 *   dane, ta sama pamięć, wynik porównany sumą kontrolną (md5 starej = md5 nowej → ekran pokazuje to samo).
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
if ( isset( $GLOBALS['pjo_ro_start'] ) ) {
	printf( "start WordPressa z wtyczkami (tryb kokpitu): %.0f ms | zatrzymane zapisy przy starcie: %d\n", ( microtime( true ) - $GLOBALS['pjo_ro_start'] ) * 1000, count( $GLOBALS['pjo_ro_zablokowane'] ) );
}
$zablokowane = array();
add_filter( 'query', static function ( $q ) use ( &$zablokowane ) {
	if ( preg_match( '/^\s*(SELECT|SHOW)\b/i', (string) $q ) ) {
		return $q;
	}
	$zablokowane[] = substr( preg_replace( '/\s+/', ' ', (string) $q ), 0, 80 );
	return '';
}, PHP_INT_MAX );
add_filter( 'pre_wp_mail', '__return_true', 1 );

if ( ! defined( 'PHOTOJOB_VERSION' ) ) {
	echo 'PhotoJob nieaktywny — nic nie mierzę' . PHP_EOL;
	return;
}
foreach ( array( 'class-admin-menu', 'class-accounting-report-page', 'class-pjo-settings', 'class-pjo-orders-dashboard' ) as $plik ) {
	require_once PHOTOJOB_PLUGIN_DIR . 'admin/' . $plik . '.php';
}
require_once ABSPATH . 'wp-admin/includes/template.php';

// Nowa wersja (FotoZlecenia 2.x) obok zainstalowanego PhotoJoba: trzy mierzone klasy pod nazwami PJONEW_*, reszta nazw
// z powrotem na PhotoJoba (klasy pomocnicze, stałe, opcje i uprawnienia `pjo_` — tam leżą dane tej strony).
$nowe = rtrim( (string) ( $args[0] ?? '' ), '/' );
$zamiana = array(
	'FotoZlecenia_Duplicates'                 => 'PJONEW_Duplicates',
	'FotoZlecenia_Orders_Dashboard'           => 'PJONEW_Orders_Dashboard',
	'FotoZlecenia_Accounting_Table_Generator' => 'PJONEW_Accounting_Table_Generator',
	'FotoZlecenia_Bank_Statement'             => 'PJO_Bank_Statement',
	'FotoZlecenia_'                           => 'PhotoJob_',
	'FOTOZLECENIA_'                           => 'PHOTOJOB_',
	"'fotozlecenia_"                          => "'pjo_",
	'fotozlecenia-'                           => 'photojob-',
);
foreach ( array( 'class-pjo-duplicates.php', 'class-pjo-orders-dashboard.php', 'class-accounting-table-generator.php' ) as $plik ) {
	$kod = (string) file_get_contents( $nowe . '/' . $plik );
	eval( '?>' . strtr( $kod, $zamiana ) ); // phpcs:ignore -- własny kod z repo, pod zmienionymi nazwami klas.
}

$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
$teraz = (int) current_time( 'timestamp' );
$N     = 5;

// Skala danych (same liczby).
$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
$tab  = $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts;
$typ  = $hpos ? "type = 'shop_order'" : "post_type = 'shop_order'";
$st   = $hpos ? 'status' : 'post_status';
$dat  = $hpos ? 'date_created_gmt' : 'post_date_gmt';
printf( "PhotoJob %s | Woo %s | HPOS: %s | PHP %s\n", PHOTOJOB_VERSION, defined( 'WC_VERSION' ) ? WC_VERSION : '?', $hpos ? 'tak' : 'nie', PHP_VERSION );
echo 'zamówienia per rok: ' . implode( ', ', array_map( static fn ( $r ) => $r['y'] . '=' . $r['n'], $wpdb->get_results( "SELECT YEAR({$dat}) y, COUNT(*) n FROM {$tab} WHERE {$typ} GROUP BY y ORDER BY y", ARRAY_A ) ) ) . PHP_EOL;
echo 'statusy: ' . implode( ', ', array_map( static fn ( $r ) => $r['s'] . '=' . $r['n'], $wpdb->get_results( "SELECT {$st} s, COUNT(*) n FROM {$tab} WHERE {$typ} GROUP BY s ORDER BY n DESC", ARRAY_A ) ) ) . PHP_EOL;
echo 'w tym miesiącu: ' . $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tab} WHERE {$typ} AND {$dat} >= %s", gmdate( 'Y-m-01', $teraz ) ) ) . ' | pozycji zamówień: ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_type = 'line_item'" ) . ' | produktów: ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product'" ) . ' | aktywnych wtyczek: ' . count( (array) get_option( 'active_plugins' ) ) . PHP_EOL;

$mierz = static function ( string $nazwa, callable $fn ) use ( $wpdb, $N ): string {
	$czasy = array();
	$zap   = array();
	$out   = '';
	for ( $i = 0; $i < $N; $i++ ) {
		wp_cache_flush();
		$q0 = $wpdb->num_queries;
		$t0 = hrtime( true );
		ob_start();
		try {
			$fn();
		} catch ( \Throwable $e ) {
			if ( 'koniec-ajax' !== $e->getMessage() ) {
				ob_end_clean();
				echo $nazwa . ': BŁĄD ' . $e->getMessage() . PHP_EOL;
				return '';
			}
		}
		$out     = (string) ob_get_clean();
		$czasy[] = ( hrtime( true ) - $t0 ) / 1e6;
		$zap[]   = $wpdb->num_queries - $q0;
	}
	sort( $czasy );
	sort( $zap );
	$md5 = substr( md5( $out ), 0, 10 );
	printf( "  %-44s %7.0f ms %6d zapytań  %8d B  md5 %s\n", $nazwa, $czasy[ intdiv( $N, 2 ) ], $zap[ intdiv( $N, 2 ) ], strlen( $out ), $md5 );
	return $md5;
};
$para = static function ( string $nazwa, callable $stara, callable $nowa ) use ( $mierz ): void {
	echo $nazwa . PHP_EOL;
	$a = $mierz( 'obecna ' . PHOTOJOB_VERSION, $stara );
	$b = $mierz( 'nowa', $nowa );
	echo '  ' . ( '' !== $a && $a === $b ? 'wynik ten sam (md5 równe)' : 'WYNIK INNY — sprawdzić' ) . PHP_EOL;
};
$lista = static function ( string $klasa, array $get ): callable {
	return static function () use ( $klasa, $get ): void {
		$_GET = $get + array( 'page' => 'photojob-orders' );
		ob_start();
		$klasa::get_instance()->render_page();
		// Jedyna zamierzona różnica w HTML: linia skryptu z poprawką kategorii (it.cats → it.categories) — poza md5.
		echo preg_replace( '/^.*if \(it\.(cats|categories)\).*$/m', '[linia kategorii]', (string) ob_get_clean() );
	};
};

// „Zimne” = bez transientu dubli (jak co 5 minut u Magdy). Zapisu transientu i tak nie ma (blokada).
add_filter( 'transient_pjo_dup_clusters', '__return_false' );
$od2 = gmdate( 'Y-m-d', $teraz - 730 * DAY_IN_SECONDS );
$od1 = gmdate( 'Y-m-d', $teraz - 365 * DAY_IN_SECONDS );
$dzis = gmdate( 'Y-m-d', $teraz );
$para( 'Lista zamówień: bieżący miesiąc', $lista( 'PhotoJob_Orders_Dashboard', array() ), $lista( 'PJONEW_Orders_Dashboard', array() ) );
$para( 'Lista zamówień: 2 lata, 30/stronę', $lista( 'PhotoJob_Orders_Dashboard', array( 'date_from' => $od2, 'date_to' => $dzis ) ), $lista( 'PJONEW_Orders_Dashboard', array( 'date_from' => $od2, 'date_to' => $dzis ) ) );
$para( 'Lista zamówień: 2 lata, 200/stronę', $lista( 'PhotoJob_Orders_Dashboard', array( 'date_from' => $od2, 'date_to' => $dzis, 'per_page' => '200' ) ), $lista( 'PJONEW_Orders_Dashboard', array( 'date_from' => $od2, 'date_to' => $dzis, 'per_page' => '200' ) ) );
$para( 'Wykrywanie dubli', static function (): void {
	echo serialize( PhotoJob_Duplicates::get_clusters( true ) );
}, static function (): void {
	echo serialize( PJONEW_Duplicates::get_clusters( true ) );
} );
$para( 'Raport księgowy: 12 miesięcy', static function () use ( $od1, $dzis ): void {
	echo serialize( PhotoJob_Accounting_Table_Generator::get_instance()->generate_table_data( $od1, $dzis ) );
}, static function () use ( $od1, $dzis ): void {
	echo serialize( PJONEW_Accounting_Table_Generator::get_instance()->generate_table_data( $od1, $dzis ) );
} );
$ido = (int) $wpdb->get_var( "SELECT order_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_type = 'line_item' GROUP BY order_id ORDER BY COUNT(*) DESC, order_id DESC LIMIT 1" );
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', static fn () => static function (): void {
	throw new \RuntimeException( 'koniec-ajax' );
} );
$ajax = static function ( string $klasa ) use ( $ido ): callable {
	return static function () use ( $klasa, $ido ): void {
		$_POST    = array( 'order_id' => (string) $ido );
		$_REQUEST = array( 'nonce' => wp_create_nonce( 'pjo_dashboard' ), 'order_id' => (string) $ido );
		$klasa::get_instance()->ajax_get_line_items();
	};
};
$para( 'Rozwinięcie wiersza (największe zamówienie, ' . count( wc_get_order( $ido )->get_items() ) . ' poz.)', $ajax( 'PhotoJob_Orders_Dashboard' ), $ajax( 'PJONEW_Orders_Dashboard' ) );
echo 'Uwaga: „Rozwinięcie wiersza” w nowej wersji pokazuje też kategorię — skrypt na stronie, nie odpowiedź serwera, więc md5 może być równe.' . PHP_EOL;
echo 'Zatrzymane zapisy do bazy (pomiar' . ( isset( $GLOBALS['pjo_ro_zablokowane'] ) ? ' + cały proces: ' . count( $GLOBALS['pjo_ro_zablokowane'] ) : '' ) . '): ' . count( $zablokowane ) . ( array() === $zablokowane ? '' : ' (' . implode( ' | ', array_unique( array_slice( $zablokowane, 0, 5 ) ) ) . ')' ) . PHP_EOL;
