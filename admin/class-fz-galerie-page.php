<?php
/**
 * Zamówienia z galerii po 2.4.0: osobnej zakładki już nie ma — są na wspólnej liście „Zamówienia”
 * (admin/class-fz-lista-galerie.php). Tu zostaje „Potwierdź wpłatę” (admin-post: nonce + uprawnienie, per zamówienie,
 * bez masowego — R23; powrót na listę z jej filtrami) i stary adres `fotozlecenia-galerie`, który pokazuje wspólną listę.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Galerie_Page {

    const SLUG  = 'fotozlecenia-galerie';
    const CAP   = 'fotozlecenia_manage_orders';
    const WYNIK = 'fotozlecenia_galerie_wynik_';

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
        add_action( 'admin_post_fotozlecenia_galerie_status', array( $this, 'status' ) );
    }

    /**
     * Status realizacji opłaconego zamówienia z galerii (2.13.0) i — gdy zaznaczone „powiadom klienta” — wiadomość
     * do klienta tą samą drogą co „Wiadomość do klienta” (mail + historia zamówienia). Ten sam status = bez maila.
     */
    public function status() {
        $id = absint( $_POST['zamowienie'] ?? 0 );
        if ( ! current_user_can( self::CAP ) || ! wp_verify_nonce( (string) wp_unslash( $_POST['_wpnonce'] ?? '' ), 'fotozlecenia_galerie_status_' . $id ) ) {
            wp_die( esc_html__( 'Brak uprawnień albo strona była zbyt długo otwarta — odśwież ją.', 'fotozlecenia' ), '', array( 'response' => 403 ) );
        }
        $status = FotoZlecenia_Realizacja::status_z_formularza( (string) wp_unslash( $_POST['status'] ?? '' ) );
        $lista  = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'limit' => 1 ) );
        $zam    = ! is_wp_error( $lista ) && isset( $lista[0] ) ? $lista[0] : null;
        if ( null === $status || null === $zam || 'paid' !== $zam['status'] ) {
            self::zapamietaj( array( 'typ' => 'error', 'tekst' => 'Status realizacji zmienisz tylko w opłaconym zamówieniu z galerii.' ) );
        } else {
            self::zapamietaj( self::zmien_status( $id, $zam['numer'], $status, ! empty( $_POST['powiadom'] ), FotoZlecenia_Realizacja::domyslny( $zam ) ) );
        }
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . FotoZlecenia_Orders_Dashboard::PAGE_SLUG ) );
        exit;
    }

    /** @return array{typ: string, tekst: string} */
    private static function zmien_status( $id, $numer, $status, $powiadom, $domyslny = FotoZlecenia_Realizacja::DOMYSLNY ) {
        $byl = FotoZlecenia_Realizacja::statusy( array( $id ) )[ $id ] ?? $domyslny;
        if ( ! FotoZlecenia_Realizacja::ustaw( $id, $status, get_current_user_id(), $domyslny ) ) {
            return array( 'typ' => 'error', 'tekst' => 'Nie udało się zapisać statusu.' );
        }
        $tekst = sprintf( 'Zamówienie #%s: %s.', $numer, FotoZlecenia_Realizacja::STATUSY[ $status ] );
        $tresc = $byl === $status || ! $powiadom ? '' : FotoZlecenia_Realizacja::tresc( $status, $numer );
        if ( '' === $tresc ) {
            return array( 'typ' => 'success', 'tekst' => $tekst );
        }
        $wynik = FotoZlecenia_Wiadomosci::wyslij( 'galeria', $id, $tresc, get_current_user_id() );
        if ( is_wp_error( $wynik ) ) {
            return array( 'typ' => 'error', 'tekst' => $tekst . ' Klient nie dostał wiadomości: ' . $wynik->get_error_message() );
        }
        return array( 'typ' => $wynik['ok'] ? 'success' : 'error', 'tekst' => $tekst . ' Wiadomość do klienta: ' . $wynik['komunikat'] );
    }

    /** Stary adres (zakładki, zakładki przeglądarki) — schowany w menu, pokazuje wspólną listę. */
    public function menu() {
        add_submenu_page( FotoZlecenia_FotoPanel::rodzic(), __( 'Zamówienia', 'fotozlecenia' ), __( 'Zamówienia', 'fotozlecenia' ), self::CAP, self::SLUG, array( FotoZlecenia_Orders_Dashboard::get_instance(), 'render_page' ) );
    }

    /** Komunikat po przekierowaniu (jeden na użytkownika, 2 minuty) — pokazuje go lista zamówień. */
    public static function zapamietaj( array $wynik ) {
        set_transient( self::WYNIK . get_current_user_id(), $wynik, 120 );
    }

    /** @return array{typ: string, tekst: string}|null */
    public static function odbierz() {
        $wynik = get_transient( self::WYNIK . get_current_user_id() );
        delete_transient( self::WYNIK . get_current_user_id() );
        return is_array( $wynik ) ? $wynik : null;
    }

    public function potwierdz() {
        $id    = absint( $_POST['zamowienie'] ?? 0 );
        $zam   = null;
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'limit' => 1 ) );
        if ( ! is_wp_error( $lista ) && ! empty( $lista ) ) {
            $zam = $lista[0];
        }
        $nonce  = (bool) wp_verify_nonce( (string) wp_unslash( $_POST['_wpnonce'] ?? '' ), 'fotozlecenia_galerie_potwierdz_' . $id );
        $odmowa = FotoZlecenia_Galerie::odmowa_potwierdzenia( $nonce, current_user_can( self::CAP ), $zam );
        $wynik  = null === $odmowa ? FotoZlecenia_Galerie::potwierdz( $id, wp_get_current_user()->user_login ) : new WP_Error( 'fotozlecenia_odmowa', $odmowa );
        self::zapamietaj( array( 'typ' => is_wp_error( $wynik ) ? 'error' : 'success', 'tekst' => is_wp_error( $wynik ) ? $wynik->get_error_message() : sprintf( 'Wpłata za zamówienie #%s potwierdzona — kasa i FotoWybór oznaczyły je jako opłacone.', $zam['numer'] ) ) );
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . FotoZlecenia_Orders_Dashboard::PAGE_SLUG ) );
        exit;
    }
}
