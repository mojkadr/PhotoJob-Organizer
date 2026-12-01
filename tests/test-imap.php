<?php
/**
 * 2.12.0 — klient IMAP na prawdziwym strumieniu (para gniazd): „serwer” to odpowiedzi w formacie Gmaila zapisane
 * z góry, klient czyta je po kolei, a test sprawdza też, co klient wysłał (tagi, cudzysłowy, tylko odczyt).
 * Połączenie z Gmailem na żywo: tests/staging/odpowiedzi-staging.php.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-imap.php';

/** Para gniazd: [0] dla klienta, [1] „serwer” z zapisanymi odpowiedziami. */
function fz_imap_para( string $odpowiedzi, bool $zamknij = false, int $sekundy = 2 ): array {
    $p = stream_socket_pair( STREAM_PF_INET, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP );
    fwrite( $p[1], str_replace( "\n", "\r\n", $odpowiedzi ) );
    if ( $zamknij ) {
        fclose( $p[1] );
    }
    stream_set_timeout( $p[0], $sekundy );
    return $p;
}

function fz_imap_wyslane( $serwer ): string {
    stream_set_blocking( $serwer, false );
    return (string) fread( $serwer, 65536 );
}

function fz_imap_blad( callable $f ): string {
    try {
        $f();
    } catch ( FotoZlecenia_Imap_Blad $e ) {
        return $e->getMessage();
    }
    return 'bez błędu';
}

/* --- pełna sesja jak z Gmailem: logowanie, EXAMINE, SEARCH, FETCH z literałami i wtrąconym „* 3 EXISTS” */
$naglowki_1 = "From: Anna <anna@example.com>\r\nSubject: Re: #24\r\n\r\n";
$naglowki_2 = "From: b@example.com\r\n\r\n";
$sesja      = "* OK Gimap ready for requests\n"
    . "a1 OK sesje.mojkadr@gmail.com authenticated (Success)\n"
    . "* FLAGS (\\Answered \\Seen)\n* OK [UIDVALIDITY 7] UIDs valid.\n* 3 EXISTS\n* OK [UIDNEXT 105] Predicted next UID.\na2 OK [READ-ONLY] INBOX selected. (Success)\n"
    . "* SEARCH 104 101 103\na3 OK SEARCH completed (Success)\n"
    . '* 1 FETCH (UID 101 INTERNALDATE "30-Nov-2026 19:20:11 +0100" BODY[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)] {' . strlen( $naglowki_1 ) . "}\n" . str_replace( "\r\n", "\n", $naglowki_1 ) . ")\n"
    . "* 4 EXISTS\n"
    . '* 2 FETCH (BODY[]<0> {' . strlen( $naglowki_2 ) . "}\n" . str_replace( "\r\n", "\n", $naglowki_2 ) . " UID 103)\n"
    . "a4 OK Success\n";
$p    = fz_imap_para( $sesja );
$imap = new FotoZlecenia_Imap( $p[0] );
$imap->zaloguj( 'sesje.mojkadr@gmail.com', 'ab"c\\d' );
t_assert( 'EXAMINE → UIDVALIDITY z odpowiedzi bez tagu', $imap->otworz( 'INBOX' ), 7 );
t_assert( 'UID SEARCH → UID-y rosnąco jako liczby', $imap->szukaj( 'UID 101:*' ), array( 101, 103, 104 ) );
$f = $imap->pobierz( array( 101, 103 ), 'INTERNALDATE BODY.PEEK[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)]' );
t_assert( 'FETCH: wiadomości pod UID (także UID po literale), wtrącone „* N EXISTS” pominięte', array_keys( $f ), array( 101, 103 ) );
t_assert( 'FETCH: literał dosłownie (z CRLF), w tekście data i znacznik {n}', array( $f[101]['literaly'], str_contains( $f[101]['tekst'], 'INTERNALDATE "30-Nov-2026 19:20:11 +0100"' ) ), array( array( $naglowki_1 ), true ) );
$imap->zamknij();
$wyslane = fz_imap_wyslane( $p[1] );
t_assert( 'klient: LOGIN z hasłem w cudzysłowie (" i \\ escapowane), tagi a1…a5, LOGOUT na końcu', explode( "\r\n", trim( $wyslane ) ), array( 'a1 LOGIN "sesje.mojkadr@gmail.com" "ab\\"c\\\\d"', 'a2 EXAMINE "INBOX"', 'a3 UID SEARCH UID 101:*', 'a4 UID FETCH 101,103 (UID INTERNALDATE BODY.PEEK[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)])', 'a5 LOGOUT' ) );
t_assert( 'klient tylko czyta: bez SELECT, STORE, EXPUNGE, COPY, bez BODY[] bez PEEK', preg_match( '/\b(SELECT|STORE|EXPUNGE|COPY|MOVE)\b|BODY\[(?!HEADER)/', $wyslane ), 0 );
t_assert( 'pusty wynik SEARCH → []', ( new FotoZlecenia_Imap( fz_imap_para( "* OK\n* SEARCH\na1 OK\n" )[0] ) )->szukaj( 'ALL' ), array() );
t_assert( 'pobierz bez UID-ów nic nie wysyła', ( new FotoZlecenia_Imap( fz_imap_para( "* OK\n" )[0] ) )->pobierz( array(), 'FLAGS' ), array() );

