<?php
/**
 * Zakładka „Stare zamówienia” (2.6.0): paczki eksportu starego sklepu leżące na serwerze obok katalogu WWW,
 * podgląd przed wgraniem (nowe / zmienione / bez zmian, po miesiącach) i „Wgraj” — do tabeli archiwum FotoZleceń,
 * bez zamówień WooCommerce i Fluent Carta. Wgranie jest powtarzalne: w dniu przełączenia sklepu nowsza paczka
 * dogra tylko nowe i zmienione. Zmiana statusu zamówienia z archiwum — z listy „Zamówienia” (admin-post niżej).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Archiwum_Page {

    const SLUG = 'fotozlecenia-archiwum';
    const CAP  = 'fotozlecenia_manage_orders';

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'menu' ), 20 );
        add_action( 'admin_post_fotozlecenia_archiwum_wgraj', array( $this, 'wgraj' ) );
        add_action( 'admin_post_fotozlecenia_archiwum_status', array( $this, 'status' ) );
    }

    public function menu() {
        add_submenu_page( FotoZlecenia_FotoPanel::rodzic(), __( 'Stare zamówienia', 'fotozlecenia' ), __( 'Stare zamówienia', 'fotozlecenia' ), self::CAP, self::SLUG, array( $this, 'render' ) );
    }

    /* ---------------------------------------------------------------- akcje */

    /** „Wgraj”: uprawnienie i nonce, suma paczki, plan, zapis; wynik jako komunikat na tej zakładce. */
    public function wgraj() {
        $nazwa = sanitize_text_field( (string) wp_unslash( $_POST['paczka'] ?? '' ) );
        if ( ! current_user_can( self::CAP ) || ! wp_verify_nonce( (string) wp_unslash( $_POST['_wpnonce'] ?? '' ), 'fotozlecenia_archiwum_wgraj' ) ) {
            wp_die( esc_html__( 'Brak uprawnień albo strona była zbyt długo otwarta — odśwież ją.', 'fotozlecenia' ), '', array( 'response' => 403 ) );
        }
        $paczka = FotoZlecenia_Archiwum_Paczki::wczytaj( $nazwa );
        if ( is_wp_error( $paczka ) ) {
            FotoZlecenia_Galerie_Page::zapamietaj( array( 'typ' => 'error', 'tekst' => $paczka->get_error_message() ) );
        } else {
            $plan  = FotoZlecenia_Archiwum::plan( $paczka['rekordy'], $paczka['zrodlo'], FotoZlecenia_Archiwum_Baza::znane( $paczka['zrodlo'] ) );
            $wynik = FotoZlecenia_Archiwum_Baza::zapisz( $plan );
            FotoZlecenia_Galerie_Page::zapamietaj(
                array(
                    'typ'   => $wynik['bledy'] > 0 ? 'error' : 'success',
                    'tekst' => sprintf( 'Paczka %s: wgrane nowe %d, zaktualizowane %d, bez zmian %d%s%s.', $nazwa, $wynik['nowe'], $wynik['zmienione'], $plan['bez_zmian'], $plan['bledne'] > 0 ? ', pominięte rekordy bez numeru lub daty ' . $plan['bledne'] : '', $wynik['bledy'] > 0 ? ', NIEZAPISANE (błąd bazy) ' . $wynik['bledy'] : '' ),
                )
            );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
        exit;
    }

    /** Zmiana statusu zamówienia z archiwum (lista „Zamówienia”); „ze sklepu” = powrót do statusu ze starego sklepu. */
    public function status() {
        $id = absint( $_POST['archiwum'] ?? 0 );
        if ( ! current_user_can( self::CAP ) || ! wp_verify_nonce( (string) wp_unslash( $_POST['_wpnonce'] ?? '' ), 'fotozlecenia_archiwum_status_' . $id ) ) {
            wp_die( esc_html__( 'Brak uprawnień albo strona była zbyt długo otwarta — odśwież ją.', 'fotozlecenia' ), '', array( 'response' => 403 ) );
        }
        $surowy = sanitize_key( (string) wp_unslash( $_POST['status'] ?? '' ) );
        $w      = FotoZlecenia_Archiwum_Baza::jeden( $id );
        if ( null === $w || ( null === FotoZlecenia_Archiwum::status_z_formularza( $surowy ) && 'ze-sklepu' !== $surowy ) ) {
            FotoZlecenia_Galerie_Page::zapamietaj( array( 'typ' => 'error', 'tekst' => 'Nie ma takiego zamówienia w archiwum albo statusu.' ) );
        } else {
            $status = FotoZlecenia_Archiwum::status_do_zapisu( $surowy, $w ); // 2.13.0: taki jak w sklepie = bez własnej zmiany.
            $ok     = FotoZlecenia_Archiwum_Baza::ustaw_status( $id, $status );
            FotoZlecenia_Galerie_Page::zapamietaj( array( 'typ' => $ok ? 'success' : 'error', 'tekst' => $ok ? sprintf( 'Zamówienie #%s z archiwum: %s.', $w['numer'], null === $status ? 'status jak w starym sklepie' : FotoZlecenia_Archiwum::STATUSY[ $status ] ) : 'Nie udało się zapisać statusu.' ) );
        }
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . FotoZlecenia_Orders_Dashboard::PAGE_SLUG ) );
        exit;
    }

    /* ---------------------------------------------------------------- ekran */

    public function render() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        echo '<div class="wrap" data-fz-archiwum><h1>' . esc_html__( 'Stare zamówienia', 'fotozlecenia' ) . '</h1>';
        FotoZlecenia_FotoPanel::zakladki();
        FotoZlecenia_Lista_Galerie::render_komunikat();
        $s = FotoZlecenia_Archiwum_Baza::statystyki();
        echo '<p data-fz-archiwum-stan="' . (int) $s['ile'] . '">';
        if ( 0 === $s['ile'] ) {
            echo esc_html__( 'Archiwum jest puste.', 'fotozlecenia' );
        } else {
            $od = get_date_from_gmt( $s['od'], 'Y-m-d' );
            $do = get_date_from_gmt( $s['do'], 'Y-m-d' );
            echo 'W archiwum: <strong>' . (int) $s['ile'] . '</strong> zamówień z lat ' . esc_html( substr( $od, 0, 4 ) . '–' . substr( $do, 0, 4 ) ) . '. Są na liście „Zamówienia” razem z bieżącymi — <a href="' . esc_url( admin_url( 'admin.php?page=' . FotoZlecenia_Orders_Dashboard::PAGE_SLUG . '&date_from=' . $od . '&date_to=' . $do ) ) . '" data-fz-archiwum-lista>pokaż wszystkie</a>. Liczą się też do raportu księgowego.';
        }
        echo '</p>';
        $paczki = FotoZlecenia_Archiwum_Paczki::lista();
        if ( array() === $paczki ) {
            echo '<div class="notice notice-info inline"><p>Nie ma paczki do wgrania. Paczka eksportu starego sklepu (katalog <code>RRRRMMDD-GGMMSS</code> z <code>zamowienia.json</code> i <code>SUMY.sha256</code>) ma leżeć w <code>' . esc_html( FotoZlecenia_Archiwum_Paczki::folder() ) . '</code> — obok katalogu strony, nie w nim, więc z internetu jest niedostępna.</p></div></div>';
            return;
        }
        $wybrana = sanitize_text_field( (string) wp_unslash( $_GET['paczka'] ?? '' ) );
        $wybrana = isset( $paczki[ $wybrana ] ) ? $wybrana : (string) array_key_first( $paczki );
        $this->render_paczka( $wybrana, $paczki );
        echo '</div>';
    }

    /** Podgląd wybranej paczki i „Wgraj”. @param array<string, int> $paczki */
    private function render_paczka( $nazwa, array $paczki ) {
        echo '<h2>' . esc_html__( 'Paczka eksportu', 'fotozlecenia' ) . '</h2>';
        if ( count( $paczki ) > 1 ) {
            echo '<form method="get" style="margin-bottom:8px"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><select name="paczka">';
            foreach ( $paczki as $n => $ile ) {
                echo '<option value="' . esc_attr( $n ) . '"' . selected( $n, $nazwa, false ) . '>' . esc_html( $n . ' · ' . $ile . ' zamówień' ) . '</option>';
            }
            echo '</select> <button class="button">' . esc_html__( 'Pokaż', 'fotozlecenia' ) . '</button></form>';
        }
        $paczka = FotoZlecenia_Archiwum_Paczki::wczytaj( $nazwa );
        if ( is_wp_error( $paczka ) ) {
            echo '<div class="notice notice-error inline" data-fz-paczka-blad><p>' . esc_html( $paczka->get_error_message() ) . '</p></div>';
            return;
        }
        $plan = FotoZlecenia_Archiwum::plan( $paczka['rekordy'], $paczka['zrodlo'], FotoZlecenia_Archiwum_Baza::znane( $paczka['zrodlo'] ) );
        $nowe = count( $plan['nowe'] );
        $zm   = count( $plan['zmienione'] );
        echo '<p data-fz-plan="' . esc_attr( $nowe . '|' . $zm . '|' . $plan['bez_zmian'] . '|' . $plan['bledne'] ) . '">Paczka <code>' . esc_html( $nazwa ) . '</code> ze sklepu <strong>' . esc_html( $paczka['zrodlo'] ) . '</strong>: ';
        echo 'nowe <strong>' . (int) $nowe . '</strong>, zmienione w starym sklepie <strong>' . (int) $zm . '</strong>, już wgrane bez zmian ' . (int) $plan['bez_zmian'] . ( $plan['bledne'] > 0 ? ', rekordy bez numeru lub daty (pominięte) ' . (int) $plan['bledne'] : '' ) . '.</p>';
        echo '<table class="widefat striped" style="max-width:360px" data-fz-miesiace><thead><tr><th>Miesiąc</th><th>Zamówień w paczce</th></tr></thead><tbody>';
        foreach ( $plan['miesiace'] as $m => $ile ) {
            echo '<tr><td>' . esc_html( $m ) . '</td><td>' . (int) $ile . '</td></tr>';
        }
        echo '</tbody></table>';
        if ( 0 === $nowe + $zm ) {
            echo '<p><em>' . esc_html__( 'Wszystko z tej paczki jest już w archiwum.', 'fotozlecenia' ) . '</em></p>';
            return;
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px"><input type="hidden" name="action" value="fotozlecenia_archiwum_wgraj"><input type="hidden" name="paczka" value="' . esc_attr( $nazwa ) . '">';
        wp_nonce_field( 'fotozlecenia_archiwum_wgraj' );
        echo '<button class="button button-primary" data-fz-wgraj>' . esc_html( sprintf( 'Wgraj: nowe %d, zaktualizuj %d', $nowe, $zm ) ) . '</button> <span class="description">Bez zamówień WooCommerce i Fluent Carta — klienci nie dostaną żadnego maila. Status zmieniony tutaj w FotoZleceniach zostaje przy kolejnym wgraniu.</span></form>';
    }
}
