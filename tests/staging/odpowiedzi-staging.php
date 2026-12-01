<?php
/**
 * Staging `foto.` — odpowiedzi klientów (2.12.0) na żywym WordPressie i prawdziwej bazie; podrobiony jest tylko Gmail
 * (para gniazd z odpowiedziami w formacie serwera Gmaila, zapisanymi z góry). Dane do tests/e2e/odpowiedzi.e2e.js.
 *   wp eval-file ~/odpowiedzi-staging.php prepare → sesja testowa z zamówieniem „pakiet z góry”, wiadomość do klienta
 *        w historii, konto testowe w ustawieniach; 3 sprawdzenia skrzynki: (1) 4 maile — odpowiedź, obcy nadawca z tym
 *        numerem, inny temat, kopia odpowiedzi z tym samym Message-ID → zapisana 1; (2) nic nowego → bez pobierania;
 *        (3) złe hasło → błąd w stanie. Wypisuje GAL=… NUMER=… i pomiary z bazy.
 *   wp eval-file ~/odpowiedzi-staging.php stan <GAL> → odpowiedzi klienta w bazie (ile, ile nowych)
 *   wp eval-file ~/odpowiedzi-staging.php cleanup → sesja, historia, ustawienia i stan odczytu jak przed testem
 * Bez danych prawdziwych klientów (adresy @example.com). Bez declare(strict_types) — eval-file.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 ); // Ten skrypt niczego nie wysyła.
$stage  = (string) ( $args[0] ?? '' );
$nazwa  = 'TEST ODPOWIEDZI E2E — sesja 2026';
$folder = '/MójKadr/Wtyczki/FotoDostep/TEST sesja';
$adres  = 'fz-odp-e2e@example.com';
$obcy   = 'obcy-odp-e2e@example.com';
$kopia  = 'fz_e2e_odpowiedzi_kopia';
$tab    = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );
$sesja  = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );

/** Podrobiony Gmail: odpowiedzi serwera zapisane z góry w drugim końcu pary gniazd; [1] zostaje do odczytu poleceń. */
$gmail = static function ( string $odpowiedzi ): array {
	$p = stream_socket_pair( STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP );
	fwrite( $p[1], $odpowiedzi );
	stream_set_timeout( $p[0], 5 );
	return array( new FotoZlecenia_Imap( $p[0] ), $p[1] );
};
$polecenia = static function ( $serwer ): array {
	stream_set_blocking( $serwer, false );
	return array_map( static fn ( string $l ): string => (string) preg_replace( '/^(a\d+ LOGIN "[^"]*") .*/', '$1 "***"', $l ), explode( "\r\n", trim( (string) fread( $serwer, 65536 ) ) ) );
};
$fetch = static function ( int $nr, int $uid, string $element, string $literal ): string {
	return '* ' . $nr . ' FETCH (UID ' . $uid . ' INTERNALDATE "30-Nov-2026 19:20:11 +0100" ' . $element . ' {' . strlen( $literal ) . "}\r\n" . $literal . ")\r\n";
};
$naglowki = static function ( string $od, string $temat, string $mid ): string {
	return "From: =?UTF-8?Q?Rodzic_E2E?= <{$od}>\r\nSubject: =?UTF-8?B?" . base64_encode( $temat ) . "?=\r\nMessage-ID: <{$mid}>\r\n\r\n";
};

