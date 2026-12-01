<?php
/**
 * Zamówienia z galerii FotoWyboru w FotoZleceniach: plan druku (te same foldery i nazwy plików co przy zamówieniach
 * WooCommerce: `{Typ}/{Rozmiar}/{rozmiar}-{ilość}x_{nrZam}_{nazwa}`), propozycje wpłat z wyciągu i zasady potwierdzenia.
 * Dane wyłącznie przez kontrakt FotoWyboru (`FotoWybor\Sprzedaz\Api`, wersja `API_ZLECENIA`) — bez jego tabel.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Galerie {

    const API_MIN   = 2; // 2.4.0: zakres dat (wspólna lista) i miniatury zdjęć.
    const TYP_ODBITKA = 'Wydruk odbitki'; // Ten sam folder co klucz WAPF zamówień WooCommerce — obie drogi w jednej paczce.
    const ROZMIAR     = '/(\d+)\s*[x×]\s*(\d+)/u';
    const W_PAKIECIE  = ' (w pakiecie)'; // Dopisek FotoWyboru przy składnikach pakietu (PACKAGE_SUFFIX).

    /* ---------------------------------------------------------------- czysta logika */

    /**
     * Nazwa pozycji z formatem z cennika (2.10.0, API zleceń 5). W zamówieniu jest nazwa z chwili zakupu — po zmianie
     * cennika bywa samo „Odbitka”, a rozmiar siedzi w formacie: „Odbitka” + „15×23” → „Odbitka 15×23”. Nazwa z rozmiarem
     * zostaje; bez formatu (API 4, dodatek, pozycja usunięta z cennika) — sama nazwa.
     */
    public static function nazwa_pozycji( array $linia ) {
        $nazwa  = trim( (string) $linia['nazwa'] );
        $format = trim( (string) ( $linia['format'] ?? '' ) );
        if ( '' !== $format && self::W_PAKIECIE === substr( $nazwa, -strlen( self::W_PAKIECIE ) ) ) {
            return self::nazwa_pozycji( array( 'nazwa' => substr( $nazwa, 0, -strlen( self::W_PAKIECIE ) ), 'format' => $format ) ) . self::W_PAKIECIE;
        }
        return '' === $format || preg_match( self::ROZMIAR, $nazwa ) ? $nazwa : $nazwa . ' ' . $format;
    }

    /**
     * Nazwa pozycji cennika → [folder typu, rozmiar]: „Odbitka 15×23” → [Wydruk odbitki, 15x23];
     * „Karta Folio BOX — biała ramka” → [Karta Folio BOX, biała ramka]; „Harmonijka” → [Harmonijka, ''].
     */
    public static function format_z_nazwy( $nazwa ) {
        $nazwa = trim( (string) $nazwa );
        if ( preg_match( self::ROZMIAR, $nazwa, $m ) ) {
            return array( self::TYP_ODBITKA, $m[1] . 'x' . $m[2] );
        }
        $czesci = preg_split( '/\s+[—–-]\s+/u', $nazwa, 2 );
        return array( trim( $czesci[0] ), trim( $czesci[1] ?? '' ) );
    }

    /**
     * Plan druku jednego zamówienia: pliki do skopiowania, dodatki do dołożenia, pozycje bez druku.
     *
     * @param array  $zam        zamówienie z `zamowienia_do_zlecen()`
     * @param string $build_root folder paczki na NAS-ie (`{Wydruk}/{NrWydruku}`)
     * @return array{rows: list<array>, dodatki: list<string>, pominiete: list<string>}
     */
    public static function plan( array $zam, $build_root ) {
        $plan  = array( 'rows' => array(), 'dodatki' => array(), 'pominiete' => array() );
        $numer = FotoZlecenia_Folder_Builder::fs_safe( (string) $zam['numer'] );
        foreach ( (array) $zam['linie'] as $linia ) {
            if ( 'cyfrowa' === $linia['rodzaj'] ) {
                $plan['pominiete'][] = sprintf( '%s: %d zdj. (wersję cyfrową wydaje FotoDostęp)', $linia['nazwa'], count( $linia['zdjecia'] ) );
                continue;
            }
            if ( 'pakiet' === $linia['rodzaj'] ) {
                continue; // Sama cena pakietu — jego składniki są osobnymi liniami.
            }
            if ( array() === $linia['zdjecia'] ) {
                $plan['dodatki'][] = $linia['nazwa'] . ' × ' . (int) $linia['sztuki'];
                continue;
            }
            foreach ( $linia['zdjecia'] as $zdjecie ) {
                $plan['rows'][] = self::wiersz( $zam, $linia, $zdjecie, $numer, $build_root );
            }
        }
        return $plan;
    }

    /** Jeden plik do druku (zdjęcie × pozycja cennika). Zdjęcia spoza galerii = wiersz z błędem, nie pominięcie. */
    private static function wiersz( array $zam, array $linia, array $zdjecie, $numer, $build_root ) {
        $pozycja = self::nazwa_pozycji( $linia );
        list( $typ, $rozmiar ) = self::format_z_nazwy( $pozycja );
        $plik  = (string) $zdjecie['plik'];
        $nazwa = basename( $plik );
        $kropka = strrpos( $nazwa, '.' );
        $baza  = false === $kropka ? $nazwa : substr( $nazwa, 0, $kropka );
        $ext   = false === $kropka ? '' : substr( $nazwa, $kropka );
        $folder = FotoZlecenia_Folder_Builder::fs_safe( $typ ) . ( '' === $rozmiar ? '' : '/' . FotoZlecenia_Folder_Builder::fs_safe( $rozmiar ) );
        $przedrostek = '' === $rozmiar ? FotoZlecenia_Folder_Builder::fs_safe( $typ ) : $rozmiar;
        return array(
            'zamowienie'      => (int) $zam['id'],
            'numer'           => (string) $zam['numer'],
            'opis'            => $pozycja . ' — ' . ( '' === $plik ? 'zdjęcie nr ' . (int) $zdjecie['id'] : $nazwa ),
            'blad'            => '' === $plik ? 'Zdjęcia nie ma już w galerii — sprawdź sesję w FotoWyborze.' : '',
            'source_dir'      => rtrim( rtrim( (string) $zam['folder'], '/' ) . '/' . dirname( $plik ), '/.' ),
            'source_file'     => $nazwa,
            'target_dir_full' => rtrim( (string) $build_root, '/' ) . '/' . $folder,
            'target_filename' => sprintf( '%s-%dx_%s_%s', $przedrostek, max( 1, (int) $zdjecie['sztuki'] ), $numer, FotoZlecenia_Folder_Builder::fs_safe( $baza ) ) . $ext,
        );
    }

    /**
     * Propozycje wpłat z wyciągu: numer zamówienia → data wpłaty, tylko dla nieopłaconych. Przelew bez numeru
     * dopasowany po dzieciach z zamówienia i kwocie (ten sam matcher co raport księgowy — wymaga co najmniej dwóch
     * słów po 3+ litery, więc dziecko zapisane jako „Janek M” dopasuje się wyłącznie po numerze z tytułu przelewu;
     * kod QR wpisuje ten numer sam).
     *
     * @param list<array{date: string, text: string}> $transakcje
     * @return array<string, string>
     */
    public static function propozycje( array $transakcje, array $zamowienia ) {
        $czeka = array_values( array_filter( $zamowienia, function ( $z ) { return 'pending' === $z['status']; } ) );
        $mapa  = array();
        $uzyte = array();
        // 1. Numer tylko w kontekście „Zamówienie nr N” / „nr N” / „numer N” (tak tytułuje przelew kod QR). Numery kasy
        //    przy galeriach bywają małe (FC: 11, 24) — goła liczba łapałaby datę, numer rachunku albo kwotę.
        foreach ( $czeka as $z ) {
            $wzor = '/(?:zam[oó]wieni\w*|nr|numer)\.?\s*[:#]?\s*' . preg_quote( (string) $z['numer'], '/' ) . '(?!\d)/iu';
            foreach ( $transakcje as $i => $tx ) {
                if ( ! isset( $uzyte[ $i ] ) && ! empty( $tx['date'] ) && preg_match( $wzor, (string) $tx['text'] ) ) {
                    $mapa[ (string) $z['numer'] ] = (string) $tx['date'];
                    $uzyte[ $i ] = true;
                    break;
                }
            }
        }
        // 2. Bez numeru: dziecko + kwota (matcher raportu). Numery zastąpione znacznikami, których nie ma w żadnym tekście,
        //    żeby jego pierwszy przebieg (goła liczba) nic nie łapał — działa tylko przebieg po kliencie i kwocie.
        $reszta = array_diff_key( $transakcje, $uzyte );
        $znaczniki = array();
        $meta = array();
        foreach ( $czeka as $z ) {
            if ( isset( $mapa[ (string) $z['numer'] ] ) ) {
                continue;
            }
            $znak = 'fz-bez-numeru-' . md5( (string) $z['numer'] );
            $znaczniki[ $znak ] = (string) $z['numer'];
            $meta[ $znak ] = array( 'customer' => (string) $z['klient'], 'amounts' => array( round( (int) $z['kwota'] / 100, 2 ) ) );
        }
        if ( array() !== $znaczniki && array() !== $reszta ) {
            foreach ( FotoZlecenia_Bank_Statement::build_payment_map( $reszta, array_keys( $znaczniki ), $meta ) as $znak => $data ) {
                $mapa[ $znaczniki[ $znak ] ] = $data;
            }
        }
        return $mapa;
    }

    /** Czy wolno potwierdzić wpłatę: aktualny formularz, uprawnienie, zamówienie istnieje i czeka na wpłatę. */
    public static function odmowa_potwierdzenia( $nonce_ok, $can, $zam ) {
        if ( ! $nonce_ok ) {
            return 'Formularz wygasł — odśwież stronę i potwierdź jeszcze raz.';
        }
        if ( ! $can ) {
            return 'Brak uprawnień do potwierdzania wpłat.';
        }
        if ( ! is_array( $zam ) ) {
            return 'Nie ma takiego zamówienia z galerii.';
        }
        return 'pending' === $zam['status'] ? null : 'To zamówienie nie czeka na wpłatę.';
    }

    /**
     * Wiersz raportu księgowego (2.6.0) dla opłaconego zamówienia z galerii; null = nie do raportu (czeka, anulowane,
     * albo zapłacone w kasie WooCommerce — to jest już w raporcie jako zamówienie sklepu). Kasa galerii nie liczy VAT.
     */
    public static function do_raportu( array $z, $data ) {
        if ( 'paid' !== ( $z['status'] ?? '' ) || 'woo' === ( $z['kasa'] ?? '' ) ) {
            return null;
        }
        $kwota = round( (int) $z['kwota'] / 100, 2 );
        return array(
            'date_purchase'  => (string) $data,
            'order_number'   => (string) $z['numer'],
            'status'         => 'Opłacone',
            'customer'       => (string) $z['klient'],
            'revenue_net'    => $kwota,
            'total_gross'    => $kwota,
            'payment_method' => ( 'pak' === $z['kasa'] ? 'Pakiet opłacony z góry' : 'Fluent Cart' ) . ' — galeria ' . $z['sesja'],
        );
    }

    /* ---------------------------------------------------------------- FotoWybór (kontrakt) */

    /** Czy FotoWybór z kontraktem zleceń działa na tej stronie. */
    public static function dostepne() {
        return defined( 'FotoWybor\Sprzedaz\Api\API_ZLECENIA' ) && \FotoWybor\Sprzedaz\Api\API_ZLECENIA >= self::API_MIN
            && function_exists( 'FotoWybor\Sprzedaz\Api\zamowienia_do_zlecen' );
    }

    /** @return list<array>|WP_Error */
    public static function zamowienia( array $args = array() ) {
        if ( defined( 'FotoWybor\Sprzedaz\Api\API_ZLECENIA' ) && ! self::dostepne() ) {
            return new WP_Error( 'fotozlecenia_stary_fotowybor', __( 'Zaktualizuj FotoWybór — zamówienia z galerii na liście wymagają FotoWyboru 0.2.1 lub nowszego.', 'fotozlecenia' ) );
        }
        if ( ! self::dostepne() ) {
            return new WP_Error( 'fotozlecenia_bez_fotowyboru', __( 'Zamówienia z galerii wymagają włączonego FotoWyboru (FotoPanel).', 'fotozlecenia' ) );
        }
        return \FotoWybor\Sprzedaz\Api\zamowienia_do_zlecen( $args );
    }

    /**
     * Usunięcie zamówień z galerii (2.5.0, API zleceń 3) — FotoWybór usuwa najpierw w kasie, potem swoje dane.
     *
     * @param int[] $ids
     * @return array{usuniete: int[], bledy: array<int, string>}|WP_Error
     */
    public static function usun( array $ids ) {
        if ( ! self::dostepne() || \FotoWybor\Sprzedaz\Api\API_ZLECENIA < 3 || ! function_exists( 'FotoWybor\Sprzedaz\Api\usun_z_galerii' ) ) {
            return new WP_Error( 'fotozlecenia_stary_fotowybor', __( 'Usuwanie zamówień z galerii wymaga FotoWyboru 0.2.2 lub nowszego.', 'fotozlecenia' ) );
        }
        return \FotoWybor\Sprzedaz\Api\usun_z_galerii( $ids );
    }

    /**
     * Adres klienta zamówienia z galerii (2.7.0, API zleceń 4) — na niego idzie „Wiadomość do klienta”. '' = nie znamy.
     *
     * @return string|WP_Error
     */
    public static function email( $id ) {
        if ( ! self::dostepne() || \FotoWybor\Sprzedaz\Api\API_ZLECENIA < 4 || ! function_exists( 'FotoWybor\Sprzedaz\Api\email_zamowienia' ) ) {
            return new WP_Error( 'fotozlecenia_stary_fotowybor', __( 'Wiadomości do zamówień z galerii wymagają FotoWyboru 0.2.14 lub nowszego.', 'fotozlecenia' ) );
        }
        return \FotoWybor\Sprzedaz\Api\email_zamowienia( (int) $id );
    }

    /** @return true|WP_Error */
    public static function potwierdz( $id, $kto ) {
        if ( ! self::dostepne() ) {
            return new WP_Error( 'fotozlecenia_bez_fotowyboru', __( 'Zamówienia z galerii wymagają włączonego FotoWyboru (FotoPanel).', 'fotozlecenia' ) );
        }
        return \FotoWybor\Sprzedaz\Api\potwierdz_wplate( (int) $id, (string) $kto );
    }
}
