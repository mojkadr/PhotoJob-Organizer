<?php
/**
 * „Usuń zaznaczone” na liście zamówień (2.5.0) — np. zamówienia testowe. Zamówienia sklepu (i spoza sklepu) idą do kosza
 * WooCommerce (da się przywrócić: WooCommerce → Zamówienia → Kosz). Zamówienia z galerii usuwa FotoWybór przez kontrakt
 * (`usun_z_galerii`, API zleceń 3): najpierw w kasie (Woo do kosza, Fluent Cart na stałe — FC sam odmawia prawdziwego
 * opłaconego zamówienia, testowe usuwa zawsze; pakiet z góry wraca do wolnych), potem jego dane. Odmowa = zamówienie
 * zostaje, z powodem w komunikacie. AJAX: nonce listy + uprawnienie do zarządzania zamówieniami.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Usuwanie {

    const AKCJA = 'fotozlecenia_usun_zamowienia';
    const CAP   = 'fotozlecenia_manage_orders';

    public static function boot() {
        add_action( 'wp_ajax_' . self::AKCJA, array( __CLASS__, 'ajax' ) );
    }

    public static function ajax() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ), 403 );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $woo = array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['order_ids'] ?? array() ) ) ) ) );
        $gal = FotoZlecenia_Lista_Galerie::ids_z_posta();
        if ( empty( $woo ) && empty( $gal ) ) {
            wp_send_json_error( array( 'message' => __( 'Nie zaznaczono zamówień.', 'fotozlecenia' ) ) );
        }
        $kosz = self::do_kosza( $woo );
        $g    = empty( $gal ) ? array( 'usuniete' => array(), 'bledy' => array() ) : FotoZlecenia_Galerie::usun( $gal );
        if ( is_wp_error( $g ) ) {
            $g = array( 'usuniete' => array(), 'bledy' => array_fill_keys( $gal, $g->get_error_message() ) );
        }
        FotoZlecenia_Galerie_Druk::zapomnij( $g['usuniete'] );
        FotoZlecenia_Wiadomosci::zapomnij( $g['usuniete'] ); // 2.7.0: historia wiadomości z adresami klientów.
        FotoZlecenia_Realizacja::zapomnij( $g['usuniete'] ); // 2.13.0
        wp_send_json_success( array( 'tekst' => FotoZlecenia_Lista::podsumowanie_usuwania( count( $kosz['ok'] ), $kosz['bledy'], $g ), 'bledy' => count( $kosz['bledy'] ) + count( $g['bledy'] ) ) );
    }

    /**
     * Zamówienia sklepu do kosza Woo; wynik z ponownego odczytu (zamówienia, którego już nie ma, nie liczymy jako błąd).
     *
     * @param int[] $ids
     * @return array{ok: int[], bledy: array<int, string>}
     */
    private static function do_kosza( array $ids ) {
        $out = array( 'ok' => array(), 'bledy' => array() );
        foreach ( $ids as $id ) {
            $o = wc_get_order( $id );
            if ( $o ) {
                $o->delete( false );
            }
            $po = wc_get_order( $id );
            if ( $po && 'trash' !== $po->get_status() ) {
                $out['bledy'][ $id ] = __( 'WooCommerce nie przeniósł zamówienia do kosza.', 'fotozlecenia' );
                continue;
            }
            $out['ok'][] = $id;
        }
        return $out;
    }
}
