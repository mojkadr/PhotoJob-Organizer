<?php
/**
 * Ekran „Zamówienia z galerii” (FotoZlecenia → zamówienia FotoWyboru): lista z filtrem stanu, propozycje wpłat
 * z wgranego wyciągu, „Potwierdź wpłatę” per zamówienie (bez masowego — R23) i paczka druku z zaznaczonych
 * opłaconych (nowy numer albo dopisanie do istniejącego). Zapisy przez admin-post: nonce + uprawnienie.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Galerie_Page {

    const SLUG     = 'fotozlecenia-galerie';
    const CAP      = 'fotozlecenia_manage_orders';
    const WYNIK    = 'fotozlecenia_galerie_wynik_';
    const STANY    = array( 'all' => 'Wszystkie', 'pending' => 'Czekają na wpłatę', 'paid' => 'Opłacone' );

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'menu' ), 20 );
        add_action( 'admin_post_fotozlecenia_galerie_potwierdz', array( $this, 'potwierdz' ) );
        add_action( 'admin_post_fotozlecenia_galerie_druk', array( $this, 'druk' ) );
    }

    public function menu() {
        add_submenu_page( FotoZlecenia_FotoPanel::rodzic(), __( 'Zamówienia z galerii', 'fotozlecenia' ), __( 'Zamówienia z galerii', 'fotozlecenia' ), self::CAP, self::SLUG, array( $this, 'render' ) );
    }

    private static function url( array $args = array() ) {
        return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
    }

    /** Komunikat po przekierowaniu (jeden na użytkownika, 2 minuty). */
    private static function zapamietaj( array $wynik ) {
        set_transient( self::WYNIK . get_current_user_id(), $wynik, 120 );
    }

    /* ---------------------------------------------------------------- zapisy */

    public function potwierdz() {
        $id  = absint( $_POST['zamowienie'] ?? 0 );
        $zam = null;
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'limit' => 1 ) );
        if ( ! is_wp_error( $lista ) && ! empty( $lista ) ) {
            $zam = $lista[0];
        }
        $nonce   = (bool) wp_verify_nonce( (string) wp_unslash( $_POST['_wpnonce'] ?? '' ), 'fotozlecenia_galerie_potwierdz_' . $id );
        $odmowa  = FotoZlecenia_Galerie::odmowa_potwierdzenia( $nonce, current_user_can( self::CAP ), $zam );
        $wynik   = null === $odmowa ? FotoZlecenia_Galerie::potwierdz( $id, wp_get_current_user()->user_login ) : new WP_Error( 'fotozlecenia_odmowa', $odmowa );
        self::zapamietaj( array( 'typ' => is_wp_error( $wynik ) ? 'error' : 'success', 'tekst' => is_wp_error( $wynik ) ? $wynik->get_error_message() : sprintf( 'Wpłata za zamówienie #%s potwierdzona — kasa i FotoWybór oznaczyły je jako opłacone.', $zam['numer'] ) ) );
        wp_safe_redirect( self::url( array( 'stan' => sanitize_key( (string) ( $_POST['stan'] ?? 'all' ) ) ) ) );
        exit;
    }

    public function druk() {
        if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'fotozlecenia_galerie_druk' ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'fotozlecenia' ), '', array( 'response' => 403 ) );
        }
        $ids   = array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ?? array() ) ) ) );
        $batch = sanitize_text_field( (string) wp_unslash( $_POST['paczka'] ?? '' ) );
        $wynik = array() === $ids ? new WP_Error( 'fotozlecenia_nic', __( 'Zaznacz opłacone zamówienia do druku.', 'fotozlecenia' ) ) : FotoZlecenia_Galerie_Druk::zbuduj( $ids, '' === $batch ? null : $batch );
        self::zapamietaj( is_wp_error( $wynik ) ? array( 'typ' => 'error', 'tekst' => $wynik->get_error_message() ) : array( 'typ' => 'druk', 'druk' => $wynik ) );
        wp_safe_redirect( self::url() );
        exit;
    }

    /* ---------------------------------------------------------------- ekran */

    public function render() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        echo '<div class="wrap" data-fz-galerie><h1>' . esc_html__( 'Zamówienia z galerii', 'fotozlecenia' ) . '</h1>';
        FotoZlecenia_FotoPanel::zakladki();
        echo '<p class="description">Zamówienia rodziców z galerii FotoWyboru (FotoPanel). Opłacone zaznacz i zbuduj folder druku — trafią do tych samych paczek i pod te same nazwy plików co zamówienia ze sklepu.</p>';
        $stan  = sanitize_key( (string) ( $_GET['stan'] ?? 'all' ) );
        $stan  = isset( self::STANY[ $stan ] ) ? $stan : 'all';
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'status' => $stan, 'limit' => 200 ) );
        if ( is_wp_error( $lista ) ) {
            echo '<div class="notice notice-warning"><p data-fz-galerie-brak>' . esc_html( $lista->get_error_message() ) . '</p></div></div>';
            return;
        }
        $this->render_wynik();
        $propozycje = $this->propozycje_z_wyciagu( $lista );
        $this->render_filtry( $stan );
        $this->render_druk_form();
        $this->render_tabela( $lista, $propozycje, $stan );
        echo '</div>';
    }

    private function render_wynik() {
        $wynik = get_transient( self::WYNIK . get_current_user_id() );
        if ( ! is_array( $wynik ) ) {
            return;
        }
        delete_transient( self::WYNIK . get_current_user_id() );
        if ( 'druk' !== $wynik['typ'] ) {
            echo '<div class="notice notice-' . ( 'error' === $wynik['typ'] ? 'error' : 'success' ) . '" data-fz-komunikat="' . esc_attr( $wynik['typ'] ) . '"><p>' . esc_html( $wynik['tekst'] ) . '</p></div>';
            return;
        }
        $d = $wynik['druk'];
        $bledy = array_filter( $d['wyniki'], function ( $w ) { return 'blad' === $w['stan']; } );
        echo '<div class="notice notice-' . ( $bledy ? 'warning' : 'success' ) . '" data-fz-wynik-druku data-numer="' . esc_attr( $d['numer'] ) . '"><p><strong>Paczka ' . esc_html( $d['numer'] ) . '</strong> — skopiowane ' . (int) $d['skopiowane'] . ', już były ' . (int) $d['pominiete'] . ', błędy ' . count( $bledy ) . '. Folder: <code>' . esc_html( $d['folder'] ) . '</code></p>';
        echo '<ul style="margin:0 0 8px 18px;list-style:disc">';
        foreach ( $d['wyniki'] as $w ) {
            echo '<li data-fz-plik="' . esc_attr( $w['stan'] ) . '">#' . esc_html( $w['numer'] ) . ' ' . esc_html( $w['opis'] ) . ' — ' . esc_html( 'ok' === $w['stan'] ? 'skopiowane' : ( 'jest' === $w['stan'] ? 'już było' : 'BŁĄD: ' . $w['info'] ) ) . '</li>';
        }
        foreach ( array_merge( $d['dodatki'], $d['pominiete_linie'] ) as $info ) {
            echo '<li data-fz-dodatek>' . esc_html( $info ) . '</li>';
        }
        echo '</ul></div>';
    }

    /** Wgrany wyciąg (POST na ten ekran): numer zamówienia → data wpłaty. Plik nie jest zapisywany. */
    private function propozycje_z_wyciagu( array $lista ) {
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( self::url( array( 'stan' => sanitize_key( (string) ( $_GET['stan'] ?? 'all' ) ) ) ) ) . '" style="margin:12px 0;padding:8px 12px;background:#fff;border:1px solid #c3c4c7;display:flex;gap:8px;align-items:center;flex-wrap:wrap">';
        wp_nonce_field( 'fotozlecenia_galerie_wyciag' );
        echo '<label for="fz_wyciag"><strong>Wyciąg z banku (PDF lub CSV):</strong></label> <input type="file" id="fz_wyciag" name="wyciag" accept=".pdf,.csv,.txt" data-fz-wyciag> <button class="button" data-fz-wyciag-sprawdz>Sprawdź wpłaty</button> <span class="description">Pokaże datę wpłaty przy zamówieniach, które na nią czekają. Potwierdzasz każde osobno.</span></form>';
        if ( empty( $_FILES['wyciag'] ) || ! check_admin_referer( 'fotozlecenia_galerie_wyciag' ) ) {
            return array();
        }
        $transakcje = FotoZlecenia_Bank_Statement::parse_upload( $_FILES['wyciag'] );
        if ( is_wp_error( $transakcje ) || null === $transakcje ) {
            echo '<div class="notice notice-error"><p>' . esc_html( is_wp_error( $transakcje ) ? $transakcje->get_error_message() : 'Wybierz plik wyciągu.' ) . '</p></div>';
            return array();
        }
        $propozycje = FotoZlecenia_Galerie::propozycje( $transakcje, $lista );
        echo '<div class="notice notice-info" data-fz-wyciag-wynik="' . count( $propozycje ) . '"><p>Wyciąg: ' . count( $transakcje ) . ' operacji, dopasowane wpłaty: ' . count( $propozycje ) . '.</p></div>';
        return $propozycje;
    }

    private function render_filtry( $stan ) {
        echo '<p data-fz-filtry>';
        foreach ( self::STANY as $id => $nazwa ) {
            echo $id === $stan ? '<strong>' . esc_html( $nazwa ) . '</strong> ' : '<a href="' . esc_url( self::url( array( 'stan' => $id ) ) ) . '" data-fz-filtr="' . esc_attr( $id ) . '">' . esc_html( $nazwa ) . '</a> ';
        }
        echo '</p>';
    }

    private function render_druk_form() {
        echo '<form id="fz-druk" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:8px 0;display:flex;gap:8px;align-items:center;flex-wrap:wrap">';
        echo '<input type="hidden" name="action" value="fotozlecenia_galerie_druk">';
        wp_nonce_field( 'fotozlecenia_galerie_druk' );
        echo '<button class="button button-primary" data-fz-druk>Zbuduj folder druku z zaznaczonych</button> <label>albo dopisz do: <select name="paczka" data-fz-paczka><option value="">— nowy folder —</option>';
        foreach ( FotoZlecenia_Print_Batch::recent( 25 ) as $b ) {
            echo '<option value="' . esc_attr( $b['number'] ) . '">' . esc_html( $b['number'] . ' · ' . (int) $b['file_count'] . ' plik.' ) . '</option>';
        }
        echo '</select></label></form>';
    }

    private function render_tabela( array $lista, array $propozycje, $stan ) {
        if ( empty( $lista ) ) {
            echo '<p data-fz-galerie-pusto>Brak zamówień z galerii w tym widoku.</p>';
            return;
        }
        $zbudowane = FotoZlecenia_Galerie_Druk::zbudowane();
        echo '<div style="overflow-x:auto"><table class="widefat striped" data-fz-galerie-tabela><thead><tr><th></th><th>Nr</th><th>Data</th><th>Sesja</th><th>Dzieci</th><th>Kwota</th><th>Stan</th><th>Paczka druku</th><th>Zawartość</th></tr></thead><tbody>';
        foreach ( $lista as $z ) {
            $this->render_wiersz( $z, $propozycje[ (string) $z['numer'] ] ?? '', $zbudowane[ (int) $z['id'] ] ?? '', $stan );
        }
        echo '</tbody></table></div>';
    }

    private function render_wiersz( array $z, $propozycja, $paczka, $stan ) {
        $platne = 'paid' === $z['status'];
        echo '<tr data-fz-galerie-wiersz="' . (int) $z['id'] . '" data-fz-numer="' . esc_attr( $z['numer'] ) . '" data-fz-stan="' . esc_attr( $z['status'] ) . '">';
        echo '<td>' . ( $platne ? '<input type="checkbox" name="ids[]" value="' . (int) $z['id'] . '" form="fz-druk" data-fz-zaznacz>' : '' ) . '</td>';
        echo '<td>#' . esc_html( $z['numer'] ) . '</td><td>' . esc_html( mysql2date( 'Y-m-d', $z['utworzone'] ) ) . '</td><td>' . esc_html( $z['sesja'] ) . '</td><td>' . esc_html( $z['klient'] ) . '</td>';
        echo '<td>' . esc_html( number_format_i18n( $z['kwota'] / 100, 2 ) ) . ' zł</td><td>';
        if ( $platne ) {
            echo '<span style="color:#13612e">Opłacone' . ( $z['oplacone'] ? ' ' . esc_html( mysql2date( 'd.m', $z['oplacone'] ) ) : '' ) . '</span>';
        } elseif ( 'pending' === $z['status'] ) {
            echo '<span style="color:#b32d2e">Czeka na wpłatę</span>' . ( '' !== $propozycja ? '<br><strong data-fz-propozycja="' . esc_attr( $propozycja ) . '">Wpłata z wyciągu: ' . esc_html( mysql2date( 'd.m.Y', $propozycja ) ) . '</strong>' : '' );
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:4px"><input type="hidden" name="action" value="fotozlecenia_galerie_potwierdz"><input type="hidden" name="zamowienie" value="' . (int) $z['id'] . '"><input type="hidden" name="stan" value="' . esc_attr( $stan ) . '">';
            wp_nonce_field( 'fotozlecenia_galerie_potwierdz_' . (int) $z['id'] );
            echo '<button class="button button-small" data-fz-potwierdz onclick="return confirm(' . esc_attr( wp_json_encode( 'Potwierdzić wpłatę za zamówienie #' . $z['numer'] . '?' ) ) . ')">Potwierdź wpłatę</button></form>';
        } else {
            echo esc_html__( 'Anulowane', 'fotozlecenia' );
        }
        echo '</td><td data-fz-w-paczce>' . esc_html( $paczka ) . '</td><td><details><summary>' . count( $z['linie'] ) . ' poz.</summary><ul style="margin:4px 0 0 16px;list-style:disc">';
        foreach ( $z['linie'] as $l ) {
            echo '<li>' . esc_html( $l['nazwa'] . ' × ' . (int) $l['sztuki'] . ( '' === $l['dziecko'] ? '' : ' — ' . basename( $l['dziecko'] ) ) ) . '</li>';
        }
        echo '</ul></details></td></tr>';
    }
}
