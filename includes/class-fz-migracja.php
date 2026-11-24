<?php
/**
 * Przeniesienie danych PhotoJob Organizer → FotoZlecenia (2.0.0). Kopia, nie przenosiny: stare opcje, tabele i rola
 * zostają, więc powrót do PhotoJoba jest możliwy. Powtarzalne — co już skopiowane, pomija; znacznik „zrobione”
 * dopiero po sprawdzeniu liczby wierszy każdej tabeli.
 *
 * Nie przenosimy: pamięci podręcznej (transienty `pjo_*`, katalog `uploads/pjo-cache` — wspólny), metadanych
 * zamówień `_pjo_*` (zostają pod starą nazwą, czytane wprost). Klucz szyfrujący hasło NAS-a jest ten sam
 * (FotoZlecenia_Settings::get_encryption_key), więc skopiowane hasło dalej się odszyfrowuje.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Migration {

    const DONE_OPTION = 'fotozlecenia_migracja_photojob';
    const OLD_PREFIX  = 'pjo_';
    const NEW_PREFIX  = 'fotozlecenia_';
    const OPTIONS     = array( 'pjo_settings_company', 'pjo_settings_banks', 'pjo_settings_qnap', 'pjo_settings_labels', 'pjo_settings_labs', 'pjo_print_start_number', 'pjo_print_batch_seq' );
    const TABLES      = array( 'pjo_order_meta', 'pjo_print_batches', 'pjo_print_orders', 'pjo_reception_log', 'pjo_label_sheets' );
    const OLD_ROLE    = 'pjo_worker';

    /* ---------------------------------------------------------------- czysta logika */

    /** `pjo_settings_qnap` → `fotozlecenia_settings_qnap`; nazwa bez starego przedrostka → bez zmian. */
    public static function new_name( $old ) {
        $old = (string) $old;
        return 0 === strpos( $old, self::OLD_PREFIX ) ? self::NEW_PREFIX . substr( $old, strlen( self::OLD_PREFIX ) ) : $old;
    }

    /**
     * Co zrobić z tabelą: `brak` (starej nie ma — świeża instalacja), `pusta` (stara bez wierszy), `kopiuj` (nowa pusta),
     * `jest` (nowa ma już wiersze — skopiowane wcześniej albo nowe dane; nic nie nadpisujemy).
     */
    public static function table_decision( $old_exists, $old_rows, $new_rows ) {
        if ( ! $old_exists ) {
            return 'brak';
        }
        if ( (int) $old_rows === 0 ) {
            return 'pusta';
        }
        return (int) $new_rows === 0 ? 'kopiuj' : 'jest';
    }

    /** Kolumny do kopii: tylko te, które mają obie tabele, w kolejności nowej (stara wersja mogła mieć mniej kolumn). */
    public static function common_columns( array $old, array $new ) {
        return array_values( array_intersect( $new, $old ) );
    }

    /* ---------------------------------------------------------------- WordPress */

    /**
     * Kopiuje dane PhotoJoba. Zwraca raport; znacznik zrobione tylko bez błędów.
     *
     * @return array{opcje:int, tabele:array<string,string>, pracownicy:int, bledy:string[]}
     */
    public static function run() {
        if ( is_array( get_option( self::DONE_OPTION ) ) ) {
            return get_option( self::DONE_OPTION );
        }
        $raport = array( 'opcje' => self::copy_options(), 'tabele' => array(), 'pracownicy' => 0, 'bledy' => array() );
        foreach ( self::TABLES as $table ) {
            $wynik = self::copy_table( $table );
            $raport['tabele'][ $table ] = $wynik;
            if ( 0 === strpos( $wynik, 'BŁĄD' ) ) {
                $raport['bledy'][] = $table . ': ' . $wynik;
            }
        }
        $raport['pracownicy'] = self::copy_workers();
        if ( empty( $raport['bledy'] ) ) {
            update_option( self::DONE_OPTION, $raport + array( 'kiedy' => current_time( 'mysql' ) ), false );
        }
        return $raport;
    }

    /** Opcje: nowa dostaje wartość starej, jeśli jeszcze nie istnieje. @return int ile skopiowano */
    private static function copy_options() {
        $n = 0;
        foreach ( self::OPTIONS as $old ) {
            $value = get_option( $old );
            if ( false !== $value && false === get_option( self::new_name( $old ) ) ) {
                $n += add_option( self::new_name( $old ), $value ) ? 1 : 0;
            }
        }
        return $n;
    }

    /** Tabela: `INSERT … SELECT` wspólnych kolumn do pustej nowej, potem porównanie liczby wierszy. */
    private static function copy_table( $old ) {
        global $wpdb;
        $old_t  = $wpdb->prefix . $old;
        $new_t  = $wpdb->prefix . self::new_name( $old );
        $exists = $old_t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_t ) );
        if ( $new_t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_t ) ) ) {
            return 'BŁĄD: brak tabeli ' . $new_t;
        }
        $old_rows = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$old_t}`" ) : 0;
        $decision = self::table_decision( $exists, $old_rows, (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$new_t}`" ) );
        if ( 'kopiuj' !== $decision ) {
            return $decision;
        }
        $cols = self::common_columns( (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$old_t}`" ), (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$new_t}`" ) );
        $list = '`' . implode( '`, `', $cols ) . '`';
        $wpdb->query( "INSERT INTO `{$new_t}` ({$list}) SELECT {$list} FROM `{$old_t}`" );
        $new_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$new_t}`" );
        return $new_rows === $old_rows ? "skopiowane {$new_rows}" : "BŁĄD: skopiowano {$new_rows} z {$old_rows}";
    }

    /** Konta z rolą „Pracownik Foto” PhotoJoba dostają tę samą rolę FotoZleceń (stara zostaje). @return int ile kont */
    private static function copy_workers() {
        $new_role = self::new_name( self::OLD_ROLE );
        if ( ! get_role( $new_role ) ) {
            return 0;
        }
        $n = 0;
        foreach ( get_users( array( 'role' => self::OLD_ROLE ) ) as $user ) {
            if ( ! in_array( $new_role, (array) $user->roles, true ) ) {
                $user->add_role( $new_role );
                ++$n;
            }
        }
        return $n;
    }
}
