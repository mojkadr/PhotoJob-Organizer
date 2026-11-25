<?php
/**
 * Staging `foto.` — wspólna lista zamówień i miniatury z NAS-a (2.4.0, E2E: tests/e2e/lista.e2e.js):
 *   wp eval-file ~/lista-staging.php prepare → blokada maili, folder paczek na test (`TEST druk`), sesja „TEST LISTA E2E”
 *                                            z folderu `TEST sesja` (podglądy przerobione od razu) i trzy zamówienia:
 *                                            A = z galerii w kasie Woo (Wstrzymane, przelew, sprzed 2 h),
 *                                            B = z galerii w Fluent Carcie (opłacone, sprzed 1 h — nowsze od A),
 *                                            C = spoza sklepu (Woo, pozycja = plik z magazynu NAS, bez produktu, sprzed 3 h);
 *                                            wypisuje A_WOO, A_GAL, A_NUMER, B_GAL, B_NUMER, C_WOO
 *   wp eval-file ~/lista-staging.php stan    → odczyt z bazy i z NAS-a: stany A i B, paczka, pliki w paczce, miniatury C
 *   wp eval-file ~/lista-staging.php cleanup → pliki paczki na NAS-ie, miniatury C, sesja z zamówieniami, zamówienia Woo,
 *                                            rekord paczki, ustawienia, blokada maili
 * Nie rusza zamówienia testowego #2348 z etapu A1 (inna sesja). Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
$stage  = (string) ( $args[0] ?? '' );
$nazwa  = 'TEST LISTA E2E — sesja 2026';
$folder = '/MójKadr/Wtyczki/FotoDostep/TEST sesja';
$druk   = '/MójKadr/Wtyczki/FotoZlecenia/TEST druk';
$prev   = 'fz_e2e_lista_prev';
$ids    = 'fz_e2e_lista_ids';
$mu     = WPMU_PLUGIN_DIR . '/fz-e2e-lista-maile.php';
$sesja  = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );
$tab    = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );
$zdjecia = static fn ( int $g, string $like ): array => array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'photos' ) . ' WHERE gallery_id = %d AND filename LIKE %s ORDER BY filename LIMIT 2', $g, $like ) ) );
$koszyk = static function ( int $g, array $linie, int $kwota, string $kiedy ) use ( $wpdb, $tab ): int {
	$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => $g, 'code_id' => 0, 'status' => 'ordered', 'total' => $kwota, 'created_at' => $kiedy ) );
	$id = (int) $wpdb->insert_id;
	foreach ( $linie as $l ) {
		$wpdb->insert( $tab( 'basket_lines' ), array( 'basket_id' => $id, 'child' => $l[4], 'item_id' => 0, 'kind' => $l[0], 'name' => $l[1], 'qty' => $l[2], 'first_price' => 2500, 'next_price' => 2500, 'amount' => 2500, 'photos' => $l[3] ) );
	}
	return $id;
};

if ( 'prepare' === $stage ) {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	file_put_contents( $mu, "<?php // TYMCZASOWE — E2E wspólnej listy FotoZleceń; lista-staging.php cleanup kasuje plik. Żaden mail nie wychodzi.\nadd_filter( 'pre_wp_mail', '__return_true', 1 );\n" );
	$q = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	add_option( $prev, $q, '', false );
	update_option( 'fotozlecenia_settings_qnap', array( 'print_build_path' => $druk ) + $q );
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, $folder );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$g = (int) $r['id'];
	$przerobione = FotoPanel\Render\process_batch( 50, 120.0, $g );
	$zosia = $zdjecia( $g, 'Żłobek/Młodsza/Zosia K/%' );
	$janek = $zdjecia( $g, 'Przedszkole/Janek M/%' );
	if ( count( $zosia ) < 2 || count( $janek ) < 1 ) {
		echo 'BŁĄD: w folderze testowym brak zdjęć Zosi K albo Janka M' . PHP_EOL;
		return;
	}
	$gmt = static fn ( int $h ): string => gmdate( 'Y-m-d H:i:s', time() - $h * HOUR_IN_SECONDS );
	// A — z galerii, kasa Woo (Wstrzymane).
	$ka = $koszyk( $g, array( array( 'odbitka', 'Odbitka 15×23', 3, wp_json_encode( array( $zosia[0] => 2, $zosia[1] => 1 ) ), 'Żłobek/Młodsza/Zosia K' ), array( 'odbitka', 'Karta Folio BOX — biała ramka', 1, wp_json_encode( array( $zosia[0] => 1 ) ), 'Żłobek/Młodsza/Zosia K' ), array( 'dodatek', 'Pudełko Folio BOX', 1, '[]', '' ) ), 7500, $gmt( 2 ) );
	$a = wc_create_order();
	$a->set_billing_first_name( 'E2E' );
	$a->set_billing_last_name( 'Lista Woo' );
	$a->set_billing_email( 'fz-e2e-lista@example.com' );
	$a->set_payment_method( 'bacs' );
	$fee = new WC_Order_Item_Fee();
	$fee->set_name( 'Zamówienie z galerii (test listy FotoZleceń)' );
	$fee->set_total( '75' );
	$a->add_item( $fee );
	$a->calculate_totals( false );
	$a->set_status( 'on-hold' );
	$a->set_date_created( time() - 2 * HOUR_IN_SECONDS );
	$a->save();
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => $ka, 'gallery_id' => $g, 'kasa' => 'woo', 'kasa_order_id' => $a->get_id(), 'status' => 'pending', 'created_at' => $gmt( 2 ) ) );
	$a_gal = (int) $wpdb->insert_id;
	// B — z galerii, Fluent Cart, opłacone (numer kasy fikcyjny: lista i paczka czytają tylko kontrakt FotoWyboru).
	$kb = $koszyk( $g, array( array( 'odbitka', 'Odbitka 15×23', 1, wp_json_encode( array( $janek[0] => 1 ) ), 'Przedszkole/Janek M' ) ), 2500, $gmt( 1 ) );
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => $kb, 'gallery_id' => $g, 'kasa' => 'fc', 'kasa_order_id' => 990001, 'status' => 'paid', 'paid_at' => $gmt( 1 ), 'created_at' => $gmt( 1 ) ) );
	$b_gal = (int) $wpdb->insert_id;
	// C — spoza sklepu: pozycja = plik z magazynu (bez produktu i bez obrazka) → miniatura z NAS-a.
	$indeks = ( new FotoZlecenia_QNAP_Client() )->cached_or_build_index( FotoZlecenia_Folder_Builder::source_root() );
	$plik   = '';
	foreach ( $indeks as $wpis ) {
		if ( preg_match( '/\.jpe?g$/i', (string) $wpis['file'] ) ) {
			$plik = (string) $wpis['file'];
			break;
		}
	}
	$c = wc_create_order( array( 'status' => 'processing', 'created_via' => 'pjo-manual' ) );
	$c->set_billing_first_name( 'E2E' );
	$c->set_billing_last_name( 'Spoza Sklepu' );
	$item = new WC_Order_Item_Product();
	$item->set_name( FotoZlecenia_QNAP_Client::strip_ext( $plik ) );
	$item->set_quantity( 1 );
	$item->add_meta_data( 'Wydruk odbitki', '15x23' );
	$c->add_item( $item );
	$c->update_meta_data( '_pjo_manual_order', 'yes' );
	$c->set_date_created( time() - 3 * HOUR_IN_SECONDS );
	$c->save();
	update_option( $ids, array( 'a_woo' => $a->get_id(), 'a_gal' => $a_gal, 'b_gal' => $b_gal, 'c_woo' => $c->get_id(), 'plik' => $plik ), false );
	echo 'A_WOO=' . $a->get_id() . PHP_EOL . 'A_GAL=' . $a_gal . PHP_EOL . 'A_NUMER=' . $a->get_id() . PHP_EOL . 'B_GAL=' . $b_gal . PHP_EOL . 'B_NUMER=990001' . PHP_EOL . 'C_WOO=' . $c->get_id() . PHP_EOL;
	echo 'sesja ' . $g . ', przerobione podglądy ' . (int) $przerobione['rendered'] . ' (błędy ' . (int) $przerobione['errors'] . '), plik z magazynu: ' . ( '' === $plik ? 'BRAK' : 'jest' ) . ', indeks: ' . count( $indeks ) . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	$i = (array) get_option( $ids, array() );
	$so = static fn ( int $id ): array => (array) $wpdb->get_row( $wpdb->prepare( 'SELECT status, paid_at FROM ' . $tab( 'sale_orders' ) . ' WHERE id = %d', $id ), ARRAY_A );
	$mapa = FotoZlecenia_Galerie_Druk::zbudowane();
	$a = wc_get_order( (int) ( $i['a_woo'] ?? 0 ) );
	echo 'A: fotowybor=' . ( $so( (int) ( $i['a_gal'] ?? 0 ) )['status'] ?? '?' ) . ' woo=' . ( $a ? $a->get_status() : 'brak' ) . ' paczka=' . ( $mapa[ (int) ( $i['a_gal'] ?? 0 ) ] ?? '' ) . PHP_EOL;
	echo 'B: fotowybor=' . ( $so( (int) ( $i['b_gal'] ?? 0 ) )['status'] ?? '?' ) . ' paczka=' . ( $mapa[ (int) ( $i['b_gal'] ?? 0 ) ] ?? '' ) . PHP_EOL;
	$numer = (string) ( $mapa[ (int) ( $i['b_gal'] ?? 0 ) ] ?? '' );
	if ( '' !== $numer ) {
		$rekord = FotoZlecenia_Print_Batch::get_by_number( $numer );
		echo 'rekord paczki ' . $numer . ': zamówienia=' . ( $rekord['order_ids'] ?? '?' ) . ' plików=' . ( $rekord['file_count'] ?? '?' ) . PHP_EOL;
		$nas = FotoPanel\Qnap\client();
		foreach ( array( 'Wydruk odbitki/15x23', 'Karta Folio BOX/biała ramka' ) as $pod ) {
			$lista = $nas->list_directory( $druk . '/' . $numer . '/' . $pod );
			echo 'NAS ' . $pod . ': ' . ( is_wp_error( $lista ) ? 'BŁĄD ' . $lista->get_error_message() : count( $lista ) . ' plików' ) . PHP_EOL;
		}
		$nas->end_session();
	}
	$src = FotoZlecenia_Miniatury::zrodlo( ( new FotoZlecenia_QNAP_Client() )->cached_or_build_index( FotoZlecenia_Folder_Builder::source_root() ), (string) ( $i['plik'] ?? '' ) );
	foreach ( array( 'm', 'd' ) as $w ) {
		$f = null === $src ? '' : FotoZlecenia_Miniatury::katalog() . '/' . FotoZlecenia_Miniatury::plik( $src['dir'], $src['file'], $w );
		$wym = '' !== $f && is_file( $f ) ? getimagesize( $f ) : false;
		echo 'miniatura C ' . $w . ': ' . ( $wym ? $wym[0] . 'x' . $wym[1] . ' ' . filesize( $f ) . ' B ' . basename( $f ) : 'brak' ) . PHP_EOL;
	}
	$dir = FotoZlecenia_Miniatury::katalog();
	echo 'katalog miniatur: .htaccess=' . ( is_file( $dir . '/.htaccess' ) ? 'jest' : 'BRAK' ) . ' index.php=' . ( is_file( $dir . '/index.php' ) ? 'jest' : 'BRAK' ) . ' adres=' . str_replace( ABSPATH, '/', $dir ) . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	$i     = (array) get_option( $ids, array() );
	$mapa  = FotoZlecenia_Galerie_Druk::zbudowane();
	$numer = (string) ( $mapa[ (int) ( $i['b_gal'] ?? 0 ) ] ?? ( $mapa[ (int) ( $i['a_gal'] ?? 0 ) ] ?? '' ) );
	$skasowane = 0;
	if ( '' !== $numer ) {
		$nas = FotoPanel\Qnap\client();
		foreach ( array( 'Wydruk odbitki/15x23', 'Karta Folio BOX/biała ramka' ) as $pod ) {
			$lista = $nas->list_directory( $druk . '/' . $numer . '/' . $pod );
			foreach ( is_wp_error( $lista ) ? array() : $lista as $plik ) {
				$skasowane += true === $nas->delete_file( $druk . '/' . $numer . '/' . $pod, $plik['name'] ) ? 1 : 0;
			}
		}
		$nas->end_session();
		$wpdb->delete( $wpdb->prefix . 'fotozlecenia_print_batches', array( 'number' => $numer ) );
	}
	unset( $mapa[ (int) ( $i['a_gal'] ?? 0 ) ], $mapa[ (int) ( $i['b_gal'] ?? 0 ) ] );
	update_option( FotoZlecenia_Galerie_Druk::BUILT_OPTION, $mapa, false );
	$src = FotoZlecenia_Miniatury::zrodlo( ( new FotoZlecenia_QNAP_Client() )->cached_or_build_index( FotoZlecenia_Folder_Builder::source_root() ), (string) ( $i['plik'] ?? '' ) );
	foreach ( null === $src ? array() : array( 'm', 'd' ) as $w ) {
		wp_delete_file( FotoZlecenia_Miniatury::katalog() . '/' . FotoZlecenia_Miniatury::plik( $src['dir'], $src['file'], $w ) );
	}
	foreach ( array( 'a_woo', 'c_woo' ) as $k ) {
		$o = wc_get_order( (int) ( $i[ $k ] ?? 0 ) );
		if ( $o ) {
			$o->delete( true );
		}
	}
	foreach ( array( 'a_gal', 'b_gal' ) as $k ) {
		$wpdb->delete( $tab( 'oplacone_log' ), array( 'sale_order_id' => (int) ( $i[ $k ] ?? 0 ) ) );
	}
	$g = $sesja();
	if ( $g ) {
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	$stare = get_option( $prev );
	if ( is_array( $stare ) ) {
		update_option( 'fotozlecenia_settings_qnap', $stare );
		delete_option( $prev );
	}
	delete_option( $ids );
	if ( is_file( $mu ) ) {
		unlink( $mu );
	}
	echo 'posprzątane: plików na NAS-ie ' . $skasowane . ', sesja ' . ( $sesja() ? 'ZOSTAŁA' : 'usunięta' ) . ', blokada maili ' . ( is_file( $mu ) ? 'ZOSTAŁA' : 'zdjęta' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
}
