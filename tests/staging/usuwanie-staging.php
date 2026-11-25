<?php
/**
 * Staging `foto.` — „Usuń zaznaczone” na liście zamówień (2.5.0, E2E: tests/e2e/usuwanie.e2e.js):
 *   wp eval-file ~/usuwanie-staging.php prepare → sesja „TEST USUWANIE E2E” i pięć zamówień (znacznik `_fz_e2e_usun`):
 *     W = sklep (Woo, w realizacji), A = z galerii w kasie Woo (wstrzymane), F = z galerii w Fluent Carcie w trybie
 *     TESTOWYM (wstrzymane — FC je usunie), L = z galerii w FC „na żywo”, opłacone (FC musi odmówić), P = pakiet z góry
 *     (zajmuje pakiet sesji); wypisuje W_WOO, A_WOO, A_GAL, F_FC, F_GAL, L_FC, L_GAL, P_GAL
 *   wp eval-file ~/usuwanie-staging.php stan    → odczyt z bazy: statusy Woo, czy są zamówienia FC i FotoWyboru, pakiet sesji
 *   wp eval-file ~/usuwanie-staging.php cleanup → wszystko z tej serii (Woo na stałe, FC, sesja), także to, czego test nie usunął
 * Nie rusza innych zamówień na stagingu. Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
$stage = (string) ( $args[0] ?? '' );
$nazwa = 'TEST USUWANIE E2E — sesja 2026';
$znak  = '_fz_e2e_usun';
$ids   = 'fz_e2e_usun_ids';
$tab   = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );
$sesja = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );
$gmt   = static fn ( int $h ): string => gmdate( 'Y-m-d H:i:s', time() - $h * HOUR_IN_SECONDS );
$woo   = static function ( string $kto, string $status, int $h ) use ( $znak ): WC_Order {
	$o = wc_create_order();
	$o->set_billing_first_name( 'E2E' );
	$o->set_billing_last_name( $kto );
	$fee = new WC_Order_Item_Fee();
	$fee->set_name( 'Test usuwania' );
	$fee->set_total( '25' );
	$o->add_item( $fee );
	$o->calculate_totals( false );
	$o->set_status( $status );
	$o->set_date_created( time() - $h * HOUR_IN_SECONDS );
	$o->update_meta_data( $znak, '1' );
	$o->save();
	return $o;
};
$fc = static fn ( string $mode, string $status, string $platnosc ): int => (int) \FluentCart\App\Models\Order::query()->create( array( 'status' => $status, 'payment_status' => $platnosc, 'mode' => $mode, 'type' => 'payment', 'currency' => 'PLN', 'subtotal' => 2500, 'total_amount' => 2500, 'total_paid' => 'paid' === $platnosc ? 2500 : 0, 'customer_id' => 0, 'payment_method' => 'offline_payment', 'uuid' => wp_generate_uuid4(), 'note' => $znak ) )->id;
$zam = static function ( int $g, string $kasa, int $kasa_id, string $status, int $h ) use ( $wpdb, $tab, $gmt ): array {
	$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => $g, 'code_id' => 0, 'status' => 'ordered', 'total' => 2500, 'created_at' => $gmt( $h ) ) );
	$b = (int) $wpdb->insert_id;
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => $b, 'gallery_id' => $g, 'kasa' => $kasa, 'kasa_order_id' => 'pak' === $kasa ? $b : $kasa_id, 'status' => $status, 'paid_at' => 'paid' === $status ? $gmt( $h ) : null, 'created_at' => $gmt( $h ) ) );
	return array( (int) $wpdb->insert_id, $b );
};

if ( 'prepare' === $stage ) {
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, '/MójKadr/Wtyczki/FotoDostep/TEST sesja' );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$g = (int) $r['id'];
	$w = $woo( 'Usuwanie Sklep', 'processing', 1 );
	$a = $woo( 'Usuwanie Galeria Woo', 'on-hold', 2 );
	list( $a_gal ) = $zam( $g, 'woo', $a->get_id(), 'pending', 2 );
	$f_fc = $fc( 'test', 'on-hold', 'pending' );
	list( $f_gal ) = $zam( $g, 'fc', $f_fc, 'pending', 3 );
	$l_fc = $fc( 'live', 'processing', 'paid' );
	list( $l_gal ) = $zam( $g, 'fc', $l_fc, 'paid', 4 );
	list( $p_gal, $p_b ) = $zam( $g, 'pak', 0, 'paid', 5 );
	$wpdb->update( $tab( 'sessions' ), array( 'prepaid_basket_id' => $p_b ), array( 'gallery_id' => $g ) );
	$i = array( 'w_woo' => $w->get_id(), 'a_woo' => $a->get_id(), 'a_gal' => $a_gal, 'f_fc' => $f_fc, 'f_gal' => $f_gal, 'l_fc' => $l_fc, 'l_gal' => $l_gal, 'p_gal' => $p_gal, 'g' => $g );
	update_option( $ids, $i, false );
	foreach ( $i as $k => $v ) {
		echo strtoupper( $k ) . '=' . $v . PHP_EOL;
	}
} elseif ( 'stan' === $stage ) {
	$i   = (array) get_option( $ids, array() );
	$wst = static fn ( int $id ): string => ( $o = wc_get_order( $id ) ) ? $o->get_status() : 'brak';
	$so  = static fn ( int $id ): string => null === FotoWybor\Sprzedaz\sale_order( $id ) ? 'brak' : 'jest';
	$fco = static fn ( int $id ): string => null === \FluentCart\App\Models\Order::query()->find( $id ) ? 'brak' : 'jest';
	echo 'W woo=' . $wst( (int) $i['w_woo'] ) . ' | A woo=' . $wst( (int) $i['a_woo'] ) . ' fotowybor=' . $so( (int) $i['a_gal'] ) . ' | F fc=' . $fco( (int) $i['f_fc'] ) . ' fotowybor=' . $so( (int) $i['f_gal'] ) . ' | L fc=' . $fco( (int) $i['l_fc'] ) . ' fotowybor=' . $so( (int) $i['l_gal'] ) . ' | P fotowybor=' . $so( (int) $i['p_gal'] ) . ' pakiet_sesji=' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT prepaid_basket_id FROM ' . $tab( 'sessions' ) . ' WHERE gallery_id = %d', (int) $i['g'] ) ) . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	$i = (array) get_option( $ids, array() );
	foreach ( wc_get_orders( array( 'limit' => -1, 'meta_key' => $znak, 'meta_value' => '1', 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ) ) ) as $o ) {
		$o->delete( true );
	}
	$fc_ids = array_filter( array( (int) ( $i['f_fc'] ?? 0 ), (int) ( $i['l_fc'] ?? 0 ) ) );
	if ( array() !== $fc_ids ) {
		\FluentCart\App\Models\Order::query()->whereIn( 'id', $fc_ids )->delete();
	}
	$g = $sesja();
	if ( $g ) {
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	delete_option( $ids );
	echo 'posprzątane: Woo ze znacznikiem 0 = ' . count( wc_get_orders( array( 'limit' => -1, 'meta_key' => $znak, 'meta_value' => '1', 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ) ) ) ) . ', sesja ' . ( $sesja() ? 'ZOSTAŁA' : 'usunięta' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
}
