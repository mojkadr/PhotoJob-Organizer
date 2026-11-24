<?php
/**
 * Klasa eksportująca dane do formatu Excel
 *
 * @package PhotoJob_Organizer
 */

// Zabezpieczenie przed bezpośrednim dostępem
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasa PhotoJob_Excel_Exporter
 */
class PhotoJob_Excel_Exporter {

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
    }

    /**
     * Eksportuj dane do pliku Excel (format XLSX)
     *
     * @param array $table_data Dane tabeli
     * @param array $company_info Informacje o firmie
     * @return void
     */
    public function export_to_xlsx( $table_data, $company_info = array() ) {
        // Sprawdź czy mamy bibliotekę PHPSpreadsheet
        if ( ! $this->check_phpspreadsheet() ) {
            // Jeśli nie ma PHPSpreadsheet, użyj prostego formatu CSV z rozszerzeniem .xlsx
            $this->export_to_csv_as_xlsx( $table_data, $company_info );
            return;
        }

        // Użyj PHPSpreadsheet do pełnego eksportu
        $this->export_with_phpspreadsheet( $table_data, $company_info );
    }

    /**
     * Sprawdź czy PHPSpreadsheet jest dostępne
     *
     * @return bool
     */
    private function check_phpspreadsheet() {
        // Sprawdź czy PHPSpreadsheet jest załadowane przez Composer
        return class_exists( 'PhpOffice\PhpSpreadsheet\Spreadsheet' );
    }

    /**
     * Eksportuj używając PHPSpreadsheet (pełny format XLSX)
     *
     * @param array $table_data Dane tabeli
     * @param array $company_info Informacje o firmie
     * @return void
     */
    private function export_with_phpspreadsheet( $table_data, $company_info ) {
        // Ten kod będzie działał gdy PHPSpreadsheet będzie dostępne
        // Na razie używamy prostszego rozwiązania
        $this->export_to_csv_as_xlsx( $table_data, $company_info );
    }

    /**
     * Eksportuj do formatu XLSX używając SimpleXLSXGen
     *
     * @param array $table_data Dane tabeli
     * @param array $company_info Informacje o firmie
     * @return void
     */
    private function export_to_csv_as_xlsx( $table_data, $company_info ) {
        // Załaduj bibliotekę SimpleXLSXGen
        require_once dirname( __FILE__ ) . '/simplexlsxgen.php';

        // Przygotuj nazwę pliku
        $date_from = isset( $table_data['summary']['date_from'] ) ? $table_data['summary']['date_from'] : '';
        $date_to = isset( $table_data['summary']['date_to'] ) ? $table_data['summary']['date_to'] : '';

        $filename = 'Zestawienie-transakcji-' . $date_from . '-' . $date_to . '.xlsx';

        // Przygotuj dane do eksportu
        $data = array();

        // Dodaj informacje o firmie (pomijamy puste pola — fix v1.3.1)
        if ( ! empty( $company_info ) ) {
            if ( ! empty( $company_info['name'] ) ) {
                $data[] = array( '', '<b>' . $company_info['name'] . '</b>' );
            }
            if ( ! empty( $company_info['address'] ) ) {
                $data[] = array( '', $company_info['address'] );
            }
            if ( ! empty( $company_info['nip'] ) ) {
                $data[] = array( '', 'NIP: ' . $company_info['nip'] );
            }
            if ( ! empty( $company_info['regon'] ) ) {
                $data[] = array( '', 'REGON: ' . $company_info['regon'] );
            }

            // Dodaj miesiąc lub okres
            $data[] = array( '', '<b>' . $this->get_period_label( $date_from, $date_to ) . '</b>' );

            // Puste linie
            $data[] = array();
            $data[] = array();
        }

        // Dodaj nagłówki tabeli (pogrubione)
        if ( isset( $table_data['headers'] ) ) {
            $headers = array();
            foreach ( $table_data['headers'] as $header ) {
                $headers[] = '<b>' . $header . '</b>';
            }
            $data[] = $headers;
        }

        // Dodaj wiersze danych
        if ( isset( $table_data['rows'] ) ) {
            foreach ( $table_data['rows'] as $row ) {
                $data[] = $row;
            }
        }

        // Dodaj pustą linię przed podsumowaniem
        $data[] = array();

        // Dodaj podsumowanie
        if ( isset( $table_data['summary'] ) ) {
            $summary = $table_data['summary'];

            $data[] = array( '', '<b>PODSUMOWANIE</b>' );
            $data[] = array( '', 'Liczba zamówień: ' . $summary['total_orders'] );
            $data[] = array( '', 'Suma przychodu netto: ' . $summary['total_net_revenue'] . ' zł' );
            $data[] = array( '', 'Zakres dat: ' . $summary['date_from'] . ' - ' . $summary['date_to'] );
            if ( isset( $summary['payments_matched'] ) ) {
                $data[] = array( '', 'Dopasowano wpłat z wyciągu: ' . $summary['payments_matched'] . ' z ' . $summary['total_orders'] );
            }
        }

        // Utwórz plik Excel
        try {
            $xlsx = \Shuchkin\SimpleXLSXGen::fromArray( $data );
            $xlsx->setAuthor( isset( $company_info['name'] ) ? $company_info['name'] : 'PhotoJob Organizer' );
            $xlsx->setTitle( 'Zestawienie transakcji ' . $date_from . ' - ' . $date_to );
            $xlsx->download( $filename );
        } catch ( Exception $e ) {
            wp_die( 'Błąd podczas generowania pliku Excel: ' . $e->getMessage() );
        }

        exit;
    }

    /**
     * Pobierz nazwę miesiąca na podstawie daty
     *
     * @param string $date Data w formacie Y-m-d
     * @return string Nazwa miesiąca
     */
    private function get_month_name( $date ) {
        $months = array(
            '01' => 'STYCZEŃ',
            '02' => 'LUTY',
            '03' => 'MARZEC',
            '04' => 'KWIECIEŃ',
            '05' => 'MAJ',
            '06' => 'CZERWIEC',
            '07' => 'LIPIEC',
            '08' => 'SIERPIEŃ',
            '09' => 'WRZESIEŃ',
            '10' => 'PAŹDZIERNIK',
            '11' => 'LISTOPAD',
            '12' => 'GRUDZIEŃ',
        );

        $month = date( 'm', strtotime( $date ) );
        $year = date( 'Y', strtotime( $date ) );

        return isset( $months[ $month ] ) ? $months[ $month ] . ' ' . $year : '';
    }

    /**
     * Etykieta okresu raportu: pojedynczy miesiąc albo zakres miesięcy
     *
     * @param string $date_from Data początkowa w formacie Y-m-d
     * @param string $date_to Data końcowa w formacie Y-m-d
     * @return string Np. "Miesiąc: CZERWIEC 2026" lub "Okres: CZERWIEC 2026 – LIPIEC 2026"
     */
    private function get_period_label( $date_from, $date_to ) {
        $from_label = $this->get_month_name( $date_from );
        $to_label = $this->get_month_name( $date_to );

        if ( '' === $to_label || $from_label === $to_label ) {
            return 'Miesiąc: ' . $from_label;
        }

        return 'Okres: ' . $from_label . ' – ' . $to_label;
    }

    /**
     * Eksportuj do formatu CSV
     *
     * @param array $table_data Dane tabeli
     * @param array $company_info Informacje o firmie
     * @return void
     */
    public function export_to_csv( $table_data, $company_info = array() ) {
        // Przygotuj nazwę pliku
        $date_from = isset( $table_data['summary']['date_from'] ) ? $table_data['summary']['date_from'] : '';
        $date_to = isset( $table_data['summary']['date_to'] ) ? $table_data['summary']['date_to'] : '';

        $filename = 'Zestawienie-transakcji-' . $date_from . '-' . $date_to . '.csv';

        // Ustaw nagłówki HTTP dla pobierania pliku
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Cache-Control: max-age=0' );
        header( 'Pragma: public' );

        // Otwórz strumień wyjściowy
        $output = fopen( 'php://output', 'w' );

        // BOM dla UTF-8
        fprintf( $output, chr(0xEF).chr(0xBB).chr(0xBF) );

        // Dodaj informacje o firmie
        if ( ! empty( $company_info ) ) {
            if ( ! empty( $company_info['name'] ) ) {
                fputcsv( $output, array( '', $company_info['name'] ), ';' );
            }
            if ( ! empty( $company_info['address'] ) ) {
                fputcsv( $output, array( '', $company_info['address'] ), ';' );
            }
            if ( ! empty( $company_info['nip'] ) ) {
                fputcsv( $output, array( '', 'NIP: ' . $company_info['nip'] ), ';' );
            }
            if ( ! empty( $company_info['regon'] ) ) {
                fputcsv( $output, array( '', 'REGON: ' . $company_info['regon'] ), ';' );
            }

            // Dodaj miesiąc lub okres
            fputcsv( $output, array( '', $this->get_period_label( $date_from, $date_to ) ), ';' );

            // Pusta linia
            fputcsv( $output, array(), ';' );
            fputcsv( $output, array(), ';' );
        }

        // Dodaj nagłówki tabeli
        if ( isset( $table_data['headers'] ) ) {
            fputcsv( $output, $table_data['headers'], ';' );
        }

        // Dodaj wiersze danych
        if ( isset( $table_data['rows'] ) ) {
            foreach ( $table_data['rows'] as $row ) {
                fputcsv( $output, $row, ';' );
            }
        }

        // Dodaj pustą linię przed podsumowaniem
        fputcsv( $output, array(), ';' );

        // Dodaj podsumowanie
        if ( isset( $table_data['summary'] ) ) {
            $summary = $table_data['summary'];

            fputcsv( $output, array( '', 'PODSUMOWANIE' ), ';' );
            fputcsv( $output, array( '', 'Liczba zamówień: ' . $summary['total_orders'] ), ';' );
            fputcsv( $output, array( '', 'Suma przychodu netto: ' . $summary['total_net_revenue'] . ' zł' ), ';' );
            fputcsv( $output, array( '', 'Zakres dat: ' . $summary['date_from'] . ' - ' . $summary['date_to'] ), ';' );
            if ( isset( $summary['payments_matched'] ) ) {
                fputcsv( $output, array( '', 'Dopasowano wpłat z wyciągu: ' . $summary['payments_matched'] . ' z ' . $summary['total_orders'] ), ';' );
            }
        }

        fclose( $output );
        exit;
    }
}
