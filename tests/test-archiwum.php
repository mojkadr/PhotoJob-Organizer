<?php
/**
 * Stare zamówienia (2.6.0): paczka eksportu starego sklepu → wiersze archiwum FotoZleceń, bez zamówień WooCommerce
 * i Fluent Carta. Kwoty z bazy (decimal jako tekst) na grosze bez float, wiersz z rekordu paczki, plan wgrania
 * (nowe / zmienione / bez zmian), status zmieniony w FotoZleceniach przeżywa ponowne wgranie, sumy kontrolne paczki.
 * Dane w testach zmyślone.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-archiwum.php';

/* --- kwoty */
t_assert( 'kwota z bazy Woo: „85.00000000” = 8500 gr, „12.5” = 1250, „0” = 0', array( FotoZlecenia_Archiwum::grosze( '85.00000000' ), FotoZlecenia_Archiwum::grosze( '12.5' ), FotoZlecenia_Archiwum::grosze( '0' ) ), array( 8500, 1250, 0 ) );
t_assert( 'zaokrąglenie trzeciego miejsca: „10.005” = 1001, „10.004” = 1000', array( FotoZlecenia_Archiwum::grosze( '10.005' ), FotoZlecenia_Archiwum::grosze( '10.004' ) ), array( 1001, 1000 ) );
t_assert( 'error: pusto, null, tekst, przecinek, ujemna → 0', array( FotoZlecenia_Archiwum::grosze( '' ), FotoZlecenia_Archiwum::grosze( null ), FotoZlecenia_Archiwum::grosze( 'abc' ), FotoZlecenia_Archiwum::grosze( '12,50' ), FotoZlecenia_Archiwum::grosze( '-5.00' ) ), array( 0, 0, 0, 0, 0 ) );

