<?php
/**
 * Miniatury zdjęć przy zamówieniach z pliku na NAS-ie (2.4.0) — dla pozycji bez obrazka produktu (zamówienie spoza
 * sklepu, produkt dodany bez zdjęcia w Mediach). Zdjęcie odszukane po nazwie pozycji w indeksie magazynu (ten sam co
 * przy budowaniu paczek druku), pobrane z NAS-a RAZ i zmniejszone do dwóch wielkości: `m` (lista, 320 px) i `d`
 * (powiększenie, 1280 px). Pliki w katalogu o losowej nazwie z `.htaccess` (Deny) — wydaje je wyłącznie
 * `admin-ajax.php` osobie z uprawnieniem do zamówień. NAS nie ma własnych miniatur dla magazynu (oddaje obrazek
 * zastępczy) — sprawdzone 25.11 na `/MójKadr/SESJE`.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Miniatury {

    const AKCJA      = 'fotozlecenia_miniatura';
    const CAP        = 'fotozlecenia_manage_orders';
    const BOKI       = array( 'd' => 1280, 'm' => 320 ); // Od większej: jedno wczytanie oryginału, dwa zmniejszenia.
    const JAKOSC     = 82;
    const DIR_OPTION = 'fotozlecenia_miniatury_dir';
    const CZAS       = 120; // s na pobranie i zmniejszenie jednego zdjęcia (pliki z magazynu mają po ~26 MB).

    /* ---------------------------------------------------------------- czysta logika */

    /** Wielkość z adresu: tylko `d` albo `m` (domyślnie lista). */
    public static function wariant( $raw ) {
        return 'd' === $raw ? 'd' : 'm';
    }

    /** Klucz w indeksie magazynu dla nazwy pozycji zamówienia (nazwa produktu = nazwa pliku bez rozszerzenia). */
    public static function klucz( $nazwa ) {
        return mb_strtolower( FotoZlecenia_QNAP_Client::strip_ext( trim( (string) $nazwa ) ) );
    }

    /** Plik miniatury dla zdjęcia z NAS-a — nazwa zależy od ścieżki źródła, więc ten sam plik z dwóch sesji się nie myli. */
    public static function plik( $dir, $file, $wariant ) {
        return sha1( rtrim( (string) $dir, '/' ) . '/' . (string) $file ) . '-' . self::wariant( $wariant ) . '.jpg';
    }

    /**
     * Miejsce zdjęcia w indeksie magazynu (`klucz => {dir, file}`); null = nie ma takiego pliku albo wpis uszkodzony.
     *
     * @return array{dir: string, file: string}|null
     */
    public static function zrodlo( array $indeks, $nazwa ) {
        $wpis = $indeks[ self::klucz( $nazwa ) ] ?? null;
        if ( ! is_array( $wpis ) || '' === (string) ( $wpis['dir'] ?? '' ) || '' === (string) ( $wpis['file'] ?? '' ) ) {
            return null;
        }
        return array( 'dir' => (string) $wpis['dir'], 'file' => (string) $wpis['file'] );
    }

    /* ---------------------------------------------------------------- WordPress */

    public static function boot() {
        add_action( 'wp_ajax_' . self::AKCJA, array( __CLASS__, 'wydaj' ) );
    }

    /** Adres miniatury pozycji o tej nazwie (nonce w adresie — obrazek ładuje się zwykłym `<img>`). */
    public static function url( $nazwa, $wariant = 'm' ) {
        return add_query_arg( array( 'action' => self::AKCJA, 'n' => rawurlencode( (string) $nazwa ), 'w' => self::wariant( $wariant ), '_wpnonce' => wp_create_nonce( self::AKCJA ) ), admin_url( 'admin-ajax.php' ) );
    }

    /** `admin-ajax.php?action=fotozlecenia_miniatura` — obrazek albo 403/404 bez treści. */
    public static function wydaj() {
        if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( self::AKCJA, '_wpnonce', false ) ) {
            status_header( 403 );
            exit;
        }
        $sciezka = self::dla( sanitize_text_field( wp_unslash( (string) ( $_GET['n'] ?? '' ) ) ), self::wariant( (string) ( $_GET['w'] ?? '' ) ) );
        if ( is_wp_error( $sciezka ) ) {
            status_header( 404 );
            header( 'X-FotoZlecenia-Miniatura: ' . $sciezka->get_error_code() );
            exit;
        }
        header( 'Content-Type: image/jpeg' );
        header( 'Content-Length: ' . filesize( $sciezka ) );
        header( 'Cache-Control: private, max-age=604800' );
        readfile( $sciezka ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- plik z własnego katalogu, nazwa z sha1.
        exit;
    }

    /** Ścieżka gotowej miniatury (z cache albo zrobionej teraz). @return string|WP_Error */
    public static function dla( $nazwa, $wariant ) {
        if ( '' === self::klucz( $nazwa ) ) {
            return new WP_Error( 'fotozlecenia_miniatura_nazwa', 'Pozycja bez nazwy pliku.' );
        }
        $qnap   = new FotoZlecenia_QNAP_Client();
        $root   = FotoZlecenia_Folder_Builder::source_root();
        $zrodlo = self::zrodlo( $qnap->cached_or_build_index( $root ), $nazwa );
        if ( null === $zrodlo ) {
            $zrodlo = self::zrodlo( $qnap->index_source_files( $root ), $nazwa ); // Nowe zdjęcie: indeks starszy niż 15 min skanuje się od nowa.
        }
        if ( null === $zrodlo ) {
            return new WP_Error( 'fotozlecenia_miniatura_brak', 'Nie ma tego zdjęcia w magazynie na NAS-ie.' );
        }
        $katalog = self::katalog();
        $cel     = $katalog . '/' . self::plik( $zrodlo['dir'], $zrodlo['file'], $wariant );
        if ( is_file( $cel ) ) {
            return $cel;
        }
        $wynik = self::zrob( $qnap, $zrodlo, $katalog );
        $qnap->logout();
        return is_wp_error( $wynik ) ? $wynik : ( is_file( $cel ) ? $cel : new WP_Error( 'fotozlecenia_miniatura_zapis', 'Miniatura się nie zapisała.' ) );
    }

    /**
     * Jedno pobranie z NAS-a → obie wielkości. Blokada na plik zdjęcia: drugie żądanie o to samo czeka i bierze gotowe.
     *
     * @return true|WP_Error
     */
    private static function zrob( FotoZlecenia_QNAP_Client $qnap, array $zrodlo, $katalog ) {
        $blokada = fopen( $katalog . '/' . sha1( $zrodlo['dir'] . '/' . $zrodlo['file'] ) . '.lock', 'c' );
        if ( false === $blokada || ! flock( $blokada, LOCK_EX ) ) {
            return new WP_Error( 'fotozlecenia_miniatura_blokada', 'Nie udało się zablokować miniatury.' );
        }
        $wynik = is_file( $katalog . '/' . self::plik( $zrodlo['dir'], $zrodlo['file'], 'm' ) ) ? true : self::pobierz_i_zmniejsz( $qnap, $zrodlo, $katalog );
        flock( $blokada, LOCK_UN );
        fclose( $blokada );
        return $wynik;
    }

    /** @return true|WP_Error */
    private static function pobierz_i_zmniejsz( FotoZlecenia_QNAP_Client $qnap, array $zrodlo, $katalog ) {
        if ( function_exists( 'set_time_limit' ) ) {
            set_time_limit( self::CZAS );
        }
        $tmp = wp_tempnam( 'fz-miniatura' );
        if ( ! $qnap->download_to( $zrodlo['dir'], $zrodlo['file'], $tmp ) ) {
            wp_delete_file( $tmp );
            return new WP_Error( 'fotozlecenia_miniatura_nas', 'NAS: ' . $qnap->last_error );
        }
        $edytor = wp_get_image_editor( $tmp );
        if ( is_wp_error( $edytor ) ) {
            wp_delete_file( $tmp );
            return $edytor; // Np. NAS oddał komunikat błędu zamiast pliku.
        }
        $edytor->maybe_exif_rotate();
        $edytor->set_quality( self::JAKOSC );
        foreach ( self::BOKI as $wariant => $bok ) {
            $edytor->resize( $bok, $bok, false );
            $zapis = $edytor->save( $katalog . '/' . self::plik( $zrodlo['dir'], $zrodlo['file'], $wariant ), 'image/jpeg' );
            if ( is_wp_error( $zapis ) ) {
                wp_delete_file( $tmp );
                return $zapis;
            }
        }
        wp_delete_file( $tmp );
        return true;
    }

    /** Katalog miniatur: losowa nazwa w uploads (raz na zawsze w opcji), `.htaccess` Deny i pusty index.php. */
    public static function katalog() {
        $nazwa = (string) get_option( self::DIR_OPTION, '' );
        if ( 1 !== preg_match( '/^fotozlecenia-miniatury-[a-f0-9]{32}$/', $nazwa ) ) {
            $nazwa = 'fotozlecenia-miniatury-' . bin2hex( random_bytes( 16 ) );
            update_option( self::DIR_OPTION, $nazwa, false );
        }
        $dir = trailingslashit( wp_upload_dir()['basedir'] ) . $nazwa;
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
            file_put_contents( $dir . '/.htaccess', "# FotoZlecenia: miniatury tylko przez admin-ajax z kontrolą dostępu.\nRequire all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            file_put_contents( $dir . '/index.php', "<?php\n// Cisza.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        }
        return $dir;
    }
}
