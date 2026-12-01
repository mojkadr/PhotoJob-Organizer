<?php
/**
 * Aplikacja na telefon (2.8.0) — czysta logika bez WordPressa: kod parowania, token urządzenia, okres przychodu,
 * podsumowanie przychodu ze źródeł i wpłata w kształcie aplikacji. Urządzenia i parowanie: class-fz-aplikacja-urzadzenia.php,
 * API i strona aplikacji: class-fz-aplikacja-api.php, ekran w panelu: admin/class-fz-aplikacja-admin.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Aplikacja {

    /** Bez O/0, I/1/L — kod przepisywany z ekranu komputera na telefon. */
    const ALFABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    const DLUGOSC = 8;
    const ZAKRES_MAX_DNI = 400;

    /* ---------------------------------------------------------------- kod parowania i token */

    /** Nowy kod parowania (8 znaków z alfabetu). @param callable(int, int): int|null $losuj do testów */
    public static function kod( $losuj = null ) {
        $losuj = $losuj ?: 'random_int';
        $kod   = '';
        for ( $i = 0; $i < self::DLUGOSC; $i++ ) {
            $kod .= self::ALFABET[ $losuj( 0, strlen( self::ALFABET ) - 1 ) ];
        }
        return $kod;
    }

    /** Kod do pokazania: „ABCD-EFGH”. */
    public static function kod_na_ekran( $kod ) {
        return substr( (string) $kod, 0, 4 ) . '-' . substr( (string) $kod, 4 );
    }

    /** Kod wpisany na telefonie → postać do porównania; spacje, myślniki i małe litery dozwolone; inny znak = ''. */
    public static function normalizuj_kod( $raw ) {
        if ( ! is_string( $raw ) ) {
            return '';
        }
        $kod = strtoupper( preg_replace( '/[\s\-]+/', '', $raw ) );
        return 1 === preg_match( '/^[' . self::ALFABET . ']{' . self::DLUGOSC . '}\z/', $kod ) ? $kod : '';
    }

    /** Token urządzenia: 64 znaki hex (32 bajty). */
    public static function token_poprawny( $token ) {
        return is_string( $token ) && 1 === preg_match( '/^[0-9a-f]{64}\z/', $token ); // \z: „$” przepuszcza końcowy enter.
    }

    /** W bazie tylko skrót tokenu — wyciek tabeli nie daje dostępu. */
    public static function skrot( $wartosc ) {
        return hash( 'sha256', (string) $wartosc );
    }

    /* ---------------------------------------------------------------- przychód */

    /**
     * Okres przychodu → [od, do] (`Y-m-d`, czas strony) albo null. `miesiac` / `poprzedni` / `rok` liczone od `$dzis`;
     * `zakres` z `$od` i `$do` (prawdziwe daty, od ≤ do, najwyżej 400 dni).
     */
    public static function okres( $rodzaj, DateTimeImmutable $dzis, $od = '', $do = '' ) {
        switch ( (string) $rodzaj ) {
            case 'miesiac':
                return array( $dzis->format( 'Y-m-01' ), $dzis->format( 'Y-m-d' ) );
            case 'poprzedni':
                $p = $dzis->modify( 'first day of previous month' );
                return array( $p->format( 'Y-m-01' ), $p->format( 'Y-m-t' ) );
            case 'rok':
                return array( $dzis->format( 'Y-01-01' ), $dzis->format( 'Y-m-d' ) );
            case 'zakres':
                return self::zakres( $od, $do );
        }
        return null;
    }

    private static function zakres( $od, $do ) {
        $data = static function ( $s ) {
            return is_string( $s ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? new DateTimeImmutable( $s ) : null;
        };
        $a = $data( $od );
        $b = $data( $do );
        if ( null === $a || null === $b || $a > $b || $a->diff( $b )->days > self::ZAKRES_MAX_DNI ) {
            return null;
        }
        return array( $od, $do );
    }

    /**
     * Przychód z okresu ze źródeł raportu księgowego (wiersze z `total_gross` w złotych). Sumy w groszach — bez błędów
     * zaokrągleń przy setkach zamówień.
     *
     * @param array<string, list<array>> $zrodla sklep / galerie / archiwum
     * @return array{razem: int, liczba: int, zrodla: array<string, array{kwota: int, liczba: int}>}
     */
    public static function podsumowanie( array $zrodla ) {
        $out = array( 'razem' => 0, 'liczba' => 0, 'zrodla' => array() );
        foreach ( $zrodla as $nazwa => $wiersze ) {
            $kwota = 0;
            foreach ( $wiersze as $w ) {
                $kwota += (int) round( (float) ( $w['total_gross'] ?? 0 ) * 100 );
            }
            $out['zrodla'][ $nazwa ] = array( 'kwota' => $kwota, 'liczba' => count( $wiersze ) );
            $out['razem']  += $kwota;
            $out['liczba'] += count( $wiersze );
        }
        return $out;
    }

    /* ---------------------------------------------------------------- wpłaty */

    /**
     * Zamówienie z galerii czekające na wpłatę → karta aplikacji (bez zdjęć i ścieżek NAS-a).
     *
     * @param array  $z    zamówienie z kontraktu FotoWyboru (`zamowienia_do_zlecen`)
     * @param string $data utworzone w czasie strony (`d.m H:i`)
     */
    public static function wplata( array $z, $data ) {
        $cyfrowa = false;
        $sztuk   = 0;
        foreach ( (array) ( $z['linie'] ?? array() ) as $l ) {
            $cyfrowa = $cyfrowa || 'cyfrowa' === ( $l['rodzaj'] ?? '' );
            $sztuk  += 'pakiet' === ( $l['rodzaj'] ?? '' ) ? 0 : (int) ( $l['sztuki'] ?? 0 );
        }
        return array(
            'id'      => (int) $z['id'],
            'numer'   => (string) $z['numer'],
            'kwota'   => (int) $z['kwota'],
            'klient'  => (string) $z['klient'],
            'sesja'   => (string) $z['sesja'],
            'kiedy'   => (string) $data,
            'cyfrowa' => $cyfrowa,
            'pozycji' => $sztuk,
        );
    }
}
