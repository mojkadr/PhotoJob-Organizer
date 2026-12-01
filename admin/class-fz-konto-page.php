<?php
/**
 * „Konto klienta” w panelu (2.9.0): szukasz po e-mailu, imieniu i nazwisku albo numerze zamówienia i widzisz to, co klient
 * ma w „Moich zdjęciach” — zamówienia nowego sklepu (stan wersji cyfrowej, zdjęcia) i starego sklepu (galeria na QNAP-ie,
 * kod, zdjęcia, termin), z liczbą zdjęć do pobrania i ostrzeżeniami. Linki QNAP sprawdzane na żywo (wynik 10 minut w pamięci).
 * Tylko odczyt. Logika: includes/class-fz-konto.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Konto_Page {

    const SLUG       = 'fotozlecenia-konto';
    const CAP        = 'fotozlecenia_manage_orders';
    const OSOB_MAX   = 5;
    const LINK_CACHE = 600;

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
    }

    public static function menu() {
        add_submenu_page( FotoZlecenia_FotoPanel::rodzic(), __( 'Konto klienta', 'fotozlecenia' ), __( 'Konto klienta', 'fotozlecenia' ), self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
    }

    /* ---------------------------------------------------------------- dane */

    /** @return list<array> Wiersze archiwum starego sklepu (FotoDostęp), raz na żądanie. */
    private static function archiwum() {
        static $rows = null;
        if ( null === $rows ) {
            $rows = function_exists( 'FotoDostep\Archiwum\rows' ) ? \FotoDostep\Archiwum\rows() : array();
        }
        return $rows;
    }

    /** @return array<string, array{user: WP_User|null, email: string}> Osoby pasujące do zapytania (najwyżej OSOB_MAX). */
    private static function osoby( array $z ) {
        $osoby = array();
        $dodaj = static function ( $user, $email ) use ( &$osoby ) {
            $email = strtolower( trim( (string) $email ) );
            $user  = $user instanceof WP_User ? $user : ( '' !== $email ? ( get_user_by( 'email', $email ) ?: null ) : null );
            $klucz = $user ? 'u' . $user->ID : 'e' . $email;
            if ( ( $user || '' !== $email ) && ! isset( $osoby[ $klucz ] ) ) {
                $osoby[ $klucz ] = array( 'user' => $user, 'email' => $user ? strtolower( $user->user_email ) : $email );
            }
        };
        if ( 'numer' === $z['typ'] ) {
            foreach ( self::archiwum() as $r ) {
                if ( (int) $r['old_order_id'] === (int) $z['wartosc'] ) {
                    $dodaj( (int) $r['user_id'] > 0 ? get_userdata( (int) $r['user_id'] ) : null, $r['email'] );
                }
            }
            foreach ( self::galeria_po_numerze( (int) $z['wartosc'] ) as $id ) {
                $e = FotoZlecenia_Galerie::email( $id );
                $dodaj( null, is_string( $e ) ? $e : '' );
            }
        } elseif ( 'email' === $z['typ'] ) {
            $dodaj( null, $z['wartosc'] );
        } elseif ( 'tekst' === $z['typ'] ) {
            foreach ( self::konta_po_tekscie( $z['wartosc'] ) as $u ) {
                $dodaj( $u, '' );
            }
            foreach ( self::archiwum() as $r ) {
                if ( FotoZlecenia_Konto::zawiera_slowa( $r['name'] . ' ' . $r['email'], $z['wartosc'] ) ) {
                    $dodaj( null, $r['email'] );
                }
            }
        }
        return array_slice( $osoby, 0, self::OSOB_MAX, true );
    }

    /** @return WP_User[] Konta, których imię, nazwisko, login, nazwa albo e-mail zawierają wszystkie słowa zapytania. */
    private static function konta_po_tekscie( $q ) {
        global $wpdb;
        $slowa = array_filter( explode( ' ', $q ), static fn ( $s ) => mb_strlen( $s ) >= 2 );
        $ids   = array();
        foreach ( $slowa as $s ) {
            $like = '%' . $wpdb->esc_like( $s ) . '%';
            $ids  = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ('first_name','last_name','billing_first_name','billing_last_name') AND meta_value LIKE %s LIMIT 50", $like ) ), $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s OR user_email LIKE %s OR display_name LIKE %s LIMIT 50", $like, $like, $like ) ) );
        }
        $out = array();
        foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
            $u = get_userdata( $id );
            $t = $u ? implode( ' ', array( $u->first_name, $u->last_name, get_user_meta( $id, 'billing_first_name', true ), get_user_meta( $id, 'billing_last_name', true ), $u->user_login, $u->display_name, $u->user_email ) ) : '';
            if ( $u && FotoZlecenia_Konto::zawiera_slowa( $t, $q ) ) {
                $out[] = $u;
            }
        }
        return array_slice( $out, 0, self::OSOB_MAX );
    }

    /** @return int[] Zamówienia sprzedaży z galerii o tym numerze (numer kasy albo nasz). */
    private static function galeria_po_numerze( $n ) {
        $z = FotoZlecenia_Galerie::dostepne() ? FotoZlecenia_Galerie::zamowienia( array( 'status' => 'all', 'limit' => 500 ) ) : array();
        $z = is_wp_error( $z ) ? array() : $z;
        return array_column( array_filter( $z, static fn ( $o ) => (int) $o['id'] === $n || (string) $o['numer'] === (string) $n ), 'id' );
    }

    /** @return list<array> Widoki zamówień osoby: nowy sklep (z konta) i stary sklep (z konta i z jej e-maila bez logowania). */
    private static function widoki( array $osoba ) {
        $uid = $osoba['user'] ? (int) $osoba['user']->ID : 0;
        $out = self::nowe( $osoba, $uid );
        foreach ( self::archiwum() as $r ) {
            $z_konta  = $uid > 0 && (int) $r['user_id'] === $uid;
            $z_emaila = 0 === (int) $r['user_id'] && '' !== $osoba['email'] && strtolower( (string) $r['email'] ) === $osoba['email'];
            if ( $z_konta || $z_emaila ) {
                $out[] = FotoZlecenia_Konto::stary_sklep( $r, time(), $uid > 0 || email_exists( (string) $r['email'] ) );
            }
        }
        return $out;
    }

    /**
     * Zamówienia z galerii osoby: te z „Moich zdjęć” konta i te z jej adresem złożone bez logowania (kasa nie przypina
     * ich do konta — klient ich na koncie nie widzi, a fotograf musi to wiedzieć).
     *
     * @return list<array>
     */
    private static function nowe( array $osoba, $uid ) {
        $na_koncie = $uid > 0 && function_exists( 'FotoDostep\Portal\account_rows' ) ? array_map( 'intval', array_column( \FotoDostep\Portal\account_rows( $uid ), 'id' ) ) : array();
        $ids       = array_values( array_unique( array_merge( $na_koncie, self::galeria_po_emailu( $osoba['email'] ) ) ) );
        if ( array() === $ids || ! FotoZlecenia_Galerie::dostepne() || ! function_exists( 'FotoPanel\Orders\delivery_view' ) ) {
            return array();
        }
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'status' => 'all', 'ids' => $ids, 'limit' => 500 ) );
        $wyd   = \FotoPanel\Orders\deliveries( 'fotowybor', $ids );
        $out   = array();
        foreach ( is_wp_error( $lista ) ? array() : $lista as $o ) {
            $out[] = FotoZlecenia_Konto::nowy_sklep( $o, \FotoPanel\Orders\delivery_view( $wyd[ (int) $o['id'] ] ?? null, time() ), in_array( (int) $o['id'], $na_koncie, true ), $uid > 0 );
        }
        return $out;
    }

    /** @return int[] Zamówienia z galerii z tym adresem. Adres zna kasa (pytanie na zamówienie) — mapa raz na żądanie. */
    private static function galeria_po_emailu( $email ) {
        static $emaile = null;
        if ( '' === $email || ! FotoZlecenia_Galerie::dostepne() ) {
            return array();
        }
        if ( null === $emaile ) {
            $emaile = array();
            $z      = FotoZlecenia_Galerie::zamowienia( array( 'status' => 'all', 'limit' => 500 ) );
            foreach ( is_wp_error( $z ) ? array() : $z as $o ) {
                $e                        = FotoZlecenia_Galerie::email( (int) $o['id'] );
                $emaile[ (int) $o['id'] ] = is_string( $e ) ? strtolower( trim( $e ) ) : '';
            }
        }
        return array_keys( array_filter( $emaile, static fn ( $e ) => $e === $email ) );
    }

    /** Stan linku QNAP z żywej strony udostępniania; wynik pewny trzymany 10 minut. */
    private static function stan_linku( $url ) {
        if ( '' === $url || false === strpos( $url, 'share.cgi' ) ) {
            return 'nieznany';
        }
        $klucz = 'fz_konto_link_' . md5( $url );
        $stan  = get_transient( $klucz );
        if ( is_string( $stan ) ) {
            return $stan;
        }
        $r    = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 2 ) );
        $stan = is_wp_error( $r ) ? 'nieznany' : FotoZlecenia_Konto::stan_linku_qnap( wp_remote_retrieve_response_code( $r ), wp_remote_retrieve_body( $r ) );
        if ( 'nieznany' !== $stan ) {
            set_transient( $klucz, $stan, self::LINK_CACHE );
        }
        return $stan;
    }

    /* ---------------------------------------------------------------- ekran */

    public static function render() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        $q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['q'] ) ) : '';
        $z = FotoZlecenia_Konto::zapytanie( $q );
        echo '<div class="wrap" data-fz-konto><h1>' . esc_html__( 'Konto klienta', 'fotozlecenia' ) . '</h1>';
        FotoZlecenia_FotoPanel::zakladki();
        echo '<p style="max-width:760px">Co klient widzi w „Moich zdjęciach” — sprawdź tutaj, zanim odpiszesz, że zdjęcia są na koncie. Linki na QNAP-ie są sprawdzane na żywo.</p>';
        echo '<form method="get" style="margin:12px 0 20px"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
        echo '<input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="e-mail, imię i nazwisko albo numer zamówienia" style="width:min(460px,100%)" data-fz-konto-q> <button class="button button-primary" data-fz-konto-szukaj>Szukaj</button></form>';
        if ( '' !== $q && '' === $z['typ'] ) {
            echo '<div class="notice notice-warning inline" data-fz-konto-za-krotko><p>Wpisz e-mail, numer zamówienia albo co najmniej 3 litery imienia lub nazwiska.</p></div>';
        } elseif ( '' !== $z['typ'] ) {
            $osoby = self::osoby( $z );
            echo array() === $osoby ? '<p data-fz-konto-brak>Nic nie znaleziono dla „' . esc_html( $q ) . '”.</p>' : '';
            foreach ( $osoby as $o ) {
                self::osoba( $o );
            }
        }
        echo '</div>';
    }

    private static function osoba( array $o ) {
        $u       = $o['user'];
        $widoki  = self::widoki( $o );
        $stany   = array();
        foreach ( $widoki as $w ) {
            $url = 'stary' === $w['zrodlo'] ? (string) ( $w['galeria']['url'] ?? '' ) : (string) ( $w['cyfrowa']['url'] ?? '' );
            $stany[ $url ] = '' === $url ? 'nieznany' : self::stan_linku( $url );
        }
        $martwe = array_keys( array_filter( $stany, static fn ( $s ) => 'nie-istnieje' === $s ) );
        $ile    = FotoZlecenia_Konto::do_pobrania( $widoki, $martwe );
        echo '<div class="card" style="max-width:920px;padding:12px 18px" data-fz-konto-osoba data-fz-konto-do-pobrania="' . (int) $ile . '">';
        echo '<h2 style="margin:4px 0">' . esc_html( $u ? $u->display_name : $o['email'] ) . '</h2>';
        echo '<p style="margin:2px 0">' . esc_html( $o['email'] ) . ' · ' . ( $u ? 'konto: <strong>jest</strong> (login ' . esc_html( $u->user_login ) . ')' : '<strong style="color:#b32d2e">brak konta</strong> — „Moich zdjęć” nie ma, zdjęcia tylko z linków w mailach' ) . '</p>';
        echo '<p style="font-size:15px;margin:8px 0" data-fz-konto-podsumowanie>' . ( $ile > 0 ? '✅ ' : '⚠️ ' ) . 'Do pobrania z konta teraz: <strong>' . (int) $ile . ' zdj.</strong> · zamówień: ' . count( $widoki ) . '</p>';
        foreach ( $widoki as $w ) {
            $url = 'stary' === $w['zrodlo'] ? (string) ( $w['galeria']['url'] ?? '' ) : (string) ( $w['cyfrowa']['url'] ?? '' );
            self::zamowienie( $w, $stany[ $url ] ?? 'nieznany' );
        }
        echo '</div>';
    }

    private static function zamowienie( array $w, $stan ) {
        $uwagi = $w['uwagi'];
        if ( 'nie-istnieje' === $stan ) {
            $uwagi[] = 'Link na QNAP-ie nie istnieje — klient zobaczy „strona nie istnieje”. Potrzebny nowy link.';
        }
        echo '<div style="border-top:1px solid #dcdcde;padding:8px 0" data-fz-konto-zamowienie="' . esc_attr( $w['numer'] ) . '">';
        echo '<p style="margin:0"><strong>' . ( 'stary' === $w['zrodlo'] ? 'Stary sklep ' : 'Nowy sklep · ' ) . esc_html( $w['numer'] ) . '</strong> · ' . esc_html( $w['data'] ) . ' · ' . esc_html( $w['status'] ) . ' · ';
        echo $w['widoczne'] ? 'widać w „Moich zdjęciach”' : '<strong style="color:#b32d2e">NIE widać w „Moich zdjęciach”</strong>';
        echo '' !== $w['do'] ? ' · dostęp do ' . esc_html( $w['do'] ) : '';
        echo '</p>';
        foreach ( $uwagi as $u ) {
            echo '<p style="margin:2px 0;color:#b32d2e" data-fz-konto-uwaga>⚠ ' . esc_html( $u ) . '</p>';
        }
        'stary' === $w['zrodlo'] ? self::stary( $w, $stan ) : self::nowy( $w, $stan );
        echo '</div>';
    }

    private static function link( $url, $stan ) {
        $znak = array( 'dziala' => '<span style="color:#008a20">✓ link działa</span>', 'nie-istnieje' => '<span style="color:#b32d2e">✗ link nie istnieje</span>', 'nieznany' => '<span style="color:#996800">? nie udało się sprawdzić</span>' );
        return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">otwórz</a> ' . '<span data-fz-konto-link="' . esc_attr( $stan ) . '">' . ( $znak[ $stan ] ?? $znak['nieznany'] ) . '</span>';
    }

    private static function stary( array $w, $stan ) {
        if ( null !== $w['galeria'] ) {
            echo '<p style="margin:4px 0">Galeria: ' . self::link( $w['galeria']['url'], $stan ) . ( '' === $w['galeria']['kod'] ? '' : ' · kod: <code data-fz-konto-kod>' . esc_html( $w['galeria']['kod'] ) . '</code>' ) . '</p>';
            echo '<p style="margin:2px 0" data-fz-konto-zdjecia="' . count( $w['galeria']['zdjecia'] ) . '">Zdjęcia (' . count( $w['galeria']['zdjecia'] ) . '): ' . esc_html( implode( ', ', $w['galeria']['zdjecia'] ) ) . '</p>';
        }
        foreach ( $w['pojedyncze'] as $p ) {
            echo '<p style="margin:2px 0">' . esc_html( $p['nazwa'] ) . ': <a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener noreferrer">link</a></p>';
        }
        if ( array() !== $w['bez_pliku'] ) {
            echo '<p style="margin:2px 0;color:#646970" data-fz-konto-bez-pliku="' . count( $w['bez_pliku'] ) . '">Bez pliku (' . count( $w['bez_pliku'] ) . '): ' . esc_html( implode( ', ', $w['bez_pliku'] ) ) . '</p>';
        }
        echo $w['odbitki'] > 0 ? '<p style="margin:2px 0;color:#646970">Odbitki: ' . (int) $w['odbitki'] . ' poz.</p>' : '';
    }

    private static function nowy( array $w, $stan ) {
        if ( null !== $w['cyfrowa'] ) {
            echo '<p style="margin:4px 0">Wersja cyfrowa: ' . esc_html( $w['cyfrowa']['stan'] ) . ( '' === $w['cyfrowa']['url'] ? '' : ' · ' . self::link( $w['cyfrowa']['url'], $stan ) ) . '</p>';
        }
        foreach ( $w['linie'] as $l ) {
            echo '<p style="margin:2px 0" data-fz-konto-zdjecia="' . count( $l['zdjecia'] ) . '">' . esc_html( $l['nazwa'] ) . ' (' . count( $l['zdjecia'] ) . '): ' . esc_html( implode( ', ', $l['zdjecia'] ) ) . '</p>';
        }
    }
}
