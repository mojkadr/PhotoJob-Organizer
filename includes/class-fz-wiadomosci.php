<?php
/**
 * Wiadomości do klienta przy zamówieniu (2.7.0) — jak „Notatka dla klienta” w WooCommerce.
 *
 * Zamówienie sklepu: notatka dla klienta WooCommerce (`add_order_note( …, 1 )`) — maila wysyła WooCommerce („Notatka
 * dla klienta”), historia to notatki zamówienia, widać je też w edycji zamówienia i na koncie klienta.
 * Zamówienie z galerii (Fluent Cart, pakiet z góry): mail wysyłają FotoZlecenia na adres z kontraktu FotoWyboru
 * (`email_zamowienia`, API zleceń 4), a historia leży w tabeli `{prefix}fotozlecenia_wiadomosci` — także wiadomość,
 * której poczta nie przyjęła (do ponowienia). Ekran i AJAX: admin/class-fz-wiadomosci-panel.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Wiadomosci {

    const MAX     = 5000; // Znaków treści.
    const CEL     = '/^(woo|galeria):([1-9]\d{0,18})\z/'; // \z, nie $ — „$” przepuszcza końcowy enter.
    const AKAPIT  = 'margin:0 0 12px;font-size:15px;line-height:24px;color:#374151';
    const DROBNY  = 'margin:0;font-size:13px;line-height:20px;color:#4b5563';

    /* ---------------------------------------------------------------- czysta logika */

    /** „woo:123” / „galeria:45” z formularza → [źródło, id]; cokolwiek innego → null. */
    public static function cel( $raw ) {
        return is_string( $raw ) && preg_match( self::CEL, $raw, $m ) ? array( $m[1], (int) $m[2] ) : null;
    }

    /**
     * Treść z formularza jako czysty tekst: entery ujednolicone, bez znaków sterujących (poza enterem i tabulatorem),
     * zły UTF-8 = ''. HTML zostaje dosłownie i jest escapowany dopiero przy wyświetleniu — `sanitize_textarea_field`
     * zamieniał „5 < 6” na „5 &lt; 6”, które po escapowaniu klient widział w mailu jako „&lt;”.
     */
    public static function tekst( $raw ) {
        if ( ! is_string( $raw ) ) {
            return '';
        }
        $t = preg_replace( '/[^\P{Cc}\n\t]/u', '', str_replace( array( "\r\n", "\r" ), "\n", $raw ) );
        return null === $t ? '' : trim( $t );
    }

    /** Powód odmowy wysyłki albo null (treść po przycięciu, adres już sprawdzony przez is_email — '' = brak). */
    public static function odmowa( $tresc, $email ) {
        if ( '' === trim( (string) $tresc ) ) {
            return 'Wpisz treść wiadomości.';
        }
        $dlugosc = mb_strlen( (string) $tresc );
        if ( $dlugosc > self::MAX ) {
            return sprintf( 'Wiadomość jest za długa: %d znaków, najwyżej %d.', $dlugosc, self::MAX );
        }
        return '' === (string) $email ? 'To zamówienie nie ma adresu e-mail klienta — napisz z poczty albo zadzwoń.' : null;
    }

    private static function e( $s ) {
        return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
    }

    /** Treść jako akapity: pusta linia dzieli akapity, pojedynczy enter = nowa linia. */
    private static function akapity( $tresc, $styl ) {
        $html = '';
        foreach ( preg_split( '/\R\s*\R/u', trim( (string) $tresc ) ) as $akapit ) {
            $html .= '<p style="' . $styl . '">' . nl2br( self::e( trim( $akapit ) ), false ) . '</p>';
        }
        return $html;
    }

    /**
     * Mail do zamówienia z galerii w wyglądzie maili sklepu (karta jak w mailach Fluent Carta): nazwa sklepu, numer
     * zamówienia i sesja, treść, „odpowiedz na tego maila”. Treść tylko jako tekst — żadnego HTML-a z formularza.
     *
     * @return array{temat: string, html: string}
     */
    public static function mail_galerii( $sklep, $adres_sklepu, $numer, $sesja, $tresc ) {
        $zapowiedz = mb_substr( preg_replace( '/\s+/u', ' ', trim( (string) $tresc ) ), 0, 120 );
        $host      = (string) preg_replace( '#^https?://|/+$#', '', (string) $adres_sklepu );
        $html  = '<!doctype html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>';
        $html .= '<body style="margin:0;padding:32px 12px;background:#f1f3f6;font-family:Helvetica,Arial,sans-serif">';
        $html .= '<div style="display:none;overflow:hidden;max-height:0;opacity:0">' . self::e( $zapowiedz ) . '</div>';
        $html .= '<table role="presentation" align="center" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;border-collapse:separate"><tr><td style="padding:32px" data-fz-mail-karta>';
        $html .= '<p style="margin:0 0 4px;font-size:22px;line-height:28px;font-weight:700;color:#111827">' . self::e( $sklep ) . '</p>';
        $html .= '<p style="margin:0 0 24px;font-size:13px;line-height:20px;color:#4b5563">Wiadomość do zamówienia #' . self::e( $numer ) . ( '' === (string) $sesja ? '' : ' · ' . self::e( $sesja ) ) . '</p>';
        $html .= '<div data-fz-mail-tresc>' . self::akapity( $tresc, self::AKAPIT ) . '</div>';
        $html .= '<hr style="margin:24px 0;border:none;border-top:1px solid #e5e7eb"><p style="' . self::DROBNY . '">Masz pytanie? Odpowiedz na tego maila.</p>';
        $html .= '</td></tr></table>';
        $html .= '' === $host ? '' : '<p style="margin:20px 0 0;text-align:center;font-size:13px;color:#4b5563"><a href="' . self::e( $adres_sklepu ) . '" style="color:#4b5563">' . self::e( $host ) . '</a></p>';
        $html .= '</body></html>';
        return array( 'temat' => sprintf( 'Wiadomość do zamówienia #%s — %s', $numer, $sklep ), 'html' => $html );
    }

    /**
     * Historia wiadomości (najnowsze u góry) jako HTML panelu. `ok`: true = poczta przyjęła, false = nie wyszło,
     * null = nie wiemy (notatka WooCommerce — mail wysyła WooCommerce).
     *
     * Odpowiedź klienta (`od_klienta`, 2.12.0): osobny kolor i „↩ odpowiedź klienta” przy adresie nadawcy.
     *
     * @param list<array{kiedy: string, kto: string, tresc: string, ok: bool|null, od_klienta?: bool}> $wpisy
     */
    public static function historia_html( array $wpisy ) {
        if ( array() === $wpisy ) {
            return '<p class="fz-wiad-pusto" data-fz-wiad-pusto>Nie było jeszcze wiadomości do klienta.</p>';
        }
        $html = '<ol class="fz-wiad-lista">';
        foreach ( $wpisy as $w ) {
            $klient = ! empty( $w['od_klienta'] );
            $stan   = null === $w['ok'] ? '' : ( $w['ok'] ? ' · <span class="fz-wiad-ok">wysłano</span>' : ' · <span class="fz-wiad-blad">nie wysłano — błąd poczty</span>' );
            $kto    = $klient ? '↩ odpowiedź klienta · ' . self::e( $w['kto'] ) : self::e( $w['kto'] );
            $html  .= '<li' . ( $klient ? ' class="fz-wiad-klient" data-fz-wiad-klient' : '' ) . ' data-fz-wiad-wpis data-fz-wiad-ok="' . ( null === $w['ok'] ? '' : (int) $w['ok'] ) . '"><div class="fz-wiad-meta">' . self::e( $w['kiedy'] ) . ' · ' . $kto . $stan . '</div>';
            $html .= '<div class="fz-wiad-tresc">' . nl2br( self::e( $w['tresc'] ), false ) . '</div></li>';
        }
        return $html . '</ol>';
    }

    /* ---------------------------------------------------------------- baza (zamówienia z galerii) */

    public static function tabela() {
        global $wpdb;
        return $wpdb->prefix . 'fotozlecenia_wiadomosci';
    }

    /**
     * Definicja tabeli dla dbDelta (aktywator; DB_VERSION 2.2.0, 2.4.0: odpowiedzi klientów). `wyslano` w GMT.
     * Odpowiedź klienta (2.12.0): `od_klienta = 1`, `email` = nadawca, `nowa = 1` do pierwszego otwarcia historii,
     * `message_id` z maila (unikalny — ten sam mail nie wejdzie dwa razy; wiadomości do klienta mają NULL).
     */
    public static function sql_tabeli( $charset_collate ) {
        return 'CREATE TABLE ' . self::tabela() . " (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            galeria_id BIGINT(20) UNSIGNED NOT NULL,
            numer VARCHAR(20) NOT NULL DEFAULT '',
            email VARCHAR(200) NOT NULL DEFAULT '',
            tresc TEXT NOT NULL,
            autor BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            wyslano DATETIME NOT NULL,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            od_klienta TINYINT(1) NOT NULL DEFAULT 0,
            nowa TINYINT(1) NOT NULL DEFAULT 0,
            message_id VARCHAR(191) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY idx_galeria (galeria_id),
            UNIQUE KEY uq_message_id (message_id)
        ) {$charset_collate};";
    }

    /**
     * Nieprzeczytane odpowiedzi klientów: zamówienie z galerii → liczba i numer. Jedno zapytanie na stronę listy.
     *
     * @return array<int, array{ile: int, numer: string}>
     */
    public static function nowe_odpowiedzi() {
        global $wpdb;
        static $mapa = null;
        if ( null === $mapa ) {
            $mapa = array();
            foreach ( (array) $wpdb->get_results( 'SELECT galeria_id, MAX(numer) AS numer, COUNT(*) AS ile FROM ' . self::tabela() . ' WHERE od_klienta = 1 AND nowa = 1 GROUP BY galeria_id', ARRAY_A ) as $r ) {
                $mapa[ (int) $r['galeria_id'] ] = array( 'ile' => (int) $r['ile'], 'numer' => (string) $r['numer'] );
            }
        }
        return $mapa;
    }

    /** Historia zamówienia otwarta → jego odpowiedzi klienta przestają być nowe. */
    public static function przeczytane( $galeria_id ) {
        global $wpdb;
        $wpdb->update( self::tabela(), array( 'nowa' => 0 ), array( 'galeria_id' => (int) $galeria_id, 'od_klienta' => 1, 'nowa' => 1 ) );
    }

    /** Usunięte zamówienia z galerii zabierają swoją historię (adresy klientów nie zostają w bazie). @param int[] $ids */
    public static function zapomnij( array $ids ) {
        global $wpdb;
        $ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
        if ( array() !== $ids ) {
            $wpdb->query( 'DELETE FROM ' . self::tabela() . ' WHERE galeria_id IN (' . implode( ',', $ids ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- liczby całkowite.
        }
    }

    /* ---------------------------------------------------------------- WordPress */

    private static function autor( $id ) {
        $u = get_userdata( (int) $id );
        return $u ? (string) $u->display_name : '—';
    }

    /**
     * Historia jednego zamówienia w kształcie `historia_html()`.
     *
     * @return list<array{kiedy: string, kto: string, tresc: string, ok: bool|null}>
     */
    public static function historia( $zrodlo, $id ) {
        if ( 'woo' === $zrodlo ) {
            return array_map( function ( $n ) {
                $kiedy = $n->date_created ? $n->date_created->date_i18n( 'd.m.Y H:i' ) : '';
                // Notatka Woo to HTML (z FotoZleceń: esc_html tekstu, z ekranu Woo: może mieć link) → z powrotem tekst.
                $tekst = html_entity_decode( wp_strip_all_tags( (string) $n->content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                return array( 'kiedy' => $kiedy, 'kto' => 'system' === $n->added_by ? 'WooCommerce' : (string) $n->added_by, 'tresc' => $tekst, 'ok' => null );
            }, wc_get_order_notes( array( 'order_id' => (int) $id, 'type' => 'customer' ) ) );
        }
        global $wpdb;
        // 2.12.0: odpowiedzi klientów w tej samej historii, po czasie (odpowiedź z Gmaila wpada później niż jej data).
        $wiersze = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT tresc, autor, wyslano, ok, od_klienta, email FROM ' . self::tabela() . ' WHERE galeria_id = %d ORDER BY wyslano DESC, id DESC', (int) $id ), ARRAY_A );
        return array_map( function ( $r ) {
            $klient = '1' === (string) $r['od_klienta'];
            return array( 'kiedy' => get_date_from_gmt( $r['wyslano'], 'd.m.Y H:i' ), 'kto' => $klient ? (string) $r['email'] : self::autor( $r['autor'] ), 'tresc' => (string) $r['tresc'], 'ok' => $klient ? null : '1' === (string) $r['ok'], 'od_klienta' => $klient );
        }, $wiersze );
    }

    /** Adres, na który pójdzie wiadomość ('' = brak), albo błąd (np. zamówienia nie ma). @return string|WP_Error */
    public static function adres( $zrodlo, $id ) {
        if ( 'woo' === $zrodlo ) {
            $o = wc_get_order( (int) $id );
            return $o ? ( is_email( $o->get_billing_email() ) ? (string) $o->get_billing_email() : '' ) : new WP_Error( 'fotozlecenia_brak', 'Nie ma takiego zamówienia.' );
        }
        $e = FotoZlecenia_Galerie::email( (int) $id );
        return is_wp_error( $e ) ? $e : ( is_email( $e ) ? $e : '' );
    }

    /** Czy WooCommerce wyśle mail „Notatka dla klienta” (da się go wyłączyć w WooCommerce → Ustawienia → E-maile). */
    private static function mail_notatki_woo() {
        $maile = WC()->mailer()->get_emails();
        return isset( $maile['WC_Email_Customer_Note'] ) && $maile['WC_Email_Customer_Note']->is_enabled();
    }

    /** @return array{ok: bool, komunikat: string}|WP_Error */
    public static function wyslij( $zrodlo, $id, $tresc, $autor ) {
        $email = self::adres( $zrodlo, $id );
        if ( is_wp_error( $email ) ) {
            return $email;
        }
        $odmowa = self::odmowa( $tresc, $email );
        if ( null !== $odmowa ) {
            return new WP_Error( 'fotozlecenia_odmowa', $odmowa );
        }
        return 'woo' === $zrodlo ? self::wyslij_woo( (int) $id, $tresc, $email ) : self::wyslij_galerii( (int) $id, $tresc, $email, (int) $autor );
    }

    private static function wyslij_woo( $id, $tresc, $email ) {
        $wlaczony = self::mail_notatki_woo();
        $blad     = false;
        $lap      = function () use ( &$blad ) {
            $blad = true;
        };
        add_action( 'wp_mail_failed', $lap );
        wc_get_order( $id )->add_order_note( esc_html( $tresc ), 1, true ); // Notatka Woo to HTML — tekst wchodzi escapowany.
        remove_action( 'wp_mail_failed', $lap );
        if ( ! $wlaczony ) {
            return array( 'ok' => false, 'komunikat' => 'Notatka zapisana w zamówieniu, ale WooCommerce ma wyłączony mail „Notatka dla klienta” (WooCommerce → Ustawienia → E-maile) — klient jej nie dostał.' );
        }
        return $blad ? array( 'ok' => false, 'komunikat' => 'Notatka zapisana w zamówieniu, ale mail nie wyszedł (błąd poczty).' ) : array( 'ok' => true, 'komunikat' => 'Wysłano na ' . $email . '.' );
    }

    private static function wyslij_galerii( $id, $tresc, $email, $autor ) {
        global $wpdb;
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'limit' => 1 ) );
        if ( is_wp_error( $lista ) ) {
            return $lista;
        }
        if ( ! isset( $lista[0] ) ) {
            return new WP_Error( 'fotozlecenia_brak', 'Nie ma takiego zamówienia z galerii.' );
        }
        $mail = self::mail_galerii( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), home_url( '/' ), $lista[0]['numer'], $lista[0]['sesja'], $tresc );
        $ok   = wp_mail( $email, $mail['temat'], $mail['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
        $wpdb->insert( self::tabela(), array( 'galeria_id' => $id, 'numer' => (string) $lista[0]['numer'], 'email' => $email, 'tresc' => $tresc, 'autor' => $autor, 'wyslano' => current_time( 'mysql', true ), 'ok' => $ok ? 1 : 0 ) );
        return $ok ? array( 'ok' => true, 'komunikat' => 'Wysłano na ' . $email . '.' ) : array( 'ok' => false, 'komunikat' => 'Mail nie wyszedł (błąd poczty) — wiadomość jest w historii jako niewysłana. Spróbuj za chwilę jeszcze raz.' );
    }
}
