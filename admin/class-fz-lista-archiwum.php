<?php
/**
 * Stare zamówienia na wspólnej liście „Zamówienia” (2.6.0): wiersze archiwum wplecione po dacie jak zamówienia
 * z galerii (te same filtry: daty, status, FV, szukaj), z oznaczeniem źródła, zmianą statusu i rozwijanymi pozycjami.
 * Bez zaznaczania do paczki druku i bez usuwania — archiwum to zapis historii, nie zamówienie do realizacji.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Lista_Archiwum {

    const KLASA = array( 'wc-completed' => 'status-wc-completed', 'wc-processing' => 'status-wc-processing', 'wc-on-hold' => 'status-wc-on-hold', 'wc-pending' => 'status-wc-pending', 'wc-cancelled' => 'status-wc-cancelled' );

    /** Wiersze archiwum dla filtrów listy, w kształcie do `FotoZlecenia_Lista::wplec` (`utworzone`) i znacznikiem `archiwum`. */
    public static function dla_listy( array $f ) {
        $wiersze = FotoZlecenia_Archiwum_Baza::lista( self::gmt( $f['date_from'], '00:00:00' ), self::gmt( $f['date_to'], '23:59:59' ) );
        $out     = array();
        foreach ( $wiersze as $w ) {
            if ( FotoZlecenia_Archiwum::pasuje( $w, $f ) ) {
                $out[] = $w + array( 'archiwum' => true );
            }
        }
        return $out;
    }

    private static function gmt( $data, $godzina ) {
        return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data ) ? get_gmt_from_date( $data . ' ' . $godzina, 'Y-m-d H:i:s' ) : '';
    }

    /** Wiersz w kolumnach listy sklepu + rozwijane pozycje. */
    public static function render_wiersz( array $w, $is_worker ) {
        $id     = 'a' . (int) $w['id'];
        $status = FotoZlecenia_Archiwum::status( $w );
        echo '<tr class="' . esc_attr( self::KLASA[ $status ] ?? '' ) . '" data-fz-archiwum-wiersz="' . (int) $w['id'] . '" data-fz-numer="' . esc_attr( $w['numer'] ) . '">';
        if ( ! $is_worker ) {
            echo '<td></td>'; // Bez zaznaczania: paczki druku i usuwanie są dla zamówień w realizacji.
        }
        echo '<td><button class="pjo-expand-btn" data-order="' . esc_attr( $id ) . '" title="' . esc_attr__( 'Pokaż pozycje zamówienia', 'fotozlecenia' ) . '">+</button></td>';
        echo '<td>' . esc_html( get_date_from_gmt( $w['utworzone'], 'Y-m-d' ) ) . '</td><td>#' . esc_html( $w['numer'] ) . '</td>';
        echo '<td>' . esc_html( $w['klient'] ) . ' <span class="pjo-galeria-badge" data-fz-archiwum-znacznik title="' . esc_attr__( 'Zamówienie ze starego sklepu — tylko w FotoZleceniach', 'fotozlecenia' ) . '">🗄 ' . esc_html__( 'archiwum', 'fotozlecenia' ) . '</span><br><small style="color:#646970">' . esc_html( $w['zrodlo'] ) . '</small></td>';
        if ( ! $is_worker ) {
            echo '<td>' . esc_html( $w['email'] ) . ( '' === $w['telefon'] ? '' : '<br>' . esc_html( $w['telefon'] ) ) . '</td>';
            echo '<td><strong>' . esc_html( number_format_i18n( (int) $w['kwota'] / 100, 2 ) ) . ' zł</strong></td>';
            echo '<td>' . self::status_html( $w, $status ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- składane z esc_*.
            echo '<td>' . esc_html( $w['platnosc'] ) . ( null === $w['oplacone'] || '' === (string) $w['oplacone'] ? '' : '<br><small>' . esc_html( 'wpłata ' . get_date_from_gmt( $w['oplacone'], 'd.m.Y' ) ) . '</small>' ) . '</td>';
        }
        echo '<td>' . ( (int) $w['faktura'] ? '🧾 ' : '' ) . esc_html( wp_trim_words( (string) $w['uwagi'], 12 ) ) . '</td>';
        echo '<td>' . ( '' === $w['druk'] ? '' : '<span class="pjo-batch-badge">🖨 ' . esc_html( $w['druk'] ) . '</span>' ) . '</td></tr>';
        echo '<tr id="pjo-items-' . esc_attr( $id ) . '" class="pjo-line-items-row" style="display:none;"><td colspan="' . ( $is_worker ? 6 : 11 ) . '"><div class="pjo-line-items-content" data-loaded="1">' . self::pozycje_html( $w ) . '</div></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- składane z esc_*.
    }

    /** Status z listą do zmiany; „jak w starym sklepie” cofa własną zmianę — tylko gdy status jest inny niż w sklepie. */
    private static function status_html( array $w, $status ) {
        $html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-fz-archiwum-status-form><input type="hidden" name="action" value="fotozlecenia_archiwum_status"><input type="hidden" name="archiwum" value="' . (int) $w['id'] . '">';
        $html .= wp_nonce_field( 'fotozlecenia_archiwum_status_' . (int) $w['id'], '_wpnonce', true, false );
        $html .= '<select name="status" data-fz-archiwum-status style="max-width:150px">';
        foreach ( FotoZlecenia_Archiwum::STATUSY as $k => $nazwa ) {
            $html .= '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $nazwa ) . '</option>';
        }
        $html     .= FotoZlecenia_Archiwum::zmieniony( $w ) ? '<option value="ze-sklepu">' . esc_html( '↺ jak w starym sklepie (' . ( FotoZlecenia_Archiwum::STATUSY[ $w['status'] ] ?? $w['status'] ) . ')' ) . '</option>' : '';
        $html     .= '</select> <button class="button button-small" data-fz-archiwum-zapisz>' . esc_html__( 'Zapisz', 'fotozlecenia' ) . '</button></form>';
        return $html;
    }

    /**
     * Miniatura zdjęcia pozycji (2.6.1): nazwa pozycji = nazwa pliku w magazynie na NAS-ie (stary sklep dodawał
     * zdjęcia jako produkty o nazwie pliku) — ten sam mechanizm co zamówienia spoza sklepu. Leniwe ładowanie:
     * obrazek pobiera się dopiero po rozwinięciu wiersza; brak pliku w magazynie = „?”.
     */
    private static function miniatura( array $p ) {
        if ( 'line_item' !== ( $p['rodzaj'] ?? '' ) || '' === FotoZlecenia_Miniatury::klucz( (string) $p['nazwa'] ) ) {
            return '';
        }
        $brak = esc_attr( '<span class="pjo-thumb-brak" title="Nie ma tego zdjęcia w magazynie na NAS-ie">?</span>' );
        return '<div class="pjo-thumbs"><img src="' . esc_url( FotoZlecenia_Miniatury::url( $p['nazwa'], 'm' ) ) . '" width="60" height="60" loading="lazy" style="object-fit:cover;" class="pjo-thumb" data-large="' . esc_url( FotoZlecenia_Miniatury::url( $p['nazwa'], 'd' ) ) . '" data-name="' . esc_attr( (string) $p['nazwa'] ) . '" title="' . esc_attr__( 'Kliknij, by powiększyć', 'fotozlecenia' ) . '" data-fz-miniatura-nas onerror="this.outerHTML=this.getAttribute(\'data-brak\')" data-brak="' . $brak . '"></div>';
    }

    /** Pozycje z archiwum: nazwa (zdjęcie), ilość, kwota i opcje (format, dodatkowe odbitki, wersja cyfrowa). */
    private static function pozycje_html( array $w ) {
        $pozycje = json_decode( (string) $w['pozycje'], true );
        if ( ! is_array( $pozycje ) || array() === $pozycje ) {
            return '<em>' . esc_html__( 'Zamówienie bez pozycji.', 'fotozlecenia' ) . '</em>';
        }
        $html = '';
        foreach ( $pozycje as $p ) {
            $opcje = array();
            foreach ( (array) ( $p['opcje'] ?? array() ) as $k => $v ) {
                $opcje[] = $k . ': ' . $v;
            }
            $html .= '<div class="pjo-line-item" data-fz-archiwum-pozycja>' . self::miniatura( $p ) . '<div style="flex:1;"><strong>' . esc_html( (string) $p['nazwa'] ) . '</strong> × ' . (int) $p['sztuki'] . ' — ' . esc_html( number_format_i18n( (int) $p['kwota'] / 100, 2 ) ) . ' zł' . ( array() === $opcje ? '' : '<br><small>' . esc_html( implode( ' · ', $opcje ) ) . '</small>' ) . '</div></div>';
        }
        return $html . ( '' === (string) $w['uwagi'] ? '' : '<p><strong>' . esc_html__( 'Uwagi klienta:', 'fotozlecenia' ) . '</strong> ' . esc_html( (string) $w['uwagi'] ) . '</p>' );
    }
}
