<?php
/**
 * Wspólna lista zamówień (2.4.0): zamówienia z galerii rozdzielone na „już są w sklepie” (kasa WooCommerce)
 * i osobne, filtry listy na zamówieniach z galerii, okno dat strony (każde na dokładnie jednej stronie) i wplatanie
 * po dacie między zamówienia sklepu.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-pjo-qnap-client.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-lista.php';

$gal = static function ( int $id, string $kasa, string $numer, string $status, string $utworzone, string $klient = 'Zosia K', string $sesja = 'Motylki — jesień 2026' ): array {
	return array( 'id' => $id, 'kasa' => $kasa, 'numer' => $numer, 'status' => $status, 'utworzone' => $utworzone, 'klient' => $klient, 'sesja' => $sesja, 'kwota' => 7500, 'linie' => array() );
};

/* --- rozdział */
$galerie = array(
	$gal( 1, 'woo', '2348', 'pending', '2026-11-24 10:00:00' ),
	$gal( 2, 'fc', '11', 'paid', '2026-11-24 09:00:00' ),
	$gal( 3, 'pak', 'P3', 'paid', '2026-11-23 09:00:00', 'Janek M', 'Przedszkole Bałtycka' ),
);
$r = FotoZlecenia_Lista::rozdziel( $galerie, array() );
t_assert( 'zamówienie z galerii w kasie Woo = wiersz sklepu (oznaczenie, nie drugi wiersz)', array( count( $r['w_woo'] ), $r['w_woo'][ (string) 2348 ]['id'] ?? null, array_column( $r['osobne'], 'id' ) ), array( 1, 1, array( 2, 3 ) ) );
t_assert( 'filtr statusu sklepu: „w trakcie realizacji” = opłacone z galerii', array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'status' => 'wc-processing' ) )['osobne'], 'id' ), array( 2, 3 ) );
t_assert( 'filtr statusu sklepu: „wstrzymane” = czeka na wpłatę (FC bez wpłaty nie ma tu nic)', FotoZlecenia_Lista::rozdziel( $galerie, array( 'status' => 'wc-on-hold' ) )['osobne'], array() );
t_assert( 'szukaj: po dziecku, sesji i numerze z „#”, bez wielkości liter', array( array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => 'janek' ) )['osobne'], 'id' ), array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => 'BAŁTYCKA' ) )['osobne'], 'id' ), array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => '#11' ) )['osobne'], 'id' ) ), array( array( 3 ), array( 3 ), array( 2 ) ) );
t_assert( 'error: filtr „chce FV” → bez zamówień z galerii (nie mają FV); status bez odpowiednika (np. własny) → nic', array( FotoZlecenia_Lista::rozdziel( $galerie, array( 'wants_invoice' => '1' ) )['osobne'], FotoZlecenia_Lista::rozdziel( $galerie, array( 'status' => 'wc-checkout-draft' ) )['osobne'] ), array( array(), array() ) );
t_assert( 'filtr nie wyrzuca oznaczenia wiersza sklepu (sklep filtruje swoje wiersze sam)', isset( FotoZlecenia_Lista::rozdziel( $galerie, array( 'wants_invoice' => '1', 'search' => 'nic' ) )['w_woo'][ (string) 2348 ] ), true );

/* --- zakres dat filtra (znaczniki czasu w strefie strony) */
$tz = new DateTimeZone( 'Europe/Warsaw' );
t_assert( 'zakres dat: od północy „Od” do 23:59:59 „Do” w strefie strony (CET = UTC+1)', FotoZlecenia_Lista::zakres_dat( '2026-11-01', '2026-11-25', $tz ), gmmktime( 23, 0, 0, 10, 31, 2026 ) . '...' . gmmktime( 22, 59, 59, 11, 25, 2026 ) );
t_assert( 'zakres dat: tylko „Od” → „>=”, tylko „Do” → „<=”', array( FotoZlecenia_Lista::zakres_dat( '2026-11-01', '', $tz ), FotoZlecenia_Lista::zakres_dat( '', '2026-11-25', $tz ) ), array( '>=' . gmmktime( 23, 0, 0, 10, 31, 2026 ), '<=' . gmmktime( 22, 59, 59, 11, 25, 2026 ) ) );
t_assert( 'error: data nie istnieje (31.02), inny zapis, doklejony tekst → bez tej granicy; obie złe → bez zakresu', array( FotoZlecenia_Lista::zakres_dat( '2026-02-31', '2026-11-25', $tz ), FotoZlecenia_Lista::zakres_dat( '25.11.2026', "2026-11-25' OR 1", $tz ) ), array( '<=' . gmmktime( 22, 59, 59, 11, 25, 2026 ), null ) );

