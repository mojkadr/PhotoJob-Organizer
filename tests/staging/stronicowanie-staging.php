<?php
/**
 * Staging `foto.` — stronicowanie wspólnej listy (2.4.0, E2E: tests/e2e/stronicowanie.e2e.js):
 *   wp eval-file ~/stronicowanie-staging.php prepare → 25 zamówień sklepu sprzed 3–27 dni (po jednym na dzień, znacznik
 *                                                    `_fz_e2e_strony`) i sesja „TEST STRONY E2E” z 3 zamówieniami
 *                                                    z galerii (Fluent Cart, opłacone): sprzed 7,5 dnia (w środku
 *                                                    strony 1), 12,5 dnia (między stroną 1 a 2), 35 dni (starsze od
 *                                                    wszystkich → ostatnia strona); wypisuje OD, DO (filtr dat) i G1–G3
 *   wp eval-file ~/stronicowanie-staging.php cleanup → zamówienia ze znacznikiem i sesja z zamówieniami
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
$stage  = (string) ( $args[0] ?? '' );
$nazwa  = 'TEST STRONY E2E — sesja 2026';
$znak   = '_fz_e2e_strony';
$sesja  = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );
$tab    = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );

if ( 'prepare' === $stage ) {
	foreach ( range( 3, 27 ) as $dni ) {
		$o = wc_create_order();
		$o->set_billing_first_name( 'E2E' );
		$o->set_billing_last_name( 'Strony ' . $dni );
		$fee = new WC_Order_Item_Fee();
		$fee->set_name( 'Test stronicowania' );
		$fee->set_total( '10' );
		$o->add_item( $fee );
		$o->calculate_totals( false );
		$o->set_status( 'processing' );
		$o->set_date_created( time() - $dni * DAY_IN_SECONDS );
		$o->update_meta_data( $znak, '1' );
		$o->save();
	}
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, '/MójKadr/Wtyczki/FotoDostep/TEST sesja' );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$g = array();
	foreach ( array( 7.5, 12.5, 35 ) as $i => $dni ) {
		$kiedy = gmdate( 'Y-m-d H:i:s', (int) ( time() - $dni * DAY_IN_SECONDS ) );
		$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => (int) $r['id'], 'code_id' => 0, 'status' => 'ordered', 'total' => 2500, 'created_at' => $kiedy ) );
		$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => (int) $wpdb->insert_id, 'gallery_id' => (int) $r['id'], 'kasa' => 'fc', 'kasa_order_id' => 990101 + $i, 'status' => 'paid', 'paid_at' => $kiedy, 'created_at' => $kiedy ) );
		$g[] = (int) $wpdb->insert_id;
	}
	echo 'OD=' . wp_date( 'Y-m-d', time() - 40 * DAY_IN_SECONDS ) . PHP_EOL . 'DO=' . wp_date( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) . PHP_EOL . 'G1=' . $g[0] . PHP_EOL . 'G2=' . $g[1] . PHP_EOL . 'G3=' . $g[2] . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	$ile = 0;
	foreach ( wc_get_orders( array( 'limit' => -1, 'meta_key' => $znak, 'meta_value' => '1', 'status' => 'any' ) ) as $o ) {
		$o->delete( true );
		++$ile;
	}
	$g = $sesja();
	if ( $g ) {
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	echo 'posprzątane: zamówień sklepu ' . $ile . ', sesja ' . ( $sesja() ? 'ZOSTAŁA' : 'usunięta' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | cleanup' . PHP_EOL;
}
