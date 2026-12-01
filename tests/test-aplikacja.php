<?php
/**
 * Aplikacja na telefon (2.8.0) — czysta logika: kod parowania (alfabet bez mylących znaków, wpisany z myślnikiem
 * i małymi literami), token urządzenia, okres przychodu (miesiąc, poprzedni, rok, własny zakres z kontrolą dat),
 * podsumowanie w groszach i karta wpłaty bez ścieżek NAS-a. Parowanie, API i ekran: E2E (tests/e2e/aplikacja.e2e.js).
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-aplikacja.php';

/* --- kod parowania */
$sekwencja = array( 0, 1, 2, 3, 30, 29, 28, 27 );
$k = FotoZlecenia_Aplikacja::kod( static function () use ( &$sekwencja ) { return array_shift( $sekwencja ); } );
t_assert( 'kod: 8 znaków z alfabetu, na ekranie z myślnikiem po 4', array( $k, FotoZlecenia_Aplikacja::kod_na_ekran( $k ) ), array( 'ABCD9876', 'ABCD-9876' ) );
$losowe = array_map( static fn () => FotoZlecenia_Aplikacja::kod(), range( 1, 200 ) );
t_assert( 'kod losowy (200 prób): zawsze 8 znaków, nigdy O, 0, I, 1, L', array( count( array_filter( $losowe, static fn ( $k ) => 1 === preg_match( '/^[A-Z2-9]{8}\z/', $k ) ) ), preg_match( '/[O0I1L]/', implode( '', $losowe ) ) ), array( 200, 0 ) );
t_assert( 'kod wklejony z końcowym enterem → przyjęty (odstępy usuwane przed sprawdzeniem)', FotoZlecenia_Aplikacja::normalizuj_kod( "ABCD9876\n" ), 'ABCD9876' );
t_assert( 'wpisany kod: małe litery, myślnik i spacje → postać do porównania', array( FotoZlecenia_Aplikacja::normalizuj_kod( ' abcd-9876 ' ), FotoZlecenia_Aplikacja::normalizuj_kod( 'ABCD 9876' ) ), array( 'ABCD9876', 'ABCD9876' ) );
t_assert( 'error: za krótki, za długi, znak spoza alfabetu (O, 1), tablica, null → pusty', array_map( array( 'FotoZlecenia_Aplikacja', 'normalizuj_kod' ), array( 'ABCD987', 'ABCD98765', 'ABCD-98O6', 'ABCD-9871', array( 'ABCD9876' ), null ) ), array_fill( 0, 6, '' ) );

