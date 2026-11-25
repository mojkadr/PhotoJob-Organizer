<?php
/**
 * Staging `foto.` — zamówienie z galerii do ręcznego testu A1 (od 2.4.0 na wspólnej liście „Zamówienia”; automat:
 * tests/e2e/lista.e2e.js z lista-staging.php):
 *   wp eval-file ~/galerie-staging.php prepare  → blokada maili strony, folder paczek na test (`TEST druk`), sesja
 *                                               z folderu `TEST sesja` na NAS-ie, koszyk (2 odbitki + karta + dodatek),
 *                                               zamówienie WooCommerce „Wstrzymane” (przelew), zamówienie sprzedaży;
 *                                               wypisuje ZAMOWIENIE=<id> NUMER=<nr kasy>
 *   wp eval-file ~/galerie-staging.php stan     → odczyt z bazy i z NAS-a: status w FotoWyborze i w Woo, wpis w dzienniku
 *                                               „opłacone” ze źródłem, rekord paczki, pliki w paczce (nazwy)
 *   wp eval-file ~/galerie-staging.php cleanup  → pliki testowe z NAS-a, sesja (z koszykiem i zamówieniem sprzedaży),
 *                                               zamówienie Woo, rekord paczki, ustawienia, blokada maili
 * Folder źródłowy buduje fotopanel/tests/staging/sprzedaz-fixture-nas.php. Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
$stage  = (string) ( $args[0] ?? '' );
$nazwa  = 'TEST ZLECENIA E2E — sesja 2026';
$folder = '/MójKadr/Wtyczki/FotoDostep/TEST sesja';
$druk   = '/MójKadr/Wtyczki/FotoZlecenia/TEST druk';
$prev   = 'fz_e2e_galerie_prev';
$mu     = WPMU_PLUGIN_DIR . '/fz-e2e-galerie-maile.php';
$sesja  = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );
$tab    = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );

if ( 'prepare' === $stage ) {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	file_put_contents( $mu, "<?php // TYMCZASOWE — E2E zamówień z galerii FotoZleceń; galerie-staging.php cleanup kasuje plik. Żaden mail nie wychodzi.\nadd_filter( 'pre_wp_mail', '__return_true', 1 );\n" );
	$q = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	add_option( $prev, $q, '', false );
	update_option( 'fotozlecenia_settings_qnap', array( 'print_build_path' => $druk ) + $q );
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, $folder );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$zdj = $wpdb->get_results( $wpdb->prepare( 'SELECT id, filename FROM ' . FotoPanel\Data\table( 'photos' ) . " WHERE gallery_id = %d AND filename LIKE %s ORDER BY filename LIMIT 2", (int) $r['id'], 'Żłobek/Młodsza/Zosia K/%' ), ARRAY_A );
	if ( count( $zdj ) < 2 ) {
		echo 'BŁĄD: w folderze testowym brak 2 zdjęć Zosi K' . PHP_EOL;
		return;
	}
	list( $a, $b ) = array( (int) $zdj[0]['id'], (int) $zdj[1]['id'] );
	$teraz = current_time( 'mysql', true );
	$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => (int) $r['id'], 'code_id' => 0, 'status' => 'ordered', 'total' => 7500, 'created_at' => $teraz ) );
	$koszyk = (int) $wpdb->insert_id;
	$dziecko = 'Żłobek/Młodsza/Zosia K';
	foreach ( array( array( 'odbitka', 'Odbitka 15×23', 3, wp_json_encode( array( $a => 2, $b => 1 ) ), $dziecko ), array( 'odbitka', 'Karta Folio BOX — biała ramka', 1, wp_json_encode( array( $a => 1 ) ), $dziecko ), array( 'dodatek', 'Pudełko Folio BOX', 1, '[]', '' ) ) as $l ) {
		$wpdb->insert( $tab( 'basket_lines' ), array( 'basket_id' => $koszyk, 'child' => $l[4], 'item_id' => 0, 'kind' => $l[0], 'name' => $l[1], 'qty' => $l[2], 'first_price' => 2500, 'next_price' => 2500, 'amount' => 2500, 'photos' => $l[3] ) );
	}
	$order = wc_create_order();
	$order->set_billing_first_name( 'E2E' );
	$order->set_billing_last_name( 'Rodzic' );
	$order->set_billing_email( 'fz-e2e-rodzic@example.com' );
	$order->set_payment_method( 'bacs' );
	$fee = new WC_Order_Item_Fee();
	$fee->set_name( 'Zamówienie z galerii (test FotoZleceń)' );
	$fee->set_total( '75' );
	$order->add_item( $fee );
	$order->calculate_totals( false );
	$order->set_status( 'on-hold' );
	$order->save();
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => $koszyk, 'gallery_id' => (int) $r['id'], 'kasa' => 'woo', 'kasa_order_id' => $order->get_id(), 'status' => 'pending', 'created_at' => $teraz ) );
	echo 'ZAMOWIENIE=' . (int) $wpdb->insert_id . PHP_EOL . 'NUMER=' . $order->get_order_number() . PHP_EOL . 'sesja ' . (int) $r['id'] . ', zdjęcia ' . $zdj[0]['filename'] . ' | ' . $zdj[1]['filename'] . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	$g  = $sesja();
	$so = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $tab( 'sale_orders' ) . ' WHERE gallery_id = %d ORDER BY id DESC LIMIT 1', $g ), ARRAY_A );
	if ( ! is_array( $so ) ) {
		echo 'brak zamówienia testowego' . PHP_EOL;
		return;
	}
	$woo = wc_get_order( (int) $so['kasa_order_id'] );
	$log = $wpdb->get_col( $wpdb->prepare( 'SELECT zrodlo FROM ' . $tab( 'oplacone_log' ) . ' WHERE sale_order_id = %d', (int) $so['id'] ) );
	$numer = (string) ( FotoZlecenia_Galerie_Druk::zbudowane()[ (int) $so['id'] ] ?? '' );
	echo 'fotowybor=' . $so['status'] . ' woo=' . ( $woo ? $woo->get_status() : 'brak' ) . ' dziennik=' . implode( ',', $log ) . ' paczka=' . $numer . PHP_EOL;
	if ( '' !== $numer ) {
		$rekord = FotoZlecenia_Print_Batch::get_by_number( $numer );
		echo 'rekord paczki: zamówienia=' . ( $rekord['order_ids'] ?? '?' ) . ' plików=' . ( $rekord['file_count'] ?? '?' ) . PHP_EOL;
		$nas = FotoPanel\Qnap\client();
		foreach ( array( 'Wydruk odbitki/15x23', 'Karta Folio BOX/biała ramka' ) as $pod ) {
			$lista = $nas->list_directory( $druk . '/' . $numer . '/' . $pod );
			echo 'NAS ' . $pod . ': ' . ( is_wp_error( $lista ) ? 'BŁĄD ' . $lista->get_error_message() : implode( ' | ', array_column( $lista, 'name' ) ) ) . PHP_EOL;
		}
		$nas->end_session();
	}
} elseif ( 'cleanup' === $stage ) {
	$mapa = FotoZlecenia_Galerie_Druk::zbudowane();
	$g    = $sesja();
	$so   = $g ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $tab( 'sale_orders' ) . ' WHERE gallery_id = %d ORDER BY id DESC LIMIT 1', $g ), ARRAY_A ) : null;
	$skasowane = 0;
	if ( is_array( $so ) && isset( $mapa[ (int) $so['id'] ] ) ) {
		$numer = $mapa[ (int) $so['id'] ];
		$nas   = FotoPanel\Qnap\client();
		foreach ( array( 'Wydruk odbitki/15x23', 'Karta Folio BOX/biała ramka' ) as $pod ) {
			$lista = $nas->list_directory( $druk . '/' . $numer . '/' . $pod );
			foreach ( is_wp_error( $lista ) ? array() : $lista as $plik ) {
				$skasowane += true === $nas->delete_file( $druk . '/' . $numer . '/' . $pod, $plik['name'] ) ? 1 : 0;
			}
		}
		$nas->end_session();
		$wpdb->delete( $wpdb->prefix . 'fotozlecenia_print_batches', array( 'number' => $numer ) );
		unset( $mapa[ (int) $so['id'] ] );
		update_option( FotoZlecenia_Galerie_Druk::BUILT_OPTION, $mapa, false );
	}
	if ( is_array( $so ) ) {
		$woo = wc_get_order( (int) $so['kasa_order_id'] );
		if ( $woo ) {
			$woo->delete( true );
		}
		$wpdb->delete( $tab( 'oplacone_log' ), array( 'sale_order_id' => (int) $so['id'] ) );
	}
	if ( $g ) {
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	$stare = get_option( $prev );
	if ( is_array( $stare ) ) {
		update_option( 'fotozlecenia_settings_qnap', $stare );
		delete_option( $prev );
	}
	if ( is_file( $mu ) ) {
		unlink( $mu );
	}
	echo 'posprzątane: plików na NAS-ie ' . $skasowane . ', sesja ' . ( $sesja() ? 'ZOSTAŁA' : 'usunięta' ) . ', blokada maili ' . ( is_file( $mu ) ? 'ZOSTAŁA' : 'zdjęta' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
}
