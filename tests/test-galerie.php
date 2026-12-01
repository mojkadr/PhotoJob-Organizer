<?php
/**
 * Zamówienia z galerii FotoWyboru: plan druku (te same foldery i nazwy co WooCommerce), dodatki, wersja cyfrowa bez
 * druku, propozycje wpłat z wyciągu, zasady „Potwierdź wpłatę”, kopia na NAS przez atrapę klienta (powtórka bez dubli),
 * numery zamówień w rekordzie paczki. Do tego charakterystyka nazewnictwa paczki z WooCommerce (WAPF), które się nie zmienia.
 */

declare(strict_types=1);

if ( ! function_exists( '__' ) ) {
	function __( string $t, string $d = '' ): string { return $t; }
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $n, mixed $d = false ): mixed { return $d; }
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $x ): bool { return $x instanceof WP_Error; }
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public function __construct( public string $code = '', public string $message = '' ) {}
		public function get_error_message(): string { return $this->message; }
	}
}
require_once __DIR__ . '/../includes/class-pjo-qnap-client.php';
require_once __DIR__ . '/../includes/class-pjo-folder-builder.php';
require_once __DIR__ . '/../includes/class-pjo-bank-statement.php';
require_once __DIR__ . '/../includes/class-pjo-print-batch.php';
require_once __DIR__ . '/../includes/class-fz-galerie.php';
require_once __DIR__ . '/../includes/class-fz-galerie-druk.php';

/* --- charakterystyka: paczka z WooCommerce (nie zmieniamy formatu) */
$wiersz = new ReflectionMethod( 'FotoZlecenia_Folder_Builder', 'build_output_row' );
$wiersz->setAccessible( true );
$r = $wiersz->invoke( null, 7, '05_AB_Zosia K', array( 'type' => 'Wydruk odbitki', 'size_raw' => '15x23cm', 'qty' => 3 ), '', '15330', '/MójKadr/Druk/26ZiNMW1', array( '05_ab_zosia k' => array( 'dir' => '/SESJE/Motylki', 'file' => '05_AB_Zosia K.jpg' ) ) );
t_assert( 'WooCommerce (charakterystyka): 15x23 + 2 dodatkowe → Wydruk odbitki/15x23/15x23-3x_15330_05_AB_Zosia K.jpg', array( $r['target_dir_full'], $r['target_filename'] ), array( '/MójKadr/Druk/26ZiNMW1/Wydruk odbitki/15x23', '15x23-3x_15330_05_AB_Zosia K.jpg' ) );

/* --- nazwa pozycji cennika → folder */
t_assert( 'odbitka „15×23” (znak mnożenia) → Wydruk odbitki / 15x23 (te same foldery co WooCommerce)', FotoZlecenia_Galerie::format_z_nazwy( 'Odbitka 15×23' ), array( 'Wydruk odbitki', '15x23' ) );
t_assert( 'karta z wariantem po myślniku → typ / wariant', FotoZlecenia_Galerie::format_z_nazwy( 'Karta Folio BOX — biała ramka' ), array( 'Karta Folio BOX', 'biała ramka' ) );
t_assert( 'error: pozycja bez rozmiaru i wariantu → sam typ', FotoZlecenia_Galerie::format_z_nazwy( 'Harmonijka' ), array( 'Harmonijka', '' ) );

/* --- 2.10.0: nazwa pozycji z formatem z cennika (API zleceń 5) — w zamówieniu jest nazwa z chwili zakupu */
$nazwa_poz = static fn ( array $l ) => method_exists( 'FotoZlecenia_Galerie', 'nazwa_pozycji' ) ? FotoZlecenia_Galerie::nazwa_pozycji( $l ) : 'brak metody';
t_assert( 'nazwa z chwili zakupu „Odbitka” + format z cennika „15×23” → „Odbitka 15×23”', $nazwa_poz( array( 'nazwa' => 'Odbitka', 'format' => '15×23' ) ), 'Odbitka 15×23' );
t_assert( 'nazwa, która ma już rozmiar, zostaje (bez „20x30 20×30”)', $nazwa_poz( array( 'nazwa' => 'Odbitka 20x30', 'format' => '20×30' ) ), 'Odbitka 20x30' );
t_assert( 'składnik pakietu: format przed „(w pakiecie)”', $nazwa_poz( array( 'nazwa' => 'Odbitka (w pakiecie)', 'format' => '15×23' ) ), 'Odbitka 15×23 (w pakiecie)' );
t_assert( 'error: bez formatu (FotoWybór z API 4, dodatek, pozycja usunięta z cennika) → sama nazwa', array( $nazwa_poz( array( 'nazwa' => 'Karta Folio BOX — biała ramka' ) ), $nazwa_poz( array( 'nazwa' => 'JPG', 'format' => '' ) ) ), array( 'Karta Folio BOX — biała ramka', 'JPG' ) );

