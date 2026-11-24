<?php
/**
 * TYLKO ODCZYT — skąd biorą się zapytania na liście zamówień i w raporcie (zapytania powtarzane per zamówienie):
 *   wp --exec='define("SAVEQUERIES", true);' eval-file ~/perf-zapytania.php
 * Blokada zapisu jak w perf-produkcja.php. Wynik: najczęstsze wzorce zapytań (liczby zastąpione „N”) z funkcją, która
 * je wywołała (pierwsza ramka spoza wpdb/WP), osobno dla listy 200/stronę i raportu 12 miesięcy.
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'query', static fn ( $q ) => preg_match( '/^\s*(SELECT|SHOW)\b/i', (string) $q ) ? $q : '', PHP_INT_MAX );
add_filter( 'pre_wp_mail', '__return_true', 1 );
if ( ! defined( 'SAVEQUERIES' ) || ! SAVEQUERIES ) {
	echo 'uruchom z --exec=\'define("SAVEQUERIES", true);\'' . PHP_EOL;
	return;
}
foreach ( array( 'class-admin-menu', 'class-accounting-report-page', 'class-pjo-settings', 'class-pjo-orders-dashboard' ) as $plik ) {
	require_once PHOTOJOB_PLUGIN_DIR . 'admin/' . $plik . '.php';
}
require_once ABSPATH . 'wp-admin/includes/template.php';
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
add_filter( 'transient_pjo_dup_clusters', '__return_false' );
$teraz = (int) current_time( 'timestamp' );

$analiza = static function ( string $nazwa, callable $fn ) use ( $wpdb ): void {
	wp_cache_flush();
	$od = count( $wpdb->queries );
	ob_start();
	$fn();
	ob_end_clean();
	$grupy = array();
	foreach ( array_slice( $wpdb->queries, $od ) as $q ) {
		$wzor   = preg_replace( array( '/\s+/', "/'[^']*'/", '/\b\d+\b/' ), array( ' ', "'…'", 'N' ), (string) $q[0] );
		$wzor   = preg_replace( '/(N, ?)+N/', 'N…', $wzor );
		$stos   = array_values( array_filter( explode( ', ', (string) $q[2] ), static fn ( $f ) => ! preg_match( '/^(wpdb->|WP_|require|include|do_action|apply_filters|call_user_func|eval|WC_Data_Store|Automattic\\\\WooCommerce\\\\Internal\\\\DataStores|get_option|get_transient|get_post_meta|get_metadata|update_meta_cache|wc_get_order|WC_Abstract|WC_Order|WC_Data->|Abstract_WC)/', $f ) ) );
		$kto    = implode( ' ← ', array_slice( array_reverse( $stos ), 0, 2 ) );
		$klucz  = substr( $wzor, 0, 150 ) . '  ⟵  ' . substr( $kto, 0, 120 );
		$grupy[ $klucz ] = ( $grupy[ $klucz ] ?? 0 ) + 1;
	}
	arsort( $grupy );
	echo "== {$nazwa}: " . ( count( $wpdb->queries ) - $od ) . ' zapytań' . PHP_EOL;
	foreach ( array_slice( $grupy, 0, 8, true ) as $k => $n ) {
		printf( "  %4d× %s\n", $n, $k );
	}
};
$analiza( 'Lista 200/stronę, 2 lata', static function () use ( $teraz ): void {
	$_GET = array( 'page' => 'photojob-orders', 'date_from' => gmdate( 'Y-m-d', $teraz - 730 * DAY_IN_SECONDS ), 'date_to' => gmdate( 'Y-m-d', $teraz ), 'per_page' => '200' );
	PhotoJob_Orders_Dashboard::get_instance()->render_page();
} );
$analiza( 'Raport księgowy 12 miesięcy', static function () use ( $teraz ): void {
	PhotoJob_Accounting_Table_Generator::get_instance()->generate_table_data( gmdate( 'Y-m-d', $teraz - 365 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $teraz ) );
} );