/* --- wiersz archiwum z rekordu paczki (kształt jak w tools/sesje-eksport/README.md repo fotopanel) */
$rekord = static function ( array $zmiany = array() ): array {
	return array_replace_recursive(
		array(
			'id'          => 15330,
			'order'       => array( 'id' => 15330, 'status' => 'wc-completed', 'currency' => 'PLN', 'tax_amount' => '0.00000000', 'total_amount' => '95.00000000', 'billing_email' => 'anna.test@example.invalid', 'date_created_gmt' => '2026-06-12 08:15:00', 'payment_method' => 'bacs', 'payment_method_title' => 'Przelew bankowy', 'customer_note' => 'Proszę o fakturę' ),
			'addresses'   => array(
				array( 'address_type' => 'shipping', 'first_name' => 'Ktoś', 'last_name' => 'Inny', 'email' => '', 'phone' => '' ),
				array( 'address_type' => 'billing', 'first_name' => 'Anna', 'last_name' => 'Testowa', 'email' => 'inny@example.invalid', 'phone' => '500 600 700' ),
			),
			'operational' => array( 'date_paid_gmt' => '2026-06-13 10:00:00' ),
			'items'       => array(
				array( 'name' => 'IMG_0001_Kowalski', 'type' => 'line_item', 'meta' => array( array( '_qty', '2' ), array( '_line_total', '80.00000000' ), array( '_line_tax', '0' ), array( 'Wydruk odbitki', '15x23' ), array( 'Ilość dodatkowych odbitek 15x23cm', '1' ), array( '_ada_access_password', 'tajne' ), array( '_wapf_meta', 'a:1:{}' ) ) ),
				array( 'name' => 'Odbiór w przedszkolu', 'type' => 'shipping', 'meta' => array( array( 'cost', '15.00' ), array( 'total_tax', '0' ), array( 'method_id', 'local_pickup' ) ) ),
				array( 'name' => 'Kupon', 'type' => 'coupon', 'meta' => array() ),
			),
			'pjo'         => array( array( 'print_batch' => '26ZiNMW1', 'wants_invoice' => '1' ) ),
		),
		$zmiany
	);
};
$w = FotoZlecenia_Archiwum::wiersz( $rekord(), 'sesje.mojkadr.eu' );
t_assert( 'wiersz: numer, daty GMT, status, kwoty w groszach, płatność po polsku', array( $w['zrodlo'], $w['numer'], $w['utworzone'], $w['oplacone'], $w['status'], $w['kwota'], $w['podatek'], $w['waluta'], $w['platnosc'] ), array( 'sesje.mojkadr.eu', 15330, '2026-06-12 08:15:00', '2026-06-13 10:00:00', 'wc-completed', 9500, 0, 'PLN', 'przelew' ) );
t_assert( 'klient z adresu rozliczeniowego (nie z wysyłki), e-mail zamówienia, telefon, uwagi, paczka druku i FV z PhotoJoba', array( $w['klient'], $w['email'], $w['telefon'], $w['uwagi'], $w['druk'], $w['faktura'] ), array( 'Anna Testowa', 'anna.test@example.invalid', '500 600 700', 'Proszę o fakturę', '26ZiNMW1', 1 ) );
t_assert(
	'pozycje: zdjęcie z ilością, kwotą i widocznymi opcjami; wysyłka z kosztem; kupon pominięty; ukryte pola (hasło dostępu, WAPF) nie wchodzą',
	json_decode( $w['pozycje'], true ),
	array(
		array( 'rodzaj' => 'line_item', 'nazwa' => 'IMG_0001_Kowalski', 'sztuki' => 2, 'kwota' => 8000, 'opcje' => array( 'Wydruk odbitki' => '15x23', 'Ilość dodatkowych odbitek 15x23cm' => '1' ) ),
		array( 'rodzaj' => 'shipping', 'nazwa' => 'Odbiór w przedszkolu', 'sztuki' => 1, 'kwota' => 1500, 'opcje' => array() ),
	)
);
$wapf = FotoZlecenia_Archiwum::wiersz( $rekord( array( 'items' => array( 0 => array( 'meta' => array( 3 => array( 'Wydruk odbitki', '15x23cm (<span class="woocommerce-Price-amount amount"><bdi>25,00&nbsp;<span class="woocommerce-Price-currencySymbol" translate="no">zł</span></bdi></span>)' ), 4 => array( 'Ilość dodatkowych odbitek 15x23cm', "1 (<span class=\"amount\"><bdi>10,00\u{a0}zł</bdi></span>)" ) ) ) ) ) ), 'sesje.mojkadr.eu' );
t_assert( '2.6.1: opcje z WAPF bez HTML-a ceny — „15x23cm (25,00 zł)”, twarda spacja jako zwykła', json_decode( $wapf['pozycje'], true )[0]['opcje'], array( 'Wydruk odbitki' => '15x23cm (25,00 zł)', 'Ilość dodatkowych odbitek 15x23cm' => '1 (10,00 zł)' ) );
t_assert( 'skrót: ten sam rekord → ten sam skrót; inny status → inny', array( $w['skrot'] === FotoZlecenia_Archiwum::wiersz( $rekord(), 'sesje.mojkadr.eu' )['skrot'], $w['skrot'] === FotoZlecenia_Archiwum::wiersz( $rekord( array( 'order' => array( 'status' => 'wc-on-hold' ) ) ), 'sesje.mojkadr.eu' )['skrot'], 40 === strlen( $w['skrot'] ) ), array( true, false, true ) );
$bez = FotoZlecenia_Archiwum::wiersz( $rekord( array( 'order' => array( 'billing_email' => '', 'payment_method' => 'xyz', 'payment_method_title' => '' ), 'addresses' => array( 1 => array( 'first_name' => '', 'last_name' => '' ) ), 'operational' => array( 'date_paid_gmt' => null ), 'pjo' => array( array( 'print_batch' => null, 'wants_invoice' => '0' ) ) ) ), 'sesje.mojkadr.eu' );
t_assert( 'braki: e-mail z adresu, klient = e-mail, płatność = kod, bez daty wpłaty i paczki', array( $bez['email'], $bez['klient'], $bez['platnosc'], $bez['oplacone'], $bez['druk'], $bez['faktura'] ), array( 'inny@example.invalid', 'inny@example.invalid', 'xyz', null, '', 0 ) );
t_assert(
	'error: rekord bez numeru, bez daty albo z datą nie do odczytania → null (pominięty, nie zapisany byle jak)',
	array( FotoZlecenia_Archiwum::wiersz( $rekord( array( 'id' => 0 ) ), 'x' ), FotoZlecenia_Archiwum::wiersz( $rekord( array( 'order' => array( 'date_created_gmt' => '' ) ) ), 'x' ), FotoZlecenia_Archiwum::wiersz( $rekord( array( 'order' => array( 'date_created_gmt' => '12.06.2026' ) ) ), 'x' ), FotoZlecenia_Archiwum::wiersz( array( 'id' => 5 ), 'x' ) ),
	array( null, null, null, null )
);

