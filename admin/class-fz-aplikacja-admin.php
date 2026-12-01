<?php
/**
 * „Aplikacja na telefon” w panelu (2.8.0): adres aplikacji i trzy kroki instalacji na iPhonie, kod parowania dla
 * zalogowanego (ważny 10 minut, jednorazowy), lista podłączonych urządzeń z „Odłącz”. Odłączyć cudze urządzenie
 * może tylko administrator; reszta — swoje.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Aplikacja_Admin {

    const SLUG  = 'fotozlecenia-aplikacja';
    const NONCE = 'fotozlecenia_aplikacja';

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
    }

    public static function menu() {
        add_submenu_page( FotoZlecenia_FotoPanel::rodzic(), __( 'Aplikacja na telefon', 'fotozlecenia' ), __( 'Aplikacja na telefon', 'fotozlecenia' ), FotoZlecenia_Aplikacja_Urzadzenia::CAP, self::SLUG, array( __CLASS__, 'render' ) );
    }

    /** POST z tej strony: nowy kod albo odłączenie. @return array{kod: string, komunikat: string} */
    private static function akcja() {
        $wynik = array( 'kod' => '', 'komunikat' => '' );
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! check_admin_referer( self::NONCE ) ) {
            return $wynik;
        }
        $uid = get_current_user_id();
        if ( isset( $_POST['fz_nowy_kod'] ) ) {
            $wynik['kod'] = FotoZlecenia_Aplikacja_Urzadzenia::nowy_kod( $uid );
            return $wynik;
        }
        $id   = absint( $_POST['fz_odlacz'] ?? 0 );
        $moje = array_filter( FotoZlecenia_Aplikacja_Urzadzenia::lista(), static fn ( $d ) => (int) $d['id'] === $id && ( (int) $d['user_id'] === $uid || current_user_can( 'manage_options' ) ) );
        $wynik['komunikat'] = array() !== $moje && FotoZlecenia_Aplikacja_Urzadzenia::odlacz( $id ) ? 'Urządzenie odłączone — przy następnym otwarciu aplikacja poprosi o nowy kod.' : 'Nie odłączono (nie ma takiego urządzenia albo nie jest Twoje).';
        return $wynik;
    }

    public static function render() {
        if ( ! current_user_can( FotoZlecenia_Aplikacja_Urzadzenia::CAP ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        $a     = self::akcja();
        $adres = FotoZlecenia_Aplikacja_Api::adres();
        echo '<div class="wrap" data-fz-aplikacja-panel><h1>' . esc_html__( 'Aplikacja na telefon', 'fotozlecenia' ) . '</h1>';
        FotoZlecenia_FotoPanel::zakladki();
        echo '' === $a['komunikat'] ? '' : '<div class="notice notice-info" data-fz-aplikacja-komunikat><p>' . esc_html( $a['komunikat'] ) . '</p></div>';
        echo '<p style="max-width:720px">Wpłaty czekające na zaksięgowanie, „Wpłata zaksięgowana” jednym dotknięciem (wersja cyfrowa idzie wtedy do klienta) i przychód z wybranego okresu — także ze starego sklepu.</p>';
        echo '<ol style="max-width:720px;font-size:14px;line-height:1.7"><li>Na iPhonie otwórz w Safari: <code data-fz-aplikacja-adres style="font-size:14px">' . esc_html( $adres ) . '</code></li>';
        echo '<li>Udostępnij → <strong>Do ekranu początkowego</strong>.</li><li>Otwórz aplikację z ikony i wpisz kod parowania z tej strony (ikona ma własne logowanie, dlatego kod wpisujesz już w niej).</li></ol>';
        echo '<form method="post" style="margin:16px 0">';
        wp_nonce_field( self::NONCE );
        echo '<button class="button button-primary button-hero" name="fz_nowy_kod" value="1" data-fz-aplikacja-nowy>Pokaż kod parowania</button></form>';
        if ( '' !== $a['kod'] ) {
            echo '<div data-fz-aplikacja-kod style="display:inline-block;margin:0 0 20px;padding:16px 28px;background:#fff;border:2px solid #2271b1;border-radius:8px;font:600 40px/1.2 ui-monospace,Menlo,Consolas,monospace;letter-spacing:.08em">' . esc_html( FotoZlecenia_Aplikacja::kod_na_ekran( $a['kod'] ) ) . '</div>';
            echo '<p class="description">Ważny 10 minut, jeden raz. Nowy kod unieważnia poprzedni.</p>';
        }
        self::urzadzenia();
        echo '</div>';
    }

    private static function urzadzenia() {
        $lista = FotoZlecenia_Aplikacja_Urzadzenia::lista();
        echo '<h2>' . esc_html__( 'Podłączone urządzenia', 'fotozlecenia' ) . '</h2>';
        if ( array() === $lista ) {
            echo '<p data-fz-aplikacja-brak>Żaden telefon nie jest podłączony.</p>';
            return;
        }
        echo '<table class="widefat striped" style="max-width:760px" data-fz-aplikacja-lista><thead><tr><th>Urządzenie</th><th>Konto</th><th>Podłączone</th><th>Ostatnio</th><th></th></tr></thead><tbody>';
        foreach ( $lista as $d ) {
            $u = get_userdata( (int) $d['user_id'] );
            echo '<tr data-fz-aplikacja-urzadzenie="' . (int) $d['id'] . '"><td>' . esc_html( $d['nazwa'] ) . '</td><td>' . esc_html( $u ? $u->display_name : '—' ) . '</td><td>' . esc_html( get_date_from_gmt( $d['utworzone'], 'd.m.Y H:i' ) ) . '</td><td>' . esc_html( get_date_from_gmt( $d['ostatnio'], 'd.m.Y H:i' ) ) . '</td><td>';
            echo '<form method="post" style="margin:0">';
            wp_nonce_field( self::NONCE );
            echo '<button class="button button-small" name="fz_odlacz" value="' . (int) $d['id'] . '" onclick="return confirm(\'Odłączyć to urządzenie?\')">Odłącz</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
}
