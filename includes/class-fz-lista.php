<?php
/**
 * Wspólna lista zamówień (2.4.0): zamówienia sklepu WooCommerce i zamówienia z galerii FotoWyboru w jednej tabeli.
 * Zamówienie z galerii opłacane w kasie WooCommerce JEST zamówieniem sklepu — na liście raz, jako wiersz sklepu
 * z oznaczeniem galerii. Pozostałe (Fluent Cart, pakiet opłacony z góry) wchodzą między zamówienia sklepu po dacie.
 *
 * Stronicowanie zostaje po zamówieniach sklepu; zamówienie z galerii trafia na stronę, na której stałoby po dacie
 * (okno strony: między ostatnim zamówieniem sklepu poprzedniej strony a ostatnim tej strony). Okna kolejnych stron
 * nie nakładają się i nie zostawiają dziur — każde zamówienie z galerii jest dokładnie na jednej stronie.
 *
 * Czysta logika (testy bez WordPressa). Ekran — admin/class-fz-lista-galerie.php i class-pjo-orders-dashboard.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Lista {

    /** Status zamówienia sklepu z filtra → stan zamówienia z galerii (inne statusy sklepu nie mają odpowiednika). */
    const STATUS_WC = array(
        'wc-pending'    => 'pending',
        'wc-on-hold'    => 'pending',
        'wc-processing' => 'paid',
        'wc-completed'  => 'paid',
        'wc-cancelled'  => 'cancelled',
        'wc-refunded'   => 'cancelled',
        'wc-failed'     => 'cancelled',
    );

    /**
     * Filtr dat listy (`Y-m-d`, czas strony) → `date_created` dla `wc_get_orders` jako znaczniki czasu: „od...do”,
     * „>=od” albo „<=do”; null = bez zakresu (zła data = bez tej granicy). Zapis „>=OD...DO 23:59:59” (do 2.3.0)
     * WooCommerce odrzucał w całości — lista pokazywała zamówienia spoza wybranych dat (zmierzone 25.11 na HPOS).
     */
    public static function zakres_dat( $od, $do, DateTimeZone $tz ) {
        $ts = function ( $data, $godzina ) use ( $tz ) {
            $ok = 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $data, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
            return $ok ? ( new DateTime( $data . ' ' . $godzina, $tz ) )->getTimestamp() : null;
        };
        $a = $ts( $od, '00:00:00' );
        $b = $ts( $do, '23:59:59' );
        if ( null !== $a && null !== $b ) {
            return $a . '...' . $b;
        }
        if ( null !== $a ) {
            return '>=' . $a;
        }
        return null === $b ? null : '<=' . $b;
    }

    /**
     * Komunikat po „Usuń zaznaczone”: ile poszło do kosza Woo, ile zamówień z galerii usunięto i każdy odmówiony z powodem.
     *
     * @param int                                                    $kosz       zamówienia sklepu w koszu
     * @param array<int, string>                                     $woo_bledy  numer → powód
     * @param array{usuniete: int[], bledy: array<string, string>}    $galerie    wynik FotoWyboru (błędy: numer z listy → powód)
     */
    public static function podsumowanie_usuwania( $kosz, array $woo_bledy, array $galerie ) {
        $czesci = array();
        if ( $kosz > 0 ) {
            $czesci[] = sprintf( 'Do kosza WooCommerce: %d (przywrócisz w WooCommerce → Zamówienia → Kosz).', $kosz );
        }
        if ( array() !== $galerie['usuniete'] ) {
            $czesci[] = sprintf( 'Usunięte zamówienia z galerii: %d.', count( $galerie['usuniete'] ) );
        }
        foreach ( $woo_bledy as $nr => $powod ) {
            $czesci[] = sprintf( 'Nie usunięto #%d: %s', $nr, $powod );
        }
        foreach ( $galerie['bledy'] as $numer => $powod ) {
            $czesci[] = sprintf( 'Nie usunięto zamówienia z galerii #%s: %s', $numer, $powod );
        }
        return array() === $czesci ? 'Nic nie usunięto.' : implode( ' ', $czesci );
    }

    /** Czas z bazy FotoWyboru (`Y-m-d H:i:s`, GMT) → znacznik czasu; nieczytelny = 0. */
    public static function ts( $gmt ) {
        $t = strtotime( (string) $gmt . ' UTC' );
        return false === $t ? 0 : $t;
    }

    /**
     * Zamówienia z galerii na listę: kasa WooCommerce → `w_woo` (numer zamówienia sklepu → zamówienie z galerii,
     * do oznaczenia wiersza sklepu); reszta po filtrach listy → `osobne`.
     *
     * @param list<array> $galerie zamówienia z kontraktu FotoWyboru (`zamowienia_do_zlecen`)
     * @param array       $f       filtry listy: status (wc-…), wants_invoice, search
     * @return array{osobne: list<array>, w_woo: array<string, array>}
     */
    public static function rozdziel( array $galerie, array $f ) {
        $out = array( 'osobne' => array(), 'w_woo' => array() );
        foreach ( $galerie as $z ) {
            if ( 'woo' === $z['kasa'] ) {
                $out['w_woo'][ (string) $z['numer'] ] = $z;
            } elseif ( self::pasuje( $z, $f ) ) {
                $out['osobne'][] = $z;
            }
        }
        return $out;
    }

    /** Czy zamówienie z galerii przechodzi filtry listy: status sklepu, „chce FV” (galerie nie mają FV), szukaj. */
    public static function pasuje( array $z, array $f ) {
        if ( '1' === (string) ( $f['wants_invoice'] ?? '' ) ) {
            return false;
        }
        $status = (string) ( $f['status'] ?? '' );
        if ( '' !== $status && ( self::STATUS_WC[ $status ] ?? '' ) !== $z['status'] ) {
            return false;
        }
        $szukaj = mb_strtolower( ltrim( trim( (string) ( $f['search'] ?? '' ) ), '#' ) );
        return '' === $szukaj || false !== mb_strpos( mb_strtolower( $z['numer'] . ' ' . $z['klient'] . ' ' . $z['sesja'] ), $szukaj );
    }

    /**
     * Czy zamówienie z galerii (znacznik czasu) należy do okna strony. `$gorna` (wyłącznie) = data ostatniego zamówienia
     * sklepu na poprzedniej stronie, null na pierwszej; `$dolna` (włącznie) = data ostatniego zamówienia sklepu na tej
     * stronie, null na ostatniej (tam trafiają wszystkie starsze).
     */
    public static function w_oknie( $ts, $gorna, $dolna ) {
        return ( null === $gorna || $ts < $gorna ) && ( null === $dolna || $ts >= $dolna );
    }

    /**
     * Wiersze strony: zamówienia sklepu w kolejności wyświetlania, a zamówienia z galerii (od najnowszych) wplecione
     * przed pierwszym zamówieniem sklepu, które jest od nich starsze; równe i starsze od wszystkich — po nich.
     *
     * @param list<array{ts: int, dane: mixed}> $woo
     * @param list<array>                       $galerie
     * @return list<array{typ: string, dane: mixed}>
     */
    public static function wplec( array $woo, array $galerie ) {
        usort( $galerie, function ( $a, $b ) {
            return self::ts( $b['utworzone'] ) <=> self::ts( $a['utworzone'] );
        } );
        $out = array();
        $i   = 0;
        foreach ( $woo as $w ) {
            while ( isset( $galerie[ $i ] ) && self::ts( $galerie[ $i ]['utworzone'] ) > (int) $w['ts'] ) {
                $out[] = array( 'typ' => 'galeria', 'dane' => $galerie[ $i++ ] );
            }
            $out[] = array( 'typ' => 'woo', 'dane' => $w['dane'] );
        }
        foreach ( array_slice( $galerie, $i ) as $z ) {
            $out[] = array( 'typ' => 'galeria', 'dane' => $z );
        }
        return $out;
    }
}