/* --- plan wgrania: nowe / zmienione / bez zmian / błędne, po miesiącach */
$r1    = $rekord();
$r2    = $rekord( array( 'id' => 15331, 'order' => array( 'id' => 15331, 'date_created_gmt' => '2026-07-01 09:00:00' ) ) );
$r3    = $rekord( array( 'id' => 15332, 'order' => array( 'id' => 15332, 'date_created_gmt' => '2025-12-03 18:00:00' ) ) );
$znane = array( 15330 => FotoZlecenia_Archiwum::wiersz( $r1, 'sesje.mojkadr.eu' )['skrot'], 15331 => 'stary-skrot' );
$plan  = FotoZlecenia_Archiwum::plan( array( $r1, $r2, $r3, array( 'id' => 0 ) ), 'sesje.mojkadr.eu', $znane );
t_assert( 'plan: 15332 nowe, 15331 zmienione w starym sklepie, 15330 bez zmian, 1 błędny rekord', array( array_column( $plan['nowe'], 'numer' ), array_column( $plan['zmienione'], 'numer' ), $plan['bez_zmian'], $plan['bledne'] ), array( array( 15332 ), array( 15331 ), 1, 1 ) );
t_assert( 'plan: liczby po miesiącach (czas polski z GMT nie jest tu potrzebny — miesiąc z daty GMT)', $plan['miesiace'], array( '2025-12' => 1, '2026-06' => 1, '2026-07' => 1 ) );
t_assert( 'error: pusta paczka → zero wszystkiego', FotoZlecenia_Archiwum::plan( array(), 'x', array() ), array( 'nowe' => array(), 'zmienione' => array(), 'bez_zmian' => 0, 'bledne' => 0, 'miesiace' => array() ) );

/* --- filtry listy „Zamówienia” na wierszach archiwum */
$a = array( 'numer' => '15330', 'klient' => 'Anna Testowa', 'email' => 'anna.test@example.invalid', 'status' => 'wc-on-hold', 'status_lokalny' => 'wc-completed', 'faktura' => '1' );
t_assert( 'filtr statusu po statusie obowiązującym (zmienionym w panelu), szukaj po numerze z „#”, kliencie i e-mailu', array( FotoZlecenia_Archiwum::pasuje( $a, array( 'status' => 'wc-completed' ) ), FotoZlecenia_Archiwum::pasuje( $a, array( 'search' => '#15330' ) ), FotoZlecenia_Archiwum::pasuje( $a, array( 'search' => 'TESTOWA' ) ), FotoZlecenia_Archiwum::pasuje( $a, array( 'search' => 'anna.test@' ) ), FotoZlecenia_Archiwum::pasuje( $a, array( 'wants_invoice' => '1' ) ) ), array( true, true, true, true, true ) );
t_assert( 'error: inny status (także stary ze sklepu), inna fraza, „bez FV” przy zamówieniu z FV → nie pasuje', array( FotoZlecenia_Archiwum::pasuje( $a, array( 'status' => 'wc-on-hold' ) ), FotoZlecenia_Archiwum::pasuje( $a, array( 'search' => 'Kowalska' ) ), FotoZlecenia_Archiwum::pasuje( $a, array( 'wants_invoice' => '0' ) ) ), array( false, false, false ) );

