<?php
/**
 * 2.12.0 — odpowiedzi klientów: dopasowanie maila do zamówienia (numer z tematu + adres, na który poszła wiadomość),
 * co czytać ze skrzynki (od ostatniego UID albo od dnia pierwszej wiadomości), data z serwera, treść do historii,
 * wiersz bazy, hasło aplikacji z formularza, historia i znaczek ✉ w panelu, stan w ustawieniach.
 * Cały przebieg na żywym WordPressie (baza, panel, cron): tests/staging/odpowiedzi-staging.php + tests/e2e/odpowiedzi.e2e.js.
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
if ( ! function_exists( 'get_date_from_gmt' ) ) {
    function get_date_from_gmt( $d, $f = 'Y-m-d H:i:s' ) { return '[' . $d . ']'; }
}
require_once dirname( __DIR__ ) . '/includes/class-fz-mime.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-imap.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wiadomosci.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-odpowiedzi.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-wiadomosci-panel.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-odpowiedzi-panel.php';

/* --- dopasowanie */
$wyslane = array(
    'anna@example.com|24'  => array( 'galeria_id' => 7, 'numer' => '24' ),
    'anna@example.com|P61' => array( 'galeria_id' => 9, 'numer' => 'P61' ),
    'ola@example.com|31'   => array( 'galeria_id' => 12, 'numer' => '31' ),
);
t_assert( 'odpowiedź z Gmaila: „Re: Wiadomość do zamówienia #24 — Mój Kadr” od adresu z wiadomości → zamówienie 7', FotoZlecenia_Odpowiedzi::dopasuj( 'Re: Wiadomość do zamówienia #24 — Mój Kadr', 'anna@example.com', $wyslane ), array( 'galeria_id' => 7, 'numer' => '24' ) );
t_assert( 'numer z literą (pakiet „P61”) i adres wielkimi literami', FotoZlecenia_Odpowiedzi::dopasuj( 'Odp: #P61', 'Anna@Example.com', $wyslane ), array( 'galeria_id' => 9, 'numer' => 'P61' ) );
t_assert( 'kilka „#” w temacie (przekazana dalej) → pierwszy pasujący do nadawcy', FotoZlecenia_Odpowiedzi::dopasuj( 'Fwd: #12 Re: #31', 'ola@example.com', $wyslane ), array( 'galeria_id' => 12, 'numer' => '31' ) );
t_assert( 'error: ten numer, ale inny nadawca (obcy mail z „#24”) → nic', FotoZlecenia_Odpowiedzi::dopasuj( 'Re: #24', 'ola@example.com', $wyslane ), null );
t_assert( 'error: „#240” to nie „#24”, „#2” też nie', array( FotoZlecenia_Odpowiedzi::dopasuj( 'Re: #240', 'anna@example.com', $wyslane ), FotoZlecenia_Odpowiedzi::dopasuj( 'Re: #2', 'anna@example.com', $wyslane ) ), array( null, null ) );
t_assert( 'error: bez numeru, pusty nadawca, nic nie wysłano → nic', array( FotoZlecenia_Odpowiedzi::dopasuj( 'Pytanie o sesję', 'anna@example.com', $wyslane ), FotoZlecenia_Odpowiedzi::dopasuj( 'Re: #24', '', $wyslane ), FotoZlecenia_Odpowiedzi::dopasuj( 'Re: #24', 'anna@example.com', array() ) ), array( null, null, null ) );

/* --- co czytać ze skrzynki */
t_assert( 'ta sama numeracja skrzynki → maile po ostatnim UID', FotoZlecenia_Odpowiedzi::kryteria( array( 'waznosc' => 7, 'ostatni' => 100 ), 7, '2026-06-01' ), 'UID 101:*' );
t_assert( 'pierwszy raz albo inna numeracja (UIDVALIDITY) → od dnia przed pierwszą wiadomością', array( FotoZlecenia_Odpowiedzi::kryteria( array(), 7, '2026-11-30' ), FotoZlecenia_Odpowiedzi::kryteria( array( 'waznosc' => 6, 'ostatni' => 100 ), 7, '2026-12-01' ) ), array( 'SINCE 29-Nov-2026', 'SINCE 30-Nov-2026' ) );
t_assert( 'error: zła data → SINCE wczoraj, nie cała skrzynka', FotoZlecenia_Odpowiedzi::kryteria( array(), 7, 'zle' ), 'SINCE ' . gmdate( 'j-M-Y', time() - 86400 ) );
t_assert( 'nowsze od ostatniego, rosnąco (serwer na „101:*” oddaje też stary 100)', FotoZlecenia_Odpowiedzi::do_przetworzenia( array( 104, 100, 101, 103 ), 100 ), array( 101, 103, 104 ) );
$partia = FotoZlecenia_Odpowiedzi::do_przetworzenia( range( 450, 1 ), 0 );
t_assert( 'najwyżej 200 na raz, najstarsze najpierw (reszta przy następnym sprawdzeniu)', array( count( $partia ), $partia[0], $partia[199] ), array( 200, 1, 200 ) );
t_assert( 'sam stary UID → nic do zrobienia', FotoZlecenia_Odpowiedzi::do_przetworzenia( array( 100 ), 100 ), array() );

