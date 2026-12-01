<?php
/**
 * Start FotoZleceń (ładowany z fotozlecenia.php po strażniku drugiej kopii): aktywacja i deaktywacja, zgodność
 * z HPOS, strażnik starego PhotoJoba, klasa główna wtyczki.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Aktywacja przed strażnikiem starego PhotoJoba: to ona go wyłącza i przenosi jego dane (FotoZlecenia_Migration).
register_activation_hook( FOTOZLECENIA_PLUGIN_FILE, 'fotozlecenia_activate' );
register_deactivation_hook( FOTOZLECENIA_PLUGIN_FILE, 'fotozlecenia_deactivate' );

function fotozlecenia_activate() {
    require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-roles.php';
    require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-migracja.php';
    require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-activator.php';
    FotoZlecenia_Activator::activate();
}

function fotozlecenia_deactivate() {
    require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-deactivator.php';
    FotoZlecenia_Deactivator::deactivate();
}

// Zgodność z magazynem zamówień HPOS i kasą blokową — zamówienia czytamy przez wc_get_orders / WC_Order albo SQL
// z obiema gałęziami (FotoZlecenia_Duplicates), kasy nie dotykamy.
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FOTOZLECENIA_PLUGIN_FILE, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FOTOZLECENIA_PLUGIN_FILE, true );
    }
} );

/** Czy stary PhotoJob Organizer jest włączony (folder dowolny, plik `photojob-organizer.php`). */
function fotozlecenia_photojob_active() {
    foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
        if ( '/photojob-organizer.php' === substr( (string) $plugin, -strlen( '/photojob-organizer.php' ) ) ) {
            return true;
        }
    }
    return false;
}

// Stary PhotoJob włączony obok (np. ktoś go włączył z powrotem): FotoZlecenia nie ładują kodu — dwie wtyczki robiłyby
// to samo na tych samych zamówieniach. Wyłączenie PhotoJoba wystarczy; dane przeszły przy aktywacji FotoZleceń.
if ( fotozlecenia_photojob_active() ) {
    add_action( 'admin_notices', function () {
        if ( current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-warning"><p><strong>FotoZlecenia</strong> czekają: włączony jest stary <strong>PhotoJob Organizer</strong>. Wyłącz go na liście wtyczek — FotoZlecenia to ta sama wtyczka pod nową nazwą i mają już jego dane.</p></div>';
        }
    } );
    return;
}

/**
 * Klasa główna wtyczki FotoZlecenia
 */
class FotoZlecenia_Plugin {

    /**
     * Instancja singletona
     */
    private static $instance = null;

    /**
     * Pobierz instancję singletona
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Konstruktor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Załaduj zależności
     */
    private function load_dependencies() {
        // Core (Faza A v1.1.0+)
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-roles.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-migracja.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-activator.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-deactivator.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-wc-inspector.php';

        // Folder Builder (Faza C v1.6.0)
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-qnap-client.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-folder-builder.php';

        // Grupy pakowania + wydruki (Faza C #3/#4)
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-duplicates.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-print-batch.php';

        // Accounting (v1.0.x)
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-pjo-bank-statement.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-accounting-table-generator.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-excel-exporter.php';

        // Zamówienia z galerii FotoWyboru (2.1.0) — kontrakt FotoWyboru, kopia połączeniem FotoPanelu z NAS-em.
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-galerie.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-galerie-druk.php';

        // Wspólna lista zamówień i miniatury z NAS-a (2.4.0).
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-lista.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-miniatury.php';
        // Stare zamówienia z paczki eksportu starego sklepu (2.6.0) — także raport księgowy.
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-archiwum.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-archiwum-baza.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-archiwum-paczki.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-raport-zrodla.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-wiadomosci.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-realizacja.php'; // 2.13.0
        // Odpowiedzi klientów z Gmaila (2.12.0) — WP-Cron działa też poza kokpitem.
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-mime.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-imap.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-odpowiedzi.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-aplikacja.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-aplikacja-urzadzenia.php';
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-aplikacja-api.php';

        // Moduł FotoPanelu (2.2.0): menu, licencja i aktualizacje rdzenia.
        require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-fotopanel.php';

        if ( is_admin() ) {
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-admin-menu.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-accounting-report-page.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-pjo-settings.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-pjo-orders-dashboard.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-galerie-page.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-lista-galerie.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-usuwanie.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-wiadomosci-panel.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-odpowiedzi-panel.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-aplikacja-admin.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/class-fz-konto.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-konto-page.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-archiwum-page.php';
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-lista-archiwum.php';
        }
    }