/* --- plan druku */
$zam = array(
	'id' => 12, 'numer' => '1534', 'status' => 'paid', 'kwota' => 7500, 'klient' => 'Zosia K', 'sesja' => 'Motylki — jesień 2026', 'folder' => '/MójKadr/SESJE/Motylki/',
	'linie' => array(
		array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka 15×23', 'dziecko' => 'Żłobek/Zosia K', 'sztuki' => 3, 'zdjecia' => array( array( 'id' => 101, 'plik' => 'Żłobek/Zosia K/01_AB_Zosia K.jpg', 'sztuki' => 2 ), array( 'id' => 102, 'plik' => 'Żłobek/Zosia K/02_CD_Zosia K.JPG', 'sztuki' => 1 ) ) ),
		array( 'rodzaj' => 'odbitka', 'nazwa' => 'Karta Folio BOX — biała ramka', 'dziecko' => 'Żłobek/Zosia K', 'sztuki' => 1, 'zdjecia' => array( array( 'id' => 101, 'plik' => 'Żłobek/Zosia K/01_AB_Zosia K.jpg', 'sztuki' => 1 ) ) ),
		array( 'rodzaj' => 'cyfrowa', 'nazwa' => 'Wersja cyfrowa', 'dziecko' => 'Żłobek/Zosia K', 'sztuki' => 2, 'zdjecia' => array( array( 'id' => 101, 'plik' => 'Żłobek/Zosia K/01_AB_Zosia K.jpg', 'sztuki' => 1 ) ) ),
		array( 'rodzaj' => 'dodatek', 'nazwa' => 'Pudełko Folio BOX', 'dziecko' => '', 'sztuki' => 1, 'zdjecia' => array() ),
		array( 'rodzaj' => 'pakiet', 'nazwa' => 'Pakiet 1', 'dziecko' => '', 'sztuki' => 1, 'zdjecia' => array() ),
	),
);
$plan = FotoZlecenia_Galerie::plan( $zam, '/MójKadr/Druk/26MjW7' );
t_assert( 'plan: 3 pliki do druku (2 odbitki + karta), nazwy jak przy WooCommerce, numer zamówienia z kasy', array_map( static fn ( $w ) => $w['target_dir_full'] . '/' . $w['target_filename'], $plan['rows'] ), array( '/MójKadr/Druk/26MjW7/Wydruk odbitki/15x23/15x23-2x_1534_01_AB_Zosia K.jpg', '/MójKadr/Druk/26MjW7/Wydruk odbitki/15x23/15x23-1x_1534_02_CD_Zosia K.JPG', '/MójKadr/Druk/26MjW7/Karta Folio BOX/biała ramka/biała ramka-1x_1534_01_AB_Zosia K.jpg' ) );
t_assert( 'plan: źródło = folder sesji + podfolder dziecka (bez podwójnego ukośnika), plik bez ścieżki', array( $plan['rows'][0]['source_dir'], $plan['rows'][0]['source_file'] ), array( '/MójKadr/SESJE/Motylki/Żłobek/Zosia K', '01_AB_Zosia K.jpg' ) );
t_assert( 'error: wersja cyfrowa NIE idzie do druku (osobna informacja)', array( count( array_filter( $plan['rows'], static fn ( $w ) => str_contains( $w['opis'], 'Wersja cyfrowa' ) ) ), $plan['pominiete'] ), array( 0, array( 'Wersja cyfrowa: 1 zdj. (wersję cyfrową wydaje FotoDostęp)' ) ) );
t_assert( 'dodatek bez zdjęcia → lista do dołożenia; sama linia pakietu pominięta', $plan['dodatki'], array( 'Pudełko Folio BOX × 1' ) );
$brak = FotoZlecenia_Galerie::plan( array( 'linie' => array( array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka 10x15', 'dziecko' => '', 'sztuki' => 1, 'zdjecia' => array( array( 'id' => 9, 'plik' => '', 'sztuki' => 1 ) ) ) ) ) + $zam, '/D' );
t_assert( 'error: zdjęcia nie ma już w galerii → wiersz z błędem (nie znika z paczki po cichu)', array( count( $brak['rows'] ), $brak['rows'][0]['blad'] !== '' ), array( 1, true ) );
$fmt = FotoZlecenia_Galerie::plan( array( 'linie' => array( array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka', 'format' => '20×30', 'dziecko' => 'Żłobek/Zosia K', 'sztuki' => 1, 'zdjecia' => array( array( 'id' => 101, 'plik' => 'Żłobek/Zosia K/01_AB_Zosia K.jpg', 'sztuki' => 1 ) ) ) ) ) + $zam, '/D' );
t_assert( 'plan (2.10.0): „Odbitka” z formatem 20×30 z cennika → Wydruk odbitki/20x30, nie folder „Odbitka”', array( $fmt['rows'][0]['target_dir_full'] . '/' . $fmt['rows'][0]['target_filename'], $fmt['rows'][0]['opis'] ), array( '/D/Wydruk odbitki/20x30/20x30-1x_1534_01_AB_Zosia K.jpg', 'Odbitka 20×30 — 01_AB_Zosia K.jpg' ) );

/* --- kopia na NAS (atrapa klienta) */
$nas = new class() {
	public array $pliki = array( '/MójKadr/SESJE/Motylki/Żłobek/Zosia K/01_AB_Zosia K.jpg' => 1, '/MójKadr/SESJE/Motylki/Żłobek/Zosia K/02_CD_Zosia K.JPG' => 1 );
	public array $foldery = array();
	public function ensure_folder_path( string $p ): bool { $this->foldery[ $p ] = true; return true; }
	public function exists( string $p ): bool { return isset( $this->pliki[ $p ] ); }
	public function copy_file( string $dir, string $f, string $dest ): bool|WP_Error {
		if ( ! isset( $this->pliki[ $dir . '/' . $f ] ) ) { return new WP_Error( 'brak', 'Brak pliku ' . $f ); }
		$this->pliki[ $dest . '/' . $f ] = 1; return true;
	}
	public function rename_file( string $dir, string $stara, string $nowa ): bool { unset( $this->pliki[ $dir . '/' . $stara ] ); $this->pliki[ $dir . '/' . $nowa ] = 1; return true; }
};
$r1 = FotoZlecenia_Galerie_Druk::wykonaj( $plan['rows'], $nas );
t_assert( 'kopia: 3 pliki pod docelowymi nazwami w 2 folderach', array( $r1['skopiowane'], isset( $nas->pliki['/MójKadr/Druk/26MjW7/Karta Folio BOX/biała ramka/biała ramka-1x_1534_01_AB_Zosia K.jpg'] ), count( $nas->foldery ) ), array( 3, true, 2 ) );
t_assert( 'kopia: w paczce nie zostaje plik pod oryginalną nazwą (zmiana nazwy zaraz po kopii)', isset( $nas->pliki['/MójKadr/Druk/26MjW7/Wydruk odbitki/15x23/01_AB_Zosia K.jpg'] ), false );
$r2 = FotoZlecenia_Galerie_Druk::wykonaj( $plan['rows'], $nas );
t_assert( 'error: powtórka tej samej paczki nic nie kopiuje drugi raz (3 × „jest”)', array( $r2['skopiowane'], $r2['pominiete'] ), array( 0, 3 ) );
$r3 = FotoZlecenia_Galerie_Druk::wykonaj( array( array( 'source_dir' => '/X', 'source_file' => 'brak.jpg' ) + $plan['rows'][0] ), new class() extends stdClass {
	public function ensure_folder_path( string $p ): bool { return true; }
	public function exists( string $p ): bool { return false; }
	public function copy_file( string $d, string $f, string $t ): WP_Error { return new WP_Error( 'x', 'Nie ma pliku na NAS-ie' ); }
	public function rename_file( string $d, string $a, string $b ): bool { return true; }
} );
t_assert( 'error: brak pliku źródłowego na NAS-ie → wiersz z błędem, nic nie liczone jako skopiowane', array( $r3['skopiowane'], $r3['wyniki'][0]['stan'], $r3['wyniki'][0]['info'] ), array( 0, 'blad', 'Nie ma pliku na NAS-ie' ) );

/* --- numer wydruku i rekord paczki */
t_assert( 'kontekst numeru z nazwy sesji: klient przed myślnikiem, rok z nazwy', FotoZlecenia_Galerie_Druk::kontekst( array( $zam ) ), array( 'client' => 'Motylki', 'season' => 'Motylki — jesień 2026', 'year' => '2026' ) );
t_assert( 'rekord paczki: zamówienia WooCommerce (liczby) i z galerii (G12) obok siebie, śmieci wypadają', FotoZlecenia_Print_Batch::order_tokens( array( '15330', 'G12', 'g13', '0', 'x', ' 7 ', 'G0' ) ), array( '15330', 'G12', 'G13', '7' ) );

/* --- wpłaty */
$wyciag = array( array( 'date' => '2026-11-20', 'text' => 'PRZELEW Zamówienie nr 1534 Anna Nowak' ), array( 'date' => '2026-11-21', 'text' => 'PRZELEW Opłata za zdjęcia Janek M 25,00' ), array( 'date' => '2026-11-22', 'text' => 'PRZELEW zdjęcia POLA PRZYBYLSKA 40,00' ) );
$czeka  = array( 'status' => 'pending' ) + $zam;
$janek  = array( 'id' => 14, 'numer' => '1601', 'status' => 'pending', 'kwota' => 2500, 'klient' => 'Janek M' ) + $zam;
$pola   = array( 'id' => 16, 'numer' => '1602', 'status' => 'pending', 'kwota' => 4000, 'klient' => 'Pola Przybylska' ) + $zam;
$oplac  = array( 'id' => 15, 'numer' => '1700', 'status' => 'paid' ) + $zam;
t_assert( 'propozycje: po numerze z tytułu; bez numeru po dziecku z pełnym nazwiskiem + kwocie; opłacone pominięte', FotoZlecenia_Galerie::propozycje( $wyciag, array( $czeka, $janek, $pola, $oplac ) ), array( '1534' => '2026-11-20', '1602' => '2026-11-22' ) );
t_assert( 'error: dziecko „Janek M” (inicjał) bez numeru w tytule → brak propozycji (matcher wymaga 2 słów po 3+ litery)', isset( FotoZlecenia_Galerie::propozycje( $wyciag, array( $janek ) )['1601'] ), false );
t_assert( 'error: same opłacone zamówienia → brak propozycji', FotoZlecenia_Galerie::propozycje( $wyciag, array( $oplac ) ), array() );
$male = array( array( 'date' => '2026-11-24', 'text' => "2026-11-24 PRZELEW E2E Zamówienie nr 2344 '11 1111' Wpływy 75,00 PLN 1 075,00 PLN" ) );
$nr11 = array( 'id' => 20, 'numer' => '11', 'status' => 'pending', 'kwota' => 9900, 'klient' => 'Ola B' ) + $zam;
$nr24 = array( 'id' => 21, 'numer' => '24', 'status' => 'pending', 'kwota' => 9900, 'klient' => 'Ola B' ) + $zam;
$nr2344 = array( 'id' => 22, 'numer' => '2344', 'status' => 'pending', 'kwota' => 7500, 'klient' => 'Zosia K' ) + $zam;
t_assert( 'error: małe numery kasy (11, 24) nie łapią się na rachunek ani datę — tylko „Zamówienie nr 2344”', FotoZlecenia_Galerie::propozycje( $male, array( $nr11, $nr24, $nr2344 ) ), array( '2344' => '2026-11-24' ) );
t_assert( 'numer w kontekście „nr 11” dopasowany także przy małym numerze', FotoZlecenia_Galerie::propozycje( array( array( 'date' => '2026-11-25', 'text' => 'PRZELEW Zamowienie nr 11 zdjecia' ) ), array( $nr11, $nr24 ) ), array( '11' => '2026-11-25' ) );
t_assert( 'potwierdzenie: aktualny formularz + uprawnienie + czeka na wpłatę → wolno', FotoZlecenia_Galerie::odmowa_potwierdzenia( true, true, $czeka ), null );
t_assert( 'error: bez ważnego formularza (nonce) → odmowa, nawet z uprawnieniem', FotoZlecenia_Galerie::odmowa_potwierdzenia( false, true, $czeka ), 'Formularz wygasł — odśwież stronę i potwierdź jeszcze raz.' );
t_assert( 'error: bez uprawnienia / brak zamówienia / już opłacone → odmowa', array( FotoZlecenia_Galerie::odmowa_potwierdzenia( true, false, $czeka ) !== null, FotoZlecenia_Galerie::odmowa_potwierdzenia( true, true, null ) !== null, FotoZlecenia_Galerie::odmowa_potwierdzenia( true, true, $oplac ) !== null ), array( true, true, true ) );
