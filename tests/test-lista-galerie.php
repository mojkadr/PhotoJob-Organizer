<?php
/**
 * 2.10.0 — zamówienie z galerii na liście „Zamówienia” do pakowania: e-mail klienta w kolumnie kontaktu, osobny wiersz
 * na każde zdjęcie z kwotą i rodzajem pozycji (z formatem odbitki z cennika i ceną), dodatki i pakiet z kwotą.
 * Zgodność wstecz: FotoWybór z API zleceń 4 (bez kwot, formatu i adresu) — lista działa, tylko bez tych informacji.
 */

declare(strict_types=1);

foreach ( array( 'esc_html', 'esc_attr', 'esc_html__', 'esc_attr__' ) as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function {$fn}( \$t, \$d = '' ) { return htmlspecialchars( (string) \$t, ENT_QUOTES, 'UTF-8' ); }" ); // phpcs:ignore Squiz.PHP.Eval -- atrapy funkcji WordPressa w teście.
	}
}
if ( ! function_exists( '__' ) ) {
	function __( string $t, string $d = '' ): string { return $t; }
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d, ',', ' ' ); }
}
require_once __DIR__ . '/../includes/class-fz-galerie.php';
require_once __DIR__ . '/../admin/class-fz-lista-galerie.php';

$zam = array(
	'id'     => 7,
	'numer'  => '87',
	'email'  => 'rodzic@example.com',
	'linie'  => array(
		array(
			'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka', 'format' => '15×23', 'dziecko' => 'Motylki/Kacper F', 'sztuki' => 3, 'kwota' => 4500, 'cena_pierwsza' => 2500, 'cena_kolejna' => 1000,
			'zdjecia' => array(
				array( 'id' => 1, 'plik' => 'Motylki/Kacper F/01_ZW_Kacper F.jpg', 'sztuki' => 2, 'miniatura' => 'https://foto.test/m1', 'kwota' => 3500 ),
				array( 'id' => 2, 'plik' => '', 'sztuki' => 1, 'miniatura' => '', 'kwota' => 1000 ),
			),
		),
		array(
			'rodzaj' => 'cyfrowa', 'nazwa' => 'JPG', 'format' => '', 'dziecko' => 'Motylki/Kacper F', 'sztuki' => 1, 'kwota' => 3500, 'cena_pierwsza' => 3500, 'cena_kolejna' => 3500,
			'zdjecia' => array( array( 'id' => 3, 'plik' => 'Motylki/Kacper F/02"<b>x.jpg', 'sztuki' => 1, 'miniatura' => 'https://foto.test/m3', 'kwota' => 3500 ) ),
		),
		array( 'rodzaj' => 'dodatek', 'nazwa' => 'Opakowanie BOX — Eco Gift Box', 'format' => '', 'dziecko' => 'Motylki/Kacper F', 'sztuki' => 1, 'kwota' => 3000, 'cena_pierwsza' => 3000, 'cena_kolejna' => 3000, 'zdjecia' => array() ),
	),
);
$html = FotoZlecenia_Lista_Galerie::linie_html( $zam );
// Wiersze po znaczniku: każdy wiersz zdjęcia osobno (kolejność jak w zamówieniu).
preg_match_all( '/<div class="pjo-line-item" data-fz-zdjecie>(.*?)<\/small><\/div><\/div>/s', $html, $wiersze );
$w = $wiersze[1];