/* --- data i nagłówki z odpowiedzi FETCH */
t_assert( 'INTERNALDATE z +0100 → GMT; pusta i zła → ""', array( FotoZlecenia_Odpowiedzi::data_gmt( '30-Nov-2026 19:20:11 +0100' ), FotoZlecenia_Odpowiedzi::data_gmt( '' ), FotoZlecenia_Odpowiedzi::data_gmt( 'zle' ) ), array( '2026-11-30 18:20:11', '', '' ) );
$fetch = array( 'tekst' => "* 1 FETCH (UID 101 INTERNALDATE \"30-Nov-2026 19:20:11 +0100\" BODY[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)] {99}\r\n)", 'literaly' => array( "From: =?UTF-8?Q?Anna?= <Anna@Example.com>\r\nSubject: =?UTF-8?Q?Re=3A_Wiadomo=C5=9B=C4=87_do_zam=C3=B3wienia_=2324?=\r\nMessage-ID: <x1@mail.gmail.com>\r\n\r\n" ) );
t_assert( 'nagłówki z FETCH: adres, temat zdekodowany, Message-ID, data GMT', FotoZlecenia_Odpowiedzi::naglowki( $fetch ), array( 'nadawca' => 'anna@example.com', 'temat' => 'Re: Wiadomość do zamówienia #24', 'message_id' => '<x1@mail.gmail.com>', 'kiedy' => '2026-11-30 18:20:11' ) );
t_assert( 'error: FETCH bez literału i daty → puste pola, bez błędu', FotoZlecenia_Odpowiedzi::naglowki( array( 'tekst' => '* 1 FETCH (UID 5)' ) ), array( 'nadawca' => '', 'temat' => '', 'message_id' => '', 'kiedy' => '' ) );

