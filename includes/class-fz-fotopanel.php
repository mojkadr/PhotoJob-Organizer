<?php
/**
 * FotoZlecenia jako moduł FotoPanelu (2.2.0) — jak FotoWybór i FotoDostęp: pozycja „FotoZlecenia” w menu FotoPanel,
 * wpis na liście „Zainstalowane moduły”, licencja i aktualizacje na kluczu FotoPanelu (pole `file` → rdzeń buduje
 * sprawdzacz aktualizacji z kluczem licencji, serwer potwierdza moduł `fotozlecenia`).
 *
 * Ekrany FotoZleceń zostają pod swoimi adresami (formularze, filtry, przekierowania), w menu FotoPanelu są schowane —
 * prowadzą do nich zakładki, a menu podświetla „FotoZlecenia”. Chowane dopiero w `admin_head`: usunięte w `admin_menu`
 * tracą rodzica przy sprawdzaniu dostępu i WordPress odmawia wejścia.
 *
 * Własne menu FotoZleceń (jak przed 2.2.0) dostaje: sklep bez FotoPanelu oraz każdy, kto nie widzi menu FotoPanelu
 * (pracownik recepcji — rdzeń wymaga `manage_options`).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_FotoPanel {

    const ID           = 'fotozlecenia';
    const MENU         = 'fotopanel';              // Menu rdzenia FotoPanelu.
    const STRONA       = 'fotopanel-fotozlecenia'; // Strona modułu w menu FotoPanelu (rdzeń: MENU-ID).
    const MENU_CAP     = 'manage_options';         // Uprawnienie menu FotoPanelu (rdzeń: MENU_CAPABILITY).
    const REQUIRES_API = 1;                        // Rejestr modułów + `FotoPanel\Qnap\client` (API v1).

    /** Zakładki: adres strony → nazwa. Pierwsza = strona modułu (Zamówienia — sklep i galerie na jednej liście, 2.4.0). */
    const ZAKLADKI = array(
        self::STRONA                     => 'Zamówienia',
        'fotozlecenia-archiwum'          => 'Stare zamówienia', // 2.6.0: zamówienia starego sklepu z paczki eksportu.
        'fotozlecenia-konto'             => 'Konto klienta', // 2.9.0: co klient widzi w „Moich zdjęciach”.
        'fotozlecenia-accounting-report' => 'Raport księgowy',
        'fotozlecenia-aplikacja'         => 'Aplikacja na telefon', // 2.8.0
        'fotozlecenia-settings'          => 'Ustawienia',
        'fotozlecenia'                   => 'Przegląd',
    );

    /** Ekrany schowane w menu FotoPanelu; `fotozlecenia-orders` = Zamówienia po filtrach i akcjach, `fotozlecenia-galerie` = stary adres listy. */
    const SCHOWANE = array( 'fotozlecenia', 'fotozlecenia-orders', 'fotozlecenia-galerie', 'fotozlecenia-archiwum', 'fotozlecenia-accounting-report', 'fotozlecenia-konto', 'fotozlecenia-aplikacja', 'fotozlecenia-settings' );

    private static $przyjety = false;

    /* ---------------------------------------------------------------- czysta logika */

    /** Opis modułu dla rejestru rdzenia (`FotoPanel\ModuleRegistry::register`). */
    public static function opis( $version, $file, $render ) {
        return array(
            'id'           => self::ID,
            'name'         => 'FotoZlecenia',
            'version'      => (string) $version,
            'requires_api' => self::REQUIRES_API,
            'menu_title'   => 'FotoZlecenia',
            'render'       => $render,
            'file'         => (string) $file, // Licencja i aktualizacje — jak FotoWybór.
        );
    }

    /** Zakładka aktywna dla adresu strony; Zamówienia po filtrach i stary adres zamówień z galerii = zakładka Zamówienia. */
    public static function aktywna( $strona ) {
        $strona = (string) $strona;
        if ( 'fotozlecenia-orders' === $strona || 'fotozlecenia-galerie' === $strona ) {
            return self::STRONA;
        }

        return isset( self::ZAKLADKI[ $strona ] ) ? $strona : '';
    }

    /** Rodzic ekranów: menu FotoPanelu tylko dla przyjętego modułu i kogoś, kto to menu widzi. */
    public static function rodzic_dla( $przyjety, $widzi_fotopanel ) {
        return $przyjety && $widzi_fotopanel ? self::MENU : 'fotozlecenia';
    }

    /* ---------------------------------------------------------------- WordPress */

    /** Wołane z `FotoZlecenia_Plugin::init_hooks` — przy ładowaniu wtyczki, przed `plugins_loaded`. */
    public static function boot() {
        add_action( 'fotopanel_register_modules', array( __CLASS__, 'rejestruj' ) );
        add_action( 'admin_head', array( __CLASS__, 'schowaj_podstrony' ) );
        add_filter( 'parent_file', array( __CLASS__, 'menu_rodzic' ) );
        add_filter( 'submenu_file', array( __CLASS__, 'menu_pozycja' ) );
    }

    /** Akcja rdzenia `fotopanel_register_modules` (plugins_loaded:20) — przed `admin_menu`. */
    public static function rejestruj( $registry ) {
        self::$przyjety = (bool) $registry->register( self::opis( FOTOZLECENIA_VERSION, FOTOZLECENIA_PLUGIN_FILE, array( __CLASS__, 'render' ) ) );
    }

    /** Czy ekrany FotoZleceń wiszą w menu FotoPanelu (dla bieżącego użytkownika). */
    public static function w_fotopanelu() {
        return self::MENU === self::rodzic();
    }

    public static function rodzic() {
        return self::rodzic_dla( self::$przyjety, current_user_can( self::MENU_CAP ) );
    }

    /** Strona modułu w menu FotoPanelu = ekran Zamówień. */
    public static function render() {
        FotoZlecenia_Orders_Dashboard::get_instance()->render_page();
    }

    /** Ekrany zostają zarejestrowane (adresy działają), ale znikają z listy w menu FotoPanelu. */
    public static function schowaj_podstrony() {
        if ( ! self::w_fotopanelu() ) {
            return;
        }
        foreach ( self::SCHOWANE as $slug ) {
            remove_submenu_page( self::MENU, $slug );
        }
    }

    private static function nasza_strona() {
        global $plugin_page;
        return self::w_fotopanelu() && in_array( (string) $plugin_page, self::SCHOWANE, true );
    }

    /** Na schowanym ekranie menu FotoPanel zostaje rozwinięte… */
    public static function menu_rodzic( $parent_file ) {
        return self::nasza_strona() ? self::MENU : $parent_file;
    }

    /** …a podświetlona jest pozycja „FotoZlecenia”. */
    public static function menu_pozycja( $submenu_file ) {
        return self::nasza_strona() ? self::STRONA : $submenu_file;
    }

    /** Zakładki pod nagłówkiem ekranu — tylko w FotoPanelu (bez niego prowadzi własne menu). */
    public static function zakladki() {
        global $plugin_page;
        if ( ! self::w_fotopanelu() ) {
            return;
        }
        $aktywna = self::aktywna( (string) $plugin_page );
        echo '<nav class="nav-tab-wrapper" data-fz-zakladki style="margin-bottom:12px">';
        foreach ( self::ZAKLADKI as $slug => $nazwa ) {
            $klasa = 'nav-tab' . ( $slug === $aktywna ? ' nav-tab-active' : '' );
            echo '<a class="' . esc_attr( $klasa ) . '" data-fz-zakladka="' . esc_attr( $slug ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $nazwa ) . '</a>';
        }
        echo '</nav>';
    }
}
