<?php
/**
 * Stare zamówienia — tabela `{prefix}fotozlecenia_archiwum` (2.6.0). Jedyne miejsce z SQL archiwum.
 * Wgranie: nowe dopisuje, zmienione w starym sklepie nadpisuje WYŁĄCZNIE polami ze sklepu — status zmieniony
 * w FotoZleceniach (`status_lokalny`) zostaje. Sprawdzane na stagingu (tests/staging/archiwum-staging.php).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Archiwum_Baza {

    /** Kolumny ze starego sklepu (wynik `FotoZlecenia_Archiwum::wiersz`) — tylko je nadpisuje ponowne wgranie. */
    const ZE_SKLEPU = array( 'utworzone', 'oplacone', 'status', 'kwota', 'podatek', 'waluta', 'platnosc', 'klient', 'email', 'telefon', 'uwagi', 'pozycje', 'druk', 'faktura', 'skrot' );

    public static function tabela() {
        global $wpdb;
        return $wpdb->prefix . 'fotozlecenia_archiwum';
    }

    /** Definicja tabeli dla dbDelta (aktywator, DB_VERSION 2.1.0). */
    public static function sql_tabeli( $charset_collate ) {
        return 'CREATE TABLE ' . self::tabela() . " (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            zrodlo VARCHAR(100) NOT NULL,
            numer BIGINT(20) UNSIGNED NOT NULL,
            utworzone DATETIME NOT NULL,
            oplacone DATETIME NULL,
            status VARCHAR(20) NOT NULL,
            status_lokalny VARCHAR(20) NULL,
            kwota INT NOT NULL DEFAULT 0,
            podatek INT NOT NULL DEFAULT 0,
            waluta VARCHAR(3) NOT NULL DEFAULT 'PLN',
            platnosc VARCHAR(100) NOT NULL DEFAULT '',
            klient VARCHAR(200) NOT NULL DEFAULT '',
            email VARCHAR(200) NOT NULL DEFAULT '',
            telefon VARCHAR(50) NOT NULL DEFAULT '',
            uwagi TEXT NULL,
            pozycje LONGTEXT NULL,
            druk VARCHAR(64) NOT NULL DEFAULT '',
            faktura TINYINT(1) NOT NULL DEFAULT 0,
            skrot CHAR(40) NOT NULL,
            wgrano DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_zrodlo_numer (zrodlo,numer),
            KEY idx_utworzone (utworzone)
        ) {$charset_collate};";
    }

    /** Numer → skrót wierszy jednego źródła (do planu wgrania). @return array<int, string> */
    public static function znane( $zrodlo ) {
        global $wpdb;
        $out = array();
        foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT numer, skrot FROM ' . self::tabela() . ' WHERE zrodlo = %s', $zrodlo ), ARRAY_A ) as $r ) {
            $out[ (int) $r['numer'] ] = (string) $r['skrot'];
        }
        return $out;
    }

    /**
     * Zapis planu: nowe — INSERT, zmienione — UPDATE pól ze sklepu (po źródle i numerze). Zwraca liczby faktycznych zapisów.
     *
     * @return array{nowe: int, zmienione: int, bledy: int}
     */
    public static function zapisz( array $plan ) {
        global $wpdb;
        $wynik = array( 'nowe' => 0, 'zmienione' => 0, 'bledy' => 0 );
        $teraz = current_time( 'mysql', true );
        foreach ( $plan['nowe'] as $w ) {
            $ok = $wpdb->insert( self::tabela(), $w + array( 'wgrano' => $teraz ) );
            ++$wynik[ false === $ok ? 'bledy' : 'nowe' ];
        }
        foreach ( $plan['zmienione'] as $w ) {
            $ok = $wpdb->update( self::tabela(), array_intersect_key( $w, array_flip( self::ZE_SKLEPU ) ) + array( 'wgrano' => $teraz ), array( 'zrodlo' => $w['zrodlo'], 'numer' => $w['numer'] ) );
            ++$wynik[ false === $ok ? 'bledy' : 'zmienione' ];
        }
        return $wynik;
    }

    /** Zamówienia z zakresu dat (GMT, `Y-m-d H:i:s`; '' = bez granicy), od najnowszych. @return list<array> */
    public static function lista( $od, $do ) {
        global $wpdb;
        $war  = array( '1=1' );
        $args = array();
        foreach ( array( '>=' => $od, '<=' => $do ) as $op => $data ) {
            if ( '' !== (string) $data ) {
                $war[]  = "utworzone {$op} %s";
                $args[] = (string) $data;
            }
        }
        $sql = 'SELECT * FROM ' . self::tabela() . ' WHERE ' . implode( ' AND ', $war ) . ' ORDER BY utworzone DESC, numer DESC';
        return (array) $wpdb->get_results( array() === $args ? $sql : $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- warunki ze stałych, wartości przez prepare.
    }

    /** Zmiana statusu z panelu (zapamiętana na stałe; null = wraca status ze starego sklepu). */
    public static function ustaw_status( $id, $status ) {
        global $wpdb;
        return false !== $wpdb->update( self::tabela(), array( 'status_lokalny' => $status ), array( 'id' => (int) $id ) );
    }

    /** @return array<string, mixed>|null */
    public static function jeden( $id ) {
        global $wpdb;
        $r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabela() . ' WHERE id = %d', (int) $id ), ARRAY_A );
        return is_array( $r ) ? $r : null;
    }

    /** Liczba zamówień, najstarsze i najnowsze — nagłówek zakładki. @return array{ile: int, od: string, do: string} */
    public static function statystyki() {
        global $wpdb;
        $r = (array) $wpdb->get_row( 'SELECT COUNT(*) AS ile, MIN(utworzone) AS od, MAX(utworzone) AS do_ FROM ' . self::tabela(), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- bez parametrów.
        return array( 'ile' => (int) ( $r['ile'] ?? 0 ), 'od' => (string) ( $r['od'] ?? '' ), 'do' => (string) ( $r['do_'] ?? '' ) );
    }
}
