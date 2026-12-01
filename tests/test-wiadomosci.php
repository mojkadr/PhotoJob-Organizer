<?php
/**
 * Wiadomości do klienta (2.7.0): zamówienie z formularza (tylko „woo:N” / „galeria:N”), odmowy wysyłki (pusta treść,
 * za długa, brak adresu), mail do zamówienia z galerii (temat, akapity, treść wyłącznie jako tekst) i historia w panelu
 * (stan wysyłki, treść jako tekst). Notatki WooCommerce i wysyłkę sprawdza E2E na stagingu (tests/e2e/wiadomosci.e2e.js).
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-wiadomosci.php';

/* --- zamówienie z formularza */
t_assert( 'cel: zamówienie sklepu i zamówienie z galerii', array( FotoZlecenia_Wiadomosci::cel( 'woo:2348' ), FotoZlecenia_Wiadomosci::cel( 'galeria:45' ) ), array( array( 'woo', 2348 ), array( 'galeria', 45 ) ) );
t_assert( 'error: cel 0, ujemny, inne źródło, doklejony tekst, archiwum, tablica, null → null', array_map( array( 'FotoZlecenia_Wiadomosci', 'cel' ), array( 'woo:0', 'woo:-1', 'sklep:1', 'woo:1 OR 1=1', "galeria:7\n", 'archiwum:3', array( 'woo:1' ), null ) ), array_fill( 0, 8, null ) );

/* --- treść z formularza */
t_assert( 'treść: „5 < 6” i znaczniki zostają dosłownie (escapowane dopiero przy wyświetleniu), entery ujednolicone', FotoZlecenia_Wiadomosci::tekst( "  Cena < 50 zł <b>x</b>\r\ndruga\rtrzecia\n\n" ), "Cena < 50 zł <b>x</b>\ndruga\ntrzecia" );
t_assert( 'treść: emoji z łącznikiem (rodzina) i tabulator zostają', FotoZlecenia_Wiadomosci::tekst( "Dzięki 👨‍👩‍👧\tpozdrawiam" ), "Dzięki 👨‍👩‍👧\tpozdrawiam" );
t_assert( 'error: znaki sterujące wycięte, zły UTF-8 i tablica → pusto', array( FotoZlecenia_Wiadomosci::tekst( "a\x07b\x00c\x1b" ), FotoZlecenia_Wiadomosci::tekst( "zle \xC3\x28" ), FotoZlecenia_Wiadomosci::tekst( array( 'x' ) ) ), array( 'abc', '', '' ) );
$lt = FotoZlecenia_Wiadomosci::mail_galerii( 'S', 'https://x.example/', '1', '', FotoZlecenia_Wiadomosci::tekst( 'Cena < 50 zł' ) );
t_assert( 'mail: „<” z treści raz escapowane (klient widzi „<”, nie „&lt;”)', array( str_contains( $lt['html'], 'Cena &lt; 50 zł' ), str_contains( $lt['html'], '&amp;lt;' ) ), array( true, false ) );

/* --- odmowy */
t_assert( 'treść i adres są → wolno wysłać', FotoZlecenia_Wiadomosci::odmowa( 'Zdjęcia gotowe.', 'rodzic@example.com' ), null );
t_assert( 'error: pusta treść albo same spacje i entery → „Wpisz treść”', array( FotoZlecenia_Wiadomosci::odmowa( '', 'a@example.com' ), FotoZlecenia_Wiadomosci::odmowa( " \n\t ", 'a@example.com' ) ), array( 'Wpisz treść wiadomości.', 'Wpisz treść wiadomości.' ) );
t_assert( '5000 znaków z polskimi literami przechodzi (liczą się znaki, nie bajty)', FotoZlecenia_Wiadomosci::odmowa( str_repeat( 'ż', 5000 ), 'a@example.com' ), null );
t_assert( 'error: 5001 znaków → odmowa z długością i limitem', FotoZlecenia_Wiadomosci::odmowa( str_repeat( 'ż', 5001 ), 'a@example.com' ), 'Wiadomość jest za długa: 5001 znaków, najwyżej 5000.' );
t_assert( 'error: zamówienie bez adresu e-mail → odmowa z podpowiedzią', FotoZlecenia_Wiadomosci::odmowa( 'Zdjęcia gotowe.', '' ), 'To zamówienie nie ma adresu e-mail klienta — napisz z poczty albo zadzwoń.' );

