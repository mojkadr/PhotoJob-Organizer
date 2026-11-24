<?php
/**
 * Klasa strony raportu księgowego
 *
 * @package FotoZlecenia
 */

// Zabezpieczenie przed bezpośrednim dostępem
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasa FotoZlecenia_Accounting_Report_Page
 */
class FotoZlecenia_Accounting_Report_Page {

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
        // Użyj admin_post_ hook dla obsługi akcji POST
        add_action( 'admin_post_fotozlecenia_export_accounting', array( $this, 'handle_export_request' ) );
    }

    /**
     * Obsłuż żądanie eksportu
     */
    public function handle_export_request() {
        // Weryfikacja nonce
        if ( ! isset( $_POST['fotozlecenia_accounting_nonce'] ) ||
             ! wp_verify_nonce( $_POST['fotozlecenia_accounting_nonce'], 'fotozlecenia_export_accounting' ) ) {
            wp_die( __( 'Błąd weryfikacji bezpieczeństwa.', 'fotozlecenia' ) );
        }

        // Sprawdź uprawnienia (fotozlecenia_export_accounting nadane administratorowi + shop_manager przez aktywator;
        // fallback na manage_woocommerce dla wstecznej kompatybilności z instalacjami < v1.1.0)
        if ( ! current_user_can( 'fotozlecenia_export_accounting' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( __( 'Nie masz uprawnień do wykonania tej akcji.', 'fotozlecenia' ) );
        }

        // Pobierz daty z formularza
        $date_from = isset( $_POST['date_from'] ) ? sanitize_text_field( $_POST['date_from'] ) : '';
        $date_to = isset( $_POST['date_to'] ) ? sanitize_text_field( $_POST['date_to'] ) : '';
        $export_format = isset( $_POST['export_format'] ) ? sanitize_text_field( $_POST['export_format'] ) : 'xlsx';

        // Walidacja dat
        if ( empty( $date_from ) ) {
            add_settings_error(
                'fotozlecenia_accounting',
                'missing_date_from',
                __( 'Musisz podać datę początkową.', 'fotozlecenia' ),
                'error'
            );
            return;
        }

        // Jeśli nie ma daty końcowej, użyj dzisiejszej
        if ( empty( $date_to ) ) {
            $date_to = current_time( 'Y-m-d' );
        }

        // Sprawdź czy daty są w poprawnym formacie
        if ( ! $this->validate_date( $date_from ) || ! $this->validate_date( $date_to ) ) {
            add_settings_error(
                'fotozlecenia_accounting',
                'invalid_date',
                __( 'Nieprawidłowy format daty.', 'fotozlecenia' ),
                'error'
            );
            return;
        }

        // Opcjonalny wyciąg bankowy → transakcje do dopasowania dat wpłat.
        $bank_transactions = $this->maybe_parse_bank_statement();
        if ( is_wp_error( $bank_transactions ) ) {
            add_settings_error(
                'fotozlecenia_accounting',
                'bank_parse_error',
                sprintf(
                    /* translators: %s: komunikat błędu parsera wyciągu */
                    __( 'Nie udało się przetworzyć wyciągu bankowego: %s', 'fotozlecenia' ),
                    $bank_transactions->get_error_message()
                ),
                'error'
            );
            return;
        }

        // Generuj dane tabeli
        $generator = FotoZlecenia_Accounting_Table_Generator::get_instance();
        $table_data = $generator->generate_table_data( $date_from, $date_to, $bank_transactions );

        // Pobierz informacje o firmie z ustawień WooCommerce
        $company_info = $this->get_company_info();

        // Eksportuj do wybranego formatu
        $exporter = FotoZlecenia_Excel_Exporter::get_instance();

        if ( $export_format === 'csv' ) {
            $exporter->export_to_csv( $table_data, $company_info );
        } else {
            $exporter->export_to_xlsx( $table_data, $company_info );
        }

        // Jeśli dotarliśmy tutaj, coś poszło nie tak
        exit;
    }

    /**
     * Pobierz informacje o firmie — priority: PJO Settings (v1.1+), fallback na WC store settings.
     *
     * @return array Informacje o firmie
     */
    private function get_company_info() {
        $pjo = get_option( 'fotozlecenia_settings_company', array() );
        $name    = isset( $pjo['name'] )    && $pjo['name']    !== '' ? $pjo['name']    : '';
        $nip     = isset( $pjo['nip'] )     && $pjo['nip']     !== '' ? $pjo['nip']     : '';
        $regon   = isset( $pjo['regon'] )   && $pjo['regon']   !== '' ? $pjo['regon']   : '';
        $address = isset( $pjo['address'] ) && $pjo['address'] !== '' ? $pjo['address'] : '';

        // Fallback na WC store settings dla pól które nie są ustawione w PJO Settings.
        if ( $name === '' ) {
            $name = get_bloginfo( 'name' );
        }
        if ( $address === '' && function_exists( 'WC' ) ) {
            $store_address  = WC()->countries->get_base_address();
            $store_city     = WC()->countries->get_base_city();
            $store_postcode = WC()->countries->get_base_postcode();
            $address_parts = array_filter( array(
                $store_address,
                trim( $store_postcode . ' ' . $store_city ),
            ) );
            $address = implode( "\n", $address_parts );
        }
        if ( $nip === '' ) {
            $nip = get_option( 'woocommerce_store_vat_number', '' );
        }

        return array(
            'name'    => $name,
            'address' => $address,
            'nip'     => $nip,
            'regon'   => $regon,
        );
    }

    /**
     * Jeśli wgrano wyciąg bankowy — sparsuj go do listy transakcji.
     *
     * @return array|null|WP_Error Lista transakcji, null gdy brak pliku,
     *                             WP_Error gdy plik jest błędny.
     */
    private function maybe_parse_bank_statement() {
        // Brak pola albo brak wybranego pliku → pomijamy (kolumna nie powstanie).
        if ( ! isset( $_FILES['bank_statement'] ) || ! is_array( $_FILES['bank_statement'] ) ) {
            return null;
        }
        $file = $_FILES['bank_statement'];
        if ( ! isset( $file['error'] ) || $file['error'] === UPLOAD_ERR_NO_FILE ) {
            return null;
        }
        if ( $file['error'] !== UPLOAD_ERR_OK ) {
            return new WP_Error( 'fotozlecenia_upload_error', __( 'Błąd podczas wgrywania pliku.', 'fotozlecenia' ) );
        }
        if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
            return new WP_Error( 'fotozlecenia_upload_invalid', __( 'Nieprawidłowy plik.', 'fotozlecenia' ) );
        }

        // Walidacja typu po rozszerzeniu + rzeczywistym MIME (wp_check_filetype_and_ext).
        $check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], array(
            'pdf' => 'application/pdf',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
        ) );
        $ext = $check['ext'] ? $check['ext'] : strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'pdf', 'csv', 'txt' ), true ) ) {
            return new WP_Error( 'fotozlecenia_upload_type', __( 'Dozwolone formaty wyciągu: PDF lub CSV.', 'fotozlecenia' ) );
        }

        return FotoZlecenia_Bank_Statement::parse_file( $file['tmp_name'], $ext );
    }

    /**
     * Waliduj datę
     *
     * @param string $date Data do walidacji
     * @param string $format Format daty
     * @return bool True jeśli data jest poprawna
     */
    private function validate_date( $date, $format = 'Y-m-d' ) {
        $d = DateTime::createFromFormat( $format, $date );
        return $d && $d->format( $format ) === $date;
    }

    /**
     * Renderuj stronę
     */
    public function render() {
        ?>
        <div class="wrap">
            <h1><?php _e( 'Raport księgowy', 'fotozlecenia' ); ?></h1>

            <?php settings_errors( 'fotozlecenia_accounting' ); ?>

            <div class="card">
                <h2><?php _e( 'Generuj zestawienie transakcji', 'fotozlecenia' ); ?></h2>
                <p><?php _e( 'Wybierz zakres dat, aby wygenerować raport księgowy z zamówień.', 'fotozlecenia' ); ?></p>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="fotozlecenia_export_accounting">
                    <?php wp_nonce_field( 'fotozlecenia_export_accounting', 'fotozlecenia_accounting_nonce' ); ?>

                    <table class="form-table">
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <label for="date_from"><?php _e( 'Data początkowa', 'fotozlecenia' ); ?></label>
                                </th>
                                <td>
                                    <input
                                        type="date"
                                        id="date_from"
                                        name="date_from"
                                        value="<?php echo esc_attr( isset( $_POST['date_from'] ) ? $_POST['date_from'] : '2025-12-01' ); ?>"
                                        required
                                    >
                                    <p class="description">
                                        <?php _e( 'Data, od której mają być pobierane zamówienia (domyślnie: 01.12.2025)', 'fotozlecenia' ); ?>
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label for="date_to"><?php _e( 'Data końcowa', 'fotozlecenia' ); ?></label>
                                </th>
                                <td>
                                    <input
                                        type="date"
                                        id="date_to"
                                        name="date_to"
                                        value="<?php echo esc_attr( isset( $_POST['date_to'] ) ? $_POST['date_to'] : current_time( 'Y-m-d' ) ); ?>"
                                    >
                                    <p class="description">
                                        <?php _e( 'Data, do której mają być pobierane zamówienia (domyślnie: dzisiaj)', 'fotozlecenia' ); ?>
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label for="bank_statement"><?php _e( 'Wyciąg bankowy', 'fotozlecenia' ); ?></label>
                                </th>
                                <td>
                                    <input
                                        type="file"
                                        id="bank_statement"
                                        name="bank_statement"
                                        accept=".pdf,.csv,.txt,application/pdf,text/csv,text/plain"
                                    >
                                    <p class="description">
                                        <?php _e( 'Opcjonalnie: wgraj wyciąg z banku (PDF lub CSV), aby dopisać do raportu kolumnę <strong>„Data wpłaty"</strong> — rzeczywistą datę zaksięgowania przelewu za każde zamówienie. Numery zamówień dopasowywane są automatycznie po treści przelewu.', 'fotozlecenia' ); ?>
                                    </p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label for="export_format"><?php _e( 'Format eksportu', 'fotozlecenia' ); ?></label>
                                </th>
                                <td>
                                    <select id="export_format" name="export_format">
                                        <option value="xlsx"><?php _e( 'Excel (.xlsx)', 'fotozlecenia' ); ?></option>
                                        <option value="csv"><?php _e( 'CSV (.csv)', 'fotozlecenia' ); ?></option>
                                    </select>
                                    <p class="description">
                                        <?php _e( 'Wybierz format, w jakim chcesz pobrać raport', 'fotozlecenia' ); ?>
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="submit">
                        <button type="submit" name="fotozlecenia_export_accounting" class="button button-primary">
                            <span class="dashicons dashicons-download" style="margin-top: 3px;"></span>
                            <?php _e( 'Pobierz raport', 'fotozlecenia' ); ?>
                        </button>
                    </p>
                </form>
            </div>

            <div class="card">
                <h3><?php _e( 'Informacje o raporcie', 'fotozlecenia' ); ?></h3>
                <p><?php _e( 'Raport zawiera następujące kolumny:', 'fotozlecenia' ); ?></p>
                <ul>
                    <li><strong><?php _e( 'Data zakupu', 'fotozlecenia' ); ?></strong> - <?php _e( 'data złożenia zamówienia', 'fotozlecenia' ); ?></li>
                    <li><strong><?php _e( 'Nr zam.', 'fotozlecenia' ); ?></strong> - <?php _e( 'numer zamówienia w systemie', 'fotozlecenia' ); ?></li>
                    <li><strong><?php _e( 'Status', 'fotozlecenia' ); ?></strong> - <?php _e( 'aktualny status zamówienia', 'fotozlecenia' ); ?></li>
                    <li><strong><?php _e( 'Klient', 'fotozlecenia' ); ?></strong> - <?php _e( 'imię i nazwisko klienta', 'fotozlecenia' ); ?></li>
                    <li><strong><?php _e( 'Przychód netto [zł]', 'fotozlecenia' ); ?></strong> - <?php _e( 'wartość zamówienia bez podatku VAT', 'fotozlecenia' ); ?></li>
                    <li><strong><?php _e( 'Sposób płatności', 'fotozlecenia' ); ?></strong> - <?php _e( 'metoda płatności użyta w zamówieniu', 'fotozlecenia' ); ?></li>
                    <li><strong><?php _e( 'Data wpłaty', 'fotozlecenia' ); ?></strong> - <?php _e( 'rzeczywista data zaksięgowania przelewu (tylko gdy wgrasz wyciąg bankowy)', 'fotozlecenia' ); ?></li>
                </ul>

                <p>
                    <strong><?php _e( 'Dopasowanie wpłat:', 'fotozlecenia' ); ?></strong>
                    <?php _e( 'wtyczka szuka numeru każdego zamówienia w treści przelewów z wyciągu — obsługuje różne formaty opisu (np. „Zamówienie numer 15273", „NUMER ZAMÓWIENIA: 15274", samą liczbę). Zamówienia bez odnalezionej wpłaty mają pustą kolumnę.', 'fotozlecenia' ); ?>
                </p>

                <p>
                    <strong><?php _e( 'Domyślnie pobierane są zamówienia o statusach:', 'fotozlecenia' ); ?></strong>
                    <?php _e( 'Zrealizowane, W trakcie realizacji', 'fotozlecenia' ); ?>
                </p>
            </div>
        </div>
        <?php
    }
}