if ( 'prepare' === $stage ) {
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, $folder );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$teraz = current_time( 'mysql', true );
	$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => (int) $r['id'], 'code_id' => 0, 'status' => 'ordered', 'total' => 0, 'created_at' => $teraz ) );
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => (int) $wpdb->insert_id, 'gallery_id' => (int) $r['id'], 'kasa' => 'pak', 'kasa_order_id' => 0, 'status' => 'paid', 'paid_at' => $teraz, 'created_at' => $teraz ) );
	$gal   = (int) $wpdb->insert_id;
	$lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $gal ), 'limit' => 1 ) );
	$numer = is_wp_error( $lista ) || ! isset( $lista[0] ) ? '' : (string) $lista[0]['numer'];
	if ( '' === $numer ) {
		echo 'BŁĄD: zamówienie testowe nie wróciło z kontraktu FotoWyboru' . PHP_EOL;
		return;
	}
	// Wiadomość do klienta, na którą przyjdzie odpowiedź (jak po „Wyślij do klienta”).
	$wpdb->insert( FotoZlecenia_Wiadomosci::tabela(), array( 'galeria_id' => $gal, 'numer' => $numer, 'email' => $adres, 'tresc' => 'Zdjęcia gotowe do odbioru.', 'autor' => get_current_user_id(), 'wyslano' => '2026-11-30 17:00:00', 'ok' => 1 ) ); // Przed odpowiedzią (18:20 GMT).
	add_option( $kopia, array( 'opcja' => get_option( FotoZlecenia_Odpowiedzi::OPCJA, null ), 'stan' => get_option( FotoZlecenia_Odpowiedzi::STAN, null ) ), '', 'no' );
	FotoZlecenia_Odpowiedzi::zapisz_ustawienia( $adres, 'testhaslo', false );
	wp_clear_scheduled_hook( FotoZlecenia_Odpowiedzi::HAK ); // Staging nie ma crona, ale na wszelki wypadek nic nie dzwoni do Gmaila.
	echo 'GAL=' . $gal . PHP_EOL . 'NUMER=' . $numer . PHP_EOL;
	echo 'ustawienia: konto zapisane=' . (int) ( $adres === FotoZlecenia_Odpowiedzi::ustawienia()['login'] ) . ' hasło odszyfrowane=' . (int) ( 'testhaslo' === FotoZlecenia_Odpowiedzi::ustawienia()['haslo'] ) . ' hasło jawnie w bazie=' . (int) str_contains( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", FotoZlecenia_Odpowiedzi::OPCJA ) ), 'testhaslo' ) . PHP_EOL;

	// (1) cztery nowe maile.
	$temat = 'Re: Wiadomość do zamówienia #' . $numer . ' — Mój Kadr';
	$tresc = "Content-Type: multipart/alternative; boundary=\"b\"\r\n\r\n--b\r\nContent-Type: text/plain; charset=\"UTF-8\"\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode( "Dziękuję, odbiorę w piątek. Czy można dopłacić za odbitkę 20×30?\r\n\r\npon., 30 lis 2026 o 19:05 Mój Kadr <biuro@mojkadr.eu>\r\nnapisał(a):\r\n\r\n> Zdjęcia gotowe do odbioru.\r\n> Pozdrawiam\r\n" ) . "\r\n--b--\r\n";
	$nag   = array(
		201 => $naglowki( $adres, $temat, 'fz-odp-e2e-a@example.com' ),
		202 => $naglowki( $obcy, $temat, 'fz-odp-e2e-b@example.com' ),
		203 => $naglowki( $adres, 'Faktura za listopad', 'fz-odp-e2e-c@example.com' ),
		204 => $naglowki( $adres, $temat, 'fz-odp-e2e-a@example.com' ),
	);
	$odp = "* OK Gimap ready\r\na1 OK authenticated (Success)\r\n* OK [UIDVALIDITY 9] UIDs valid.\r\na2 OK [READ-ONLY] INBOX selected. (Success)\r\n* SEARCH 201 202 203 204\r\na3 OK SEARCH completed (Success)\r\n";
	foreach ( $nag as $uid => $n ) {
		$odp .= $fetch( $uid - 200, $uid, 'BODY[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)]', $n );
	}
	// Cały mail: nagłówki z FETCH nagłówków (bez kończącej je pustej linii) + Content-Type i treść — jeden blok nagłówków.
	$caly = static fn ( string $n ): string => rtrim( $n, "\r\n" ) . "\r\n" . $tresc;
	$odp .= "a4 OK Success\r\n" . $fetch( 1, 201, 'BODY[]<0>', $caly( $nag[201] ) ) . $fetch( 4, 204, 'BODY[]<0>', $caly( $nag[204] ) ) . "a5 OK Success\r\n";
	list( $imap, $serwer ) = $gmail( $odp );
	$w1 = FotoZlecenia_Odpowiedzi::sprawdz( $imap );
	$p1 = $polecenia( $serwer );
	$wiersze = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT email, tresc, od_klienta, nowa, autor, message_id FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE galeria_id = %d AND od_klienta = 1', $gal ), ARRAY_A );
	$stan    = FotoZlecenia_Odpowiedzi::stan();
	echo '(1) wynik: ' . $w1['komunikat'] . PHP_EOL;
	echo '(1) odpowiedzi w bazie=' . count( $wiersze ) . ' od_adresu_wiadomosci=' . (int) ( isset( $wiersze[0] ) && $adres === $wiersze[0]['email'] ) . ' nowa=' . (int) ( $wiersze[0]['nowa'] ?? 0 ) . ' autor=' . (int) ( $wiersze[0]['autor'] ?? -1 ) . ' tresc_bez_cytatu=' . (int) ( isset( $wiersze[0] ) && 'Dziękuję, odbiorę w piątek. Czy można dopłacić za odbitkę 20×30?' === $wiersze[0]['tresc'] ) . ' obcy_w_bazie=' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE email = %s', $obcy ) ) . PHP_EOL;
	echo '(1) stan: waznosc=' . (int) ( $stan['waznosc'] ?? 0 ) . ' ostatni=' . (int) ( $stan['ostatni'] ?? 0 ) . ' blad=„' . ( $stan['blad'] ?? '?' ) . '”' . PHP_EOL;
	echo '(1) polecenia do serwera:' . PHP_EOL . '    ' . implode( PHP_EOL . '    ', $p1 ) . PHP_EOL;

	// (2) nic nowego: serwer na „UID 205:*” oddaje ostatni stary.
	list( $imap, $serwer ) = $gmail( "* OK Gimap ready\r\na1 OK authenticated\r\n* OK [UIDVALIDITY 9] UIDs valid.\r\na2 OK [READ-ONLY]\r\n* SEARCH 204\r\na3 OK SEARCH completed\r\n" );
	$w2 = FotoZlecenia_Odpowiedzi::sprawdz( $imap );
	echo '(2) wynik: ' . $w2['komunikat'] . ' | polecenia: ' . implode( ' | ', $polecenia( $serwer ) ) . ' | odpowiedzi w bazie=' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE galeria_id = %d AND od_klienta = 1', $gal ) ) . PHP_EOL;

	// (3) złe hasło.
	list( $imap, $serwer3 ) = $gmail( "* OK Gimap ready\r\na1 NO [AUTHENTICATIONFAILED] Invalid credentials (Failure)\r\n" ); // Gniazdo „serwera” żyje do końca — inaczej to zamknięcie, nie odmowa.
	$w3 = FotoZlecenia_Odpowiedzi::sprawdz( $imap );
	echo '(3) ok=' . (int) $w3['ok'] . ' komunikat: ' . $w3['komunikat'] . ' | błąd w stanie=' . (int) ( $w3['komunikat'] === ( FotoZlecenia_Odpowiedzi::stan()['blad'] ?? '' ) ) . ' | ostatni bez zmian=' . (int) ( 204 === (int) ( FotoZlecenia_Odpowiedzi::stan()['ostatni'] ?? 0 ) ) . PHP_EOL;
	echo 'blokada MySQL wolna po sprawdzeniach=' . (int) $wpdb->get_var( "SELECT IS_FREE_LOCK('fotozlecenia_odpowiedzi')" ) . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	$gal = (int) ( $args[1] ?? 0 );
	echo 'odpowiedzi=' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE galeria_id = %d AND od_klienta = 1', $gal ) ) . ' nowe=' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE galeria_id = %d AND od_klienta = 1 AND nowa = 1', $gal ) ) . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	$g = $sesja();
	if ( $g ) {
		FotoZlecenia_Wiadomosci::zapomnij( array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . $tab( 'sale_orders' ) . ' WHERE gallery_id = %d', $g ) ) ) );
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE email IN (%s, %s)', $adres, $obcy ) );
	$k = get_option( $kopia, null );
	if ( is_array( $k ) ) {
		null === $k['opcja'] ? delete_option( FotoZlecenia_Odpowiedzi::OPCJA ) : update_option( FotoZlecenia_Odpowiedzi::OPCJA, $k['opcja'], false );
		null === $k['stan'] ? delete_option( FotoZlecenia_Odpowiedzi::STAN ) : update_option( FotoZlecenia_Odpowiedzi::STAN, $k['stan'], false );
		delete_option( $kopia );
	}
	wp_clear_scheduled_hook( FotoZlecenia_Odpowiedzi::HAK );
	echo 'sesja=' . (int) $sesja() . ' historia_testowa=' . (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE email IN (%s, %s)', $adres, $obcy ) ) . ' konto_w_ustawieniach=' . (int) ( '' !== FotoZlecenia_Odpowiedzi::ustawienia()['login'] ) . ' cron=' . (int) (bool) wp_next_scheduled( FotoZlecenia_Odpowiedzi::HAK ) . PHP_EOL;
}