/* --- treść i wiersz bazy */
$mail = "Content-Type: text/plain; charset=utf-8\r\n\r\nDziękuję!\x07\r\n\r\npon., 30 lis 2026 o 19:05 Mój Kadr <biuro@mojkadr.eu> napisał(a):\r\n> Dzień dobry\r\n";
t_assert( 'treść: bez cytatu i znaków sterujących', FotoZlecenia_Odpowiedzi::tresc( $mail ), 'Dziękuję!' );
t_assert( 'treść: sam załącznik → podpowiedź „zobacz w Gmailu”', FotoZlecenia_Odpowiedzi::tresc( "Content-Type: image/jpeg\r\n\r\nJPG" ), '(Wiadomość bez tekstu — zobacz ją w Gmailu.)' );
$dluga = FotoZlecenia_Odpowiedzi::tresc( "Content-Type: text/plain; charset=utf-8\r\n\r\n" . str_repeat( 'ż', 10001 ) );
t_assert( 'error: treść ponad 10 000 znaków → przycięta z „…”', array( mb_strlen( $dluga ), mb_substr( $dluga, -1 ) ), array( 10001, '…' ) );
$wiersz = FotoZlecenia_Odpowiedzi::wiersz( array( 'galeria_id' => 7, 'numer' => '24', 'nadawca' => 'anna@example.com', 'kiedy' => '2026-11-30 18:20:11', 'message_id' => '<x1@mail.gmail.com>', 'temat' => 'Re: #24' ), $mail );
t_assert( 'wiersz: odpowiedź klienta, nowa, bez autora z WP, nadawca jako adres, data z serwera', $wiersz, array( 'galeria_id' => 7, 'numer' => '24', 'email' => 'anna@example.com', 'tresc' => 'Dziękuję!', 'autor' => 0, 'wyslano' => '2026-11-30 18:20:11', 'ok' => 1, 'od_klienta' => 1, 'nowa' => 1, 'message_id' => '<x1@mail.gmail.com>' ) );
t_assert( 'wiersz bez daty z serwera → teraz (GMT)', 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', FotoZlecenia_Odpowiedzi::wiersz( array( 'kiedy' => '' ) + $wiersz + array( 'nadawca' => 'a@b.pl' ), '' )['wyslano'] ), true );

t_assert( 'ta sama odpowiedź pod dwoma UID-ami w jednej partii → jedna (pierwsza)', array_keys( FotoZlecenia_Odpowiedzi::jeden_na_mail( array( 201 => array( 'message_id' => '<a@x>' ), 203 => array( 'message_id' => '<b@x>' ), 204 => array( 'message_id' => '<a@x>' ) ) ) ), array( 201, 203 ) );

/* --- hasło aplikacji z formularza */
t_assert( 'hasło aplikacji w czwórkach ze spacjami → bez spacji; puste = bez zmiany', array( FotoZlecenia_Odpowiedzi_Panel::haslo( 'abcd efgh ijkl mnop' ), FotoZlecenia_Odpowiedzi_Panel::haslo( '' ) ), array( 'abcdefghijklmnop', '' ) );
t_assert( 'error: NUL, polskie litery, ponad 100 znaków, tablica → odrzucone', array( FotoZlecenia_Odpowiedzi_Panel::haslo( "abc\0d" ), FotoZlecenia_Odpowiedzi_Panel::haslo( 'hasłoąę' ), FotoZlecenia_Odpowiedzi_Panel::haslo( str_repeat( 'a', 101 ) ), FotoZlecenia_Odpowiedzi_Panel::haslo( array( 'x' ) ) ), array( null, null, null, '' ) );

/* --- panel: historia, znaczek, stan */
$h = FotoZlecenia_Wiadomosci::historia_html( array(
    array( 'kiedy' => '30.11.2026 19:20', 'kto' => 'anna@example.com', 'tresc' => 'Dziękuję <b>x</b>', 'ok' => null, 'od_klienta' => true ),
    array( 'kiedy' => '30.11.2026 19:05', 'kto' => 'Magda', 'tresc' => 'Zdjęcia gotowe', 'ok' => true ),
) );
t_assert( 'historia: odpowiedź klienta oznaczona i podpisana adresem, bez „wysłano”; treść escapowana', array( substr_count( $h, 'data-fz-wiad-klient' ), str_contains( $h, '↩ odpowiedź klienta · anna@example.com</div>' ), str_contains( $h, 'Dziękuję &lt;b&gt;x&lt;/b&gt;' ), substr_count( $h, 'fz-wiad-ok">wysłano' ) ), array( 1, true, true, 1 ) );
t_assert( 'error: adres nadawcy z HTML-em escapowany (XSS z nagłówka maila)', str_contains( FotoZlecenia_Wiadomosci::historia_html( array( array( 'kiedy' => '', 'kto' => '<img src=x onerror=alert(1)>@x.pl', 'tresc' => '', 'ok' => null, 'od_klienta' => true ) ) ), '<img' ), false );
t_assert( 'przycisk ✉ ze znaczkiem liczby nowych odpowiedzi; bez nowych — bez znaczka', array( str_contains( FotoZlecenia_Wiadomosci_Panel::przycisk( 'g7', 2 ), '<span class="fz-wiad-nowe" data-fz-wiad-nowe>2</span>' ), str_contains( FotoZlecenia_Wiadomosci_Panel::przycisk( 'g7', 0 ), 'data-fz-wiad-nowe' ), str_contains( FotoZlecenia_Wiadomosci_Panel::przycisk( 'g7', 2 ), 'title="Nowa odpowiedź klienta"' ) ), array( true, false, true ) );
t_assert( 'stan: wyłączone / jeszcze nie sprawdzano / błąd z tekstem / w porządku z liczbą', array(
    FotoZlecenia_Odpowiedzi_Panel::stan_tekst( false, array( 'sprawdzono' => '2026-11-30 18:00:00' ) ),
    FotoZlecenia_Odpowiedzi_Panel::stan_tekst( true, array() ),
    FotoZlecenia_Odpowiedzi_Panel::stan_tekst( true, array( 'sprawdzono' => '2026-11-30 18:00:00', 'blad' => 'Gmail nie przyjął logowania: NO' ) ),
    FotoZlecenia_Odpowiedzi_Panel::stan_tekst( true, array( 'sprawdzono' => '2026-11-30 18:00:00', 'blad' => '', 'dodane' => 2 ) ),
), array(
    'Wyłączone — wpisz konto Gmail i hasło aplikacji.',
    'Włączone, sprawdzane co 10 minut — jeszcze nie sprawdzano.',
    'Ostatnie sprawdzenie [2026-11-30 18:00:00] nie wyszło: Gmail nie przyjął logowania: NO',
    'Sprawdzane co 10 minut. Ostatnio [2026-11-30 18:00:00] — w porządku, nowe odpowiedzi: 2.',
) );
