<?php
/**
 * Stare zamówienia (2.6.0): zamówienia starego sklepu (paczka eksportu `sesje-eksport`, `zamowienia.json`) w osobnej
 * tabeli FotoZleceń — bez tworzenia zamówień WooCommerce ani Fluent Carta, więc bez maili do klientów i bez automatów
 * wydania. Ta klasa to czysta logika (testy bez WordPressa): kwoty, wiersz z rekordu paczki, plan wgrania.
 * SQL — class-fz-archiwum-baza.php, paczki na serwerze — class-fz-archiwum-paczki.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Archiwum {

    /** Statusy starego sklepu (WooCommerce) z nazwami jak w raporcie księgowym. */
    const STATUSY = array(
        'wc-pending'    => 'Oczekujące',
        'wc-on-hold'    => 'Wstrzymane',
        'wc-processing' => 'W trakcie realizacji',
        'wc-completed'  => 'Zrealizowane',
        'wc-cancelled'  => 'Anulowane',
        'wc-refunded'   => 'Zwrócone',
        'wc-failed'     => 'Niepowodzenie',
    );

    /** Statusy liczone jako przychód — te same co zamówienia sklepu w raporcie księgowym. */
    const OPLACONE = array( 'wc-processing', 'wc-completed' );

    /** Płatność jak w raporcie księgowym: znane kody po polsku, inaczej tytuł ze sklepu, a bez niego sam kod. */
    const PLATNOSCI = array( 'bacs' => 'przelew', 'cod' => 'gotówka przy odbiorze', 'cheque' => 'czek', 'paypal' => 'PayPal', 'stripe' => 'karta kredytowa' );

    const DATA_WZOR = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';

    /**
     * Rekord paczki (`zamowienia.json`) → wiersz archiwum; null, gdy brak numeru albo czytelnej daty (taki rekord
     * pomijamy i liczymy jako błędny, zamiast zapisać byle jak). `skrot` = suma wszystkich pól — po nim ponowne
     * wgranie poznaje, czy zamówienie zmieniło się w starym sklepie.
     *
     * @param array<string, mixed> $z
     * @return array<string, mixed>|null
     */
    public static function wiersz( array $z, $zrodlo ) {
        $o     = (array) ( $z['order'] ?? array() );
        $data  = (string) ( $o['date_created_gmt'] ?? '' );
        $numer = (int) ( $z['id'] ?? 0 );
        if ( $numer <= 0 || 1 !== preg_match( self::DATA_WZOR, $data ) ) {
            return null;
        }
        $adres   = self::adres( (array) ( $z['addresses'] ?? array() ) );
        $email   = trim( (string) ( $o['billing_email'] ?? '' ) );
        $email   = '' === $email ? trim( (string) ( $adres['email'] ?? '' ) ) : $email;
        $klient  = trim( ( $adres['first_name'] ?? '' ) . ' ' . ( $adres['last_name'] ?? '' ) );
        $pjo     = (array) ( ( (array) ( $z['pjo'] ?? array() ) )[0] ?? array() );
        $oplata  = (string) ( ( (array) ( $z['operational'] ?? array() ) )['date_paid_gmt'] ?? '' );
        $wiersz  = array(
            'zrodlo'    => (string) $zrodlo,
            'numer'     => $numer,
            'utworzone' => $data,
            'oplacone'  => 1 === preg_match( self::DATA_WZOR, $oplata ) ? $oplata : null,
            'status'    => (string) ( $o['status'] ?? '' ),
            'kwota'     => self::grosze( $o['total_amount'] ?? '' ),
            'podatek'   => self::grosze( $o['tax_amount'] ?? '' ),
            'waluta'    => (string) ( $o['currency'] ?? 'PLN' ),
            'platnosc'  => self::platnosc( (string) ( $o['payment_method'] ?? '' ), (string) ( $o['payment_method_title'] ?? '' ) ),
            'klient'    => '' === $klient ? $email : $klient,
            'email'     => $email,
            'telefon'   => trim( (string) ( $adres['phone'] ?? '' ) ),
            'uwagi'     => (string) ( $o['customer_note'] ?? '' ),
            'pozycje'   => self::json( self::pozycje( (array) ( $z['items'] ?? array() ) ) ),
            'druk'      => (string) ( $pjo['print_batch'] ?? '' ),
            'faktura'   => empty( $pjo['wants_invoice'] ) ? 0 : 1,
        );
        $wiersz['skrot'] = sha1( self::json( $wiersz ) );
        return $wiersz;
    }

    /**
     * Plan wgrania paczki: nowe (numeru nie ma w archiwum), zmienione (inny skrót — zamówienie zmieniło się w starym
     * sklepie, np. wpłata), bez zmian, błędne rekordy; liczby po miesiącach do podglądu przed „Wgraj”.
     *
     * @param list<array>        $rekordy rekordy `zamowienia.json`
     * @param array<int, string> $znane   numer → skrót wiersza w archiwum (to samo źródło)
     * @return array{nowe: list<array>, zmienione: list<array>, bez_zmian: int, bledne: int, miesiace: array<string, int>}
     */
    public static function plan( array $rekordy, $zrodlo, array $znane ) {
        $plan = array( 'nowe' => array(), 'zmienione' => array(), 'bez_zmian' => 0, 'bledne' => 0, 'miesiace' => array() );
        foreach ( $rekordy as $r ) {
            $w = is_array( $r ) ? self::wiersz( $r, $zrodlo ) : null;
            if ( null === $w ) {
                ++$plan['bledne'];
                continue;
            }
            $m                      = substr( $w['utworzone'], 0, 7 );
            $plan['miesiace'][ $m ] = ( $plan['miesiace'][ $m ] ?? 0 ) + 1;
            if ( ! isset( $znane[ $w['numer'] ] ) ) {
                $plan['nowe'][] = $w;
            } elseif ( $znane[ $w['numer'] ] !== $w['skrot'] ) {
                $plan['zmienione'][] = $w;
            } else {
                ++$plan['bez_zmian'];
            }
        }
        ksort( $plan['miesiace'] );
        return $plan;
    }

    /** Status obowiązujący: zmieniony w FotoZleceniach wygrywa ze statusem ze starego sklepu (ponowne wgranie go nie rusza). */
    public static function status( array $w ) {
        $lokalny = (string) ( $w['status_lokalny'] ?? '' );
        return '' === $lokalny ? (string) ( $w['status'] ?? '' ) : $lokalny;
    }

    /** Status z formularza panelu — tylko z listy; inaczej null. */
    public static function status_z_formularza( $status ) {
        return isset( self::STATUSY[ (string) $status ] ) ? (string) $status : null;
    }

    /** Czy status zmieniono w panelu na INNY niż w starym sklepie (2.13.0 — tylko wtedy jest do czego wracać). */
    public static function zmieniony( array $w ) {
        $lokalny = (string) ( $w['status_lokalny'] ?? '' );
        return '' !== $lokalny && (string) ( $w['status'] ?? '' ) !== $lokalny;
    }

    /** Status do zapisu z formularza: taki sam jak w starym sklepie (albo spoza listy) = bez własnej zmiany (null). */
    public static function status_do_zapisu( $wybrany, array $w ) {
        $status = self::status_z_formularza( $wybrany );
        return null === $status || (string) ( $w['status'] ?? '' ) === $status ? null : $status;
    }

    /** Czy zamówienie liczy się do przychodu (status obowiązujący zrealizowane albo w realizacji). */
    public static function oplacone( array $w ) {
        return in_array( self::status( $w ), self::OPLACONE, true );
    }

    /** Czy wiersz archiwum przechodzi filtry listy „Zamówienia”: status (obowiązujący), FV, szukaj (numer, klient, e-mail). */
    public static function pasuje( array $w, array $f ) {
        $status = (string) ( $f['status'] ?? '' );
        if ( '' !== $status && self::status( $w ) !== $status ) {
            return false;
        }
        $fv = (string) ( $f['wants_invoice'] ?? '' );
        if ( '' !== $fv && (int) $fv !== (int) ( $w['faktura'] ?? 0 ) ) {
            return false;
        }
        $szukaj = mb_strtolower( ltrim( trim( (string) ( $f['search'] ?? '' ) ), '#' ) );
        return '' === $szukaj || false !== mb_strpos( mb_strtolower( $w['numer'] . ' ' . $w['klient'] . ' ' . $w['email'] ), $szukaj );
    }

    /**
     * Wiersz raportu księgowego (kształt jak zamówienie sklepu w `FotoZlecenia_Accounting_Table_Generator`).
     * `$data` = dzień zakupu w czasie strony (przeliczony przez wołającego z GMT).
     */
    public static function do_raportu( array $w, $data ) {
        $kwota   = (int) $w['kwota'];
        $podatek = (int) $w['podatek'];
        return array(
            'date_purchase'  => (string) $data,
            'order_number'   => (string) $w['numer'],
            'status'         => self::STATUSY[ self::status( $w ) ] ?? self::status( $w ),
            'customer'       => (string) $w['klient'],
            'revenue_net'    => round( ( $kwota - $podatek ) / 100, 2 ),
            'total_gross'    => round( $kwota / 100, 2 ),
            'payment_method' => $w['platnosc'] . ' — archiwum ' . $w['zrodlo'],
        );
    }

    /** Wartość opcji WAPF bez HTML-a ceny: „15x23cm (<span…><bdi>25,00&nbsp;…zł…</bdi></span>)” → „15x23cm (25,00 zł)”. */
    private static function tekst( $html ) {
        $tekst = html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $tekst ) );
    }

    /** JSON do bazy: polskie znaki wprost, zły UTF-8 podmieniony (zamiast całego pola = false). */
    public static function json( $dane ) {
        return (string) json_encode( $dane, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
    }

    /** Adres rozliczeniowy zamówienia (pusta tablica, gdy go nie ma). */
    private static function adres( array $adresy ) {
        foreach ( $adresy as $a ) {
            if ( 'billing' === ( $a['address_type'] ?? '' ) ) {
                return (array) $a;
            }
        }
        return array();
    }

    private static function platnosc( $kod, $tytul ) {
        return self::PLATNOSCI[ $kod ] ?? ( '' !== trim( $tytul ) ? trim( $tytul ) : $kod );
    }

    /**
     * Pozycje do podglądu: zdjęcia (z ilością, kwotą i widocznymi opcjami), wysyłka, opłaty. Kupony i podatki pomijamy.
     * Opcje to tylko pola bez „_” na początku — ukryte pola (hasło dostępu do zdjęć, WAPF) nie trafiają do archiwum.
     *
     * @return list<array{rodzaj: string, nazwa: string, sztuki: int, kwota: int, opcje: array<string, string>}>
     */
    private static function pozycje( array $items ) {
        $out = array();
        foreach ( $items as $it ) {
            $typ = (string) ( $it['type'] ?? '' );
            if ( ! in_array( $typ, array( 'line_item', 'shipping', 'fee' ), true ) ) {
                continue;
            }
            $meta  = array();
            $opcje = array();
            foreach ( (array) ( $it['meta'] ?? array() ) as $para ) {
                $k          = (string) ( $para[0] ?? '' );
                $meta[ $k ] = is_scalar( $para[1] ?? null ) ? (string) $para[1] : '';
                if ( 'line_item' === $typ && '' !== $k && '_' !== $k[0] && '' !== $meta[ $k ] ) {
                    $opcje[ $k ] = self::tekst( $meta[ $k ] );
                }
            }
            $out[] = array(
                'rodzaj' => $typ,
                'nazwa'  => (string) ( $it['name'] ?? '' ),
                'sztuki' => 'line_item' === $typ ? max( 1, (int) ( $meta['_qty'] ?? 1 ) ) : 1,
                'kwota'  => 'shipping' === $typ ? self::grosze( $meta['cost'] ?? '' ) + self::grosze( $meta['total_tax'] ?? '' ) : self::grosze( $meta['_line_total'] ?? '' ) + self::grosze( $meta['_line_tax'] ?? '' ),
                'opcje'  => $opcje,
            );
        }
        return $out;
    }

    /**
     * Kwota z bazy WooCommerce (decimal jako tekst, np. „85.00000000”) → grosze, bez float; trzecie miejsce zaokrągla.
     * Nieczytelna albo ujemna → 0.
     *
     * @param mixed $kwota
     */
    public static function grosze( $kwota ) {
        if ( 1 !== preg_match( '/^(\d{1,9})(?:\.(\d+))?$/', trim( (string) $kwota ), $m ) ) {
            return 0;
        }
        $ulamek = str_pad( substr( ( $m[2] ?? '' ) . '000', 0, 3 ), 3, '0' );
        return (int) $m[1] * 100 + (int) substr( $ulamek, 0, 2 ) + ( (int) $ulamek[2] >= 5 ? 1 : 0 );
    }
}