/* --- mail do zamówienia z galerii */
$m = FotoZlecenia_Wiadomosci::mail_galerii( 'Mój Kadr', 'https://sesje.mojkadr.eu/', '24', 'Motylki — jesień 2026', "Dzień dobry,\n\nzdjęcia są gotowe.\nOdbiór w piątek." );
t_assert( 'mail: temat z numerem zamówienia i nazwą sklepu', $m['temat'], 'Wiadomość do zamówienia #24 — Mój Kadr' );
t_assert( 'mail: nagłówek karty — sklep, numer i sesja', array( str_contains( $m['html'], '>Mój Kadr</p>' ), str_contains( $m['html'], 'Wiadomość do zamówienia #24 · Motylki — jesień 2026' ) ), array( true, true ) );
preg_match( '#<div data-fz-mail-tresc>(.*?)</div>#s', $m['html'], $tresc );
t_assert( 'mail: pusta linia = nowy akapit, enter = nowa linia', array( substr_count( $tresc[1] ?? '', '<p ' ), str_contains( $tresc[1] ?? '', 'zdjęcia są gotowe.<br>' ) ), array( 2, true ) );
t_assert( 'mail: adres sklepu pod kartą bez https i ukośnika, zapowiedź w skrzynce z treści', array( str_contains( $m['html'], '>sesje.mojkadr.eu</a>' ), str_contains( $m['html'], 'opacity:0">Dzień dobry, zdjęcia są gotowe. Odbiór w piątek.</div>' ) ), array( true, true ) );
$zly = FotoZlecenia_Wiadomosci::mail_galerii( 'Sklep <b>', 'https://x.example/', '7', 'Sesja "A"', '<a href="https://zly.example">kliknij</a> & <script>alert(1)</script>' );
t_assert( 'error: HTML z formularza i z nazw trafia do maila jako tekst (żadnego <a>, <script>, <b>)', array( str_contains( $zly['html'], '<script>' ), str_contains( $zly['html'], '<a href="https://zly.example"' ), str_contains( $zly['html'], '&lt;script&gt;alert(1)&lt;/script&gt;' ), str_contains( $zly['html'], 'Sklep &lt;b&gt;' ), str_contains( $zly['html'], 'Sesja &quot;A&quot;' ) ), array( false, false, true, true, true ) );
t_assert( 'mail bez sesji: sam numer w nagłówku karty', str_contains( FotoZlecenia_Wiadomosci::mail_galerii( 'S', 'https://x.example/', 'P61', '', 'T' )['html'], 'Wiadomość do zamówienia #P61</p>' ), true );

/* --- historia w panelu */
t_assert( 'historia pusta → informacja zamiast listy', FotoZlecenia_Wiadomosci::historia_html( array() ), '<p class="fz-wiad-pusto" data-fz-wiad-pusto>Nie było jeszcze wiadomości do klienta.</p>' );
$h = FotoZlecenia_Wiadomosci::historia_html( array(
	array( 'kiedy' => '30.11.2026 14:05', 'kto' => 'Magda', 'tresc' => "Zdjęcia gotowe.\nOdbiór w piątek.", 'ok' => true ),
	array( 'kiedy' => '30.11.2026 13:00', 'kto' => 'Magda', 'tresc' => 'Pierwsza próba', 'ok' => false ),
	array( 'kiedy' => '29.11.2026 09:00', 'kto' => 'WooCommerce', 'tresc' => 'Notatka z Woo', 'ok' => null ),
) );
t_assert( 'historia: trzy wpisy, stan: wysłano / nie wysłano / bez stanu (notatka Woo)', array( substr_count( $h, 'data-fz-wiad-wpis' ), substr_count( $h, 'data-fz-wiad-ok="1"' ), substr_count( $h, 'data-fz-wiad-ok="0"' ), substr_count( $h, 'data-fz-wiad-ok=""' ) ), array( 3, 1, 1, 1 ) );
t_assert( 'historia: „wysłano” przy przyjętej, „nie wysłano — błąd poczty” przy odrzuconej, enter = nowa linia', array( str_contains( $h, '30.11.2026 14:05 · Magda · <span class="fz-wiad-ok">wysłano</span>' ), str_contains( $h, 'Magda · <span class="fz-wiad-blad">nie wysłano — błąd poczty</span>' ), str_contains( $h, 'Zdjęcia gotowe.<br>' ) ), array( true, true, true ) );
$hz = FotoZlecenia_Wiadomosci::historia_html( array( array( 'kiedy' => '1', 'kto' => '<i>x</i>', 'tresc' => '<img src=x onerror=alert(1)>', 'ok' => true ) ) );
t_assert( 'error: treść i autor w historii jako tekst (bez <img onerror>, bez <i>)', array( str_contains( $hz, '<img' ), str_contains( $hz, '<i>' ), str_contains( $hz, '&lt;img src=x onerror=alert(1)&gt;' ) ), array( false, false, true ) );