/* --- raport księgowy: wiersz archiwum w kształcie wiersza sklepu */
t_assert(
	'raport: data (już w czasie strony), numer, status po polsku, netto = brutto − VAT, płatność z podpisem źródła',
	FotoZlecenia_Archiwum::do_raportu( array( 'numer' => '15330', 'status' => 'wc-completed', 'status_lokalny' => null, 'klient' => 'Anna Testowa', 'kwota' => '9500', 'podatek' => '500', 'platnosc' => 'przelew', 'zrodlo' => 'sesje.mojkadr.eu' ), '2026-06-12' ),
	array( 'date_purchase' => '2026-06-12', 'order_number' => '15330', 'status' => 'Zrealizowane', 'customer' => 'Anna Testowa', 'revenue_net' => 90.0, 'total_gross' => 95.0, 'payment_method' => 'przelew — archiwum sesje.mojkadr.eu' )
);

/* --- raport księgowy: zamówienia z galerii (Fluent Cart, pakiet z góry) — dotąd raport widział tylko WooCommerce */
require_once dirname( __DIR__ ) . '/includes/class-fz-galerie.php';
$zg = array( 'numer' => '34', 'kasa' => 'fc', 'status' => 'paid', 'klient' => 'Zosia K, Janek K', 'kwota' => 12550, 'sesja' => 'Motylki — zima 2026' );
t_assert(
	'raport: opłacone z galerii — numer z kasy, netto = brutto (kasa galerii bez VAT), płatność z podpisem sesji',
	FotoZlecenia_Galerie::do_raportu( $zg, '2026-12-03' ),
	array( 'date_purchase' => '2026-12-03', 'order_number' => '34', 'status' => 'Opłacone', 'customer' => 'Zosia K, Janek K', 'revenue_net' => 125.5, 'total_gross' => 125.5, 'payment_method' => 'Fluent Cart — galeria Motylki — zima 2026' )
);
t_assert( 'error: czeka na wpłatę, anulowane i zapłacone w kasie Woo (są już w raporcie jako zamówienie sklepu) → null', array( FotoZlecenia_Galerie::do_raportu( array( 'status' => 'pending' ) + $zg, '2026-12-03' ), FotoZlecenia_Galerie::do_raportu( array( 'status' => 'cancelled' ) + $zg, '2026-12-03' ), FotoZlecenia_Galerie::do_raportu( array( 'kasa' => 'woo' ) + $zg, '2026-12-03' ) ), array( null, null, null ) );

/* --- paczka na serwerze: sumy kontrolne, źródło z manifestu, nazwa katalogu */
require_once dirname( __DIR__ ) . '/includes/class-fz-archiwum-paczki.php';
$h = str_repeat( 'a', 64 );
t_assert( 'SUMY.sha256 (format sha256sum, także z „*” trybu binarnego) → plik → suma', FotoZlecenia_Archiwum_Paczki::sumy( "{$h}  zamowienia.json\n" . str_repeat( 'b', 64 ) . " *manifest.json\nśmieci\n" ), array( 'zamowienia.json' => $h, 'manifest.json' => str_repeat( 'b', 64 ) ) );
t_assert( 'suma zgodna → bez błędu', FotoZlecenia_Archiwum_Paczki::blad_sumy( $h, array( 'zamowienia.json' => $h ) ), '' );
t_assert(
	'error: inna suma (plik niepełny po kopiowaniu) albo brak pliku w SUMY → komunikat, paczka się nie wgra',
	array( FotoZlecenia_Archiwum_Paczki::blad_sumy( str_repeat( 'c', 64 ), array( 'zamowienia.json' => $h ) ), FotoZlecenia_Archiwum_Paczki::blad_sumy( $h, array() ) ),
	array( 'Plik zamowienia.json ma inną sumę kontrolną niż w SUMY.sha256 — paczka jest niepełna albo zmieniona. Skopiuj ją jeszcze raz.', 'Brak sumy kontrolnej zamowienia.json w SUMY.sha256 — paczka niepełna.' )
);
t_assert( 'źródło z manifestu: sam adres sklepu bez https i ukośnika', array( FotoZlecenia_Archiwum_Paczki::zrodlo( array( 'source' => array( 'site' => 'https://sesje.mojkadr.eu/' ) ) ), FotoZlecenia_Archiwum_Paczki::zrodlo( array( 'source' => array( 'site' => 'http://Sklep.Example.pl' ) ) ) ), array( 'sesje.mojkadr.eu', 'sklep.example.pl' ) );
t_assert( 'error: manifest bez adresu → „nieznane źródło”', array( FotoZlecenia_Archiwum_Paczki::zrodlo( array() ), FotoZlecenia_Archiwum_Paczki::zrodlo( array( 'source' => array( 'site' => 'nie-adres' ) ) ) ), array( 'nieznane źródło', 'nieznane źródło' ) );
t_assert( 'nazwa paczki: tylko „RRRRMMDD-GGMMSS” (bez ../ i innych katalogów)', array_map( array( 'FotoZlecenia_Archiwum_Paczki', 'nazwa_ok' ), array( '20261128-180726', '../20261128-180726', '20261128-180726.w-toku', '' ) ), array( true, false, false, false ) );

