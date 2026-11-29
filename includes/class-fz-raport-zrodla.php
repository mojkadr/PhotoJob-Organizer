<?php
/**
 * Raport księgowy ze wszystkich źródeł (2.6.0). Do 2.5.0 raport widział tylko zamówienia WooCommerce, a nowy sklep
 * sprzedaje przez galerie FotoWyboru (Fluent Cart, pakiet opłacony z góry). Tu dochodzą: opłacone zamówienia z galerii
 * (bez zapłaconych w kasie Woo — te są już zamówieniami sklepu) i opłacone zamówienia starego sklepu z archiwum.
 * Ta sama lista zasila przychód z okresu, więc liczby w raporcie i gdzie indziej się zgadzają.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Raport_Zrodla {

    /**
     * Wiersze zamówień sklepu + galerie + archiwum, od najnowszych.
     *
     * @param list<array> $sklep wiersze z `FotoZlecenia_Accounting_Table_Generator::get_orders`
     * @return list<array>
     */
    public static function dolacz( array $sklep, $date_from, $date_to ) {
        $wiersze = array_merge( $sklep, self::galerie( $date_from, $date_to ), self::archiwum( $date_from, $date_to ) );
        usort( $wiersze, function ( $a, $b ) {
            return strcmp( $b['date_purchase'], $a['date_purchase'] );
        } );
        return $wiersze;
    }

    /** Dzień w czasie strony → granica w GMT (galerie i archiwum zapisują czas w GMT). */
    private static function gmt( $data, $godzina ) {
        return get_gmt_from_date( $data . ' ' . $godzina, 'Y-m-d H:i:s' );
    }

    /** Opłacone zamówienia z galerii FotoWyboru z zakresu (bez FotoWyboru — nic). */
    private static function galerie( $date_from, $date_to ) {
        if ( ! FotoZlecenia_Galerie::dostepne() ) {
            return array();
        }
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'od' => self::gmt( $date_from, '00:00:00' ), 'do' => self::gmt( $date_to, '23:59:59' ), 'limit' => 500 ) );
        $out   = array();
        foreach ( is_wp_error( $lista ) ? array() : $lista as $z ) {
            $wiersz = FotoZlecenia_Galerie::do_raportu( $z, get_date_from_gmt( $z['utworzone'], 'Y-m-d' ) );
            if ( null !== $wiersz ) {
                $out[] = $wiersz;
            }
        }
        return $out;
    }

    /** Opłacone zamówienia starego sklepu z archiwum (status obowiązujący: zrealizowane albo w realizacji). */
    private static function archiwum( $date_from, $date_to ) {
        $out = array();
        foreach ( FotoZlecenia_Archiwum_Baza::lista( self::gmt( $date_from, '00:00:00' ), self::gmt( $date_to, '23:59:59' ) ) as $w ) {
            if ( FotoZlecenia_Archiwum::oplacone( $w ) ) {
                $out[] = FotoZlecenia_Archiwum::do_raportu( $w, get_date_from_gmt( $w['utworzone'], 'Y-m-d' ) );
            }
        }
        return $out;
    }
}