    /**
     * Inicjalizuj hooki
     */
    private function init_hooks() {
        FotoZlecenia_FotoPanel::boot();
        FotoZlecenia_Aplikacja_Api::boot(); // 2.8.0: aplikacja na telefon — API i strona działają też poza kokpitem.
        FotoZlecenia_Odpowiedzi::boot(); // 2.12.0: odpowiedzi klientów z Gmaila (WP-Cron co 10 minut).
        add_action( 'plugins_loaded', array( $this, 'check_requirements' ) );
        add_action( 'plugins_loaded', array( $this, 'init_admin_modules' ) );
        add_action( 'plugins_loaded', array( $this, 'maybe_upgrade_db' ) );
        add_action( 'init', array( $this, 'load_textdomain' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_dependencies' ) );

        // Sync customer note z WC do naszej tabeli (cache do dashboardu)
        add_action( 'woocommerce_new_order', array( $this, 'sync_order_meta' ), 10, 1 );
        add_action( 'woocommerce_update_order', array( $this, 'sync_order_meta' ), 10, 1 );
    }

    /**
     * Załaduj WP Media Library na stronie settings (potrzebne dla wyboru grafiki etykiety)
     */
    public function enqueue_admin_dependencies( $hook ) {
        if ( strpos( $hook, 'fotozlecenia-settings' ) !== false ) {
            wp_enqueue_media();
        }
    }

    /**
     * Synchronizuj uwagi klienta i wykryj "wants_invoice" (po heurystyce słów kluczowych)
     * z customer_note WC do tabeli fotozlecenia_order_meta.
     */
    public function sync_order_meta( $order_id ) {
        if ( ! function_exists( 'wc_get_order' ) ) {
            return;
        }
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'fotozlecenia_order_meta';
        $note = $order->get_customer_note();

        // Heurystyka: czy klient prosi o FV?
        $wants_invoice = 0;
        $invoice_data = '';
        if ( $note && preg_match( '/\b(faktur|fv|nip\s*[:=]?\s*\d{10}|invoice)\b/iu', $note ) ) {
            $wants_invoice = 1;
            $invoice_data = $note; // user może dopracować w panelu zamówienia (Faza B)
        }

        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$table} WHERE order_id=%d", $order_id ) );
        $data = array(
            'customer_note_cached' => $note,
            'wants_invoice'        => $wants_invoice,
        );
        if ( $wants_invoice && ! empty( $invoice_data ) ) {
            $data['invoice_data'] = $invoice_data;
        }
        if ( $existing ) {
            $wpdb->update( $table, $data, array( 'order_id' => $order_id ) );
        } else {
            $data['order_id'] = $order_id;
            $wpdb->insert( $table, $data );
        }
    }

    /**
     * Inicjalizuj moduły administracyjne
     */
    public function init_admin_modules() {
        if ( is_admin() ) {
            FotoZlecenia_Admin_Menu::get_instance();
            FotoZlecenia_Accounting_Report_Page::get_instance();
            FotoZlecenia_Settings::get_instance();
            FotoZlecenia_Orders_Dashboard::get_instance();
            FotoZlecenia_Galerie_Page::get_instance();
            FotoZlecenia_Miniatury::boot();
            FotoZlecenia_Usuwanie::boot();
            FotoZlecenia_Wiadomosci_Panel::boot();
            FotoZlecenia_Aplikacja_Admin::boot();
            FotoZlecenia_Konto_Page::boot();
            FotoZlecenia_Archiwum_Page::get_instance();
        }
    }

    /**
     * Sprawdź czy schema DB jest aktualna — uruchom dbDelta jeśli nie
     */
    public function maybe_upgrade_db() {
        $current = get_option( FotoZlecenia_Activator::DB_VERSION_OPTION, '0' );
        // Także gdy dane PhotoJoba jeszcze nie przeszły (np. pliki podmienione bez aktywacji) — migracja jest powtarzalna.
        if ( version_compare( $current, FotoZlecenia_Activator::DB_VERSION, '<' ) || false === get_option( FotoZlecenia_Migration::DONE_OPTION ) ) {
            FotoZlecenia_Activator::activate();
        }
    }

    /**
     * Sprawdź wymagania wtyczki
     */
    public function check_requirements() {
        // Sprawdź czy WooCommerce jest aktywne
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
            return false;
        }

        return true;
    }

    /**
     * Powiadomienie o braku WooCommerce
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php _e( 'FotoZlecenia wymaga aktywnej wtyczki WooCommerce.', 'fotozlecenia' ); ?></p>
        </div>
        <?php
    }

    /**
     * Załaduj tłumaczenia
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'fotozlecenia',
            false,
            dirname( FOTOZLECENIA_PLUGIN_BASENAME ) . '/languages'
        );
    }
}

/**
 * Uruchom wtyczkę
 */
function fotozlecenia() {
    return FotoZlecenia_Plugin::get_instance();
}

// Inicjalizuj wtyczkę (aktywacja i deaktywacja — na początku pliku, przed strażnikiem starego PhotoJoba).
fotozlecenia();
