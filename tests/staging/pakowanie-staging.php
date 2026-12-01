<?php
/**
 * Staging `foto.` — pakowanie zamówień z galerii (2.10.0, E2E: tests/e2e/pakowanie.e2e.js):
 *   wp eval-file ~/pakowanie-staging.php prepare → sesja „TEST PAKOWANIE E2E” z folderu `TEST sesja` (podglądy od razu),
 *                                                pozycje cennika z formatem („Odbitka 20x30” / 20×30, „JPG”, pudełko),
 *                                                klient i zamówienie w Fluent Carcie (prawdziwe wiersze kasy — adres
 *                                                idzie z kasy, nie z FotoWyboru) i zamówienie z galerii, którego linia
 *                                                odbitek ma nazwę z chwili zakupu „Odbitka” (bez rozmiaru);
 *                                                wypisuje G_ID, NUMER, EMAIL, PLIKI (nazwy plików zdjęć po przecinku)
 *   wp eval-file ~/pakowanie-staging.php cleanup → sesja z cennikiem, koszykiem i zamówieniem, zamówienie i klient FC
 * Bez wysyłki maili (nic nie woła zdarzeń kasy). Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage  = (string) ( $args[0] ?? '' );
$nazwa  = 'TEST PAKOWANIE E2E — sesja 2026';
$folder = '/MójKadr/Wtyczki/FotoDostep/TEST sesja';
$ids    = 'fz_e2e_pakowanie_ids';
$email  = 'fz-e2e-pakowanie@example.com';
$tab    = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );
$sesja  = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );

if ( 'prepare' === $stage ) {
	echo 'kasa: ' . FotoWybor\Sprzedaz\kasa_wybrana() . ', adapter fc z adresami listy: ' . ( isset( FotoWybor\Sprzedaz\kasa_registry()['fc']['emaile_zamowien'] ) ? 'jest' : 'BRAK' ) . PHP_EOL;
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, $folder );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$g = (int) $r['id'];
	FotoPanel\Render\process_batch( 50, 120.0, $g );
	$foto = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'photos' ) . ' WHERE gallery_id = %d AND filename LIKE %s ORDER BY filename LIMIT 3', $g, 'Żłobek/Młodsza/Zosia K/%' ) ) );
	if ( count( $foto ) < 3 ) {
		echo 'BŁĄD: w folderze testowym mniej niż 3 zdjęcia Zosi K' . PHP_EOL;
		return;
	}
	$teraz = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
	$poz   = array();
	foreach ( array( array( 'odbitka', 'Odbitka 20x30', 2500, 1000, '20×30' ), array( 'cyfrowa', 'JPG', 3500, 3500, '' ), array( 'dodatek', 'Opakowanie BOX — Eco Gift Box', 3000, 3000, '' ) ) as $i => $p ) {
		$wpdb->insert( $tab( 'pricelist_items' ), array( 'gallery_id' => $g, 'kind' => $p[0], 'name' => $p[1], 'first_price' => $p[2], 'next_price' => $p[3], 'sort' => $i, 'active' => 1, 'format' => $p[4], 'created_at' => $teraz ) );
		$poz[ $p[0] ] = (int) $wpdb->insert_id;
	}
	$wpdb->insert( $wpdb->prefix . 'fct_customers', array( 'email' => $email, 'first_name' => 'E2E', 'last_name' => 'Pakowanie', 'status' => 'active', 'uuid' => wp_generate_uuid4(), 'created_at' => $teraz, 'updated_at' => $teraz ) );
	$klient = (int) $wpdb->insert_id;
	$wpdb->insert( $wpdb->prefix . 'fct_orders', array( 'status' => 'on-hold', 'customer_id' => $klient, 'payment_status' => 'pending', 'payment_method' => 'offline_payment', 'currency' => 'PLN', 'total_amount' => 11000, 'mode' => 'live', 'type' => 'payment', 'uuid' => wp_generate_uuid4(), 'created_at' => $teraz, 'updated_at' => $teraz ) );
	$fc = (int) $wpdb->insert_id;
	if ( $klient < 1 || $fc < 1 ) {
		echo 'BŁĄD kasy FC: ' . $wpdb->last_error . PHP_EOL;
		return;
	}
	$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => $g, 'code_id' => 0, 'status' => 'ordered', 'total' => 11000, 'created_at' => $teraz ) );
	$kosz  = (int) $wpdb->insert_id;
	$linie = array(
		array( $poz['odbitka'], 'odbitka', 'Odbitka', 3, 2500, 1000, 4500, array( $foto[0] => 2, $foto[1] => 1 ) ), // nazwa z chwili zakupu — bez rozmiaru
		array( $poz['cyfrowa'], 'cyfrowa', 'JPG', 1, 3500, 3500, 3500, array( $foto[2] => 1 ) ),
		array( $poz['dodatek'], 'dodatek', 'Opakowanie BOX — Eco Gift Box', 1, 3000, 3000, 3000, array() ),
	);
	foreach ( $linie as $l ) {
		$wpdb->insert( $tab( 'basket_lines' ), array( 'basket_id' => $kosz, 'child' => 'Żłobek/Młodsza/Zosia K', 'item_id' => $l[0], 'kind' => $l[1], 'name' => $l[2], 'qty' => $l[3], 'first_price' => $l[4], 'next_price' => $l[5], 'amount' => $l[6], 'photos' => (string) wp_json_encode( (object) $l[7] ) ) );
	}
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => $kosz, 'gallery_id' => $g, 'kasa' => 'fc', 'kasa_order_id' => $fc, 'status' => 'pending', 'created_at' => $teraz ) );
	$sid = (int) $wpdb->insert_id;
	update_option( $ids, array( 'fc' => $fc, 'klient' => $klient, 'sid' => $sid ), false );
	$pliki = array_map( 'basename', $wpdb->get_col( 'SELECT filename FROM ' . FotoPanel\Data\table( 'photos' ) . ' WHERE id IN (' . implode( ',', $foto ) . ') ORDER BY filename' ) );
	echo 'G_ID=' . $sid . PHP_EOL . 'NUMER=' . $fc . PHP_EOL . 'EMAIL=' . $email . PHP_EOL . 'PLIKI=' . implode( ',', $pliki ) . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	$i = (array) get_option( $ids, array() );
	$g = $sesja();
	if ( $g ) {
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	$wpdb->delete( $wpdb->prefix . 'fct_orders', array( 'id' => (int) ( $i['fc'] ?? 0 ) ) );
	$wpdb->delete( $wpdb->prefix . 'fct_customers', array( 'id' => (int) ( $i['klient'] ?? 0 ), 'email' => $email ) );
	delete_option( $ids );
	$zostalo = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'fct_customers WHERE email = %s', $email ) ) + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $tab( 'sale_orders' ) . ' WHERE id = %d', (int) ( $i['sid'] ?? 0 ) ) );
	echo 'posprzątane: sesja ' . ( $sesja() ? 'ZOSTAŁA' : 'usunięta' ) . ', wierszy testu w kasie i sprzedaży: ' . $zostalo . PHP_EOL;
} else {
	echo 'użycie: prepare | cleanup' . PHP_EOL;
}
