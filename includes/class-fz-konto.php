<?php
/**
 * „Konto klienta” (2.9.0) — czysta logika podglądu zdjęć klienta: co wpisano w wyszukiwarkę, stan linku QNAP ze strony
 * udostępniania, zamówienie starego i nowego sklepu w postaci do panelu (zdjęcia, termin, uwagi). Pokazuje to, co klient
 * widzi w „Moich zdjęciach”, i ostrzega wszędzie tam, gdzie odpowiedź „zdjęcia są na koncie” byłaby nieprawdą.
 * Ekran: admin/class-fz-konto-page.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Konto {

    /** Statusy starego sklepu, które klient widzi w „Moich zdjęciach” (jak `FotoDostep\Archiwum\client_view`). */
    const STATUSY_WIDOCZNE = array( 'wc-completed', 'wc-processing' );
    const STATUS_SLOWNIE   = array( 'wc-completed' => 'zrealizowane', 'wc-processing' => 'w realizacji', 'wc-cancelled' => 'anulowane', 'wc-on-hold' => 'wstrzymane', 'wc-refunded' => 'zwrócone', 'wc-failed' => 'nieudane', 'wc-pending' => 'czeka na płatność' );
    const STATUS_GALERII   = array( 'paid' => 'opłacone', 'pending' => 'czeka na wpłatę', 'cancelled' => 'anulowane' );
    const CYFROWA_UWAGI    = array(
        'none'    => 'Wersja cyfrowa jeszcze nie wydana — rusza po potwierdzeniu wpłaty.',
        'pending' => 'Wersja cyfrowa w przygotowaniu — link pojawi się za kilka minut.',
        'error'   => 'Wydanie wersji cyfrowej z błędem — ponów w FotoWyborze, zanim napiszesz do klienta.',
        'done'    => 'Dostęp do wersji cyfrowej wygasł.',
        'revoked' => 'Wersja cyfrowa cofnięta.',
    );

    /** Wpis z wyszukiwarki. @return array{typ: string, wartosc: string} typ: numer | email | tekst | '' (nic do szukania) */
    public static function zapytanie( $q ) {
        $pusto = array( 'typ' => '', 'wartosc' => '' );
        if ( ! is_string( $q ) || 1 !== preg_match( '//u', $q ) ) {
            return $pusto;
        }
        $q   = trim( (string) preg_replace( '/\s+/u', ' ', $q ) );
        $nr  = ltrim( $q, '#' );
        if ( 1 === preg_match( '/^[1-9]\d{0,9}\z/', $nr ) ) {
            return array( 'typ' => 'numer', 'wartosc' => $nr );
        }
        if ( 1 === preg_match( '/^[^@\s]+@[^@\s]+\.[^@\s]+\z/u', $q ) ) {
            return array( 'typ' => 'email', 'wartosc' => mb_strtolower( $q ) );
        }
        $dl = mb_strlen( $q );
        return $dl >= 3 && $dl <= 100 ? array( 'typ' => 'tekst', 'wartosc' => $q ) : $pusto;
    }

    /** Czy tekst zawiera każde słowo zapytania (bez wielkości liter, kolejność dowolna): „Kowalska Anna” = „Anna Kowalska”. */
    public static function zawiera_slowa( $tekst, $zapytanie ) {
        $slowa = array_filter( explode( ' ', mb_strtolower( (string) $zapytanie ) ), 'strlen' );
        $tekst = mb_strtolower( (string) $tekst );
        foreach ( $slowa as $s ) {
            if ( false === mb_strpos( $tekst, $s ) ) {
                return false;
            }
        }
        return array() !== $slowa;
    }

    /**
     * Strona linku udostępniania QNAP →'dziala' | 'nie-istnieje' | 'nieznany'. Strona zawsze ma kod 200; stan jest
     * w zmiennych skryptu (zmierzone 30.11.2026): żywy link ma niepusty `SSID`, martwy — pusty `SSID` i `ERR_CODE`.
     */
    public static function stan_linku_qnap( $kod_http, $html ) {
        if ( 200 !== (int) $kod_http || ! is_string( $html ) ) {
            return 'nieznany';
        }
        if ( 1 === preg_match( '/\bvar\s+ERR_CODE\s*=\s*"[^"]+"/', $html ) ) {
            return 'nie-istnieje';
        }
        if ( 1 !== preg_match( '/\bvar\s+SSID\s*=\s*"([^"]*)"/', $html, $m ) ) {
            return 'nieznany';
        }
        return '' === $m[1] ? 'nie-istnieje' : 'dziala';
    }

    /**
     * Zamówienie starego sklepu (wiersz archiwum FotoDostępu, `items` jako tablica) → widok panelu.
     *
     * @param bool $konto_z_emailem czy na stronie jest konto z adresem tego zamówienia (ważne przy zakupie bez logowania)
     */
    public static function stary_sklep( array $row, $now, $konto_z_emailem ) {
        $galeria = (string) ( $row['gallery_url'] ?? '' );
        $z       = self::pozycje_archiwum( (array) ( $row['items'] ?? array() ), '' !== $galeria );
        $status  = (string) ( $row['order_status'] ?? '' );
        $widac   = in_array( $status, self::STATUSY_WIDOCZNE, true );
        $konto   = (int) ( $row['user_id'] ?? 0 ) > 0;
        $ma_cos  = array() !== $z['galeria'] || array() !== $z['pojedyncze'];
        $do      = (int) ( $row['expires_at'] ?? 0 );
        $uwagi   = array();
        if ( ! $widac ) {
            $uwagi[] = 'Zamówienie ' . ( self::STATUS_SLOWNIE[ $status ] ?? $status ) . ' — klient go nie widzi.';
        } elseif ( ! $konto ) {
            $uwagi[] = $konto_z_emailem ? 'Kupione bez logowania — na koncie z tym e-mailem tego NIE widać; dostęp tylko z linku w mailu.' : 'Kupione bez konta — w „Moich zdjęciach” tego nie ma; dostęp tylko z linku w mailu.';
        }
        if ( array() !== $z['bez_pliku'] ) {
            $uwagi[] = count( $z['bez_pliku'] ) . ' zdj. bez pliku (były na Dysku Google) — klient ich nie dostanie, dopóki nie trafią na QNAP.';
        }
        if ( $ma_cos && $do <= $now ) {
            $uwagi[] = 'Dostęp wygasł ' . gmdate( 'd.m.Y', $do ) . '.';
        }
        return array(
            'zrodlo'     => 'stary',
            'numer'      => '#' . (int) ( $row['old_order_id'] ?? 0 ),
            'data'       => substr( (string) ( $row['order_date'] ?? '' ), 0, 10 ),
            'status'     => self::STATUS_SLOWNIE[ $status ] ?? $status,
            'widoczne'   => $widac && $konto && $ma_cos,
            'aktywny'    => $ma_cos && $do > $now,
            'do'         => $do > 0 ? gmdate( 'd.m.Y', $do ) : '',
            'galeria'    => array() === $z['galeria'] ? null : array( 'url' => $galeria, 'kod' => (string) ( $row['gallery_code'] ?? '' ), 'zdjecia' => $z['galeria'] ),
            'pojedyncze' => $z['pojedyncze'],
            'bez_pliku'  => $z['bez_pliku'],
            'odbitki'    => $z['odbitki'],
            'uwagi'      => $uwagi,
        );
    }

    /** Pozycje jak w `client_view`: link ręczny → pojedynczy, link + galeria → w galerii; cyfrowa bez linku → bez pliku. */
    private static function pozycje_archiwum( array $items, $jest_galeria ) {
        $z = array( 'galeria' => array(), 'pojedyncze' => array(), 'bez_pliku' => array(), 'odbitki' => 0 );
        foreach ( $items as $i ) {
            $nazwa = (string) ( $i['name'] ?? '' );
            if ( '' !== (string) ( $i['manual_link'] ?? '' ) ) {
                $z['pojedyncze'][] = array( 'nazwa' => $nazwa, 'url' => (string) $i['manual_link'] );
            } elseif ( $jest_galeria && '' !== (string) ( $i['url'] ?? '' ) ) {
                $z['galeria'][] = $nazwa;
            } elseif ( ! empty( $i['electronic'] ) ) {
                $z['bez_pliku'][] = $nazwa;
            } else {
                ++$z['odbitki'];
            }
        }
        return $z;
    }

    /**
     * Zamówienie nowego sklepu (z galerii): zamówienie z FotoWyboru (`zamowienia_do_zlecen`: numer, status, utworzone,
     * linie ze zdjęciami) + stan wydania wersji cyfrowej (`FotoPanel\Orders\delivery_view`: key, label, link, expires).
     * Zamówienie złożone bez logowania kasa nie przypina do konta — klient nie widzi go w „Moich zdjęciach”.
     *
     * @param bool $na_koncie       zamówienie jest w „Moich zdjęciach” konta
     * @param bool $konto_z_emailem na stronie jest konto z adresem tego zamówienia
     */
    public static function nowy_sklep( array $zam, array $wydanie, $na_koncie, $konto_z_emailem ) {
        $linie   = array();
        $cyfrowa = false;
        foreach ( (array) ( $zam['linie'] ?? array() ) as $l ) {
            $cyfrowa = $cyfrowa || 'cyfrowa' === ( $l['rodzaj'] ?? '' );
            $linie[] = array( 'nazwa' => (string) ( $l['nazwa'] ?? '' ), 'rodzaj' => (string) ( $l['rodzaj'] ?? '' ), 'zdjecia' => array_map( static fn ( $f ) => '' === (string) ( $f['plik'] ?? '' ) ? '(zdjęcie usunięte z galerii)' : basename( (string) $f['plik'] ), (array) ( $l['zdjecia'] ?? array() ) ) );
        }
        $klucz  = (string) ( $wydanie['key'] ?? 'none' );
        $status = (string) ( $zam['status'] ?? '' );
        $uwagi  = array();
        if ( ! $na_koncie ) {
            $uwagi[] = $konto_z_emailem ? 'Złożone bez logowania — na koncie z tym e-mailem tego NIE widać; wersja cyfrowa tylko z linku w mailu.' : 'Kupione bez konta — w „Moich zdjęciach” tego nie ma; wersja cyfrowa tylko z linku w mailu.';
        }
        if ( 'cancelled' === $status ) {
            $uwagi[] = 'Zamówienie anulowane.';
        } elseif ( $cyfrowa && 'active' !== $klucz ) {
            $uwagi[] = self::CYFROWA_UWAGI[ $klucz ] ?? 'Wersja cyfrowa: ' . (string) ( $wydanie['label'] ?? $klucz ) . '.';
        }
        return array(
            'zrodlo'   => 'nowy',
            'numer'    => '#' . (string) ( $zam['numer'] ?? '' ),
            'data'     => substr( (string) ( $zam['utworzone'] ?? '' ), 0, 10 ),
            'status'   => self::STATUS_GALERII[ $status ] ?? $status,
            'widoczne' => (bool) $na_koncie,
            'aktywny'  => 'active' === $klucz,
            'do'       => (string) ( $wydanie['expires'] ?? '' ),
            'cyfrowa'  => $cyfrowa ? array( 'stan' => (string) ( $wydanie['label'] ?? '' ), 'url' => (string) ( $wydanie['link'] ?? '' ) ) : null,
            'linie'    => $linie,
            'uwagi'    => $uwagi,
        );
    }

    /**
     * Zdjęcia, które klient może TERAZ pobrać ze swojego konta — liczba do odpowiedzi „masz na koncie N zdjęć”.
     * Liczy tylko zamówienia widoczne w „Moich zdjęciach” z aktywnym dostępem; martwy link galerii (`$martwe`) się nie liczy.
     *
     * @param list<array> $widoki  z `stary_sklep` / `nowy_sklep`
     * @param list<string> $martwe adresy linków, które QNAP zgłasza jako nieistniejące
     */
    public static function do_pobrania( array $widoki, array $martwe = array() ) {
        $n = 0;
        foreach ( $widoki as $w ) {
            if ( empty( $w['widoczne'] ) || empty( $w['aktywny'] ) ) {
                continue;
            }
            if ( 'stary' === $w['zrodlo'] ) {
                $n += null === $w['galeria'] || in_array( $w['galeria']['url'], $martwe, true ) ? 0 : count( $w['galeria']['zdjecia'] );
                $n += count( $w['pojedyncze'] );
                continue;
            }
            foreach ( $w['linie'] as $l ) {
                $n += 'cyfrowa' === $l['rodzaj'] && ! in_array( (string) ( $w['cyfrowa']['url'] ?? '' ), $martwe, true ) ? count( $l['zdjecia'] ) : 0;
            }
        }
        return $n;
    }
}