/* --- błędy */
$p     = fz_imap_para( "* OK Gimap ready\na1 NO [AUTHENTICATIONFAILED] Invalid credentials (Failure)\n" );
$blad  = fz_imap_blad( fn () => ( new FotoZlecenia_Imap( $p[0] ) )->zaloguj( 'sesje.mojkadr@gmail.com', 'tajnehaslo' ) );
t_assert( 'error: złe hasło → komunikat z odpowiedzią Gmaila, bez hasła i bez polecenia', array( $blad, str_contains( $blad, 'tajnehaslo' ) ), array( 'Gmail nie przyjął logowania: NO [AUTHENTICATIONFAILED] Invalid credentials (Failure)', false ) );
t_assert( 'error: powitanie „* BYE” → odmowa połączenia', fz_imap_blad( fn () => new FotoZlecenia_Imap( fz_imap_para( "* BYE za dużo połączeń\n" )[0] ) ), 'Serwer poczty odmówił połączenia: * BYE za dużo połączeń' );
t_assert( 'error: EXAMINE bez UIDVALIDITY → błąd, nie UID-y z innej numeracji', fz_imap_blad( fn () => ( new FotoZlecenia_Imap( fz_imap_para( "* OK\na1 OK\n" )[0] ) )->otworz( 'INBOX' ) ), 'Serwer poczty nie podał UIDVALIDITY skrzynki.' );
t_assert( 'error: serwer zamyka połączenie w połowie literału', fz_imap_blad( fn () => ( new FotoZlecenia_Imap( fz_imap_para( "* OK\n* 1 FETCH (UID 5 BODY[] {100}\nucięte", true )[0] ) )->pobierz( array( 5 ), 'BODY.PEEK[]' ) ), 'Serwer poczty zamknął połączenie.' );
$milczy = fz_imap_para( "* OK\n", false, 1 ); // Gniazdo „serwera” otwarte do końca testu — inaczej to zamknięcie, nie cisza.
t_assert( 'error: serwer milczy → przekroczony czas, nie wieczne czekanie', fz_imap_blad( fn () => ( new FotoZlecenia_Imap( $milczy[0] ) )->szukaj( 'ALL' ) ), 'Serwer poczty nie odpowiada (przekroczony czas).' );
t_assert( 'error: literał ponad 1 MB → błąd zamiast czytania do pamięci', fz_imap_blad( fn () => ( new FotoZlecenia_Imap( fz_imap_para( "* OK\n* 1 FETCH (UID 5 BODY[] {1048577}\n" )[0] ) )->pobierz( array( 5 ), 'BODY.PEEK[]' ) ), 'Serwer poczty przysłał za duży fragment (1048577 bajtów).' );
t_assert( 'error: enter w haśle (wstrzyknięcie polecenia) → błąd przed wysłaniem', fz_imap_blad( fn () => FotoZlecenia_Imap::napis( "x\r\na9 DELETE INBOX" ) ), 'Niedozwolony znak w loginie, haśle albo nazwie skrzynki.' );
t_assert( 'error: brak serwera → błąd połączenia z adresem', str_starts_with( fz_imap_blad( fn () => FotoZlecenia_Imap::polacz( '127.0.0.1', 1, 2 ) ), 'Brak połączenia z 127.0.0.1:1' ), true );