/* --- token */
t_assert( 'token: 64 znaki hex', FotoZlecenia_Aplikacja::token_poprawny( str_repeat( 'a1', 32 ) ), true );
t_assert( 'error: token krótszy, z wielkimi literami, z doklejonym tekstem, nie-tekst', array( FotoZlecenia_Aplikacja::token_poprawny( str_repeat( 'a', 63 ) ), FotoZlecenia_Aplikacja::token_poprawny( str_repeat( 'A', 64 ) ), FotoZlecenia_Aplikacja::token_poprawny( str_repeat( 'a', 64 ) . "\n" ), FotoZlecenia_Aplikacja::token_poprawny( 123 ) ), array( false, false, false, false ) );
t_assert( 'w bazie skrót SHA-256, nie token', FotoZlecenia_Aplikacja::skrot( 'abc' ), 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad' );

/* --- okres przychodu */
$dzis = new DateTimeImmutable( '2026-11-30' );
t_assert( 'okres: ten miesiąc do dziś, poprzedni cały, rok od 1 stycznia', array( FotoZlecenia_Aplikacja::okres( 'miesiac', $dzis ), FotoZlecenia_Aplikacja::okres( 'poprzedni', $dzis ), FotoZlecenia_Aplikacja::okres( 'rok', $dzis ) ), array( array( '2026-11-01', '2026-11-30' ), array( '2026-10-01', '2026-10-31' ), array( '2026-01-01', '2026-11-30' ) ) );
t_assert( 'poprzedni miesiąc z 31 marca = cały luty (nie „31 lutego” → marzec)', FotoZlecenia_Aplikacja::okres( 'poprzedni', new DateTimeImmutable( '2027-03-31' ) ), array( '2027-02-01', '2027-02-28' ) );
t_assert( 'własny zakres: daty przechodzą', FotoZlecenia_Aplikacja::okres( 'zakres', $dzis, '2025-04-01', '2026-03-31' ), array( '2025-04-01', '2026-03-31' ) );
t_assert( 'error: zakres odwrotny, 31.02, inny zapis, doklejony SQL, ponad 400 dni, nieznany rodzaj → null', array( FotoZlecenia_Aplikacja::okres( 'zakres', $dzis, '2026-11-30', '2026-11-01' ), FotoZlecenia_Aplikacja::okres( 'zakres', $dzis, '2026-02-31', '2026-03-31' ), FotoZlecenia_Aplikacja::okres( 'zakres', $dzis, '01.11.2026', '2026-11-30' ), FotoZlecenia_Aplikacja::okres( 'zakres', $dzis, "2026-11-01' OR 1", '2026-11-30' ), FotoZlecenia_Aplikacja::okres( 'zakres', $dzis, '2024-01-01', '2026-11-30' ), FotoZlecenia_Aplikacja::okres( 'tydzien', $dzis ) ), array_fill( 0, 6, null ) );

/* --- podsumowanie */
$p = FotoZlecenia_Aplikacja::podsumowanie( array(
	'sklep'    => array( array( 'total_gross' => 0.1 ), array( 'total_gross' => 0.29 ) ),
	'galerie'  => array( array( 'total_gross' => 150.0 ), array( 'total_gross' => 75.5 ) ),
	'archiwum' => array(),
) );
t_assert( 'podsumowanie: grosze bez błędu zaokrągleń (0,29 zł × 100 w float = 28,999… → 29 gr), liczba zamówień, puste źródło = 0', $p, array( 'razem' => 22589, 'liczba' => 4, 'zrodla' => array( 'sklep' => array( 'kwota' => 39, 'liczba' => 2 ), 'galerie' => array( 'kwota' => 22550, 'liczba' => 2 ), 'archiwum' => array( 'kwota' => 0, 'liczba' => 0 ) ) ) );

/* --- karta wpłaty */
$zam = array( 'id' => 12, 'numer' => '81', 'kwota' => 15000, 'klient' => 'Zosia K', 'sesja' => 'Motylki — zima', 'folder' => '/MójKadr/SESJE/x', 'linie' => array(
	array( 'rodzaj' => 'pakiet', 'sztuki' => 1, 'zdjecia' => array() ),
	array( 'rodzaj' => 'odbitka', 'sztuki' => 3, 'zdjecia' => array( array( 'plik' => 'a.jpg' ) ) ),
	array( 'rodzaj' => 'cyfrowa', 'sztuki' => 1, 'zdjecia' => array( array( 'plik' => 'a.jpg' ) ) ),
) );
$w = FotoZlecenia_Aplikacja::wplata( $zam, '30.11 14:05' );
t_assert( 'wpłata: numer, kwota, dziecko, sesja, wersja cyfrowa w zamówieniu, sztuki bez samej ceny pakietu', $w, array( 'id' => 12, 'numer' => '81', 'kwota' => 15000, 'klient' => 'Zosia K', 'sesja' => 'Motylki — zima', 'kiedy' => '30.11 14:05', 'cyfrowa' => true, 'pozycji' => 4 ) );
t_assert( 'error: karta wpłaty bez folderu i plików z NAS-a (nic z linii nie wychodzi do telefonu)', array( isset( $w['folder'] ), isset( $w['linie'] ), str_contains( wp_json_encode_test( $w ), 'a.jpg' ) ), array( false, false, false ) );
t_assert( 'zamówienie bez wersji cyfrowej → cyfrowa = false', FotoZlecenia_Aplikacja::wplata( array( 'id' => 1, 'numer' => '2', 'kwota' => 100, 'klient' => '', 'sesja' => '', 'linie' => array( array( 'rodzaj' => 'odbitka', 'sztuki' => 2 ) ) ), '' )['cyfrowa'], false );

function wp_json_encode_test( $v ): string {
	return (string) json_encode( $v, JSON_UNESCAPED_UNICODE );
}