t_assert( 'osobny wiersz na każde zdjęcie (2 odbitki + 1 cyfrowa), dodatek osobno', array( count( $w ), substr_count( $html, 'data-fz-pozycja' ) ), array( 3, 1 ) );
t_assert( 'zdjęcie: plik × sztuki — kwota tego zdjęcia (pierwsza sztuka 25 zł + kolejna 10 zł)', str_contains( $w[0] ?? '', '<strong>01_ZW_Kacper F.jpg</strong> × 2 — 35,00 zł' ), true );
t_assert( 'rodzaj pod zdjęciem: odbitka z formatem z cennika, cena pozycji i dziecko', str_contains( $w[0] ?? '', 'Odbitka 15×23 (25,00 zł, kolejna 10,00 zł) · Kacper F' ), true );
t_assert( 'wersja cyfrowa jak w starym sklepie: „Wersja elektroniczna: JPG (35,00 zł)”', str_contains( $w[2] ?? '', 'Wersja elektroniczna: JPG (35,00 zł)' ), true );
t_assert( 'dodatek bez zdjęcia: nazwa × sztuki — kwota', str_contains( $html, '<strong>Opakowanie BOX — Eco Gift Box</strong> × 1 — 30,00 zł' ), true );
t_assert( 'error: zdjęcia nie ma już w galerii → wiersz zostaje z opisem i znakiem zapytania zamiast miniatury', array( str_contains( $w[1] ?? '', 'zdjęcie usunięte z galerii</strong> × 1 — 10,00 zł' ), str_contains( $w[1] ?? '', 'pjo-thumb-brak' ) ), array( true, true ) );
t_assert( 'error: nazwa pliku z HTML-em i cudzysłowem jest escapowana (treść i atrybuty)', array( str_contains( $html, '<b>x' ), str_contains( $html, '<strong>02&quot;&lt;b&gt;x.jpg</strong>' ), str_contains( $html, 'title="02&quot;&lt;b&gt;x.jpg"' ) ), array( false, true, true ) );

/* --- zgodność wstecz: FotoWybór z API zleceń 4 (bez kwot, formatu, cen i adresu) */
$stare = array(
	'linie' => array(
		array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka 15×23', 'dziecko' => '', 'sztuki' => 1, 'zdjecia' => array( array( 'id' => 1, 'plik' => 'a/01.jpg', 'sztuki' => 1, 'miniatura' => '' ) ) ),
	),
);
$h4 = FotoZlecenia_Lista_Galerie::linie_html( $stare );
t_assert( 'error: API 4 (bez kwot i formatu) → wiersz zdjęcia bez kwoty i ceny, z nazwą pozycji', array( str_contains( $h4, '<strong>01.jpg</strong> × 1<br>' ), str_contains( $h4, ' zł' ), str_contains( $h4, 'Odbitka 15×23' ) ), array( true, false, true ) );

/* --- kontakt w kolumnie listy */
$kontakt = static fn ( array $z ) => method_exists( 'FotoZlecenia_Lista_Galerie', 'kontakt_html' ) ? FotoZlecenia_Lista_Galerie::kontakt_html( $z ) : 'brak metody';
t_assert( 'kontakt: e-mail klienta z kasy jako link mailto', $kontakt( $zam ), '<a href="mailto:rodzic@example.com" data-fz-email>rodzic@example.com</a>' );
t_assert( 'error: bez adresu (API 4 albo kasa go nie zna) → „—”', array( $kontakt( $stare ), $kontakt( array( 'email' => '' ) ) ), array( '—', '—' ) );
t_assert( 'kontakt (API 6): e-mail, pod nim telefon jako link tel: (w adresie same cyfry i +), jak przy zamówieniach sklepu', $kontakt( array( 'email' => 'rodzic@example.com', 'telefon' => '+48 600 100-200' ) ), '<a href="mailto:rodzic@example.com" data-fz-email>rodzic@example.com</a><br><a href="tel:+48600100200" data-fz-telefon>+48 600 100-200</a>' );
t_assert( 'kontakt: sam telefon (kasa nie podała adresu) → tylko telefon', $kontakt( array( 'email' => '', 'telefon' => '600100200' ) ), '<a href="tel:600100200" data-fz-telefon>600100200</a>' );
t_assert( 'error: HTML w polu telefonu z kasy → tekst, a w adresie linku same cyfry', $kontakt( array( 'telefon' => '600"><script>x</script>' ) ), '<a href="tel:600" data-fz-telefon>600&quot;&gt;&lt;script&gt;x&lt;/script&gt;</a>' );
t_assert( 'error: telefon z samych spacji (API 6, pole puste) → „—”', $kontakt( array( 'email' => '', 'telefon' => '   ' ) ), '—' );