/* --- status: zmieniony w FotoZleceniach wygrywa ze starym sklepem */
t_assert( 'status zmieniony w FotoZleceniach wygrywa; bez zmiany — status ze starego sklepu', array( FotoZlecenia_Archiwum::status( array( 'status' => 'wc-on-hold', 'status_lokalny' => 'wc-completed' ) ), FotoZlecenia_Archiwum::status( array( 'status' => 'wc-on-hold', 'status_lokalny' => null ) ), FotoZlecenia_Archiwum::status( array( 'status' => 'wc-on-hold', 'status_lokalny' => '' ) ) ), array( 'wc-completed', 'wc-on-hold', 'wc-on-hold' ) );
t_assert( 'zmiana statusu z panelu: tylko statusy z listy', array( FotoZlecenia_Archiwum::status_z_formularza( 'wc-completed' ), FotoZlecenia_Archiwum::status_z_formularza( 'wc-cancelled' ) ), array( 'wc-completed', 'wc-cancelled' ) );
t_assert( 'error: status spoza listy albo podsunięty SQL → null (nic nie zapisujemy)', array( FotoZlecenia_Archiwum::status_z_formularza( 'completed' ), FotoZlecenia_Archiwum::status_z_formularza( "wc-completed' OR 1" ), FotoZlecenia_Archiwum::status_z_formularza( '' ) ), array( null, null, null ) );
t_assert( 'przychód: zrealizowane i w realizacji tak, wstrzymane i anulowane nie (jak sklep w raporcie)', array_map( array( 'FotoZlecenia_Archiwum', 'oplacone' ), array( array( 'status' => 'wc-completed' ), array( 'status' => 'wc-on-hold', 'status_lokalny' => 'wc-processing' ), array( 'status' => 'wc-on-hold' ), array( 'status' => 'wc-completed', 'status_lokalny' => 'wc-cancelled' ) ) ), array( true, true, false, false ) );

/* --- 2.13.0: bez dubla „Zrealizowane” / „↺ jak w starym sklepie (Zrealizowane)” */
t_assert( 'zmieniony: tylko gdy status z panelu różni się od statusu ze sklepu', array( FotoZlecenia_Archiwum::zmieniony( array( 'status' => 'wc-on-hold', 'status_lokalny' => 'wc-completed' ) ), FotoZlecenia_Archiwum::zmieniony( array( 'status' => 'wc-completed', 'status_lokalny' => 'wc-completed' ) ), FotoZlecenia_Archiwum::zmieniony( array( 'status' => 'wc-completed', 'status_lokalny' => null ) ), FotoZlecenia_Archiwum::zmieniony( array( 'status' => 'wc-completed', 'status_lokalny' => '' ) ) ), array( true, false, false, false ) );
t_assert( 'zapis: status taki jak w starym sklepie = brak własnej zmiany (null); inny zostaje', array( FotoZlecenia_Archiwum::status_do_zapisu( 'wc-completed', array( 'status' => 'wc-completed' ) ), FotoZlecenia_Archiwum::status_do_zapisu( 'wc-processing', array( 'status' => 'wc-completed' ) ) ), array( null, 'wc-processing' ) );
t_assert( 'error: zapis spoza listy → null (nic nie nadpisuje statusu ze sklepu)', FotoZlecenia_Archiwum::status_do_zapisu( 'ze-sklepu', array( 'status' => 'wc-completed' ) ), null );
