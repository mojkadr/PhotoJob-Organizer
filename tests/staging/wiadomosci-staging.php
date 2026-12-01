<?php
/**
 * Staging `foto.` — dane do tests/e2e/wiadomosci.e2e.js (2.7.0, wiadomości do klienta):
 *   wp eval-file ~/wiadomosci-staging.php prepare  → mu-plugin łapiący maile do pliku (żaden nie wychodzi), sesja z folderu
 *                                                 `TEST sesja` z zaproszoną osobą testową i zamówieniem „pakiet z góry”,
 *                                                 zamówienie Woo z adresem testowym i drugie bez adresu;
 *                                                 wypisuje WOO=… WOO_BEZ=… GAL=…
 *   wp eval-file ~/wiadomosci-staging.php stan <GAL> <WOO>  → odczyt z bazy i z pliku maili: wiersze historii, notatki Woo,
 *                                                 maile na adres testowy (temat, treść raz escapowana)
 *   wp eval-file ~/wiadomosci-staging.php cleanup → zamówienia Woo, sesja, konto osoby testowej, historia, mu-plugin, plik maili
 * Bez danych prawdziwych klientów: adresy @example.com, tylko liczniki na wyjściu. Bez declare(strict_types) — eval-file.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 ); // Ten skrypt sam niczego nie wysyła.
$stage  = (string) ( $args[0] ?? '' );
$nazwa  = 'TEST WIADOMOSCI E2E — sesja 2026';
$folder = '/MójKadr/Wtyczki/FotoDostep/TEST sesja';
$adres  = 'fz-e2e-wiadomosci@example.com';
$mu     = WPMU_PLUGIN_DIR . '/fz-e2e-wiadomosci-maile.php';
$log    = dirname( ABSPATH ) . '/fz-e2e-wiadomosci-maile.log';
$sesja  = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );
$tab    = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );
$woo    = static fn (): array => wc_get_orders( array( 'billing_last_name' => 'Wiadomości E2E', 'limit' => 10, 'return' => 'ids', 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ) ) );

if ( 'prepare' === $stage ) {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	file_put_contents( $mu, "<?php // TYMCZASOWE — E2E wiadomości FotoZleceń; wiadomosci-staging.php cleanup kasuje ten plik. Żaden mail nie wychodzi.\nadd_filter( 'pre_wp_mail', static function ( \$r, \$a ) { file_put_contents( " . var_export( $log, true ) . ", wp_json_encode( array( 'to' => \$a['to'], 'subject' => \$a['subject'], 'message' => \$a['message'] ) ) . \"\\n\", FILE_APPEND ); return true; }, 1, 2 );\n" );
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, $folder );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$inv = FotoWybor\Sprzedaz\add_invite( (int) $r['id'], 'Rodzic E2E', $adres );
	if ( is_wp_error( $inv ) ) {
		echo 'BŁĄD zaproszenia: ' . $inv->get_error_message() . PHP_EOL;
		return;
	}
	$teraz = current_time( 'mysql', true );
	$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => (int) $r['id'], 'code_id' => 0, 'status' => 'ordered', 'total' => 0, 'created_at' => $teraz ) );
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => (int) $wpdb->insert_id, 'gallery_id' => (int) $r['id'], 'kasa' => 'pak', 'kasa_order_id' => 0, 'status' => 'paid', 'paid_at' => $teraz, 'created_at' => $teraz ) );
	$gal = (int) $wpdb->insert_id;
	$ids = array();
	foreach ( array( $adres, '' ) as $email ) {
		$o = wc_create_order();
		$o->set_billing_first_name( 'Klient' );
		$o->set_billing_last_name( 'Wiadomości E2E' );
		$o->set_billing_email( $email );
		$fee = new WC_Order_Item_Fee();
		$fee->set_name( 'Test wiadomości FotoZleceń' );
		$fee->set_total( '10' );
		$o->add_item( $fee );
		$o->calculate_totals( false );
		$o->set_status( 'processing' );
		$o->save();
		$ids[] = $o->get_id();
	}
	echo 'WOO=' . $ids[0] . PHP_EOL . 'WOO_BEZ=' . $ids[1] . PHP_EOL . 'GAL=' . $gal . PHP_EOL . 'sesja ' . (int) $r['id'] . ', zaproszenie: ' . $inv['state'] . ', blokada maili ' . (int) is_file( $mu ) . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	$gal   = (int) ( $args[1] ?? 0 );
	$wid   = (int) ( $args[2] ?? 0 );
	$wiersze = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT email, tresc, ok FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE galeria_id = %d', $gal ), ARRAY_A );
	echo 'historia_galerii=' . count( $wiersze ) . ' ok=' . implode( ',', array_column( $wiersze, 'ok' ) ) . ' adres_testowy=' . (int) ( array() !== $wiersze && array( $adres ) === array_values( array_unique( array_column( $wiersze, 'email' ) ) ) ) . ' tresc_z_mniejszym=' . (int) ( array() !== $wiersze && str_contains( (string) $wiersze[0]['tresc'], 'Cena < 50 zł' ) ) . PHP_EOL;
	$notatki = $wid ? wc_get_order_notes( array( 'order_id' => $wid, 'type' => 'customer' ) ) : array();
	echo 'notatki_woo_dla_klienta=' . count( $notatki ) . ' notatka_escapowana=' . (int) ( array() !== $notatki && str_contains( (string) $notatki[0]->content, 'Cena &lt; 50 zł' ) ) . PHP_EOL;
	$maile = array();
	foreach ( is_file( $log ) ? (array) file( $log, FILE_IGNORE_NEW_LINES ) : array() as $l ) {
		$m = json_decode( $l, true );
		if ( is_array( $m ) && str_contains( implode( ',', (array) $m['to'] ), $adres ) ) {
			$maile[] = $m;
		}
	}
	echo 'maile_na_adres_testowy=' . count( $maile ) . ' w_pliku_razem=' . ( is_file( $log ) ? count( (array) file( $log ) ) : 0 ) . PHP_EOL;
	foreach ( $maile as $m ) {
		$tresc = (string) $m['message'];
		echo '  temat: ' . $m['subject'] . ' | „Cena &lt; 50 zł”=' . (int) str_contains( $tresc, 'Cena &lt; 50 zł' ) . ' podwójnie=' . (int) str_contains( $tresc, '&amp;lt;' ) . ' karta=' . (int) str_contains( $tresc, 'data-fz-mail-karta' ) . ' <b>_dosłownie=' . (int) str_contains( $tresc, '&lt;b&gt;' ) . PHP_EOL;
	}
} elseif ( 'cleanup' === $stage ) {
	foreach ( $woo() as $id ) {
		wc_get_order( $id )->delete( true );
	}
	$g = $sesja();
	$sale = $g ? array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . $tab( 'sale_orders' ) . ' WHERE gallery_id = %d', $g ) ) ) : array();
	FotoZlecenia_Wiadomosci::zapomnij( $sale );
	$wpdb->delete( FotoZlecenia_Wiadomosci::tabela(), array( 'email' => $adres ) ); // Także po zamówieniach usuniętych w E2E.
	if ( $g ) {
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	$u = get_user_by( 'email', $adres );
	if ( $u ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $u->ID );
	}
	foreach ( array( $mu, $log ) as $p ) {
		if ( is_file( $p ) ) {
			unlink( $p );
		}
	}
	echo 'posprzątane: zamówienia Woo ' . count( $woo() ) . ', sesja ' . ( $sesja() ? 'ZOSTAŁA' : 'usunięta' ) . ', konto ' . ( get_user_by( 'email', $adres ) ? 'ZOSTAŁO' : 'usunięte' ) . ', historia ' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE email = %s', $adres ) ) . ', blokada ' . (int) is_file( $mu ) . ', plik maili ' . (int) is_file( $log ) . PHP_EOL;
} else {
	echo 'użycie: prepare | stan <GAL> <WOO> | cleanup' . PHP_EOL;
}
