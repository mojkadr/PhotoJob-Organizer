<?php
/**
 * Paczki eksportu starego sklepu na serwerze (2.6.0). PHP strony widzi tylko katalog domeny (open_basedir na
 * Hostido, zmierzone 29.11.2026), więc paczka leży w `<katalog domeny>/fotozlecenia-paczki/<RRRRMMDD-GGMMSS>/` —
 * piętro nad katalogiem WWW: z internetu niedostępna, a dane osobowe nie wychodzą z serwera. Zanim cokolwiek się
 * wgra, suma `zamowienia.json` musi się zgadzać z `SUMY.sha256` paczki (niepełna kopia = odmowa).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Archiwum_Paczki {

    const KATALOG = 'fotozlecenia-paczki';
    const PLIK    = 'zamowienia.json';

    /* ---------------------------------------------------------------- czysta logika */

    /** `SUMY.sha256` (format `sha256sum`) → nazwa pliku → suma. Linie nie w tym formacie pomija. */
    public static function sumy( $tekst ) {
        $out = array();
        foreach ( preg_split( '/\R/', (string) $tekst ) as $linia ) {
            if ( 1 === preg_match( '/^([0-9a-f]{64}) [ *](\S.*)$/', trim( $linia ), $m ) ) {
                $out[ $m[2] ] = $m[1];
            }
        }
        return $out;
    }

    /** Komunikat, gdy suma `zamowienia.json` nie zgadza się z paczką; '' = zgodna. */
    public static function blad_sumy( $suma, array $sumy ) {
        if ( ! isset( $sumy[ self::PLIK ] ) ) {
            return 'Brak sumy kontrolnej ' . self::PLIK . ' w SUMY.sha256 — paczka niepełna.';
        }
        return hash_equals( $sumy[ self::PLIK ], (string) $suma ) ? '' : 'Plik ' . self::PLIK . ' ma inną sumę kontrolną niż w SUMY.sha256 — paczka jest niepełna albo zmieniona. Skopiuj ją jeszcze raz.';
    }

    /** Adres starego sklepu z manifestu (`source.site`) bez protokołu — zapisywany przy każdym zamówieniu archiwum. */
    public static function zrodlo( array $manifest ) {
        $host = parse_url( (string) ( $manifest['source']['site'] ?? '' ), PHP_URL_HOST );
        return is_string( $host ) && '' !== $host ? strtolower( $host ) : 'nieznane źródło';
    }

    /** Nazwa katalogu paczki: wyłącznie `RRRRMMDD-GGMMSS` (przerwany eksport ma końcówkę `.w-toku`). */
    public static function nazwa_ok( $nazwa ) {
        return 1 === preg_match( '/^\d{8}-\d{6}$/', (string) $nazwa );
    }

    /* ---------------------------------------------------------------- serwer */

    /** Katalog paczek: obok katalogu WWW strony, nie w nim. */
    public static function folder() {
        return dirname( rtrim( ABSPATH, '/' ) ) . '/' . self::KATALOG;
    }

    /** Paczki od najnowszej: nazwa → liczba zamówień z manifestu (do listy wyboru). @return array<string, int> */
    public static function lista() {
        $out = array();
        foreach ( (array) glob( self::folder() . '/*', GLOB_ONLYDIR ) as $dir ) {
            $nazwa = basename( (string) $dir );
            if ( self::nazwa_ok( $nazwa ) && is_file( $dir . '/' . self::PLIK ) ) {
                $out[ $nazwa ] = (int) ( self::manifest( $nazwa )['numbers']['orders'] ?? 0 );
            }
        }
        krsort( $out );
        return $out;
    }

    /**
     * Rekordy paczki po sprawdzeniu sumy.
     *
     * @return array{zrodlo: string, rekordy: list<array>}|WP_Error
     */
    public static function wczytaj( $nazwa ) {
        if ( ! self::nazwa_ok( $nazwa ) ) {
            return new WP_Error( 'fz_paczka_nazwa', 'Nie ma takiej paczki.' );
        }
        $dir  = self::folder() . '/' . $nazwa;
        $plik = $dir . '/' . self::PLIK;
        if ( ! is_readable( $plik ) || ! is_readable( $dir . '/SUMY.sha256' ) ) {
            return new WP_Error( 'fz_paczka_brak', 'Paczka niepełna: brak ' . self::PLIK . ' albo SUMY.sha256.' );
        }
        $blad = self::blad_sumy( (string) hash_file( 'sha256', $plik ), self::sumy( (string) file_get_contents( $dir . '/SUMY.sha256' ) ) );
        if ( '' !== $blad ) {
            return new WP_Error( 'fz_paczka_suma', $blad );
        }
        $dane = json_decode( (string) file_get_contents( $plik ), true );
        if ( ! is_array( $dane ) || ! is_array( $dane['zamowienia'] ?? null ) ) {
            return new WP_Error( 'fz_paczka_json', 'Plik ' . self::PLIK . ' nie jest paczką eksportu zamówień.' );
        }
        return array( 'zrodlo' => self::zrodlo( self::manifest( $nazwa ) ), 'rekordy' => array_values( $dane['zamowienia'] ) );
    }

    /** @return array<string, mixed> */
    private static function manifest( $nazwa ) {
        $plik = self::folder() . '/' . $nazwa . '/manifest.json';
        $dane = is_readable( $plik ) ? json_decode( (string) file_get_contents( $plik ), true ) : null;
        return is_array( $dane ) ? $dane : array();
    }
}
