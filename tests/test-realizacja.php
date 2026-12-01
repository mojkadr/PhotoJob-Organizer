<?php
/**
 * Status realizacji zamówień z galerii (2.13.0): lista statusów po opłaceniu, wartość z formularza, treść wiadomości
 * do klienta przy zmianie (numer zamówienia jak w tytule przelewu, bez HTML-a). Zapis i wysyłka: staging
 * (tests/staging/realizacja-staging.php).
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-realizacja.php';

t_assert( 'statusy po opłaceniu: Opłacone → W realizacji → Zrealizowane', FotoZlecenia_Realizacja::STATUSY, array( 'oplacone' => 'Opłacone', 'w_realizacji' => 'W realizacji', 'zrealizowane' => 'Zrealizowane' ) );
t_assert( 'z formularza: znany klucz przechodzi', array( FotoZlecenia_Realizacja::status_z_formularza( 'w_realizacji' ), FotoZlecenia_Realizacja::status_z_formularza( 'zrealizowane' ), FotoZlecenia_Realizacja::status_z_formularza( 'oplacone' ) ), array( 'w_realizacji', 'zrealizowane', 'oplacone' ) );
t_assert( 'error: z formularza nieznany, pusty, tablica, null → null', array_map( array( 'FotoZlecenia_Realizacja', 'status_z_formularza' ), array( 'wc-completed', '', array( 'zrealizowane' ), null, "zrealizowane\n" ) ), array_fill( 0, 5, null ) );
t_assert( 'brak zapisu = Opłacone (zamówienie dopiero opłacone)', FotoZlecenia_Realizacja::obowiazujacy( null ), 'oplacone' );
t_assert( 'error: zapis spoza listy (uszkodzony) = Opłacone, nie pusty status', FotoZlecenia_Realizacja::obowiazujacy( 'cos' ), 'oplacone' );

$t = FotoZlecenia_Realizacja::tresc( 'w_realizacji', '99' );
t_assert( 'wiadomość „w realizacji”: numer zamówienia z tytułu przelewu', array( str_contains( $t, 'nr 99 ' ), str_contains( $t, 'w realizacji' ) ), array( true, true ) );
$t = FotoZlecenia_Realizacja::tresc( 'zrealizowane', 'P12' );
t_assert( 'wiadomość „zrealizowane”: numer pakietu z góry (P12)', array( str_contains( $t, 'nr P12 ' ), str_contains( $t, 'zrealizowane' ) ), array( true, true ) );
t_assert( 'powrót do „Opłacone” — bez wiadomości do klienta', FotoZlecenia_Realizacja::tresc( 'oplacone', '99' ), '' );
t_assert( 'error: status spoza listy — bez wiadomości', FotoZlecenia_Realizacja::tresc( 'wc-completed', '99' ), '' );

/* --- 2.13.1: same JPG po wydaniu dostępu = Zrealizowane bez ręcznej zmiany */
$jpg = array( 'status' => 'paid', 'wydanie' => 'done', 'linie' => array( array( 'rodzaj' => 'cyfrowa' ), array( 'rodzaj' => 'cyfrowa' ) ) );
t_assert( 'same JPG, opłacone, dostęp wydany → Zrealizowane', FotoZlecenia_Realizacja::domyslny( $jpg ), 'zrealizowane' );
t_assert( 'error: odbitka obok JPG, dostęp w kolejce / z błędem, nieopłacone, bez linii, stary FotoWybór (bez pola wydania) → Opłacone', array( FotoZlecenia_Realizacja::domyslny( array( 'linie' => array( array( 'rodzaj' => 'cyfrowa' ), array( 'rodzaj' => 'odbitka' ) ) ) + $jpg ), FotoZlecenia_Realizacja::domyslny( array( 'wydanie' => 'pending' ) + $jpg ), FotoZlecenia_Realizacja::domyslny( array( 'wydanie' => 'error' ) + $jpg ), FotoZlecenia_Realizacja::domyslny( array( 'status' => 'pending' ) + $jpg ), FotoZlecenia_Realizacja::domyslny( array( 'linie' => array() ) + $jpg ), FotoZlecenia_Realizacja::domyslny( array( 'status' => 'paid', 'linie' => $jpg['linie'] ) ) ), array_fill( 0, 6, 'oplacone' ) );
t_assert( 'zapis: status równy wyliczonemu = bez wpisu (null); inny zostaje — także „Opłacone” przy JPG wydanym', array( FotoZlecenia_Realizacja::do_zapisu( 'zrealizowane', 'zrealizowane' ), FotoZlecenia_Realizacja::do_zapisu( 'oplacone', 'oplacone' ), FotoZlecenia_Realizacja::do_zapisu( 'oplacone', 'zrealizowane' ), FotoZlecenia_Realizacja::do_zapisu( 'w_realizacji', 'oplacone' ) ), array( null, null, 'oplacone', 'w_realizacji' ) );

t_assert( 'klasa wiersza: zrealizowane jak zrealizowane w sklepie, reszta bez zmiany', array( FotoZlecenia_Realizacja::klasa( 'zrealizowane' ), FotoZlecenia_Realizacja::klasa( 'w_realizacji' ), FotoZlecenia_Realizacja::klasa( 'oplacone' ) ), array( 'status-wc-completed', '', '' ) );
