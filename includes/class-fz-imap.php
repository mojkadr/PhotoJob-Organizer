<?php
/**
 * Minimalny klient IMAP po TLS (2.12.0) — PHP na Hostido nie ma rozszerzenia `imap`. Tylko to, czego potrzebuje odczyt
 * odpowiedzi klientów: LOGIN, EXAMINE (skrzynka tylko do odczytu, UIDVALIDITY), UID SEARCH, UID FETCH z literałami
 * „{n}”. Niczego w skrzynce nie zmienia: EXAMINE + BODY.PEEK = mail zostaje nieprzeczytany, bez flag i kasowania.
 * Błąd serwera albo połączenia = FotoZlecenia_Imap_Blad z tekstem serwera (nigdy z poleceniem — LOGIN niesie hasło).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Imap_Blad extends RuntimeException {}

class FotoZlecenia_Imap {

    const LITERAL_MAX = 1048576; // Bajtów jednego literału; treść pobieramy częściowo (<0.262144>), więcej = błąd.

    /** @var resource */
    private $s;
    private $tag = 0;

    /** @param resource $strumien Połączony strumień: TLS do serwera albo para gniazd w testach. */
    public function __construct( $strumien ) {
        $this->s = $strumien;
        $powitanie = $this->czytaj_linie();
        if ( 1 !== preg_match( '/^\* (OK|PREAUTH)\b/i', $powitanie ) ) {
            throw new FotoZlecenia_Imap_Blad( 'Serwer poczty odmówił połączenia: ' . substr( trim( $powitanie ), 0, 200 ) );
        }
    }

    /** Połączenie TLS ze sprawdzeniem certyfikatu. */
    public static function polacz( $host, $port, $sekundy = 20 ) {
        $ctx = stream_context_create( array( 'ssl' => array( 'verify_peer' => true, 'verify_peer_name' => true ) ) );
        $s   = @stream_socket_client( 'ssl://' . $host . ':' . (int) $port, $nr, $opis, $sekundy, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- błąd idzie w wyjątku niżej.
        if ( false === $s ) {
            throw new FotoZlecenia_Imap_Blad( sprintf( 'Brak połączenia z %s:%d (%s).', $host, (int) $port, trim( (string) $opis ) ) );
        }
        stream_set_timeout( $s, (int) $sekundy );
        return new self( $s );
    }

    /** Napis IMAP w cudzysłowie; enter albo NUL w środku = wstrzyknięcie polecenia → błąd. */
    public static function napis( $s ) {
        if ( 1 === preg_match( '/[\r\n\0]/', (string) $s ) ) {
            throw new FotoZlecenia_Imap_Blad( 'Niedozwolony znak w loginie, haśle albo nazwie skrzynki.' );
        }
        return '"' . addcslashes( (string) $s, '"\\' ) . '"';
    }

    public function zaloguj( $login, $haslo ) {
        $this->polecenie( 'LOGIN ' . self::napis( $login ) . ' ' . self::napis( $haslo ), 'Gmail nie przyjął logowania' );
    }

    /** Skrzynka tylko do odczytu. @return int UIDVALIDITY */
    public function otworz( $skrzynka ) {
        foreach ( $this->polecenie( 'EXAMINE ' . self::napis( $skrzynka ), 'Nie da się otworzyć skrzynki' ) as $o ) {
            if ( 1 === preg_match( '/\[UIDVALIDITY (\d+)\]/i', $o['tekst'], $m ) ) {
                return (int) $m[1];
            }
        }
        throw new FotoZlecenia_Imap_Blad( 'Serwer poczty nie podał UIDVALIDITY skrzynki.' );
    }

    /** @return int[] UID-y rosnąco */
    public function szukaj( $kryteria ) {
        $uidy = array();
        foreach ( $this->polecenie( 'UID SEARCH ' . $kryteria, 'Wyszukiwanie w skrzynce odrzucone' ) as $o ) {
            if ( 1 === preg_match( '/^\* SEARCH\b(.*)\z/is', $o['tekst'], $m ) ) {
                $uidy = array_merge( $uidy, array_map( 'intval', preg_split( '/\s+/', trim( $m[1] ), -1, PREG_SPLIT_NO_EMPTY ) ) );
            }
        }
        sort( $uidy );
        return $uidy;
    }

    /**
     * UID FETCH: odpowiedź każdej wiadomości (tekst bez literałów + literały po kolei) pod jej UID.
     *
     * @param int[] $uidy
     * @return array<int, array{tekst: string, literaly: list<string>}>
     */
    public function pobierz( array $uidy, $elementy ) {
        $out = array();
        if ( array() === $uidy ) {
            return $out;
        }
        foreach ( $this->polecenie( 'UID FETCH ' . implode( ',', array_map( 'intval', $uidy ) ) . ' (UID ' . $elementy . ')', 'Pobieranie wiadomości odrzucone' ) as $o ) {
            if ( 1 === preg_match( '/^\* \d+ FETCH .*\bUID (\d+)/is', $o['tekst'], $m ) ) {
                $out[ (int) $m[1] ] = $o;
            }
        }
        return $out;
    }

    /** Wylogowanie bez czekania na odpowiedź (zamknięcie i tak kończy sesję). */
    public function zamknij() {
        if ( is_resource( $this->s ) ) {
            fwrite( $this->s, 'a' . ( ++$this->tag ) . " LOGOUT\r\n" );
            fclose( $this->s );
        }
    }

    /* ---------------------------------------------------------------- protokół */

    /**
     * Polecenie z tagiem; odpowiedzi bez tagu zbiera do odpowiedzi z tagiem. Inna niż OK = błąd z tekstem serwera.
     *
     * @return list<array{tekst: string, literaly: list<string>}>
     */
    private function polecenie( $polecenie, $blad ) {
        $tag = 'a' . ( ++$this->tag );
        $this->pisz( $tag . ' ' . $polecenie . "\r\n" );
        $odpowiedzi = array();
        while ( true ) {
            $o = $this->odpowiedz();
            if ( 0 !== strpos( $o['tekst'], $tag . ' ' ) ) {
                $odpowiedzi[] = $o;
                continue;
            }
            if ( 1 === preg_match( '/^' . $tag . ' OK\b/i', $o['tekst'] ) ) {
                return $odpowiedzi;
            }
            throw new FotoZlecenia_Imap_Blad( $blad . ': ' . substr( trim( substr( $o['tekst'], strlen( $tag ) + 1 ) ), 0, 200 ) );
        }
    }

    /** Jedna odpowiedź serwera: linie sklejone, literały „{n}” odczytane osobno (w tekście zostaje znacznik „{n}”). */
    private function odpowiedz() {
        $tekst    = '';
        $literaly = array();
        $linia    = $this->czytaj_linie();
        while ( 1 === preg_match( '/\{(\d+)\}\r?\n\z/', $linia, $m ) ) {
            if ( (int) $m[1] > self::LITERAL_MAX ) {
                throw new FotoZlecenia_Imap_Blad( sprintf( 'Serwer poczty przysłał za duży fragment (%d bajtów).', (int) $m[1] ) );
            }
            $tekst     .= $linia;
            $literaly[] = $this->czytaj_bajty( (int) $m[1] );
            $linia      = $this->czytaj_linie();
        }
        return array( 'tekst' => rtrim( $tekst . $linia, "\r\n" ), 'literaly' => $literaly );
    }

    private function czytaj_linie() {
        $linia = fgets( $this->s );
        if ( false === $linia ) {
            throw new FotoZlecenia_Imap_Blad( $this->powod_przerwania() );
        }
        return $linia;
    }

    private function czytaj_bajty( $n ) {
        $dane = '';
        while ( strlen( $dane ) < $n ) {
            $kawalek = fread( $this->s, $n - strlen( $dane ) );
            if ( false === $kawalek || '' === $kawalek ) {
                throw new FotoZlecenia_Imap_Blad( $this->powod_przerwania() );
            }
            $dane .= $kawalek;
        }
        return $dane;
    }

    private function pisz( $dane ) {
        for ( $wyslane = 0; $wyslane < strlen( $dane ); $wyslane += $n ) {
            $n = fwrite( $this->s, substr( $dane, $wyslane ) );
            if ( false === $n || 0 === $n ) {
                throw new FotoZlecenia_Imap_Blad( 'Serwer poczty zamknął połączenie.' );
            }
        }
    }

    private function powod_przerwania() {
        $meta = stream_get_meta_data( $this->s );
        return empty( $meta['timed_out'] ) ? 'Serwer poczty zamknął połączenie.' : 'Serwer poczty nie odpowiada (przekroczony czas).';
    }
}
