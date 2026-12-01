<?php
/**
 * FotoZlecenia_Orders_Dashboard — lista zamówień z kolumnami z Excela "Zestawienie zamówień"
 *
 * Funkcje:
 *  - Lista zamówień WC z dodatkowymi polami z fotozlecenia_order_meta (bank, uwagi cached, FV)
 *  - Zamówienia spoza sklepu (ręczne, created_via=pjo-manual) — telefon/mail/osobiście
 *  - Filtry: zakres dat, status WC, FV, search
 *  - Inline edit (Status WC, Bank) — AJAX
 *  - Expand row → line items z meta WAPF "Wydruk odbitki" (typ/rozmiar)
 *  - Pagination 30/strona
 *  - Badge FV 🧾 + tooltip uwag klienta
 *  - Auto-detect sezon/placówka z kategorii produktów line items
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Orders_Dashboard {

    const PAGE_SLUG = 'fotozlecenia-orders';
    const PER_PAGE_DEFAULT = 30;

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_ajax_fotozlecenia_update_order_field', array( $this, 'ajax_update_order_field' ) );
        add_action( 'wp_ajax_fotozlecenia_get_line_items', array( $this, 'ajax_get_line_items' ) );
        add_action( 'wp_ajax_fotozlecenia_build_preview', array( $this, 'ajax_build_preview' ) );
        add_action( 'wp_ajax_fotozlecenia_build_execute', array( $this, 'ajax_build_execute' ) );
        add_action( 'wp_ajax_fotozlecenia_build_bulk', array( $this, 'ajax_build_bulk' ) );
        add_action( 'wp_ajax_fotozlecenia_build_append', array( $this, 'ajax_build_append' ) );
        add_action( 'wp_ajax_fotozlecenia_link_pack_group', array( $this, 'ajax_link_pack_group' ) );
        add_action( 'wp_ajax_fotozlecenia_unlink_pack_group', array( $this, 'ajax_unlink_pack_group' ) );
        add_action( 'wp_ajax_fotozlecenia_regrant_access', array( $this, 'ajax_regrant_access' ) );
        add_action( 'wp_ajax_fotozlecenia_add_manual_order', array( $this, 'ajax_add_manual_order' ) );
        add_action( 'wp_ajax_fotozlecenia_manual_browse', array( $this, 'ajax_manual_browse' ) );
    }

    /**
     * Przeglądarka magazynu zdjęć (QNAP) dla modala zamówienia spoza sklepu.
     * Zwraca foldery + pliki-obrazy wskazanej ścieżki. Ścieżka jest PRZYCINANA
     * do magazynu źródłowego (source_root) — nie da się wyjść wyżej po NAS-ie.
     */
    public function ajax_manual_browse() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );

        $root = FotoZlecenia_Folder_Builder::source_root();
        $path = sanitize_text_field( wp_unslash( $_POST['path'] ?? '' ) );
        $path = '/' . trim( $path, '/' );
        // Bez wychodzenia poza magazyn: '..' i ścieżki spoza roota → root.
        if ( strpos( $path, '..' ) !== false || ( $path !== $root && strpos( $path, $root . '/' ) !== 0 ) ) {
            $path = $root;
        }

        $qnap = new FotoZlecenia_QNAP_Client();
        if ( ! $qnap->is_configured() ) {
            wp_send_json_error( array( 'message' => __( 'QNAP nie jest skonfigurowany (Ustawienia → QNAP).', 'fotozlecenia' ) ) );
        }
        if ( ! $qnap->login() ) {
            wp_send_json_error( array( 'message' => __( 'Logowanie do QNAP: ', 'fotozlecenia' ) . $qnap->last_error ) );
        }
        $items = $qnap->get_list( $path );
        $qnap->logout();
        if ( $items === false ) {
            wp_send_json_error( array( 'message' => $qnap->last_error ?: __( 'Nie można wylistować ścieżki.', 'fotozlecenia' ) ) );
        }

        $image_ext = array( 'jpg', 'jpeg', 'png', 'tif', 'tiff', 'webp', 'heic', 'avif', 'bmp' );
        $folders = array();
        $files = array();
        foreach ( (array) $items as $it ) {
            $name = $it['filename'] ?? '';
            if ( $name === '' || $name === '.' || $name === '..' ) {
                continue;
            }
            if ( ! empty( $it['isfolder'] ) ) {
                $folders[] = $name;
            } else {
                $ext = strtolower( FotoZlecenia_QNAP_Client::get_ext( $name ) );
                if ( in_array( $ext, $image_ext, true ) ) {
                    $files[] = $name;
                }
            }
        }
        sort( $folders );
        sort( $files );
        wp_send_json_success( array(
            'root'    => $root,
            'path'    => $path,
            'folders' => $folders,
            'files'   => $files,
        ) );
    }

    /** ============ ZAMÓWIENIA SPOZA SKLEPU (ręczne) ============ */

    /**
     * Dodaj zamówienie spoza WooCommerce (telefon / mail / osobiście) — żeby przy
     * pakowaniu nic nie zginęło. Tworzy PRAWDZIWE zamówienie WC (created_via=pjo-manual),
     * więc działa z całą resztą dashboardu: statusy, grupy pakowania, filtry, raporty.
     */
    public function ajax_add_manual_order() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        if ( ! function_exists( 'wc_create_order' ) ) {
            wp_send_json_error( array( 'message' => __( 'WooCommerce nieaktywne.', 'fotozlecenia' ) ) );
        }

        $name   = sanitize_text_field( wp_unslash( $_POST['client_name'] ?? '' ) );
        $email  = sanitize_email( wp_unslash( $_POST['client_email'] ?? '' ) );
        $phone  = sanitize_text_field( wp_unslash( $_POST['client_phone'] ?? '' ) );
        $amount = (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['amount'] ?? '0' ) ) );
        $items_in = json_decode( wp_unslash( $_POST['items'] ?? '[]' ), true );
        $note   = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );

        if ( $name === '' ) {
            wp_send_json_error( array( 'message' => __( 'Podaj imię i nazwisko klienta.', 'fotozlecenia' ) ) );
        }
        if ( $amount < 0 || $amount > 1000000 ) {
            wp_send_json_error( array( 'message' => __( 'Nieprawidłowa kwota.', 'fotozlecenia' ) ) );
        }

        $order = wc_create_order( array(
            'status'      => 'processing',
            'created_via' => 'pjo-manual',
        ) );
        if ( is_wp_error( $order ) ) {
            wp_send_json_error( array( 'message' => $order->get_error_message() ) );
        }

        // Imię/nazwisko: ostatnie słowo = nazwisko, reszta = imię.
        $parts = preg_split( '/\s+/u', $name );
        $last  = count( $parts ) > 1 ? array_pop( $parts ) : '';
        $order->set_billing_first_name( implode( ' ', $parts ) );
        $order->set_billing_last_name( $last );
        if ( $email !== '' ) {
            $order->set_billing_email( $email );
        }
        if ( $phone !== '' ) {
            $order->set_billing_phone( $phone );
        }
        if ( $note !== '' ) {
            $order->set_customer_note( $note );
        }

        // Pozycje: zdjęcia wybrane z magazynu QNAP (plik + format + ilość).
        // Meta w konwencji WAPF ze sklepu → Folder Builder dopasuje plik źródłowy
        // po nazwie (bez rozszerzenia) i policzy ilość jak przy zamówieniach WWW.
        $added_items = 0;
        $known_formats = FotoZlecenia_Folder_Builder::known_formats();
        foreach ( (array) $items_in as $in ) {
            if ( ! is_array( $in ) ) {
                continue;
            }
            $file   = sanitize_text_field( $in['file'] ?? '' );
            $format = sanitize_text_field( $in['format'] ?? '' );
            $qty    = max( 1, min( 999, absint( $in['qty'] ?? 1 ) ) );
            if ( $file === '' || ! in_array( $format, $known_formats, true ) ) {
                continue;
            }
            $item = new WC_Order_Item_Product();
            $item->set_name( FotoZlecenia_QNAP_Client::strip_ext( $file ) );
            $item->set_quantity( $qty );
            // Celowo NIE przez __() — to odpowiednik etykiet pól WAPF w sklepie (dane, nie UI).
            $item->add_meta_data( 'Wydruk odbitki', $format );
            if ( $qty > 1 ) {
                $item->add_meta_data( 'Ilość dodatkowych odbitek ' . $format, (string) ( $qty - 1 ) );
            }
            $order->add_item( $item );
            $added_items++;
        }

        $order->set_total( $amount );
        $order->update_meta_data( '_pjo_manual_order', 'yes' );
        $order->save();
        $order->add_order_note( sprintf(
            /* translators: %s = login użytkownika */
            __( '[PJO] Zamówienie spoza sklepu dodane ręcznie przez %s.', 'fotozlecenia' ),
            wp_get_current_user()->user_login
        ) );

        // Cache uwag + heurystyka FV do fotozlecenia_order_meta (ten sam mechanizm co dla zamówień WC).
        if ( class_exists( 'FotoZlecenia_Plugin' ) ) {
            FotoZlecenia_Plugin::get_instance()->sync_order_meta( $order->get_id() );
        }

        wp_send_json_success( array(
            'order_id' => $order->get_id(),
            'items'    => $added_items,
            'message'  => sprintf( __( 'Dodano zamówienie #%d.', 'fotozlecenia' ), $order->get_id() ),
        ) );
    }

    /** ============ RE-GRANT DOSTĘPU (Photo Access) ============ */

    /**
     * Szybkie "wymuś ponowne przyznanie dostępu" z poziomu dashboardu.
     * Odpala TEN SAM hook co akcja w ekranie zamówienia WC (Access-to-photos, alpha16) —
     * zero duplikacji logiki: jeśli wtyczka Photo Access aktywna, robi dokładnie to samo
     * (kasuje guard idempotency + ADA_Access_Processor::process → ponowny link do klienta).
     */
    public function ajax_regrant_access() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $order_id = absint( $_POST['order_id'] ?? 0 );
        if ( ! $order_id ) {
            wp_send_json_error( array( 'message' => 'Bad request' ) );
        }
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_send_json_error( array( 'message' => __( 'Nie znaleziono zamówienia.', 'fotozlecenia' ) ) );
        }
        if ( ! has_action( 'woocommerce_order_action_ada_force_reprocess' ) ) {
            wp_send_json_error( array( 'message' => __( 'Wtyczka Photo Access (re-grant) nie jest aktywna na tym WP.', 'fotozlecenia' ) ) );
        }
        @set_time_limit( 0 );
        ignore_user_abort( true );
        do_action( 'woocommerce_order_action_ada_force_reprocess', $order );
        wp_send_json_success( array(
            'message' => sprintf( __( 'Photo Access: ponowne przyznanie dostępu odpalone dla #%d.', 'fotozlecenia' ), $order_id ),
        ) );
    }

    /** ============ GRUPY PAKOWANIA (#3) ============ */

    public function ajax_link_pack_group() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $ids = isset( $_POST['order_ids'] ) ? array_map( 'absint', (array) $_POST['order_ids'] ) : array();
        $res = FotoZlecenia_Duplicates::link_group( $ids );
        if ( is_wp_error( $res ) ) {
            wp_send_json_error( array( 'message' => $res->get_error_message() ) );
        }
        wp_send_json_success( $res );
    }

    public function ajax_unlink_pack_group() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $order_id = absint( $_POST['order_id'] ?? 0 );
        if ( ! $order_id ) {
            wp_send_json_error( array( 'message' => 'Bad request' ) );
        }
        FotoZlecenia_Duplicates::unlink( $order_id );
        wp_send_json_success( array( 'order_id' => $order_id ) );
    }

    /** ============ FOLDER BUILDER (Faza C) ============ */

    /**
     * Dry-run: zbuduj plan druku i sprawdź dopasowanie plików źródłowych na QNAP.
     */
    public function ajax_build_preview() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $order_id = absint( $_POST['order_id'] ?? 0 );
        if ( ! $order_id ) {
            wp_send_json_error( array( 'message' => 'Bad request' ) );
        }
        @set_time_limit( 0 );

        $qnap = new FotoZlecenia_QNAP_Client();
        if ( ! $qnap->is_configured() ) {
            wp_send_json_error( array( 'message' => __( 'QNAP nie jest skonfigurowany — uzupełnij host/użytkownika/hasło w Ustawienia → QNAP.', 'fotozlecenia' ) ) );
        }
        if ( ! $qnap->login() ) {
            wp_send_json_error( array( 'message' => __( 'Logowanie do QNAP nieudane: ', 'fotozlecenia' ) . $qnap->last_error ) );
        }

        // Wymuś świeży skan magazynu (np. po dodaniu nowych sesji) — czyści transient.
        if ( ! empty( $_POST['refresh'] ) ) {
            $qnap->clear_source_index( FotoZlecenia_Folder_Builder::source_root() );
        }

        // #3: jeśli zamówienie w grupie pakowania → podgląd całej grupy (jeden numer przy Wykonaj).
        $member_ids = FotoZlecenia_Folder_Builder::pack_group_members( $order_id );
        $plans = array();
        foreach ( $member_ids as $mid ) {
            $p = FotoZlecenia_Folder_Builder::build_plan( $mid, $qnap ); // bez numeru — nadawany przy execute
            if ( ! is_wp_error( $p ) ) {
                $plans[] = $p;
            }
        }
        $qnap->logout();
        if ( empty( $plans ) ) {
            wp_send_json_error( array( 'message' => __( 'Nie udało się zbudować planu.', 'fotozlecenia' ) ) );
        }
        wp_send_json_success( array(
            'is_group' => count( $member_ids ) > 1,
            'members'  => $member_ids,
            'plans'    => $plans,
        ) );
    }

    /**
     * Wykonaj plan: utwórz foldery + skopiuj + przemianuj pliki na QNAP.
     */
    public function ajax_build_execute() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $order_id = absint( $_POST['order_id'] ?? 0 );
        if ( ! $order_id ) {
            wp_send_json_error( array( 'message' => 'Bad request' ) );
        }
        @set_time_limit( 0 );
        ignore_user_abort( true );

        $qnap = new FotoZlecenia_QNAP_Client();
        if ( ! $qnap->is_configured() ) {
            wp_send_json_error( array( 'message' => __( 'QNAP nie jest skonfigurowany.', 'fotozlecenia' ) ) );
        }
        if ( ! $qnap->login() ) {
            wp_send_json_error( array( 'message' => __( 'Logowanie do QNAP nieudane: ', 'fotozlecenia' ) . $qnap->last_error ) );
        }

        $result = FotoZlecenia_Folder_Builder::execute_plan( $order_id, $qnap );
        $qnap->logout();
        if ( isset( $result['error'] ) ) {
            wp_send_json_error( array( 'message' => $result['error'] ) );
        }
        wp_send_json_success( $result );
    }

    /**
     * Grupowe budowanie folderu druku: WSZYSTKIE zaznaczone zamówienia pod JEDNYM numerem
     * (jeden folder akcji), pogrupowane po formacie odbitki. Jedno logowanie + jeden skan.
     */
    public function ajax_build_bulk() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $ids = isset( $_POST['order_ids'] ) ? array_map( 'absint', (array) $_POST['order_ids'] ) : array();
        $ids = array_values( array_unique( array_filter( $ids ) ) );
        $gal = FotoZlecenia_Lista_Galerie::ids_z_posta();
        if ( empty( $ids ) && empty( $gal ) ) {
            wp_send_json_error( array( 'message' => __( 'Nie zaznaczono zamówień.', 'fotozlecenia' ) ) );
        }
        @set_time_limit( 0 );
        ignore_user_abort( true );
        if ( empty( $ids ) ) {
            $this->wyslij_paczke( null, $gal, null ); // Same zamówienia z galerii — nowy numer z ich sesji.
        }

        $qnap = new FotoZlecenia_QNAP_Client();
        if ( ! $qnap->is_configured() ) {
            wp_send_json_error( array( 'message' => __( 'QNAP nie jest skonfigurowany.', 'fotozlecenia' ) ) );
        }
        if ( ! $qnap->login() ) {
            wp_send_json_error( array( 'message' => __( 'Logowanie do QNAP: ', 'fotozlecenia' ) . $qnap->last_error ) );
        }
        // Pre-skan raz (cache) — build_plan każdego zlecenia użyje gotowego indeksu.
        $qnap->index_source_files( FotoZlecenia_Folder_Builder::source_root() );

        $res = FotoZlecenia_Folder_Builder::execute_bulk( $ids, $qnap );
        $qnap->logout();
        if ( isset( $res['error'] ) ) {
            wp_send_json_error( array( 'message' => $res['error'] ) );
        }
        $this->wyslij_paczke( $res, $gal, $res['batch_number'] );
    }

    /**
     * Odpowiedź budowania paczki (2.4.0): zamówienia sklepu (wynik Folder Buildera albo null) + zamówienia z galerii
     * dopisane do tego samego numeru (albo w nowej paczce, gdy sklepu nie było). Błąd galerii nie kasuje wyniku sklepu.
     *
     * @param array|null  $res   wynik execute_bulk / execute_into_batch
     * @param int[]       $gal   zamówienia z galerii
     * @param string|null $batch numer paczki dla galerii (null = nowy)
     */
    private function wyslij_paczke( $res, array $gal, $batch ) {
        $out = null === $res ? array( 'batch_number' => '', 'orders' => 0, 'copied' => 0, 'errors' => 0, 'created_dirs' => 0, 'base_path' => '' ) : array(
            'batch_number' => $res['batch_number'],
            'orders'       => count( (array) $res['orders'] ),
            'copied'       => (int) $res['copied'],
            'errors'       => count( (array) $res['errors'] ),
            'created_dirs' => (int) $res['created_dirs'],
            'base_path'    => $res['base_path'],
        );
        $g = empty( $gal ) ? null : FotoZlecenia_Lista_Galerie::zbuduj( $gal, $batch );
        if ( is_wp_error( $g ) && null === $res ) {
            wp_send_json_error( array( 'message' => $g->get_error_message() ) );
        }
        if ( is_wp_error( $g ) ) {
            $out['errors']++;
            $out['galeria_blad'] = $g->get_error_message();
        } elseif ( null !== $g ) {
            $out['batch_number'] = $g['batch_number'];
            $out['base_path']    = '' === $out['base_path'] ? $g['base_path'] : $out['base_path'];
            $out['orders']      += $g['orders'];
            $out['copied']      += $g['copied'];
            $out['errors']      += $g['errors'];
        }
        wp_send_json_success( $out );
    }

    /**
     * Dopisanie zaznaczonych zamówień do JUŻ ISTNIEJĄCEGO folderu wydruku (numeru).
     */
    public function ajax_build_append() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $ids = isset( $_POST['order_ids'] ) ? array_map( 'absint', (array) $_POST['order_ids'] ) : array();
        $ids = array_values( array_unique( array_filter( $ids ) ) );
        $gal = FotoZlecenia_Lista_Galerie::ids_z_posta();
        $batch_number = sanitize_text_field( wp_unslash( $_POST['batch_number'] ?? '' ) );
        if ( empty( $ids ) && empty( $gal ) ) {
            wp_send_json_error( array( 'message' => __( 'Nie zaznaczono zamówień.', 'fotozlecenia' ) ) );
        }
        if ( $batch_number === '' ) {
            wp_send_json_error( array( 'message' => __( 'Nie wybrano folderu wydruku.', 'fotozlecenia' ) ) );
        }
        @set_time_limit( 0 );
        ignore_user_abort( true );
        if ( empty( $ids ) ) {
            $this->wyslij_paczke( null, $gal, $batch_number );
        }

        $qnap = new FotoZlecenia_QNAP_Client();
        if ( ! $qnap->is_configured() ) {
            wp_send_json_error( array( 'message' => __( 'QNAP nie jest skonfigurowany.', 'fotozlecenia' ) ) );
        }
        if ( ! $qnap->login() ) {
            wp_send_json_error( array( 'message' => __( 'Logowanie do QNAP: ', 'fotozlecenia' ) . $qnap->last_error ) );
        }
        $qnap->index_source_files( FotoZlecenia_Folder_Builder::source_root() );

        $res = FotoZlecenia_Folder_Builder::execute_into_batch( $ids, $batch_number, $qnap );
        $qnap->logout();
        if ( isset( $res['error'] ) ) {
            wp_send_json_error( array( 'message' => $res['error'] ) );
        }
        $this->wyslij_paczke( $res, $gal, $res['batch_number'] );
    }

    /** ============ AJAX ============ */

    public function ajax_update_order_field() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );

        $order_id = absint( $_POST['order_id'] ?? 0 );
        $field    = sanitize_key( $_POST['field'] ?? '' );
        $value    = wp_unslash( $_POST['value'] ?? '' );
        if ( ! $order_id || ! $field ) {
            wp_send_json_error( array( 'message' => 'Bad request' ) );
        }
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_send_json_error( array( 'message' => 'Order not found' ) );
        }

        global $wpdb;
        $meta_table = $wpdb->prefix . 'fotozlecenia_order_meta';

        switch ( $field ) {
            case 'status':
                $allowed = array_keys( wc_get_order_statuses() );
                $new = 'wc-' === substr( $value, 0, 3 ) ? $value : 'wc-' . $value;
                if ( ! in_array( $new, $allowed, true ) ) {
                    wp_send_json_error( array( 'message' => 'Invalid status' ) );
                }
                $order->update_status( str_replace( 'wc-', '', $new ), __( '[PJO Dashboard]', 'fotozlecenia' ) );
                wp_send_json_success( array( 'value' => $new, 'label' => wc_get_order_status_name( $new ) ) );
                break;

            default:
                wp_send_json_error( array( 'message' => 'Unknown field' ) );
        }
    }

    public function ajax_get_line_items() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error();
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $order_id = absint( $_POST['order_id'] ?? 0 );
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_send_json_error();
        }
        $items = array();
        $order_items = $order->get_items();
        $this->prime_line_item_caches( $order_items );
        foreach ( $order_items as $item_id => $item ) {
            $product = $item->get_product();
            $product_name = $item->get_name();
            $qty = $item->get_quantity();
            $total = $item->get_total();
            $thumb = '';
            $thumb_large = '';
            $categories_path = '';
            if ( $product ) {
                $thumb_id = $product->get_image_id();
                if ( $thumb_id ) {
                    $thumb = wp_get_attachment_image_url( $thumb_id, 'thumbnail' );
                    $thumb_large = wp_get_attachment_image_url( $thumb_id, 'large' );
                    if ( ! $thumb_large ) {
                        $thumb_large = wp_get_attachment_image_url( $thumb_id, 'full' );
                    }
                }
                // get_the_terms czyta kategorie z pamięci podręcznej (prime_line_item_caches); wp_get_post_terms pytał
                // bazę osobno dla każdej pozycji. Kolejność ta sama — po nazwie.
                $terms = get_the_terms( $product->get_id(), 'product_cat' );
                $categories_path = is_array( $terms ) ? implode( ' › ', wp_list_pluck( $terms, 'name' ) ) : '';
            }
            // 2.4.0: bez obrazka produktu (zamówienie spoza sklepu, produkt bez zdjęcia w Mediach) — miniatura z pliku
            // na NAS-ie po nazwie pozycji, jak przy paczce druku.
            $thumb_nas = '' === (string) $thumb && '' !== FotoZlecenia_Miniatury::klucz( $product_name );
            if ( $thumb_nas ) {
                $thumb       = FotoZlecenia_Miniatury::url( $product_name, 'm' );
                $thumb_large = FotoZlecenia_Miniatury::url( $product_name, 'd' );
            }
            // Custom meta WAPF — np. "Wydruk odbitki"
            $extras = array();
            foreach ( $item->get_meta_data() as $meta ) {
                $k = $meta->key;
                if ( substr( $k, 0, 1 ) === '_' ) {
                    continue;
                }
                $v = is_string( $meta->value ) ? $meta->value : maybe_serialize( $meta->value );
                // Strip cenę w nawiasach: "15x23cm (25 zł)" → "15x23cm"
                $v_clean = trim( preg_replace( '/\s*\(.*$/u', '', wp_strip_all_tags( $v ) ) );
                if ( $v_clean !== '' && $v_clean !== '0' ) {
                    $extras[ $k ] = $v_clean;
                }
            }
            $items[] = array(
                'item_id'     => $item_id,
                'name'        => $product_name,
                'qty'         => $qty,
                'total'       => wc_price( $total ),
                'thumb'       => $thumb,
                'thumb_large' => $thumb_large,
                'thumb_nas'   => $thumb_nas,
                'extras'      => $extras,
                'categories'  => $categories_path,
            );
        }
        wp_send_json_success( array( 'items' => $items ) );
    }

    /**
     * Produkty pozycji, ich kategorie i miniatury do pamięci podręcznej kilkoma zapytaniami (v1.9.0) — zamiast
     * kilku zapytań na każdą pozycję przy rozwijaniu wiersza zamówienia.
     *
     * @param WC_Order_Item[] $order_items
     */
    private function prime_line_item_caches( $order_items ) {
        $product_ids = array();
        foreach ( $order_items as $item ) {
            $pid = is_callable( array( $item, 'get_variation_id' ) ) && $item->get_variation_id() ? $item->get_variation_id() : ( is_callable( array( $item, 'get_product_id' ) ) ? $item->get_product_id() : 0 );
            if ( $pid ) {
                $product_ids[] = (int) $pid;
            }
        }
        $product_ids = array_values( array_unique( $product_ids ) );
        if ( empty( $product_ids ) ) {
            return;
        }
        _prime_post_caches( $product_ids, true, true );
        $thumb_ids = array();
        foreach ( $product_ids as $pid ) {
            $thumb = (int) get_post_meta( $pid, '_thumbnail_id', true );
            if ( $thumb ) {
                $thumb_ids[] = $thumb;
            }
        }
        if ( ! empty( $thumb_ids ) ) {
            _prime_post_caches( array_values( array_unique( $thumb_ids ) ), false, true );
        }
    }

    /** ============ RENDER ============ */

    public function render_page() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) && ! current_user_can( 'fotozlecenia_reception_check' ) ) {
            wp_die( __( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        $is_worker = FotoZlecenia_Roles::current_user_is_worker_only();

        // Filtry z $_GET
        $f = array(
            'date_from'         => sanitize_text_field( $_GET['date_from'] ?? date( 'Y-m-01' ) ),
            'date_to'           => sanitize_text_field( $_GET['date_to'] ?? date( 'Y-m-d' ) ),
            'status'            => sanitize_text_field( $_GET['status'] ?? '' ),
            'wants_invoice'     => sanitize_text_field( $_GET['wants_invoice'] ?? '' ),
            'search'            => sanitize_text_field( $_GET['search'] ?? '' ),
            'per_page'          => max( 10, min( 200, absint( $_GET['per_page'] ?? self::PER_PAGE_DEFAULT ) ) ),
            'paged'             => max( 1, absint( $_GET['paged'] ?? 1 ) ),
        );

        // v1.9.0: strona i liczba wszystkich wyników jednym zapytaniem (paginate). 2.4.0: plus granice dat strony dla
        // zamówień z galerii (ostatnie zamówienie sklepu poprzedniej strony i tej strony).
        list( $orders, $total, $gorna, $dolna ) = $this->pobierz_strone( $f, $is_worker );
        $total_pages = max( 1, (int) ceil( $total / $f['per_page'] ) );

        $wc_statuses = wc_get_order_statuses();
        // Meta wszystkich zamówień strony JEDNYM zapytaniem (koniec z N+1 per wiersz).
        $metas = $this->fetch_page_meta( $orders );
        // #3: klastry dubli (mail/nazwisko) — tylko dla zarządzających.
        $clusters = ( ! $is_worker && class_exists( 'FotoZlecenia_Duplicates' ) ) ? FotoZlecenia_Duplicates::get_clusters() : array();
        // #3: ułóż duble i grupy pakowania obok siebie (ułatwia pakowanie).
        $orders = $this->cluster_adjacent_orders( $orders, $clusters, $metas );
        // 2.4.0: zamówienia z galerii FotoWyboru na tej samej liście — z kasy Woo jako oznaczenie wiersza sklepu,
        // pozostałe wplecione po dacie w okno tej strony.
        $galerie = FotoZlecenia_Lista_Galerie::dla_listy( $f );
        // 2.6.0: stare zamówienia z archiwum wchodzą tak samo jak zamówienia z galerii (po dacie, w okno strony).
        $archiwum = FotoZlecenia_Lista_Archiwum::dla_listy( $f );
        $osobne   = array_values( array_filter( array_merge( $galerie['osobne'], $archiwum ), function ( $z ) use ( $gorna, $dolna ) {
            return FotoZlecenia_Lista::w_oknie( FotoZlecenia_Lista::ts( $z['utworzone'] ), $gorna, $dolna );
        } ) );
        $wiersze = FotoZlecenia_Lista::wplec( array_map( function ( $o ) {
            return array( 'ts' => self::ts_zamowienia( $o ), 'dane' => $o );
        }, $orders ), $osobne );
        $zbudowane = FotoZlecenia_Galerie_Druk::zbudowane();
        ?>
        <div class="wrap pjo-dashboard">
            <h1><?php _e( 'Zamówienia', 'fotozlecenia' ); ?>
                <span class="title-count"><?php echo number_format_i18n( $total + count( $galerie['osobne'] ) + count( $archiwum ) ); ?></span>
            </h1>
            <?php FotoZlecenia_FotoPanel::zakladki(); ?>
            <?php FotoZlecenia_Lista_Galerie::render_komunikat(); ?>
            <?php if ( ! $is_worker ) { FotoZlecenia_Wiadomosci_Panel::powiadomienie(); } // 2.12.0: nowe odpowiedzi klientów. ?>
            <?php if ( '' !== $galerie['blad'] ) : ?>
                <div class="notice notice-warning inline" data-fz-galerie-blad><p><?php echo esc_html( $galerie['blad'] ); ?></p></div>
            <?php endif; ?>

            <form method="get" id="pjo-filters">
                <input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
                <div style="background:#fff;padding:12px;border:1px solid #c3c4c7;margin:15px 0;display:flex;gap:12px;flex-wrap:wrap;align-items:end;">
                    <label><strong><?php _e( 'Od:', 'fotozlecenia' ); ?></strong><br>
                        <input type="date" name="date_from" value="<?php echo esc_attr( $f['date_from'] ); ?>">
                    </label>
                    <label><strong><?php _e( 'Do:', 'fotozlecenia' ); ?></strong><br>
                        <input type="date" name="date_to" value="<?php echo esc_attr( $f['date_to'] ); ?>">
                    </label>
                    <label><strong><?php _e( 'Status WC:', 'fotozlecenia' ); ?></strong><br>
                        <select name="status">
                            <option value=""><?php _e( '— wszystkie —', 'fotozlecenia' ); ?></option>
                            <?php foreach ( $wc_statuses as $key => $label ) : ?>
                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><strong>FV:</strong><br>
                        <select name="wants_invoice">
                            <option value=""><?php _e( '— wszystkie —', 'fotozlecenia' ); ?></option>
                            <option value="1" <?php selected( $f['wants_invoice'], '1' ); ?>>🧾 <?php _e( 'Tak', 'fotozlecenia' ); ?></option>
                            <option value="0" <?php selected( $f['wants_invoice'], '0' ); ?>><?php _e( 'Nie', 'fotozlecenia' ); ?></option>
                        </select>
                    </label>
                    <label style="flex:1;min-width:200px;"><strong><?php _e( 'Szukaj:', 'fotozlecenia' ); ?></strong><br>
                        <input type="search" name="search" value="<?php echo esc_attr( $f['search'] ); ?>" placeholder="<?php esc_attr_e( 'nr zam., klient, email…', 'fotozlecenia' ); ?>" style="width:100%;">
                    </label>
                    <label><strong><?php _e( '/strona:', 'fotozlecenia' ); ?></strong><br>
                        <input type="number" name="per_page" value="<?php echo esc_attr( $f['per_page'] ); ?>" min="10" max="200" style="width:70px;">
                    </label>
                    <div>
                        <button class="button button-primary"><?php _e( 'Filtruj', 'fotozlecenia' ); ?></button>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>" class="button"><?php _e( 'Reset', 'fotozlecenia' ); ?></a>
                    </div>
                </div>
            </form>

            <?php if ( ! $is_worker ) : ?>
            <div style="margin:8px 0;">
                <button type="button" class="button" id="pjo-add-manual">➕ <?php _e( 'Dodaj zamówienie spoza sklepu', 'fotozlecenia' ); ?></button>
                <span class="description" style="font-size:11px;margin-left:6px;"><?php _e( 'Telefon / mail / osobiście — trafia na listę jak każde inne, żeby nie zginęło przy pakowaniu.', 'fotozlecenia' ); ?></span>
            </div>
            <div id="pjo-manual-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100001;align-items:center;justify-content:center;">
                <div style="background:#fff;border-radius:6px;padding:20px 24px;width:620px;max-width:94vw;max-height:92vh;overflow:auto;box-shadow:0 8px 40px rgba(0,0,0,.35);">
                    <h2 style="margin:0 0 12px;">➕ <?php _e( 'Zamówienie spoza sklepu', 'fotozlecenia' ); ?></h2>
                    <p style="margin:4px 0;"><label><strong><?php _e( 'Imię i nazwisko *', 'fotozlecenia' ); ?></strong><br>
                        <input type="text" id="pjo-m-name" style="width:100%;"></label></p>
                    <div style="display:flex;gap:10px;">
                        <p style="margin:4px 0;flex:1;"><label><?php _e( 'Email', 'fotozlecenia' ); ?><br>
                            <input type="email" id="pjo-m-email" style="width:100%;"></label></p>
                        <p style="margin:4px 0;flex:1;"><label><?php _e( 'Telefon', 'fotozlecenia' ); ?><br>
                            <input type="text" id="pjo-m-phone" style="width:100%;"></label></p>
                        <p style="margin:4px 0;"><label><?php _e( 'Kwota (zł)', 'fotozlecenia' ); ?><br>
                            <input type="text" id="pjo-m-amount" placeholder="0" style="width:90px;"></label></p>
                    </div>
                    <div style="margin:8px 0 4px;">
                        <strong><?php _e( 'Zdjęcia z magazynu (QNAP)', 'fotozlecenia' ); ?></strong>
                        <span class="description" style="font-size:11px;"><?php _e( '— wejdź w folder sesji i dodaj zdjęcia; format+ilość ustawisz niżej.', 'fotozlecenia' ); ?></span>
                        <div style="border:1px solid #c3c4c7;border-radius:4px;margin-top:4px;">
                            <div id="pjo-m-crumb" style="padding:6px 10px;background:#f6f7f7;font-size:12px;border-bottom:1px solid #e0e0e0;"></div>
                            <div id="pjo-m-list" style="max-height:200px;overflow:auto;padding:4px 10px;font-size:12px;line-height:1.9;">⏳…</div>
                        </div>
                        <div id="pjo-m-selected" style="margin-top:8px;"></div>
                    </div>
                    <p style="margin:4px 0;"><label><?php _e( 'Uwagi', 'fotozlecenia' ); ?><br>
                        <textarea id="pjo-m-note" rows="2" style="width:100%;"></textarea></label></p>
                    <p style="margin:14px 0 0;display:flex;gap:10px;align-items:center;">
                        <button type="button" class="button button-primary" id="pjo-m-save"><?php _e( 'Dodaj zamówienie', 'fotozlecenia' ); ?></button>
                        <button type="button" class="button" id="pjo-m-cancel"><?php _e( 'Anuluj', 'fotozlecenia' ); ?></button>
                        <span id="pjo-m-result" style="font-size:12px;"></span>
                    </p>
                </div>
            </div>
            <?php $recent_batches = class_exists( 'FotoZlecenia_Print_Batch' ) ? FotoZlecenia_Print_Batch::recent( 25 ) : array(); ?>
            <div id="pjo-pack-bar" style="display:none;background:#fff;border:1px solid #c3c4c7;padding:8px 12px;margin:10px 0;border-radius:4px;line-height:2;">
                <strong><?php _e( 'Zaznaczone:', 'fotozlecenia' ); ?> <span id="pjo-pack-count">0</span></strong>
                <button type="button" class="button button-primary" id="pjo-pack-build">🗂 <?php _e( 'Zbuduj NOWY folder druku', 'fotozlecenia' ); ?></button>
                <span style="margin:0 4px;color:#aaa;">|</span>
                <label><?php _e( 'albo dodaj do istniejącego:', 'fotozlecenia' ); ?>
                    <select id="pjo-append-batch" style="max-width:240px;">
                        <option value=""><?php _e( '— wybierz folder —', 'fotozlecenia' ); ?></option>
                        <?php foreach ( $recent_batches as $b ) :
                            $bn = $b['number'];
                            $cnt = (int) $b['file_count'];
                            $when = ! empty( $b['created_at'] ) ? mysql2date( 'd.m', $b['created_at'] ) : '';
                            ?>
                            <option value="<?php echo esc_attr( $bn ); ?>"><?php echo esc_html( $bn . ' · ' . $cnt . ' plik. · ' . $when ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="button" class="button" id="pjo-pack-append">➕ <?php _e( 'Dodaj', 'fotozlecenia' ); ?></button>
                <span style="margin:0 4px;color:#aaa;">|</span>
                <button type="button" class="button" id="pjo-pack-link">📦 <?php _e( 'Połącz w grupę pakowania', 'fotozlecenia' ); ?></button>
                <span style="margin:0 4px;color:#aaa;">|</span>
                <button type="button" class="button button-link-delete" id="pjo-usun" data-fz-usun>🗑 <?php _e( 'Usuń zaznaczone', 'fotozlecenia' ); ?></button>
                <span id="pjo-pack-result" style="margin-left:8px;font-size:12px;"></span>
            </div>
            <?php endif; ?>

            <?php
            $propozycje = array();
            if ( ! $is_worker && FotoZlecenia_Galerie::dostepne() ) {
                FotoZlecenia_Lista_Galerie::render_wyciag_form();
                $propozycje = FotoZlecenia_Lista_Galerie::propozycje( $galerie['wszystkie'] );
            }
            ?>

            <?php $this->render_pagination( $f, $total_pages, $total ); ?>

            <table class="wp-list-table widefat striped pjo-orders-table">
                <thead><tr>
                    <?php if ( ! $is_worker ) : ?>
                        <th style="width:28px;"><input type="checkbox" id="pjo-select-all" title="<?php esc_attr_e( 'Zaznacz/odznacz wszystkie na stronie', 'fotozlecenia' ); ?>"></th>
                    <?php endif; ?>
                    <th style="width:30px;"></th>
                    <th style="width:90px;"><?php _e( 'Data', 'fotozlecenia' ); ?></th>
                    <th style="width:80px;"><?php _e( 'Nr', 'fotozlecenia' ); ?></th>
                    <th><?php _e( 'Klient', 'fotozlecenia' ); ?></th>
                    <?php if ( ! $is_worker ) : ?>
                        <th><?php _e( 'Email / Tel', 'fotozlecenia' ); ?></th>
                        <th style="width:90px;"><?php _e( 'Kwota', 'fotozlecenia' ); ?></th>
                        <th style="width:140px;"><?php _e( 'Status WC', 'fotozlecenia' ); ?></th>
                        <th style="width:140px;"><?php _e( 'Płatność', 'fotozlecenia' ); ?></th>
                    <?php endif; ?>
                    <th style="width:120px;"><?php _e( 'Uwagi / FV', 'fotozlecenia' ); ?></th>
                    <th style="width:80px;"><?php _e( 'Akcje', 'fotozlecenia' ); ?></th>
                </tr></thead>
                <tbody>
                <?php if ( empty( $wiersze ) ) : ?>
                    <tr><td colspan="<?php echo $is_worker ? 6 : 11; ?>"><em><?php _e( 'Brak zamówień w wybranym zakresie.', 'fotozlecenia' ); ?></em></td></tr>
                <?php else :
                    foreach ( $wiersze as $w ) :
                        if ( 'galeria' === $w['typ'] && ! empty( $w['dane']['archiwum'] ) ) {
                            FotoZlecenia_Lista_Archiwum::render_wiersz( $w['dane'], $is_worker );
                            continue;
                        }
                        if ( 'galeria' === $w['typ'] ) {
                            FotoZlecenia_Lista_Galerie::render_wiersz( $w['dane'], $is_worker, $propozycje[ (string) $w['dane']['numer'] ] ?? '', $zbudowane[ (int) $w['dane']['id'] ] ?? '' );
                            continue;
                        }
                        $galeria = $galerie['w_woo'][ (string) $w['dane']->get_id() ] ?? null;
                        $this->render_order_row( $w['dane'], $is_worker, $wc_statuses, $clusters, $metas, $galeria, null === $galeria ? '' : ( $propozycje[ (string) $galeria['numer'] ] ?? '' ) );
                    endforeach;
                endif; ?>
                </tbody>
            </table>

            <?php $this->render_pagination( $f, $total_pages, $total ); ?>
        </div>
        <?php
        if ( ! $is_worker ) {
            FotoZlecenia_Wiadomosci_Panel::skrypt(); // 2.7.0: wiadomości do klienta w rozwiniętym wierszu.
        }
        ?>

        <style>
        .pjo-dashboard .title-count { background:#2271b1; color:#fff; padding:2px 10px; border-radius:10px; font-size:13px; vertical-align:middle; margin-left:8px; }
        .pjo-orders-table { font-size:13px; }
        .pjo-orders-table th { background:#f6f7f7; }
        .pjo-orders-table tr.status-wc-completed { background:#f0f0f0 !important; }
        .pjo-orders-table tr.status-wc-processing td { border-left: 3px solid #46b450; }
        .pjo-orders-table tr.status-wc-on-hold td { border-left: 3px solid #ffba00; }
        .pjo-orders-table tr.status-wc-pending td { border-left: 3px solid #999; }
        .pjo-orders-table tr.status-wc-cancelled { background:#fde2e2 !important; opacity:0.7; }
        .pjo-orders-table tr.status-wc-refunded { background:#fde2e2 !important; opacity:0.7; }
        .pjo-orders-table .pjo-expand-btn { cursor:pointer; background:none; border:1px solid #c3c4c7; border-radius:4px; padding:2px 8px; font-weight:bold; }
        .pjo-orders-table .pjo-inline-edit { background:transparent; border:1px solid transparent; padding:4px; cursor:pointer; }
        .pjo-orders-table .pjo-inline-edit:hover { border-color:#c3c4c7; background:#fff; }
        .pjo-orders-table .pjo-fv-badge { background:#46b450; color:#fff; padding:2px 6px; border-radius:3px; font-size:11px; }
        .pjo-orders-table .pjo-note-badge { background:#ffba00; color:#fff; padding:2px 6px; border-radius:3px; font-size:11px; cursor:help; }
        .pjo-line-items-row td { background:#fafafa !important; padding:0 !important; }
        .pjo-line-items-content { padding:12px 24px; }
        .pjo-line-item { display:flex; gap:12px; padding:8px 0; border-bottom:1px dashed #e0e0e0; align-items:center; }
        .pjo-line-item:last-child { border-bottom:0; }
        .pjo-line-item img { border:1px solid #ddd; border-radius:3px; }
        .pjo-line-item .extras { color:#555; font-size:12px; }
        .pjo-line-item .cats { color:#888; font-size:11px; font-style:italic; }
        .pjo-built-flag { cursor:help; }
        .pjo-build-row td { background:#f3f8ff !important; padding:0 !important; }
        .pjo-build-content { padding:12px 20px; }
        .pjo-build-content h4 { margin:0 0 8px; }
        .pjo-build-meta { font-size:12px; color:#555; margin-bottom:10px; }
        .pjo-build-meta code { background:#fff; border:1px solid #d6e4f5; padding:1px 5px; border-radius:3px; }
        table.pjo-build-table { width:100%; border-collapse:collapse; font-size:12px; background:#fff; }
        table.pjo-build-table th, table.pjo-build-table td { border:1px solid #e0e6ed; padding:5px 8px; text-align:left; vertical-align:top; }
        table.pjo-build-table th { background:#eef4fb; }
        table.pjo-build-table tr.row-missing td { background:#fff5f5; }
        table.pjo-build-table tr.row-skip td { background:#f6f6f6; color:#888; }
        .pjo-build-target { font-family:Consolas,Monaco,monospace; font-size:11px; color:#1a4d80; }
        .pjo-build-actions { margin-top:12px; display:flex; gap:10px; align-items:center; }
        .pjo-warn { background:#fff8e5; border:1px solid #f0d48a; padding:6px 10px; border-radius:4px; font-size:12px; margin-bottom:8px; }
        .pjo-st-ok { color:#1a7f37; font-weight:bold; }
        .pjo-st-missing { color:#c92a2a; font-weight:bold; }
        .pjo-st-skip { color:#888; }
        .pjo-st-error { color:#c92a2a; font-weight:bold; }
        .pjo-dup-badge { background:#f59f00; color:#fff; padding:1px 6px; border-radius:3px; font-size:11px; cursor:help; margin-left:4px; white-space:nowrap; }
        .pjo-pack-badge { background:#2271b1; color:#fff; padding:1px 6px; border-radius:3px; font-size:11px; cursor:pointer; margin-left:4px; white-space:nowrap; }
        .pjo-batch-badge { background:#5a3e8e; color:#fff; padding:1px 6px; border-radius:3px; font-size:11px; white-space:nowrap; }
        .pjo-manual-badge { background:#0e7490; color:#fff; padding:1px 6px; border-radius:3px; font-size:11px; cursor:help; margin-left:4px; white-space:nowrap; }
        .pjo-galeria-badge { background:#7c3aed; color:#fff; padding:1px 6px; border-radius:3px; font-size:11px; margin-left:4px; white-space:nowrap; }
        .pjo-line-item .pjo-thumbs { display:flex; flex-wrap:wrap; gap:4px; max-width:60%; }
        .pjo-thumb-brak { display:inline-flex; width:60px; height:60px; align-items:center; justify-content:center; background:#f0f0f1; color:#8c8f94; border:1px dashed #c3c4c7; border-radius:3px; font-weight:600; cursor:help; }
        .pjo-line-item img.pjo-thumb { cursor:zoom-in; transition:transform .08s; }
        .pjo-line-item img.pjo-thumb:hover { transform:scale(1.05); border-color:#2271b1; }
        .pjo-lightbox { position:fixed; inset:0; background:rgba(0,0,0,.82); z-index:100000; align-items:center; justify-content:center; cursor:zoom-out; }
        .pjo-lightbox-inner { max-width:92vw; max-height:92vh; text-align:center; }
        .pjo-lightbox-inner img { max-width:92vw; max-height:84vh; object-fit:contain; box-shadow:0 4px 40px rgba(0,0,0,.6); border:3px solid #fff; border-radius:4px; }
        .pjo-lightbox-cap { color:#fff; margin-top:10px; font-size:14px; }
        </style>

        <script>
        (function() {
            var nonce = '<?php echo esc_js( wp_create_nonce( 'fotozlecenia_dashboard' ) ); ?>';
            var ajaxUrl = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';

            // Expand line items
            document.querySelectorAll('.pjo-expand-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var orderId = btn.getAttribute('data-order');
                    var row = document.getElementById('pjo-items-' + orderId);
                    if (row.style.display === 'table-row') {
                        row.style.display = 'none';
                        btn.textContent = '+';
                        return;
                    }
                    btn.textContent = '−';
                    row.style.display = 'table-row';
                    var content = row.querySelector('.pjo-line-items-content');
                    if (content.getAttribute('data-loaded') === '1') return;
                    content.innerHTML = '⏳ Ładuję…';
                    var fd = new FormData();
                    fd.append('action', 'fotozlecenia_get_line_items');
                    fd.append('nonce', nonce);
                    fd.append('order_id', orderId);
                    fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                        .then(function(r){ return r.json(); })
                        .then(function(j) {
                            if (!j.success) { content.innerHTML = '❌ Błąd'; return; }
                            var html = '';
                            j.data.items.forEach(function(it) {
                                html += '<div class="pjo-line-item">';
                                // 2.4.0: bez obrazka produktu miniatura przychodzi z pliku na NAS-ie (pierwsze otwarcie ~2 s na zdjęcie, potem z cache).
                                if (it.thumb) html += '<img src="' + esc(it.thumb) + '" width="60" height="60" loading="lazy" style="object-fit:cover;" class="pjo-thumb" data-large="' + esc(it.thumb_large || it.thumb) + '" data-name="' + esc(it.name) + '" title="Kliknij, by powiększyć"' + (it.thumb_nas ? ' data-fz-miniatura-nas onerror="this.outerHTML=\'<span class=&quot;pjo-thumb-brak&quot; title=&quot;Nie ma tego zdjęcia w magazynie na NAS-ie&quot;>?</span>\'"' : '') + '>';
                                html += '<div style="flex:1;">';
                                html += '<strong>' + (it.name||'').replace(/</g,'&lt;') + '</strong>';
                                if (it.categories) html += ' <span class="cats">' + it.categories.replace(/</g,'&lt;') + '</span>'; // v1.9.0: serwer wysyła `categories` — od 1.4.0 kategoria się nie pokazywała.
                                var extras = [];
                                Object.keys(it.extras||{}).forEach(function(k) { extras.push('<strong>'+k.replace(/</g,'&lt;')+':</strong> '+(it.extras[k]||'').replace(/</g,'&lt;')); });
                                if (extras.length) html += '<div class="extras">' + extras.join(' • ') + '</div>';
                                html += '</div>';
                                html += '<div style="text-align:right;"><div>' + it.qty + ' szt.</div><div>' + it.total + '</div></div>';
                                html += '</div>';
                            });
                            if (!j.data.items.length) html = '<em>Brak line items.</em>';
                            content.innerHTML = html;
                            content.setAttribute('data-loaded', '1');
                        });
                });
            });

            // Inline edit (status, bank)
            document.querySelectorAll('.pjo-inline-edit').forEach(function(sel) {
                sel.addEventListener('change', function() {
                    var orderId = sel.getAttribute('data-order');
                    var field = sel.getAttribute('data-field');
                    var value = sel.value;
                    var origValue = sel.getAttribute('data-original') || '';
                    var fd = new FormData();
                    fd.append('action', 'fotozlecenia_update_order_field');
                    fd.append('nonce', nonce);
                    fd.append('order_id', orderId);
                    fd.append('field', field);
                    fd.append('value', value);
                    sel.disabled = true;
                    fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                        .then(function(r){ return r.json(); })
                        .then(function(j) {
                            sel.disabled = false;
                            if (!j.success) {
                                alert('Błąd: ' + (j.data && j.data.message ? j.data.message : 'unknown'));
                                sel.value = origValue;
                                return;
                            }
                            sel.setAttribute('data-original', value);
                            sel.style.background = '#dff0d8';
                            setTimeout(function() { sel.style.background = ''; }, 1200);
                            // Update row style after status change
                            if (field === 'status') {
                                var tr = sel.closest('tr');
                                tr.className = tr.className.replace(/status-wc-\S+/g, '').trim();
                                tr.classList.add('status-' + value);
                            }
                        })
                        .catch(function(e) { sel.disabled = false; alert(e.message); });
                });
            });

            // ===== #5 Lightbox (szybkie powiększenie miniatury) =====
            var lb = document.createElement('div');
            lb.className = 'pjo-lightbox';
            lb.innerHTML = '<div class="pjo-lightbox-inner"><img src=""><div class="pjo-lightbox-cap"></div></div>';
            lb.style.display = 'none';
            document.body.appendChild(lb);
            function closeLb(){ lb.style.display = 'none'; lb.querySelector('img').src = ''; }
            lb.addEventListener('click', closeLb);
            document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeLb(); });
            document.addEventListener('click', function(e) {
                var t = e.target.closest ? e.target.closest('.pjo-thumb') : null;
                if (!t) return;
                var large = t.getAttribute('data-large');
                if (!large) return;
                lb.querySelector('img').src = large;
                lb.querySelector('.pjo-lightbox-cap').textContent = t.getAttribute('data-name') || '';
                lb.style.display = 'flex';
            });

            function esc(s) { return (s == null ? '' : String(s)).replace(/[&<>"]/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }

            // ===== #3 Grupy pakowania (łączenie dubli) =====
            var packBar = document.getElementById('pjo-pack-bar');
            var packCount = document.getElementById('pjo-pack-count');
            // Zamówienia sklepu (grupy pakowania) — wiersze z galerii z Fluent Carta nie mają numeru sklepu.
            function selectedPackIds() {
                return Array.prototype.slice.call(document.querySelectorAll('.pjo-pack-cb:checked')).map(function(c){ return c.value; }).filter(function(v){ return v !== ''; });
            }
            // 2.4.0: paczka druku — zamówienia z galerii (także z kasy Woo) budują się z plików galerii, reszta jak dotąd.
            function selectedBuild() {
                var out = { woo: [], galeria: [] };
                document.querySelectorAll('.pjo-pack-cb:checked').forEach(function(c){
                    var g = c.getAttribute('data-galeria');
                    if (g) { out.galeria.push(g); } else if (c.value) { out.woo.push(c.value); }
                });
                return out;
            }
            function appendBuild(fd, b) {
                b.woo.forEach(function(id){ fd.append('order_ids[]', id); });
                b.galeria.forEach(function(id){ fd.append('galeria_ids[]', id); });
            }
            var packBuildBtn = document.getElementById('pjo-pack-build');
            function refreshPackBar() {
                if (!packBar) return;
                var n = document.querySelectorAll('.pjo-pack-cb:checked').length;
                packCount.textContent = n;
                packBar.style.display = n >= 1 ? 'block' : 'none';
                if (packLinkBtn) packLinkBtn.style.display = selectedPackIds().length >= 2 ? '' : 'none';
                if (packBuildBtn) packBuildBtn.disabled = n < 1;
            }
            document.querySelectorAll('.pjo-pack-cb').forEach(function(cb){ cb.addEventListener('change', refreshPackBar); });

            // Zaznacz/odznacz wszystkie na stronie (checkbox w nagłówku)
            var selectAll = document.getElementById('pjo-select-all');
            if (selectAll) selectAll.addEventListener('change', function(){
                document.querySelectorAll('.pjo-pack-cb').forEach(function(cb){ cb.checked = selectAll.checked; });
                refreshPackBar();
            });

            // Grupowe budowanie folderów druku (jedno logowanie + jeden skan na całą paczkę)
            if (packBuildBtn) packBuildBtn.addEventListener('click', function() {
                var b = selectedBuild();
                var n = b.woo.length + b.galeria.length;
                if (n < 1) return;
                if (!confirm('Zbudować JEDEN folder druku na QNAP dla ' + n + ' zaznaczonych zamówień?\nWszystkie trafią pod jeden numer wydruku, pogrupowane po formacie odbitki.')) return;
                var res = document.getElementById('pjo-pack-result');
                packBuildBtn.disabled = true; res.textContent = '⏳ Buduję jeden folder akcji (jeden skan magazynu na całość)…';
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_build_bulk');
                fd.append('nonce', nonce);
                appendBuild(fd, b);
                fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        packBuildBtn.disabled = false;
                        if (!j.success) { res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</span>'; return; }
                        var d = j.data;
                        var errs = d.errors ? ' · <span class="pjo-st-error">błędy: ' + d.errors + (d.galeria_blad ? ' (galerie: ' + esc(d.galeria_blad) + ')' : '') + '</span>' : '';
                        res.innerHTML = '✅ Wydruk <strong>' + esc(d.batch_number) + '</strong> — ' + d.orders + ' zam., skopiowano <strong>' + d.copied + '</strong> do <code>' + esc(d.base_path) + '</code>' + errs + ' — odświeżam…';
                        setTimeout(function(){ location.reload(); }, 1600);
                    })
                    .catch(function(e){ packBuildBtn.disabled = false; res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(e.message) + '</span>'; });
            });
            // Dodaj zaznaczone do ISTNIEJĄCEGO folderu wydruku (numeru z dropdownu)
            var packAppendBtn = document.getElementById('pjo-pack-append');
            var appendSelect = document.getElementById('pjo-append-batch');
            if (packAppendBtn) packAppendBtn.addEventListener('click', function() {
                var b = selectedBuild();
                var n = b.woo.length + b.galeria.length;
                var batch = appendSelect ? appendSelect.value : '';
                if (n < 1) { alert('Najpierw zaznacz zamówienia.'); return; }
                if (!batch) { alert('Wybierz istniejący folder wydruku z listy.'); return; }
                if (!confirm('Dodać ' + n + ' zaznaczonych zamówień do istniejącego folderu ' + batch + '?\nPliki trafią do tych samych podfolderów formatu — bez nowego numeru.')) return;
                var res = document.getElementById('pjo-pack-result');
                packAppendBtn.disabled = true; res.textContent = '⏳ Dodaję do ' + batch + '…';
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_build_append');
                fd.append('nonce', nonce);
                fd.append('batch_number', batch);
                appendBuild(fd, b);
                fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        packAppendBtn.disabled = false;
                        if (!j.success) { res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</span>'; return; }
                        var d = j.data;
                        var errs = d.errors ? ' · <span class="pjo-st-error">błędy: ' + d.errors + (d.galeria_blad ? ' (galerie: ' + esc(d.galeria_blad) + ')' : '') + '</span>' : '';
                        res.innerHTML = '✅ Dopisano do <strong>' + esc(d.batch_number) + '</strong> — ' + d.orders + ' zam., skopiowano <strong>' + d.copied + '</strong> do <code>' + esc(d.base_path) + '</code>' + errs + ' — odświeżam…';
                        setTimeout(function(){ location.reload(); }, 1600);
                    })
                    .catch(function(e){ packAppendBtn.disabled = false; res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(e.message) + '</span>'; });
            });

            var packLinkBtn = document.getElementById('pjo-pack-link');
            if (packLinkBtn) packLinkBtn.addEventListener('click', function() {
                var ids = selectedPackIds();
                if (ids.length < 2) return;
                var res = document.getElementById('pjo-pack-result');
                packLinkBtn.disabled = true; res.textContent = '⏳…';
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_link_pack_group');
                fd.append('nonce', nonce);
                ids.forEach(function(id){ fd.append('order_ids[]', id); });
                fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        packLinkBtn.disabled = false;
                        if (!j.success) { res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</span>'; return; }
                        res.innerHTML = '✅ ' + esc(j.data.group) + ' — odświeżam…';
                        setTimeout(function(){ location.reload(); }, 600);
                    })
                    .catch(function(e){ packLinkBtn.disabled = false; res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(e.message) + '</span>'; });
            });
            // 2.5.0: „Usuń zaznaczone” (np. zamówienia testowe). Wynik zostaje po odświeżeniu (sessionStorage), nad listą.
            var usunBtn = document.getElementById('pjo-usun');
            if (usunBtn) usunBtn.addEventListener('click', function() {
                var b = selectedBuild();
                var n = b.woo.length + b.galeria.length;
                if (n < 1) return;
                if (!confirm('Usunąć zaznaczone zamówienia (' + n + ')?\n\n• Zamówienia sklepu i spoza sklepu trafią do kosza WooCommerce — przywrócisz je w WooCommerce → Zamówienia → Kosz.\n• Zamówienia z galerii znikną z FotoWyboru. Ich zamówienie w Fluent Carcie usuwa się na stałe (prawdziwego opłaconego Fluent Cart nie usunie), z kasy WooCommerce idzie do kosza.\n• Linki do wydanych zdjęć cyfrowych tych zamówień wygasną.')) return;
                var res = document.getElementById('pjo-pack-result');
                usunBtn.disabled = true; res.textContent = '⏳ Usuwam…';
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_usun_zamowienia');
                fd.append('nonce', nonce);
                appendBuild(fd, b);
                fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        usunBtn.disabled = false;
                        if (!j.success) { res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</span>'; return; }
                        var zapamietane = true;
                        try { sessionStorage.setItem('fzUsunWynik', JSON.stringify({ tekst: j.data.tekst, bledy: j.data.bledy })); } catch (e) { zapamietane = false; }
                        // Bez pamięci sesji (tryb prywatny) wynik zostaje w pasku, a listę odświeża się ręcznie.
                        res.textContent = j.data.tekst + (zapamietane ? ' — odświeżam…' : ' — odśwież stronę, żeby zobaczyć listę.');
                        if (zapamietane) setTimeout(function(){ location.reload(); }, 1200);
                    })
                    .catch(function(e){ usunBtn.disabled = false; res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(e.message) + '</span>'; });
            });
            (function pokazWynikUsuwania() {
                var w = null;
                try { w = JSON.parse(sessionStorage.getItem('fzUsunWynik') || 'null'); sessionStorage.removeItem('fzUsunWynik'); } catch (e) { w = null; }
                if (!w) return;
                var box = document.createElement('div');
                box.className = 'notice inline ' + (w.bledy ? 'notice-warning' : 'notice-success');
                box.setAttribute('data-fz-usun-wynik', w.bledy ? 'bledy' : 'ok');
                box.innerHTML = '<p>' + esc(w.tekst) + '</p>';
                var h1 = document.querySelector('.pjo-dashboard h1');
                if (h1) h1.parentNode.insertBefore(box, h1.nextSibling);
            })();

            // Rozłączenie — klik w badge grupy
            document.addEventListener('click', function(e) {
                var b = e.target.closest ? e.target.closest('.pjo-pack-badge') : null;
                if (!b) return;
                var tr = b.closest('tr');
                var cb = tr ? tr.querySelector('.pjo-pack-cb') : null;
                var oid = cb ? cb.value : null;
                if (!oid) return;
                if (!confirm('Rozłączyć zamówienie #' + oid + ' z grupy pakowania ' + b.getAttribute('data-group') + '?')) return;
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_unlink_pack_group');
                fd.append('nonce', nonce);
                fd.append('order_id', oid);
                fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j){ if (j.success) location.reload(); else alert('Błąd'); });
            });

            // ===== Folder Builder (Faza C) =====

            function renderPlanTable(plan) {
                var html = '';
                if (plan._multi) html += '<div style="margin:10px 0 4px;font-weight:bold;">📦 Zamówienie #' + esc(plan.order_no) + ' — sezon <code>' + esc(plan.season || '—') + '</code></div>';
                var okCount = 0, missCount = 0, skipCount = 0;
                html += '<table class="pjo-build-table"><thead><tr><th>Plik (produkt)</th><th>Typ</th><th>Rozmiar</th><th>Il.</th><th>Status źródła</th><th>Nazwa docelowa</th></tr></thead><tbody>';
                (plan.items || []).forEach(function(it) {
                    var cls = '', st = '';
                    if (it.skip) { cls = 'row-skip'; st = '<span class="pjo-st-skip">— ' + esc(it.reason) + '</span>'; skipCount++; }
                    else if (it.source_found === true) { st = '<span class="pjo-st-ok">✓ ' + esc(it.source_dir) + '</span>'; okCount++; }
                    else if (it.source_found === false) { cls = 'row-missing'; st = '<span class="pjo-st-missing">✗ ' + esc(it.reason || 'brak') + '</span>'; missCount++; }
                    else { st = '—'; }
                    html += '<tr class="' + cls + '">';
                    html += '<td>' + esc(it.source_name) + '</td>';
                    html += '<td>' + esc(it.type || '—') + '</td>';
                    html += '<td>' + esc(it.size_raw || '—') + '</td>';
                    html += '<td>' + esc(it.qty) + '</td>';
                    html += '<td>' + st + '</td>';
                    html += '<td><span class="pjo-build-target">' + (it.target_dir ? esc(it.target_dir) + '/' : '') + esc(it.target_filename || it.target_base || '') + '</span></td>';
                    html += '</tr>';
                });
                html += '</tbody></table>';
                return { html: html, ok: okCount, miss: missCount, skip: skipCount };
            }

            function renderPlan(box, data) {
                var orderId = box.getAttribute('data-order');
                var plans = data.plans || [];
                var first = plans[0] || {};
                var multi = !!data.is_group && plans.length > 1;
                var totalOk = 0, totalMiss = 0, totalSkip = 0, tableHtml = '';
                var allWarn = [];

                plans.forEach(function(p) {
                    p._multi = multi;
                    (p.warnings || []).forEach(function(w){ if (allWarn.indexOf(w) < 0) allWarn.push(w); });
                    var r = renderPlanTable(p);
                    tableHtml += r.html;
                    totalOk += r.ok; totalMiss += r.miss; totalSkip += r.skip;
                });

                var html = '<h4>🗂 Plan druku' + (multi ? ' — grupa pakowania (' + plans.length + ' zamówień)' : ' — zamówienie #' + esc(first.order_no)) + '</h4>';
                html += '<div class="pjo-build-meta">Cel: <code>' + esc(first.build_root) + '/{NUMER_WYDRUKU}</code> · Źródło: <code>' + esc(first.source_root) + '</code>';
                if (first.indexed != null) html += ' · Zindeksowano plików: <strong>' + first.indexed + '</strong> <span style="color:#888;">(cache 15 min)</span>';
                html += ' <button class="button button-small pjo-build-refresh" data-order="' + orderId + '" title="Przeskanuj magazyn od nowa (po dodaniu nowych sesji)">🔄 Odśwież indeks</button>';
                html += '</div>';
                if (multi) html += '<div class="pjo-warn">📦 Zamówienia połączone w grupę pakowania — „Wykonaj" zbuduje wszystkie pod JEDNYM numerem wydruku i spakuje do jednej koperty.</div>';
                allWarn.forEach(function(w){ html += '<div class="pjo-warn">⚠ ' + esc(w) + '</div>'; });

                html += tableHtml;

                html += '<div class="pjo-build-actions" style="flex-wrap:wrap;">';
                if (totalOk > 0) {
                    html += '<button class="button button-primary pjo-build-select" data-order="' + orderId + '">✓ Zaznacz do druku</button>';
                    html += '<span class="pjo-warn" style="margin:0;">To tylko <strong>podgląd</strong>. Budowanie odbywa się <strong>zbiorczo → jeden folder</strong>: zaznacz zamówienia i u góry kliknij <strong>„🗂 Zbuduj NOWY folder druku"</strong> (np. <code>26Z…</code>) albo <strong>„➕ Dodaj"</strong> do istniejącego.</span>';
                } else {
                    html += '<em>Brak plików gotowych do skopiowania (sprawdź dopasowanie nazw / magazyn źródłowy).</em>';
                }
                html += '<span style="font-size:12px;color:#555;">Gotowe: <strong class="pjo-st-ok">' + totalOk + '</strong> · Brak źródła: <strong class="pjo-st-missing">' + totalMiss + '</strong> · Pominięte: <strong>' + totalSkip + '</strong></span>';
                html += '</div>';
                box.innerHTML = html;
            }

            function loadBuildPreview(orderId, box, refresh) {
                box.innerHTML = refresh
                    ? '⏳ Skanuję magazyn od nowa…'
                    : '⏳ Łączę z QNAP, indeksuję magazyn i buduję plan… (pierwszy raz może chwilę potrwać, potem z cache)';
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_build_preview');
                fd.append('nonce', nonce);
                fd.append('order_id', orderId);
                if (refresh) fd.append('refresh', '1');
                fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j) {
                        if (!j.success) { box.innerHTML = '<div class="pjo-warn">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</div>'; return; }
                        renderPlan(box, j.data);
                    })
                    .catch(function(e){ box.innerHTML = '❌ ' + esc(e.message); });
            }

            document.querySelectorAll('.pjo-build-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var orderId = btn.getAttribute('data-order');
                    var row = document.getElementById('pjo-build-' + orderId);
                    var box = row.querySelector('.pjo-build-content');
                    if (row.style.display === 'table-row') { row.style.display = 'none'; return; }
                    row.style.display = 'table-row';
                    loadBuildPreview(orderId, box, false);
                });
            });

            // „Zaznacz do druku" z podglądu pojedynczego zamówienia → odhacz checkbox + pokaż pasek zbiorczy
            document.addEventListener('click', function(e) {
                var b = e.target.closest ? e.target.closest('.pjo-build-select') : null;
                if (!b) return;
                var orderId = b.getAttribute('data-order');
                var cb = document.querySelector('.pjo-pack-cb[value="' + orderId + '"]');
                if (cb) { cb.checked = true; refreshPackBar(); }
                b.textContent = '✓ Zaznaczone';
                b.disabled = true;
                if (packBar) packBar.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });

            // Odśwież indeks magazynu (delegacja — przycisk renderowany dynamicznie)
            document.addEventListener('click', function(e) {
                var b = e.target.closest ? e.target.closest('.pjo-build-refresh') : null;
                if (!b) return;
                var orderId = b.getAttribute('data-order');
                var row = document.getElementById('pjo-build-' + orderId);
                if (!row) return;
                loadBuildPreview(orderId, row.querySelector('.pjo-build-content'), true);
            });

            // ===== Zamówienie spoza sklepu (modal + przeglądarka magazynu QNAP) =====
            var mModal = document.getElementById('pjo-manual-modal');
            var mBtn = document.getElementById('pjo-add-manual');
            if (mBtn && mModal) {
                var mSave = document.getElementById('pjo-m-save');
                var mRes = document.getElementById('pjo-m-result');
                var mCrumb = document.getElementById('pjo-m-crumb');
                var mList = document.getElementById('pjo-m-list');
                var mSelBox = document.getElementById('pjo-m-selected');
                var mFormats = <?php echo wp_json_encode( array_values( FotoZlecenia_Folder_Builder::known_formats() ) ); ?>;
                var mRoot = '', mPath = '', mLoaded = false;
                var mSel = []; // [{file, dir, format, qty}]

                function renderCrumb() {
                    var html = '<a href="#" data-path="' + esc(mRoot) + '">🏠 Magazyn</a>';
                    if (mPath.length > mRoot.length) {
                        var rel = mPath.substring(mRoot.length + 1).split('/');
                        var acc = mRoot;
                        rel.forEach(function(seg) {
                            acc += '/' + seg;
                            html += ' / <a href="#" data-path="' + esc(acc) + '">' + esc(seg) + '</a>';
                        });
                    }
                    mCrumb.innerHTML = html;
                }
                function browse(path) {
                    mList.innerHTML = '⏳ Listuję…';
                    var fd = new FormData();
                    fd.append('action', 'fotozlecenia_manual_browse');
                    fd.append('nonce', nonce);
                    fd.append('path', path || '');
                    fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                        .then(function(r){ return r.json(); })
                        .then(function(j) {
                            if (!j.success) { mList.innerHTML = '<span class="pjo-st-error">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</span>'; return; }
                            mRoot = j.data.root; mPath = j.data.path;
                            renderCrumb();
                            var html = '';
                            (j.data.folders || []).forEach(function(f) {
                                html += '<div><a href="#" class="pjo-m-dir" data-path="' + esc(mPath + '/' + f) + '">📁 ' + esc(f) + '</a></div>';
                            });
                            (j.data.files || []).forEach(function(f) {
                                html += '<div>🖼 ' + esc(f) + ' <button type="button" class="button button-small pjo-m-add" data-file="' + esc(f) + '" style="margin-left:6px;padding:0 6px;">➕ Dodaj</button></div>';
                            });
                            if (!html) html = '<em>Pusty folder (brak podfolderów i zdjęć).</em>';
                            mList.innerHTML = html;
                        })
                        .catch(function(e){ mList.innerHTML = '<span class="pjo-st-error">❌ ' + esc(e.message) + '</span>'; });
                }
                mCrumb.addEventListener('click', function(e) {
                    var a = e.target.closest ? e.target.closest('a[data-path]') : null;
                    if (!a) return;
                    e.preventDefault();
                    browse(a.getAttribute('data-path'));
                });
                mList.addEventListener('click', function(e) {
                    var dir = e.target.closest ? e.target.closest('.pjo-m-dir') : null;
                    if (dir) { e.preventDefault(); browse(dir.getAttribute('data-path')); return; }
                    var add = e.target.closest ? e.target.closest('.pjo-m-add') : null;
                    if (add) {
                        mSel.push({ file: add.getAttribute('data-file'), dir: mPath, format: mFormats[0] || '15x23', qty: 1 });
                        renderSel();
                    }
                });
                function renderSel() {
                    if (!mSel.length) { mSelBox.innerHTML = ''; return; }
                    var html = '<table style="width:100%;border-collapse:collapse;font-size:12px;">';
                    html += '<tr><th style="text-align:left;padding:2px 4px;">Zdjęcie (' + mSel.length + ')</th><th style="text-align:left;padding:2px 4px;width:110px;">Format</th><th style="text-align:left;padding:2px 4px;width:70px;">Ilość</th><th style="width:30px;"></th></tr>';
                    mSel.forEach(function(s, i) {
                        html += '<tr style="border-top:1px solid #eee;">';
                        html += '<td style="padding:2px 4px;" title="' + esc(s.dir) + '">🖼 ' + esc(s.file) + '</td>';
                        html += '<td style="padding:2px 4px;"><select class="pjo-m-fmt" data-i="' + i + '">';
                        mFormats.forEach(function(f) { html += '<option value="' + esc(f) + '"' + (f === s.format ? ' selected' : '') + '>' + esc(f) + '</option>'; });
                        html += '</select></td>';
                        html += '<td style="padding:2px 4px;"><input type="number" class="pjo-m-qty" data-i="' + i + '" value="' + s.qty + '" min="1" max="999" style="width:60px;"></td>';
                        html += '<td style="padding:2px 4px;"><button type="button" class="button-link pjo-m-del" data-i="' + i + '" title="Usuń" style="color:#c92a2a;text-decoration:none;">✕</button></td>';
                        html += '</tr>';
                    });
                    html += '</table>';
                    mSelBox.innerHTML = html;
                }
                mSelBox.addEventListener('click', function(e) {
                    var del = e.target.closest ? e.target.closest('.pjo-m-del') : null;
                    if (del) { mSel.splice(parseInt(del.getAttribute('data-i'), 10), 1); renderSel(); }
                });
                mSelBox.addEventListener('change', function(e) {
                    var i = parseInt(e.target.getAttribute('data-i') || '-1', 10);
                    if (i < 0 || !mSel[i]) return;
                    if (e.target.classList.contains('pjo-m-fmt')) mSel[i].format = e.target.value;
                    if (e.target.classList.contains('pjo-m-qty')) mSel[i].qty = Math.max(1, Math.min(999, parseInt(e.target.value, 10) || 1));
                });

                function mOpen() {
                    mModal.style.display = 'flex';
                    document.getElementById('pjo-m-name').focus();
                    if (!mLoaded) { mLoaded = true; browse(''); }
                }
                function mClose(){ mModal.style.display = 'none'; mRes.textContent = ''; }
                mBtn.addEventListener('click', mOpen);
                document.getElementById('pjo-m-cancel').addEventListener('click', mClose);
                mModal.addEventListener('click', function(e){ if (e.target === mModal) mClose(); });
                mSave.addEventListener('click', function() {
                    var name = document.getElementById('pjo-m-name').value.trim();
                    if (!name) { mRes.innerHTML = '<span class="pjo-st-error">Podaj imię i nazwisko.</span>'; return; }
                    mSave.disabled = true; mRes.textContent = '⏳ Dodaję…';
                    var fd = new FormData();
                    fd.append('action', 'fotozlecenia_add_manual_order');
                    fd.append('nonce', nonce);
                    fd.append('client_name', name);
                    fd.append('client_email', document.getElementById('pjo-m-email').value.trim());
                    fd.append('client_phone', document.getElementById('pjo-m-phone').value.trim());
                    fd.append('amount', document.getElementById('pjo-m-amount').value.trim() || '0');
                    fd.append('items', JSON.stringify(mSel));
                    fd.append('note', document.getElementById('pjo-m-note').value);
                    fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                        .then(function(r){ return r.json(); })
                        .then(function(j) {
                            mSave.disabled = false;
                            if (!j.success) { mRes.innerHTML = '<span class="pjo-st-error">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</span>'; return; }
                            mRes.innerHTML = '✅ ' + esc(j.data.message) + ' — odświeżam…';
                            setTimeout(function(){ location.reload(); }, 900);
                        })
                        .catch(function(e){ mSave.disabled = false; mRes.innerHTML = '<span class="pjo-st-error">❌ ' + esc(e.message) + '</span>'; });
                });
            }

            // Re-grant dostępu (Photo Access) — przycisk per zamówienie
            document.querySelectorAll('.pjo-regrant-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var orderId = btn.getAttribute('data-order');
                    if (!confirm('Przyznać ponownie dostęp do zdjęć dla zamówienia #' + orderId + '?\nKlient dostanie link ponownie (Photo Access).')) return;
                    var orig = btn.textContent;
                    btn.disabled = true; btn.textContent = '⏳';
                    var fd = new FormData();
                    fd.append('action', 'fotozlecenia_regrant_access');
                    fd.append('nonce', nonce);
                    fd.append('order_id', orderId);
                    fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                        .then(function(r){ return r.json(); })
                        .then(function(j) {
                            btn.disabled = false;
                            if (!j.success) { btn.textContent = orig; alert('Błąd: ' + (j.data && j.data.message ? j.data.message : 'unknown')); return; }
                            btn.textContent = '✅';
                            btn.title = (j.data && j.data.message) ? j.data.message : 'OK';
                            setTimeout(function(){ btn.textContent = orig; }, 2500);
                        })
                        .catch(function(e){ btn.disabled = false; btn.textContent = orig; alert(e.message); });
                });
            });

            // Execute (delegacja — przycisk renderowany dynamicznie)
            document.addEventListener('click', function(e) {
                var b = e.target.closest ? e.target.closest('.pjo-build-exec') : null;
                if (!b) return;
                var orderId = b.getAttribute('data-order');
                if (!confirm('Skopiować i przemianować pliki na QNAP wg planu? Operacja tworzy foldery i kopiuje pliki w magazynie druku.')) return;
                var resultSpan = b.parentNode.querySelector('.pjo-build-exec-result');
                b.disabled = true; b.textContent = '⏳ Kopiuję na QNAP…';
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_build_execute');
                fd.append('nonce', nonce);
                fd.append('order_id', orderId);
                fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j) {
                        b.disabled = false;
                        if (!j.success) { b.textContent = '▶ Wykonaj na QNAP'; if (resultSpan) resultSpan.innerHTML = ' <span class="pjo-st-error">❌ ' + esc(j.data && j.data.message ? j.data.message : 'Błąd') + '</span>'; return; }
                        var d = j.data;
                        b.textContent = '✅ Wydruk ' + esc(d.batch_number);
                        var errs = (d.errors && d.errors.length) ? ' · <span class="pjo-st-error">błędy: ' + d.errors.length + '</span>' : '';
                        if (resultSpan) resultSpan.innerHTML = ' Nr wydruku: <strong>' + esc(d.batch_number) + '</strong> · skopiowano <strong>' + d.copied + '</strong>, folderów: ' + d.created_dirs + errs + ' → <code>' + esc(d.base_path) + '</code>';
                    })
                    .catch(function(e){ b.disabled = false; b.textContent = '▶ Wykonaj na QNAP'; if (resultSpan) resultSpan.innerHTML = ' <span class="pjo-st-error">❌ ' + esc(e.message) + '</span>'; });
            });
        })();
        </script>
        <?php
    }

    /**
     * #3: Przestaw zamówienia tak, by członkowie tej samej grupy pakowania / klastra
     * dubli (mail/nazwisko) szli zaraz pod "kotwicą" (pierwszym z grupy w kolejności daty).
     * Reszta zachowuje naturalną kolejność daty. Działa W OBRĘBIE bieżącej strony —
     * jeśli bliźniak jest na innej stronie, zwiększ "/strona" albo zawęź filtr statusu.
     *
     * @param WC_Order[] $orders
     * @param array      $clusters  mapa order_id => ['siblings'=>[...]]
     * @param array      $metas     mapa order_id => wiersz fotozlecenia_order_meta (z fetch_page_meta)
     * @return WC_Order[]
     */
    private function cluster_adjacent_orders( $orders, $clusters, $metas = array() ) {
        if ( count( $orders ) < 2 ) {
            return $orders;
        }
        $pack = array();
        foreach ( $metas as $oid => $m ) {
            if ( ! empty( $m['pack_group'] ) ) {
                $pack[ (int) $oid ] = $m['pack_group'];
            }
        }

        $emitted = array();
        $result  = array();
        foreach ( $orders as $o ) {
            $id = $o->get_id();
            if ( isset( $emitted[ $id ] ) ) {
                continue;
            }
            $result[] = $o;
            $emitted[ $id ] = true;

            // Zbierz bliźniaków obecnych na stronie (dubel + grupa pakowania).
            $sibs = array();
            if ( ! empty( $clusters[ $id ]['siblings'] ) ) {
                foreach ( $clusters[ $id ]['siblings'] as $s ) {
                    $sibs[ (int) $s ] = true;
                }
            }
            if ( ! empty( $pack[ $id ] ) ) {
                foreach ( $pack as $pid => $g ) {
                    if ( $g === $pack[ $id ] && $pid !== $id ) {
                        $sibs[ $pid ] = true;
                    }
                }
            }
            if ( empty( $sibs ) ) {
                continue;
            }
            // Dorzuć obecnych, niewyemitowanych — zachowując kolejność daty.
            foreach ( $orders as $o2 ) {
                $id2 = $o2->get_id();
                if ( isset( $sibs[ $id2 ] ) && ! isset( $emitted[ $id2 ] ) ) {
                    $result[] = $o2;
                    $emitted[ $id2 ] = true;
                }
            }
        }
        return $result;
    }

    /**
     * Pobierz wiersze fotozlecenia_order_meta dla WSZYSTKICH zamówień strony jednym zapytaniem
     * (zamiast SELECT per wiersz przy renderze).
     *
     * @param WC_Order[] $orders
     * @return array  mapa order_id => wiersz meta (ARRAY_A)
     */
    private function fetch_page_meta( $orders ) {
        if ( empty( $orders ) ) {
            return array();
        }
        $ids = array();
        foreach ( $orders as $o ) {
            $ids[] = $o->get_id();
        }
        global $wpdb;
        $table = $wpdb->prefix . 'fotozlecenia_order_meta';
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE order_id IN ({$placeholders})", $ids
        ), ARRAY_A );
        $map = array();
        foreach ( (array) $rows as $r ) {
            $map[ (int) $r['order_id'] ] = $r;
        }
        return $map;
    }

    /**
     * @param array|null $galeria    zamówienie z galerii FotoWyboru opłacane w kasie Woo (2.4.0) — oznaczenie, pozycje
     *                               ze zdjęciami galerii, „Potwierdź wpłatę”, paczka druku z plików galerii
     * @param string     $propozycja data wpłaty z wgranego wyciągu (zamówienie z galerii czekające na wpłatę)
     */
    private function render_order_row( $order, $is_worker, $wc_statuses, $clusters = array(), $metas = array(), $galeria = null, $propozycja = '' ) {
        $oid = $order->get_id();
        $meta = $metas[ $oid ] ?? array();
        $pack_group = $meta['pack_group'] ?? '';
        $print_batch = $meta['print_batch'] ?? '';
        $dup = $clusters[ $oid ] ?? null;
        $is_manual = $order->get_meta( '_pjo_manual_order' ) === 'yes';

        $status = 'wc-' . $order->get_status();
        $bank = $meta['bank_account'] ?? '';
        $customer_note = $meta['customer_note_cached'] ?? $order->get_customer_note();
        $wants_invoice = (int) ( $meta['wants_invoice'] ?? 0 );

        $client = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
        if ( ! $client ) {
            $client = $order->get_billing_company();
        }
        $email = $order->get_billing_email();
        $phone = $order->get_billing_phone();
        $total_fmt = $order->get_formatted_order_total();
        $date = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : '—';
        ?>
        <tr class="status-<?php echo esc_attr( $status ); ?>">
            <?php if ( ! $is_worker ) : ?>
                <td><input type="checkbox" class="pjo-pack-cb" value="<?php echo esc_attr( $oid ); ?>"<?php echo null === $galeria ? '' : ' data-galeria="' . (int) $galeria['id'] . '"'; ?> title="<?php esc_attr_e( 'Zaznacz zamówienie (folder druku / grupa pakowania)', 'fotozlecenia' ); ?>"></td>
            <?php endif; ?>
            <td><button class="pjo-expand-btn" data-order="<?php echo esc_attr( $oid ); ?>" title="<?php esc_attr_e( 'Pokaż produkty zamówienia', 'fotozlecenia' ); ?>">+</button></td>
            <td><?php echo esc_html( $date ); ?></td>
            <td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>" target="_blank">#<?php echo esc_html( $oid ); ?></a></td>
            <td>
                <?php echo esc_html( $client ); ?>
                <?php if ( $is_manual ) : ?>
                    <span class="pjo-manual-badge" title="<?php esc_attr_e( 'Zamówienie dodane ręcznie (spoza sklepu WWW)', 'fotozlecenia' ); ?>">✍ <?php _e( 'spoza sklepu', 'fotozlecenia' ); ?></span>
                <?php endif; ?>
                <?php echo null === $galeria ? '' : FotoZlecenia_Lista_Galerie::znacznik( $galeria ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- składane z esc_*. ?>
                <?php if ( $dup ) : ?>
                    <?php
                    $sib = array_map( function( $s ) { return '#' . $s; }, (array) $dup['siblings'] );
                    $reason_lbl = strpos( $dup['reason'], 'email' ) !== false ? __( 'ten sam e-mail', 'fotozlecenia' ) : __( 'to samo nazwisko', 'fotozlecenia' );
                    ?>
                    <span class="pjo-dup-badge" title="<?php echo esc_attr( $reason_lbl . ': ' . implode( ', ', $sib ) ); ?>">👥 <?php _e( 'dubel', 'fotozlecenia' ); ?></span>
                <?php endif; ?>
                <?php if ( $pack_group ) : ?>
                    <span class="pjo-pack-badge" data-group="<?php echo esc_attr( $pack_group ); ?>" title="<?php echo esc_attr( __( 'Grupa pakowania — kliknij, by rozłączyć', 'fotozlecenia' ) ); ?>">📦 <?php echo esc_html( $pack_group ); ?> ✕</span>
                <?php endif; ?>
            </td>
            <?php if ( ! $is_worker ) : ?>
                <td>
                    <a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a>
                    <?php if ( $phone ) : ?><br><a href="tel:<?php echo esc_attr( $phone ); ?>" style="color:#555;"><?php echo esc_html( $phone ); ?></a><?php endif; ?>
                </td>
                <td><strong><?php echo wp_kses_post( $total_fmt ); ?></strong></td>
                <td>
                    <select class="pjo-inline-edit" data-order="<?php echo esc_attr( $oid ); ?>" data-field="status" data-original="<?php echo esc_attr( $status ); ?>">
                        <?php foreach ( $wc_statuses as $key => $label ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php echo null !== $galeria && 'pending' === $galeria['status'] ? '<br>' . FotoZlecenia_Lista_Galerie::stan_html( $galeria, $propozycja ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- składane z esc_*. ?>
                </td>
                <td>
                    <?php // 2.3.0: metoda płatności z zamówienia (ustawia się ją w kasie — FotoWybór → Kasa i płatności), bez ręcznej listy banków. ?>
                    <span data-fz-platnosc><?php echo esc_html( $order->get_payment_method_title() ?: '—' ); ?></span>
                    <?php if ( '' !== $bank ) : ?>
                        <br><small style="color:#646970;" title="<?php esc_attr_e( 'Bank wpisany ręcznie przed wersją 2.3.0', 'fotozlecenia' ); ?>"><?php echo esc_html( $bank ); ?></small>
                    <?php endif; ?>
                </td>
            <?php endif; ?>
            <td>
                <?php if ( $wants_invoice ) : ?>
                    <span class="pjo-fv-badge" title="<?php echo esc_attr( $customer_note ); ?>">🧾 FV</span>
                <?php endif; ?>
                <?php if ( $customer_note && ! $wants_invoice ) : ?>
                    <span class="pjo-note-badge" title="<?php echo esc_attr( $customer_note ); ?>">📝 <?php _e( 'uwagi', 'fotozlecenia' ); ?></span>
                <?php elseif ( $customer_note && $wants_invoice ) : ?>
                    <span class="pjo-note-badge" title="<?php echo esc_attr( $customer_note ); ?>">📝</span>
                <?php endif; ?>
            </td>
            <td style="white-space:nowrap;">
                <a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>" target="_blank" class="button button-small" title="<?php esc_attr_e( 'Edytuj w WooCommerce', 'fotozlecenia' ); ?>">↗</a>
                <?php if ( ! $is_worker ) : ?>
                    <button class="button button-small pjo-build-btn" data-order="<?php echo esc_attr( $oid ); ?>" title="<?php esc_attr_e( 'Podgląd planu druku (budowanie zbiorczo → jeden folder, u góry)', 'fotozlecenia' ); ?>">🗂</button>
                    <button class="button button-small pjo-regrant-btn" data-order="<?php echo esc_attr( $oid ); ?>" title="<?php esc_attr_e( 'Photo Access: wymuś ponowne przyznanie dostępu (ponowny link do klienta)', 'fotozlecenia' ); ?>">🔓</button>
                    <?php echo FotoZlecenia_Wiadomosci_Panel::przycisk( (string) $oid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- składane z esc_*. ?>
                <?php endif; ?>
                <?php if ( ! empty( $meta['qnap_folder_path'] ) ) : ?>
                    <span class="pjo-built-flag" title="<?php echo esc_attr( $meta['qnap_folder_path'] ); ?>">✅</span>
                <?php endif; ?>
                <?php if ( $print_batch ) : ?>
                    <span class="pjo-batch-badge" title="<?php esc_attr_e( 'Numer wydruku (zamówione do druku)', 'fotozlecenia' ); ?>">🖨 <?php echo esc_html( $print_batch ); ?></span>
                <?php endif; ?>
            </td>
        </tr>
        <tr id="pjo-items-<?php echo esc_attr( $oid ); ?>" class="pjo-line-items-row" style="display:none;">
            <td colspan="<?php echo $is_worker ? 6 : 11; ?>"><!-- worker: 6 kolumn (bez cb/email/kwoty/statusu/banku), pełny widok: 11 -->
                <?php if ( null === $galeria ) : ?>
                    <div class="pjo-line-items-content" data-loaded="0"></div>
                <?php else : // Zdjęcia z galerii od razu w stronie — pozycje Woo to tylko ceny z cennika. ?>
                    <div class="pjo-line-items-content" data-loaded="1"><?php echo FotoZlecenia_Lista_Galerie::linie_html( $galeria ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- składane z esc_*. ?></div>
                <?php endif; ?>
                <?php echo $is_worker ? '' : FotoZlecenia_Wiadomosci_Panel::panel( 'woo', $oid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- składane z esc_*. ?>
            </td>
        </tr>
        <?php if ( ! $is_worker ) : ?>
        <tr id="pjo-build-<?php echo esc_attr( $oid ); ?>" class="pjo-build-row" style="display:none;">
            <td colspan="11">
                <div class="pjo-build-content" data-order="<?php echo esc_attr( $oid ); ?>"></div>
            </td>
        </tr>
        <?php endif; ?>
        <?php
    }

    private function render_pagination( $f, $total_pages, $total ) {
        if ( $total_pages <= 1 ) {
            return;
        }
        $current = $f['paged'];
        $base_url = remove_query_arg( 'paged' );
        ?>
        <div class="tablenav" style="margin:10px 0;">
            <div class="tablenav-pages">
                <span class="displaying-num"><?php printf( __( '%d zamówień', 'fotozlecenia' ), $total ); ?></span>
                <span class="pagination-links">
                    <?php
                    $pages_to_show = array( 1, $current - 1, $current, $current + 1, $total_pages );
                    $pages_to_show = array_unique( array_filter( $pages_to_show, function( $p ) use ( $total_pages ) { return $p >= 1 && $p <= $total_pages; } ) );
                    sort( $pages_to_show );
                    $last_p = 0;
                    foreach ( $pages_to_show as $p ) {
                        if ( $last_p && $p - $last_p > 1 ) {
                            echo ' … ';
                        }
                        if ( $p === $current ) {
                            echo '<span class="current" style="padding:4px 8px;background:#2271b1;color:#fff;border-radius:3px;">' . $p . '</span> ';
                        } else {
                            $url = add_query_arg( 'paged', $p, $base_url );
                            echo '<a class="button" href="' . esc_url( $url ) . '">' . $p . '</a> ';
                        }
                        $last_p = $p;
                    }
                    ?>
                </span>
            </div>
        </div>
        <?php
    }

    /**
     * Strona zamówień sklepu + granice jej okna dat dla zamówień z galerii (2.4.0). Od drugiej strony zapytanie zaczyna
     * jedno zamówienie wcześniej — ostatnie z poprzedniej strony (nie jest pokazywane) daje górną granicę okna; dolna
     * = ostatnie na tej stronie, a na ostatniej stronie jej nie ma (trafiają tu wszystkie starsze zamówienia z galerii).
     *
     * @return array{0: WC_Order[], 1: int, 2: int|null, 3: int|null} zamówienia, liczba wszystkich, górna, dolna
     */
    private function pobierz_strone( $f, $is_worker ) {
        $n    = (int) $f['per_page'];
        $p    = (int) $f['paged'];
        $args = $this->build_query( $f, $is_worker );
        unset( $args['paged'] );
        $args['offset'] = $p > 1 ? ( $p - 1 ) * $n - 1 : 0;
        $args['limit']  = $p > 1 ? $n + 1 : $n;
        $page   = wc_get_orders( $args + array( 'paginate' => true ) );
        $orders = is_object( $page ) ? array_values( (array) $page->orders ) : array();
        $total  = is_object( $page ) ? (int) $page->total : 0;
        $gorna  = $p > 1 && ! empty( $orders ) ? self::ts_zamowienia( array_shift( $orders ) ) : null;
        $dolna  = $p * $n >= $total || empty( $orders ) ? null : self::ts_zamowienia( end( $orders ) );
        return array( $orders, $total, $gorna, $dolna );
    }

    private static function ts_zamowienia( $order ) {
        $d = $order->get_date_created();
        return $d ? $d->getTimestamp() : 0;
    }

    private function build_query( $f, $is_worker ) {
        $args = array(
            'limit'    => $f['per_page'],
            'paged'    => $f['paged'],
            'orderby'  => 'date',
            'order'    => 'DESC',
            'return'   => 'objects',
        );
        // 2.4.0: znaczniki czasu w strefie strony — dawny zapis „>=OD...DO 23:59:59” Woo pomijał (filtr dat nie działał).
        $zakres = FotoZlecenia_Lista::zakres_dat( $f['date_from'], $f['date_to'], wp_timezone() );
        if ( null !== $zakres ) {
            $args['date_created'] = $zakres;
        }
        if ( $f['status'] ) {
            $args['status'] = str_replace( 'wc-', '', $f['status'] );
        }
        if ( $f['search'] ) {
            $args['s'] = $f['search'];
        }
        return $args;
    }
}
