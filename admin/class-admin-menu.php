<?php
/**
 * Klasa zarządzająca menu administracyjnym wtyczki
 *
 * @package FotoZlecenia
 */

// Zabezpieczenie przed bezpośrednim dostępem
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasa FotoZlecenia_Admin_Menu
 */
class FotoZlecenia_Admin_Menu {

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
        add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
    }

    /**
     * Dodaj strony menu
     */
    public function add_menu_pages() {
        // Capability dla głównego menu — najniższy wspólny mianownik, żeby pracownik też widział menu FotoZlecenia.
        // Konkretne submenu są chronione własnymi capabilities.
        $menu_cap = current_user_can( 'fotozlecenia_manage_orders' ) ? 'fotozlecenia_manage_orders' : 'fotozlecenia_reception_check';
        // 2.2.0: przy FotoPanelu podstrony wiszą pod jego menu (ukryte, prowadzą do nich zakładki); bez niego — własne menu.
        $rodzic = FotoZlecenia_FotoPanel::rodzic();

        if ( FotoZlecenia_FotoPanel::w_fotopanelu() ) {
            add_submenu_page( $rodzic, __( 'FotoZlecenia', 'fotozlecenia' ), __( 'Przegląd', 'fotozlecenia' ), $menu_cap, 'fotozlecenia', array( $this, 'render_main_page' ) );
        } else {
            add_menu_page(
                __( 'FotoZlecenia', 'fotozlecenia' ),
                __( 'FotoZlecenia', 'fotozlecenia' ),
                $menu_cap,
                'fotozlecenia',
                array( $this, 'render_main_page' ),
                'dashicons-camera',
                56
            );
        }

        // Zamówienia — Dashboard (Faza B)
        add_submenu_page(
            $rodzic,
            __( 'Zamówienia', 'fotozlecenia' ),
            __( 'Zamówienia', 'fotozlecenia' ),
            current_user_can( 'fotozlecenia_manage_orders' ) ? 'fotozlecenia_manage_orders' : 'fotozlecenia_reception_check',
            FotoZlecenia_Orders_Dashboard::PAGE_SLUG,
            array( FotoZlecenia_Orders_Dashboard::get_instance(), 'render_page' )
        );

        // Raport księgowy — tylko admin
        add_submenu_page(
            $rodzic,
            __( 'Raport księgowy', 'fotozlecenia' ),
            __( 'Raport księgowy', 'fotozlecenia' ),
            'fotozlecenia_export_accounting',
            'fotozlecenia-accounting-report',
            array( $this, 'render_accounting_report_page' )
        );

        // Ustawienia — tylko admin
        add_submenu_page(
            $rodzic,
            __( 'Ustawienia', 'fotozlecenia' ),
            __( 'Ustawienia', 'fotozlecenia' ),
            'fotozlecenia_manage_settings',
            FotoZlecenia_Settings::PAGE_SLUG,
            array( FotoZlecenia_Settings::get_instance(), 'render_page' )
        );

        // Zamień nazwę pierwszego submenu na "Przegląd"
        global $submenu;
        if ( ! FotoZlecenia_FotoPanel::w_fotopanelu() && isset( $submenu['fotozlecenia'] ) ) {
            $submenu['fotozlecenia'][0][0] = __( 'Przegląd', 'fotozlecenia' );
        }
    }

    /**
     * Renderuj główną stronę
     */
    public function render_main_page() {
        $is_worker = FotoZlecenia_Roles::current_user_is_worker_only();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
            <?php FotoZlecenia_FotoPanel::zakladki(); ?>

            <?php if ( $is_worker ) : ?>
                <div class="card">
                    <h2><?php _e( 'Twoje moduły', 'fotozlecenia' ); ?></h2>
                    <ul>
                        <li>
                            <strong><?php _e( 'Przyjęcie odbitek', 'fotozlecenia' ); ?></strong> —
                            <?php _e( 'Sprawdzanie zawartości paczek z laboratorium.', 'fotozlecenia' ); ?>
                            <em><?php _e( '(dostępne od v1.2 — Faza D)', 'fotozlecenia' ); ?></em>
                        </li>
                        <li>
                            <strong><?php _e( 'Etykiety na koperty', 'fotozlecenia' ); ?></strong> —
                            <?php _e( 'Generowanie PDF arkuszy A4 z etykietami.', 'fotozlecenia' ); ?>
                            <em><?php _e( '(dostępne od v1.2 — Faza D)', 'fotozlecenia' ); ?></em>
                        </li>
                    </ul>
                </div>
            <?php else : ?>
                <div class="card">
                    <h2><?php _e( 'Witaj w FotoZlecenia', 'fotozlecenia' ); ?></h2>
                    <p><?php _e( 'Narzędzie do organizacji zamówień fotograficznych, kompletacji zdjęć i raportów księgowych.', 'fotozlecenia' ); ?></p>

                    <h3><?php _e( 'Dostępne moduły:', 'fotozlecenia' ); ?></h3>
                    <ul>
                        <?php if ( current_user_can( 'fotozlecenia_export_accounting' ) ) : ?>
                        <li>
                            <strong><?php _e( 'Raport księgowy', 'fotozlecenia' ); ?></strong> —
                            <?php _e( 'Generuj zestawienia transakcji dla księgowej z wybranego zakresu dat.', 'fotozlecenia' ); ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=fotozlecenia-accounting-report' ) ); ?>" class="button">
                                <?php _e( 'Otwórz', 'fotozlecenia' ); ?>
                            </a>
                        </li>
                        <?php endif; ?>
                        <?php if ( current_user_can( 'fotozlecenia_manage_settings' ) ) : ?>
                        <li>
                            <strong><?php _e( 'Ustawienia', 'fotozlecenia' ); ?></strong> —
                            <?php _e( 'Firma, NIP, banki, sezony, mapowanie produktów, QNAP, etykiety, sklepy zewnętrzne.', 'fotozlecenia' ); ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . FotoZlecenia_Settings::PAGE_SLUG ) ); ?>" class="button">
                                <?php _e( 'Otwórz', 'fotozlecenia' ); ?>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>

                    <h3><?php _e( 'W roadmapie (po Fazie A):', 'fotozlecenia' ); ?></h3>
                    <ul>
                        <li><strong><?php _e( 'Faza B', 'fotozlecenia' ); ?></strong> — <?php _e( 'Dashboard zamówień (14 kolumn z Excela, filtry sezon/rok/status, inline edit)', 'fotozlecenia' ); ?></li>
                        <li><strong><?php _e( 'Faza C', 'fotozlecenia' ); ?></strong> — <?php _e( 'Folder Builder QNAP (auto-kopiowanie z magazynu sesji, eliminacja ręcznego dopisywania prefiksów)', 'fotozlecenia' ); ?></li>
                        <li><strong><?php _e( 'Faza D', 'fotozlecenia' ); ?></strong> — <?php _e( 'Reception Module + Etykiety na koperty', 'fotozlecenia' ); ?></li>
                        <li><strong><?php _e( 'Faza F', 'fotozlecenia' ); ?></strong> — <?php _e( 'Print Export (ZIP+CSV dla nphoto, browser bot opcjonalnie)', 'fotozlecenia' ); ?></li>
                    </ul>
                </div>

                <div class="card">
                    <h3><?php _e( 'Status systemu', 'fotozlecenia' ); ?></h3>
                    <ul>
                        <li>
                            <?php
                            if ( class_exists( 'WooCommerce' ) ) {
                                echo '<span class="dashicons dashicons-yes-alt" style="color: green;"></span> ';
                                _e( 'WooCommerce jest aktywne', 'fotozlecenia' );
                            } else {
                                echo '<span class="dashicons dashicons-dismiss" style="color: red;"></span> ';
                                _e( 'WooCommerce nie jest aktywne', 'fotozlecenia' );
                            }
                            ?>
                        </li>
                        <li>
                            <?php
                            $db_version = get_option( FotoZlecenia_Activator::DB_VERSION_OPTION, '0' );
                            if ( version_compare( $db_version, FotoZlecenia_Activator::DB_VERSION, '>=' ) ) {
                                echo '<span class="dashicons dashicons-yes-alt" style="color: green;"></span> ';
                                printf( esc_html__( 'Schema bazy danych: v%s', 'fotozlecenia' ), esc_html( $db_version ) );
                            } else {
                                echo '<span class="dashicons dashicons-warning" style="color: orange;"></span> ';
                                printf( esc_html__( 'Schema bazy danych: v%s (wymagana v%s)', 'fotozlecenia' ), esc_html( $db_version ), esc_html( FotoZlecenia_Activator::DB_VERSION ) );
                            }
                            ?>
                        </li>
                        <li data-fz-migracja>
                            <?php
                            $migracja = get_option( FotoZlecenia_Migration::DONE_OPTION );
                            if ( is_array( $migracja ) ) {
                                $wiersze = 0;
                                foreach ( (array) $migracja['tabele'] as $wynik ) {
                                    $wiersze += 0 === strpos( (string) $wynik, 'skopiowane ' ) ? (int) substr( (string) $wynik, 11 ) : 0;
                                }
                                echo '<span class="dashicons dashicons-yes-alt" style="color: green;"></span> ';
                                printf( esc_html__( 'Dane z PhotoJob Organizer przeniesione %1$s: ustawień %2$d, wierszy tabel %3$d, kont pracowników %4$d.', 'fotozlecenia' ), esc_html( substr( (string) ( $migracja['kiedy'] ?? '' ), 0, 16 ) ), (int) $migracja['opcje'], $wiersze, (int) $migracja['pracownicy'] );
                            } else {
                                echo '<span class="dashicons dashicons-warning" style="color: orange;"></span> ';
                                esc_html_e( 'Dane z PhotoJob Organizer jeszcze nie przeszły — wyłącz i włącz FotoZlecenia; jeśli komunikat zostaje, sprawdź log.', 'fotozlecenia' );
                            }
                            ?>
                        </li>
                        <li>
                            <?php
                            $worker_exists = get_role( FotoZlecenia_Roles::WORKER_ROLE ) !== null;
                            if ( $worker_exists ) {
                                echo '<span class="dashicons dashicons-yes-alt" style="color: green;"></span> ';
                                _e( 'Rola "Pracownik Foto" zarejestrowana', 'fotozlecenia' );
                            } else {
                                echo '<span class="dashicons dashicons-dismiss" style="color: red;"></span> ';
                                _e( 'Rola "Pracownik Foto" NIE jest zarejestrowana (re-aktywuj wtyczkę)', 'fotozlecenia' );
                            }
                            ?>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Renderuj stronę raportu księgowego
     */
    public function render_accounting_report_page() {
        // Załaduj klasę strony raportu
        $accounting_report = FotoZlecenia_Accounting_Report_Page::get_instance();
        $accounting_report->render();
    }

    /**
     * Załaduj zasoby administracyjne (CSS, JS)
     */
    public function enqueue_admin_assets( $hook ) {
        // Sprawdź czy jesteśmy na stronie wtyczki
        if ( strpos( $hook, 'fotozlecenia' ) === false ) {
            return;
        }

        // Dodaj style
        wp_enqueue_style(
            'fotozlecenia-admin-styles',
            FOTOZLECENIA_PLUGIN_URL . 'admin/css/admin-styles.css',
            array(),
            FOTOZLECENIA_VERSION
        );

        // Dodaj skrypty
        wp_enqueue_script(
            'fotozlecenia-admin-scripts',
            FOTOZLECENIA_PLUGIN_URL . 'admin/js/admin-scripts.js',
            array( 'jquery' ),
            FOTOZLECENIA_VERSION,
            true
        );
    }
}
