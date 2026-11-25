<?php
/**
 * Paczka druku z zamówień z galerii: pliki kopiowane połączeniem FotoPanelu z NAS-em (zdjęcia galerii leżą na tym
 * NAS-ie — bez drugiego hasła w FotoZleceniach), numer wydruku z tego samego licznika co paczki z WooCommerce.
 * Powtórka nie dubluje: plik, który już jest w paczce pod docelową nazwą, jest pomijany.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Galerie_Druk {

    const BUILT_OPTION = 'fotozlecenia_galerie_wydruki'; // id zamówienia z galerii → numer wydruku

    /* ---------------------------------------------------------------- czysta logika */

    /**
     * Kopia jednego planu przez wstrzyknięty klient NAS-a (rdzeń FotoPanelu albo atrapa w testach).
     *
     * @param list<array> $rows wiersze z FotoZlecenia_Galerie::plan()
     * @param object      $client ensure_folder_path / exists / copy_file / rename_file (WP_Error przy błędzie)
     * @return array{skopiowane: int, pominiete: int, wyniki: list<array{opis: string, stan: string, info: string}>}
     */
    public static function wykonaj( array $rows, $client ) {
        $out   = array( 'skopiowane' => 0, 'pominiete' => 0, 'wyniki' => array() );
        $foldery = array();
        foreach ( $rows as $row ) {
            if ( '' !== $row['blad'] ) {
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'blad', 'info' => $row['blad'] );
                continue;
            }
            $cel = $row['target_dir_full'] . '/' . $row['target_filename'];
            $krok = isset( $foldery[ $row['target_dir_full'] ] ) ? true : $client->ensure_folder_path( $row['target_dir_full'] );
            if ( is_wp_error( $krok ) ) {
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'blad', 'info' => 'Folder: ' . $krok->get_error_message() );
                continue;
            }
            $foldery[ $row['target_dir_full'] ] = true;
            if ( true === $client->exists( $cel ) ) {
                ++$out['pominiete'];
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'jest', 'info' => $cel );
                continue;
            }
            $krok = $client->copy_file( $row['source_dir'], $row['source_file'], $row['target_dir_full'] );
            if ( ! is_wp_error( $krok ) ) {
                $krok = $client->rename_file( $row['target_dir_full'], $row['source_file'], $row['target_filename'] );
            }
            if ( is_wp_error( $krok ) ) {
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'blad', 'info' => $krok->get_error_message() );
                continue;
            }
            ++$out['skopiowane'];
            $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'ok', 'info' => $cel );
        }
        return $out;
    }

    /** Kontekst numeru wydruku z nazwy sesji: „Motylki — jesień 2026, Bałtycka” → klient „Motylki”, rok 2026. */
    public static function kontekst( array $zamowienia ) {
        $sesja = (string) ( $zamowienia[0]['sesja'] ?? '' );
        $czesci = preg_split( '/\s+[—–-]\s+/u', $sesja, 2 );
        return array(
            'client' => trim( $czesci[0] ),
            'season' => $sesja,
            'year'   => preg_match( '/\b(20\d{2})\b/', $sesja, $m ) ? $m[1] : '',
        );
    }

    /* ---------------------------------------------------------------- WordPress */

    /**
     * Buduje paczkę z opłaconych zamówień z galerii (nowy numer albo dopisanie do istniejącego).
     *
     * @param int[]       $ids
     * @param string|null $batch istniejący numer wydruku (dopisanie) albo null (nowy)
     * @return array|WP_Error {numer, folder, skopiowane, pominiete, wyniki, dodatki, pominiete_linie}
     */
    public static function zbuduj( array $ids, $batch = null ) {
        $zamowienia = FotoZlecenia_Galerie::zamowienia( array( 'ids' => $ids, 'status' => 'paid', 'limit' => count( $ids ) ) );
        if ( is_wp_error( $zamowienia ) ) {
            return $zamowienia;
        }
        if ( array() === $zamowienia ) {
            return new WP_Error( 'fotozlecenia_brak_oplaconych', __( 'Wybierz opłacone zamówienia z galerii.', 'fotozlecenia' ) );
        }
        if ( ! function_exists( 'FotoPanel\Qnap\client' ) ) {
            return new WP_Error( 'fotozlecenia_bez_nas', __( 'Paczka z galerii kopiuje zdjęcia połączeniem FotoPanelu z NAS-em — włącz FotoPanel.', 'fotozlecenia' ) );
        }
        $client = \FotoPanel\Qnap\client();
        if ( is_wp_error( $client ) ) {
            return $client;
        }
        $numer = null === $batch ? self::nowy_numer( $zamowienia ) : FotoZlecenia_Folder_Builder::fs_safe( (string) $batch );
        $folder = self::print_root() . '/' . $numer;
        $wynik = array( 'numer' => $numer, 'folder' => $folder, 'skopiowane' => 0, 'pominiete' => 0, 'wyniki' => array(), 'dodatki' => array(), 'pominiete_linie' => array() );
        foreach ( $zamowienia as $zam ) {
            $plan = FotoZlecenia_Galerie::plan( $zam, $folder );
            $r = self::wykonaj( $plan['rows'], $client );
            $wynik['skopiowane'] += $r['skopiowane'];
            $wynik['pominiete']  += $r['pominiete'];
            foreach ( $r['wyniki'] as $w ) {
                $wynik['wyniki'][] = $w + array( 'numer' => $zam['numer'] );
            }
            foreach ( $plan['dodatki'] as $d ) {
                $wynik['dodatki'][] = '#' . $zam['numer'] . ': ' . $d;
            }
            foreach ( $plan['pominiete'] as $p ) {
                $wynik['pominiete_linie'][] = '#' . $zam['numer'] . ': ' . $p;
            }
        }
        $client->end_session();
        self::zapisz( $zamowienia, $numer, $folder, $wynik, null === $batch );
        return $wynik;
    }

    /** Folder paczek druku z ustawień FotoZleceń (ten sam co dla WooCommerce). */
    public static function print_root() {
        $q = get_option( 'fotozlecenia_settings_qnap', array() );
        return '/' . trim( isset( $q['print_build_path'] ) && '' !== $q['print_build_path'] ? $q['print_build_path'] : '/MójKadr/Druk', '/' );
    }

    /** @return array<int, string> id zamówienia z galerii → numer wydruku */
    public static function zbudowane() {
        return array_map( 'strval', (array) get_option( self::BUILT_OPTION, array() ) );
    }

    /** Usunięte zamówienia z galerii znikają ze znaczników „w paczce” (rekord paczki i pliki na NAS-ie zostają). @param int[] $ids */
    public static function zapomnij( array $ids ) {
        $mapa = self::zbudowane();
        $po   = array_diff_key( $mapa, array_flip( array_map( 'intval', $ids ) ) );
        if ( count( $po ) !== count( $mapa ) ) {
            update_option( self::BUILT_OPTION, $po, false );
        }
    }

    private static function nowy_numer( array $zamowienia ) {
        $ctx = self::kontekst( $zamowienia );
        return FotoZlecenia_Print_Batch::generate_number( $ctx['client'], $ctx['season'], $ctx['year'] )['number'];
    }

    /** Rekord paczki (lista zamówień jako `G<id>`, żeby nie mylić z numerami WooCommerce) + znaczniki „w paczce”. */
    private static function zapisz( array $zamowienia, $numer, $folder, array $wynik, $nowa ) {
        $ids = array_map( function ( $z ) { return 'G' . (int) $z['id']; }, $zamowienia );
        if ( $nowa ) {
            $ctx = self::kontekst( $zamowienia );
            FotoZlecenia_Print_Batch::save( array( 'number' => $numer, 'client_initials' => FotoZlecenia_Print_Batch::client_initials( $ctx['client'] ), 'qnap_path' => $folder, 'order_ids' => $ids, 'file_count' => $wynik['skopiowane'], 'status' => self::bez_bledow( $wynik ) ? 'built' : 'partial' ) );
        } else {
            FotoZlecenia_Print_Batch::append_record( $numer, $ids, $wynik['skopiowane'], $folder );
        }
        $mapa = self::zbudowane();
        foreach ( $zamowienia as $z ) {
            $mapa[ (int) $z['id'] ] = $numer;
        }
        update_option( self::BUILT_OPTION, $mapa, false );
    }

    private static function bez_bledow( array $wynik ) {
        foreach ( $wynik['wyniki'] as $w ) {
            if ( 'blad' === $w['stan'] ) {
                return false;
            }
        }
        return true;
    }
}