/* --- komunikat po „Usuń zaznaczone” (2.5.0) */
t_assert( 'usuwanie: kosz Woo z podpowiedzią, gdzie przywrócić, i liczba usuniętych z galerii', FotoZlecenia_Lista::podsumowanie_usuwania( 2, array(), array( 'usuniete' => array( 5, 6, 7 ), 'bledy' => array() ) ), 'Do kosza WooCommerce: 2 (przywrócisz w WooCommerce → Zamówienia → Kosz). Usunięte zamówienia z galerii: 3.' );
t_assert( 'error: każda odmowa z numerem i powodem (np. Fluent Cart nie usuwa opłaconego)', FotoZlecenia_Lista::podsumowanie_usuwania( 0, array( 2350 => 'WooCommerce nie przeniósł zamówienia do kosza.' ), array( 'usuniete' => array(), 'bledy' => array( '29' => 'Order 29 cannot be deleted due to its current payment status: paid.', 'P61' => 'Nie ma takiego zamówienia z galerii.' ) ) ), 'Nie usunięto #2350: WooCommerce nie przeniósł zamówienia do kosza. Nie usunięto zamówienia z galerii #29: Order 29 cannot be deleted due to its current payment status: paid. Nie usunięto zamówienia z galerii #P61: Nie ma takiego zamówienia z galerii.' );
t_assert( 'nic nie przeszło i nic nie odmówiło → „Nic nie usunięto.”', FotoZlecenia_Lista::podsumowanie_usuwania( 0, array(), array( 'usuniete' => array(), 'bledy' => array() ) ), 'Nic nie usunięto.' );

/* --- czas i okno strony */
t_assert( 'czas z bazy FotoWyboru = GMT', FotoZlecenia_Lista::ts( '2026-11-24 10:00:00' ), gmmktime( 10, 0, 0, 11, 24, 2026 ) );
t_assert( 'error: nieczytelna data → 0 (na koniec listy, nie wywraca strony)', FotoZlecenia_Lista::ts( 'jutro rano?' ), 0 );
// Sklep: 5 zamówień o czasach 50, 40, 30, 20, 10; 2 na stronę → strony [50,40] [30,20] [10].
$okna = array( array( null, 40 ), array( 40, 20 ), array( 20, null ) );
$na_stronie = static function ( int $ts ) use ( $okna ): array {
	return array_keys( array_filter( $okna, static fn ( array $o ): bool => FotoZlecenia_Lista::w_oknie( $ts, $o[0], $o[1] ) ) );
};
t_assert( 'okno: każde zamówienie z galerii na dokładnie jednej stronie (nowsze od wszystkich, równe granicy, między, starsze od wszystkich)', array_map( $na_stronie, array( 99, 40, 35, 20, 15, 1 ) ), array( array( 0 ), array( 0 ), array( 1 ), array( 1 ), array( 2 ), array( 2 ) ) );
t_assert( 'okno: sklep bez zamówień w zakresie (jedna strona, bez granic) → wszystkie z galerii', FotoZlecenia_Lista::w_oknie( 5, null, null ), true );

/* --- wplatanie po dacie */
$woo = array( array( 'ts' => FotoZlecenia_Lista::ts( '2026-11-24 12:00:00' ), 'dane' => 'W1' ), array( 'ts' => FotoZlecenia_Lista::ts( '2026-11-24 08:00:00' ), 'dane' => 'W2' ) );
$wiersze = FotoZlecenia_Lista::wplec( $woo, array( $gal( 7, 'fc', '7', 'paid', '2026-11-20 08:00:00' ), $gal( 5, 'fc', '5', 'paid', '2026-11-24 13:00:00' ), $gal( 6, 'fc', '6', 'paid', '2026-11-24 08:00:00' ) ) );
t_assert( 'wplatanie: najnowsze z galerii przed sklepem, równe po wierszu sklepu, starsze na końcu', array_map( static fn ( array $w ): string => 'woo' === $w['typ'] ? $w['dane'] : 'G' . $w['dane']['id'], $wiersze ), array( 'G5', 'W1', 'W2', 'G6', 'G7' ) );
t_assert( 'wplatanie: strona bez zamówień sklepu = same zamówienia z galerii od najnowszego', array_map( static fn ( array $w ): int => $w['dane']['id'], FotoZlecenia_Lista::wplec( array(), array( $gal( 1, 'fc', '1', 'paid', '2026-11-01 08:00:00' ), $gal( 2, 'fc', '2', 'paid', '2026-11-02 08:00:00' ) ) ) ), array( 2, 1 ) );
