<?php
/**
 * Aplikacja na telefon (2.8.0) — API (`/wp-json/fotozlecenia/v1/app/…`) i strona aplikacji (`/fotozlecenia-app/`
 * + manifest do ikony na ekranie głównym). Dostęp: urządzenie z ciasteczka (class-fz-aplikacja-urzadzenia.php);
 * zmiany (POST) dodatkowo tylko z nagłówkiem `X-FZ-App: 1` — formularz z obcej strony go nie wyśle. Odpowiedzi bez
 * pamięci podręcznej (LiteSpeed nie może podać jednej osobie wpłat drugiej). Wpłata zaksięgowana = ta sama ścieżka co
 * „Potwierdź wpłatę” w panelu (kontrakt FotoWyboru: kasa, dziennik, wydanie wersji cyfrowej).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Aplikacja_Api {

    const NS      = 'fotozlecenia/v1';
    const SCIEZKA = 'fotozlecenia-app';

    public static function boot() {
        add_action( 'rest_api_init', array( __CLASS__, 'trasy' ) );
        add_action( 'template_redirect', array( __CLASS__, 'strona' ), 0 );
    }

    public static function trasy() {
        $get  = array( __CLASS__, 'dostep' );
        $post = array( __CLASS__, 'dostep_zmiana' );
        register_rest_route( self::NS, '/app/paruj', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'paruj' ), 'permission_callback' => '__return_true' ) );
        register_rest_route( self::NS, '/app/ja', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'ja' ), 'permission_callback' => $get ) );
        register_rest_route( self::NS, '/app/wplaty', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'wplaty' ), 'permission_callback' => $get ) );
        register_rest_route( self::NS, '/app/wplaty/(?P<id>[1-9]\d{0,18})', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'zaksieguj' ), 'permission_callback' => $post ) );
        register_rest_route( self::NS, '/app/przychod', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'przychod' ), 'permission_callback' => $get ) );
        register_rest_route( self::NS, '/app/odlacz', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'odlacz' ), 'permission_callback' => $post ) );
    }

    /* ---------------------------------------------------------------- dostęp */

    /** Odpowiedź bez pamięci podręcznej (przeglądarka, LiteSpeed). */
    private static function bez_cache( $dane, $status = 200 ) {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        do_action( 'litespeed_control_set_nocache', 'FotoZlecenia: aplikacja' );
        $r = $dane instanceof WP_Error ? $dane : new WP_REST_Response( $dane, $status );
        if ( $r instanceof WP_REST_Response ) {
            $r->header( 'Cache-Control', 'no-store, private' );
            $r->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
        }
        return $r;
    }

    public static function dostep() {
        do_action( 'litespeed_control_set_nocache', 'FotoZlecenia: aplikacja' );
        return null !== FotoZlecenia_Aplikacja_Urzadzenia::z_ciasteczka() ? true : new WP_Error( 'fz_app_401', 'To urządzenie nie jest połączone z FotoZleceniami.', array( 'status' => 401 ) );
    }

    public static function dostep_zmiana( WP_REST_Request $req ) {
        if ( '1' !== (string) $req->get_header( 'x_fz_app' ) ) {
            return new WP_Error( 'fz_app_403', 'Zmiany tylko z aplikacji.', array( 'status' => 403 ) );
        }
        return self::dostep();
    }

    /* ---------------------------------------------------------------- trasy */

    public static function paruj( WP_REST_Request $req ) {
        $ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- tylko klucz limitu (md5).
        if ( ! FotoZlecenia_Aplikacja_Urzadzenia::proba_wolna( $ip ) ) {
            return self::bez_cache( new WP_Error( 'fz_app_limit', 'Za dużo prób. Odczekaj 15 minut i wygeneruj nowy kod.', array( 'status' => 429 ) ) );
        }
        $wynik = FotoZlecenia_Aplikacja_Urzadzenia::paruj( $req->get_param( 'kod' ), $req->get_param( 'nazwa' ) );
        if ( is_wp_error( $wynik ) ) {
            return self::bez_cache( $wynik );
        }
        FotoZlecenia_Aplikacja_Urzadzenia::ustaw_ciasteczko( $wynik['token'] );
        return self::bez_cache( array( 'ok' => true ) );
    }

    public static function ja() {
        $u = wp_get_current_user();
        $d = FotoZlecenia_Aplikacja_Urzadzenia::z_ciasteczka();
        return self::bez_cache( array( 'uzytkownik' => (string) $u->display_name, 'urzadzenie' => (string) ( $d['nazwa'] ?? '' ), 'od' => null === $d ? '' : get_date_from_gmt( $d['utworzone'], 'd.m.Y' ), 'sklep' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
    }

    public static function wplaty() {
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'status' => 'pending', 'limit' => 200 ) );
        if ( is_wp_error( $lista ) ) {
            return self::bez_cache( new WP_Error( 'fz_app_galerie', $lista->get_error_message(), array( 'status' => 503 ) ) );
        }
        $wplaty = array_map( function ( $z ) {
            return FotoZlecenia_Aplikacja::wplata( $z, get_date_from_gmt( $z['utworzone'], 'd.m H:i' ) );
        }, $lista );
        return self::bez_cache( array( 'wplaty' => $wplaty, 'suma' => array_sum( array_column( $wplaty, 'kwota' ) ) ) );
    }

    public static function zaksieguj( WP_REST_Request $req ) {
        $id    = (int) $req['id'];
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'limit' => 1 ) );
        $zam   = is_wp_error( $lista ) || empty( $lista ) ? null : $lista[0];
        $odmowa = FotoZlecenia_Galerie::odmowa_potwierdzenia( true, current_user_can( FotoZlecenia_Aplikacja_Urzadzenia::CAP ), $zam );
        if ( null !== $odmowa ) {
            return self::bez_cache( new WP_Error( 'fz_app_odmowa', $odmowa, array( 'status' => 409 ) ) );
        }
        $wynik = FotoZlecenia_Galerie::potwierdz( $id, wp_get_current_user()->user_login . ' (aplikacja)' );
        if ( is_wp_error( $wynik ) ) {
            return self::bez_cache( new WP_Error( 'fz_app_potwierdz', $wynik->get_error_message(), array( 'status' => 409 ) ) );
        }
        $cyfrowa = FotoZlecenia_Aplikacja::wplata( $zam, '' )['cyfrowa'];
        if ( $cyfrowa && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
            spawn_cron(); // Wydanie cyfrowej czeka w WP-Cron „od razu” — bez tego ruszyłoby przy następnym przebiegu (do 5 min).
        }
        return self::bez_cache( array( 'ok' => true, 'komunikat' => sprintf( 'Zamówienie #%s opłacone.%s', $zam['numer'], $cyfrowa ? ' Wersja cyfrowa idzie do klienta.' : '' ) ) );
    }

    public static function przychod( WP_REST_Request $req ) {
        $okres = FotoZlecenia_Aplikacja::okres( (string) ( $req->get_param( 'okres' ) ?: 'miesiac' ), new DateTimeImmutable( current_time( 'Y-m-d' ) ), $req->get_param( 'od' ), $req->get_param( 'do' ) );
        if ( null === $okres ) {
            return self::bez_cache( new WP_Error( 'fz_app_okres', 'Nieprawidłowy okres (daty RRRR-MM-DD, od ≤ do, najwyżej 400 dni).', array( 'status' => 400 ) ) );
        }
        list( $od, $do ) = $okres;
        $sklep = class_exists( 'WooCommerce' ) ? FotoZlecenia_Accounting_Table_Generator::get_instance()->get_woo_orders( $od, $do ) : array(); // 2.13.0: bez galerii i archiwum — są niżej osobno.
        $wynik = FotoZlecenia_Aplikacja::podsumowanie( array( 'sklep' => $sklep, 'galerie' => FotoZlecenia_Raport_Zrodla::galerie( $od, $do ), 'archiwum' => FotoZlecenia_Raport_Zrodla::archiwum( $od, $do ) ) );
        return self::bez_cache( array( 'od' => $od, 'do' => $do ) + $wynik );
    }

    public static function odlacz() {
        $d = FotoZlecenia_Aplikacja_Urzadzenia::z_ciasteczka();
        FotoZlecenia_Aplikacja_Urzadzenia::odlacz( (int) $d['id'] );
        FotoZlecenia_Aplikacja_Urzadzenia::usun_ciasteczko();
        return self::bez_cache( array( 'ok' => true ) );
    }

    /* ---------------------------------------------------------------- strona aplikacji */

    /** Adres aplikacji (z katalogiem strony, gdy WordPress nie stoi w głównym). */
    public static function adres() {
        return home_url( '/' . self::SCIEZKA . '/' );
    }

    /** `/fotozlecenia-app/` → strona aplikacji, `/fotozlecenia-app/manifest.webmanifest` → manifest. Inne adresy bez zmian. */
    public static function strona() {
        $sciezka = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- porównanie z dwoma stałymi adresami.
        $baza    = (string) wp_parse_url( self::adres(), PHP_URL_PATH );
        if ( $sciezka !== $baza && $sciezka !== $baza . 'manifest.webmanifest' && $sciezka !== rtrim( $baza, '/' ) ) {
            return;
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        do_action( 'litespeed_control_set_nocache', 'FotoZlecenia: aplikacja' );
        status_header( 200 );
        nocache_headers();
        header( 'X-LiteSpeed-Cache-Control: no-cache' );
        header( 'X-Robots-Tag: noindex, nofollow' );
        if ( str_ends_with( $sciezka, 'manifest.webmanifest' ) ) {
            header( 'Content-Type: application/manifest+json; charset=utf-8' );
            echo wp_json_encode( self::manifest(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
            exit;
        }
        header( 'Content-Type: text/html; charset=utf-8' );
        echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- szablon z esc_* w html().
        exit;
    }

    private static function plik( $nazwa ) {
        return plugins_url( 'aplikacja/' . $nazwa, FOTOZLECENIA_PLUGIN_FILE ) . '?v=' . rawurlencode( FOTOZLECENIA_VERSION );
    }

    public static function manifest() {
        return array(
            'name'             => 'FotoZlecenia',
            'short_name'       => 'Zlecenia',
            'lang'             => 'pl',
            'start_url'        => self::adres(),
            'scope'            => self::adres(),
            'display'          => 'standalone',
            'background_color' => '#f4f2ee',
            'theme_color'      => '#1f2a2e',
            'icons'            => array(
                array( 'src' => self::plik( 'ikona-192.png' ), 'sizes' => '192x192', 'type' => 'image/png' ),
                array( 'src' => self::plik( 'ikona-512.png' ), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable' ),
            ),
        );
    }

    private static function html() {
        $szablon = (string) file_get_contents( FOTOZLECENIA_PLUGIN_DIR . 'aplikacja/aplikacja.html' );
        return strtr( $szablon, array(
            '{{API}}'      => esc_url( rest_url( self::NS . '/app/' ) ),
            '{{CSS}}'      => esc_url( self::plik( 'aplikacja.css' ) ),
            '{{JS}}'       => esc_url( self::plik( 'aplikacja.js' ) ),
            '{{MANIFEST}}' => esc_url( self::adres() . 'manifest.webmanifest' ),
            '{{IKONA}}'    => esc_url( self::plik( 'ikona-180.png' ) ),
            '{{SKLEP}}'    => esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
        ) );
    }
}
