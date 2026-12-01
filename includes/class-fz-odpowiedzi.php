<?php
/**
 * Odpowiedzi klientów w panelu (2.12.0). Maile sklepu wychodzą z biuro@mojkadr.eu z Reply-To na Gmail sklepu
 * (mu-plugin mk-reply-to.php), więc „Odpowiedz” klienta ląduje w skrzynce Gmaila. Co 10 minut (WP-Cron) albo
 * przyciskiem w ustawieniach FotoZlecenia czytają nowe maile ze skrzynki odbiorczej (IMAP, tylko odczyt — w Gmailu
 * nic się nie zmienia), a odpowiedź na „Wiadomość do zamówienia #NR” od adresu, na który ta wiadomość poszła,
 * zapisują w historii wiadomości zamówienia z galerii (`od_klienta = 1`, `nowa = 1` do pierwszego otwarcia).
 * Inne maile pomija. Hasło aplikacji Google szyfrowane jak hasło NAS-a (ustawienia → „Odpowiedzi klientów”).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Odpowiedzi {

    const HOST      = 'imap.gmail.com';
    const PORT      = 993;
    const SKRZYNKA  = 'INBOX';
    const PARTIA    = 200;    // Maili na jedno sprawdzenie (nagłówki); reszta w następnym.
    const CIALO     = 262144; // Bajtów treści maila — dalej są już tylko załączniki.
    const TRESC_MAX = 10000;  // Znaków odpowiedzi w historii.
    const OPCJA     = 'fotozlecenia_odpowiedzi';      // login, haslo (zaszyfrowane).
    const STAN      = 'fotozlecenia_odpowiedzi_stan'; // waznosc, ostatni, sprawdzono, blad, dodane.
    const HAK       = 'fotozlecenia_odpowiedzi';
    const CO_ILE    = 'fotozlecenia_10min';
    const BEZ_TEKSTU = '(Wiadomość bez tekstu — zobacz ją w Gmailu.)';

    /* ---------------------------------------------------------------- czysta logika */

    /**
     * Mail → zamówienie: „#NR” w temacie i nadawca = adres, na który poszła wiadomość z tym numerem.
     *
     * @param array<string, array{galeria_id: int, numer: string}> $wyslane klucz „email|numer”
     * @return array{galeria_id: int, numer: string}|null
     */
    public static function dopasuj( $temat, $nadawca, array $wyslane ) {
        $email = strtolower( trim( (string) $nadawca ) );
        if ( '' === $email || ! preg_match_all( '/#([A-Za-z0-9-]{1,20})(?![A-Za-z0-9-])/', (string) $temat, $m ) ) {
            return null;
        }
        foreach ( $m[1] as $numer ) {
            if ( isset( $wyslane[ $email . '|' . $numer ] ) ) {
                return $wyslane[ $email . '|' . $numer ];
            }
        }
        return null;
    }

    /** Co wyszukać: ta sama numeracja skrzynki → maile po ostatnim; inaczej od dnia przed pierwszą wiadomością. */
    public static function kryteria( array $stan, $waznosc, $od_dnia ) {
        if ( (int) ( $stan['waznosc'] ?? 0 ) === (int) $waznosc && (int) ( $stan['ostatni'] ?? 0 ) > 0 ) {
            return 'UID ' . ( (int) $stan['ostatni'] + 1 ) . ':*';
        }
        $dzien = strtotime( (string) $od_dnia . ' 00:00:00 UTC' );
        return 'SINCE ' . gmdate( 'j-M-Y', ( false === $dzien ? time() : $dzien ) - 86400 );
    }

    /** UID-y nowsze od ostatniego (serwer na „N:*” oddaje też ostatni stary), najstarsze najpierw, najwyżej PARTIA. */
    public static function do_przetworzenia( array $uidy, $ostatni ) {
        $nowe = array_values( array_filter( array_map( 'intval', $uidy ), static fn ( int $u ): bool => $u > (int) $ostatni ) );
        sort( $nowe );
        return array_slice( $nowe, 0, self::PARTIA );
    }

    /** INTERNALDATE („30-Nov-2026 19:20:11 +0100”) → GMT „Y-m-d H:i:s”; nieczytelna = ''. */
    public static function data_gmt( $internaldate ) {
        $t = '' === trim( (string) $internaldate ) ? false : strtotime( (string) $internaldate );
        return false === $t ? '' : gmdate( 'Y-m-d H:i:s', $t );
    }

    /** @return array{nadawca: string, temat: string, message_id: string, kiedy: string} */
    public static function naglowki( array $fetch ) {
        list( $h ) = FotoZlecenia_Mime::rozdziel( (string) ( $fetch['literaly'][0] ?? '' ) );
        preg_match( '/INTERNALDATE "([^"]+)"/i', (string) ( $fetch['tekst'] ?? '' ), $m );
        return array(
            'nadawca'    => FotoZlecenia_Mime::adres( $h['from'] ?? '' ),
            'temat'      => FotoZlecenia_Mime::naglowek( $h['subject'] ?? '' ),
            'message_id' => substr( trim( (string) ( $h['message-id'] ?? '' ) ), 0, 191 ),
            'kiedy'      => self::data_gmt( $m[1] ?? '' ),
        );
    }

    /** Treść do historii: tekst bez cytatu i znaków sterujących, przycięty; bez tekstu = podpowiedź. */
    public static function tresc( $surowy ) {
        $t = FotoZlecenia_Wiadomosci::tekst( FotoZlecenia_Mime::bez_cytatu( FotoZlecenia_Mime::tekst( $surowy ) ) );
        if ( '' === $t ) {
            return self::BEZ_TEKSTU;
        }
        return mb_strlen( $t ) > self::TRESC_MAX ? mb_substr( $t, 0, self::TRESC_MAX ) . '…' : $t;
    }

    /* ---------------------------------------------------------------- ustawienia i stan */

    /** @return array{login: string, haslo: string} hasło odszyfrowane */
    public static function ustawienia() {
        $o = get_option( self::OPCJA, array() );
        $o = is_array( $o ) ? $o : array();
        $h = (string) ( $o['haslo'] ?? '' );
        self::szyfr();
        return array( 'login' => (string) ( $o['login'] ?? '' ), 'haslo' => '' === $h ? '' : FotoZlecenia_Settings::decrypt_password( $h ) );
    }

    /** Szyfrowanie jak hasło NAS-a; klasa ustawień ładuje się tylko w kokpicie, a odczyt idzie też z WP-Cron. */
    private static function szyfr() {
        if ( ! class_exists( 'FotoZlecenia_Settings' ) ) {
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-pjo-settings.php';
        }
    }

    public static function gotowe( array $u ) {
        return '' !== $u['login'] && '' !== $u['haslo'];
    }

    /** Nowe hasło '' = zostaje stare; inne konto = odczyt od nowa (numeracja UID innej skrzynki). */
    public static function zapisz_ustawienia( $login, $haslo, $usun_haslo ) {
        $o      = get_option( self::OPCJA, array() );
        $o      = is_array( $o ) ? $o : array();
        $zmiana = (string) ( $o['login'] ?? '' ) !== (string) $login;
        $o['login'] = (string) $login;
        self::szyfr();
        if ( $usun_haslo ) {
            $o['haslo'] = '';
        } elseif ( '' !== (string) $haslo ) {
            $o['haslo'] = FotoZlecenia_Settings::encrypt_password( (string) $haslo );
        }
        update_option( self::OPCJA, $o, false );
        if ( $zmiana ) {
            delete_option( self::STAN );
        }
        self::zaplanuj();
    }

    public static function stan() {
        $s = get_option( self::STAN, array() );
        return is_array( $s ) ? $s : array();
    }

    private static function zapisz_stan( array $zmiany ) {
        update_option( self::STAN, array_merge( self::stan(), $zmiany ), false );
    }

    /* ---------------------------------------------------------------- WP-Cron */

    public static function boot() {
        add_filter( 'cron_schedules', array( __CLASS__, 'harmonogram' ) );
        add_action( self::HAK, array( __CLASS__, 'cron' ) );
        add_action( 'admin_init', array( __CLASS__, 'zaplanuj' ) ); // Także po ponownej aktywacji (deaktywacja czyści).
    }

    public static function harmonogram( $s ) {
        $s[ self::CO_ILE ] = array( 'interval' => 600, 'display' => 'Co 10 minut (FotoZlecenia)' );
        return $s;
    }

    public static function zaplanuj() {
        $gotowe = self::gotowe( self::ustawienia() );
        $nast   = wp_next_scheduled( self::HAK );
        if ( $gotowe && false === $nast ) {
            wp_schedule_event( time() + 60, self::CO_ILE, self::HAK );
        } elseif ( ! $gotowe && false !== $nast ) {
            wp_clear_scheduled_hook( self::HAK );
        }
    }

    public static function cron() {
        self::sprawdz();
    }

    /* ---------------------------------------------------------------- odczyt skrzynki */

    /**
     * Jedno sprawdzenie skrzynki (cron albo przycisk); naraz najwyżej jedno (blokada MySQL). `$imap` podaje tylko test
     * na stagingu (serwer z zapisanymi odpowiedziami Gmaila) — normalnie połączenie z Gmailem.
     *
     * @return array{ok: bool, komunikat: string}
     */
    public static function sprawdz( ?FotoZlecenia_Imap $imap = null ) {
        global $wpdb;
        $u = self::ustawienia();
        if ( ! self::gotowe( $u ) ) {
            return array( 'ok' => false, 'komunikat' => 'Wpisz konto Gmail i hasło aplikacji.' );
        }
        if ( '1' !== (string) $wpdb->get_var( "SELECT GET_LOCK('fotozlecenia_odpowiedzi', 0)" ) ) {
            return array( 'ok' => false, 'komunikat' => 'Poczta jest właśnie sprawdzana — spróbuj za chwilę.' );
        }
        try {
            $dodane = self::przebieg( $u, $imap ?? FotoZlecenia_Imap::polacz( self::HOST, self::PORT ) );
            self::zapisz_stan( array( 'sprawdzono' => current_time( 'mysql', true ), 'blad' => '', 'dodane' => $dodane ) );
            return array( 'ok' => true, 'komunikat' => sprintf( 'Poczta sprawdzona. Nowe odpowiedzi klientów: %d.', $dodane ) );
        } catch ( FotoZlecenia_Imap_Blad $e ) {
            self::zapisz_stan( array( 'sprawdzono' => current_time( 'mysql', true ), 'blad' => $e->getMessage() ) );
            return array( 'ok' => false, 'komunikat' => $e->getMessage() );
        } finally {
            $wpdb->query( "SELECT RELEASE_LOCK('fotozlecenia_odpowiedzi')" );
        }
    }

    private static function przebieg( array $u, FotoZlecenia_Imap $imap ) {
        try {
            $imap->zaloguj( $u['login'], $u['haslo'] );
            $waznosc = $imap->otworz( self::SKRZYNKA );
            $stan    = self::stan();
            $ostatni = (int) ( $stan['waznosc'] ?? 0 ) === $waznosc ? (int) ( $stan['ostatni'] ?? 0 ) : 0;
            $uidy    = self::do_przetworzenia( $imap->szukaj( self::kryteria( $stan, $waznosc, self::od_dnia() ) ), $ostatni );
            $dodane  = self::przetworz( $imap, $uidy, $waznosc );
            if ( array() !== $uidy ) {
                self::zapisz_stan( array( 'waznosc' => $waznosc, 'ostatni' => max( $uidy ) ) );
            }
            return $dodane;
        } finally {
            $imap->zamknij();
        }
    }

    /** Dzień pierwszej wiadomości do klienta (GMT, „Y-m-d”) — starszych maili nie ma po co czytać. */
    private static function od_dnia() {
        global $wpdb;
        $min = (string) $wpdb->get_var( 'SELECT MIN(wyslano) FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE od_klienta = 0' );
        return '' === $min ? gmdate( 'Y-m-d' ) : substr( $min, 0, 10 );
    }

    /** Nagłówki nowych maili → dopasowane do zamówień → treść tylko dopasowanych → zapis. @return int zapisanych */
    private static function przetworz( FotoZlecenia_Imap $imap, array $uidy, $waznosc ) {
        if ( array() === $uidy ) {
            return 0;
        }
        $wyslane   = self::wyslane();
        $trafienia = array();
        foreach ( $imap->pobierz( $uidy, 'INTERNALDATE BODY.PEEK[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)]' ) as $uid => $fetch ) {
            $n   = self::naglowki( $fetch );
            $cel = self::dopasuj( $n['temat'], $n['nadawca'], $wyslane );
            if ( null !== $cel ) {
                $n['message_id']   = '' !== $n['message_id'] ? $n['message_id'] : sprintf( '<uid-%d-%d@fotozlecenia>', $waznosc, $uid );
                $trafienia[ $uid ] = $cel + $n;
            }
        }
        return self::zapisz( $imap, self::bez_znanych( $trafienia ) );
    }

    /**
     * Wiersz historii z odpowiedzią klienta.
     *
     * @param array{galeria_id: int, numer: string, nadawca: string, kiedy: string, message_id: string} $t
     */
    public static function wiersz( array $t, $surowy ) {
        return array(
            'galeria_id' => (int) $t['galeria_id'],
            'numer'      => (string) $t['numer'],
            'email'      => (string) $t['nadawca'],
            'tresc'      => self::tresc( $surowy ),
            'autor'      => 0,
            'wyslano'    => '' !== $t['kiedy'] ? $t['kiedy'] : gmdate( 'Y-m-d H:i:s' ),
            'ok'         => 1,
            'od_klienta' => 1,
            'nowa'       => 1,
            'message_id' => (string) $t['message_id'],
        );
    }

    /** @return array<string, array{galeria_id: int, numer: string}> wiadomości do klientów: „email|numer” → zamówienie */
    private static function wyslane() {
        global $wpdb;
        $out = array();
        foreach ( (array) $wpdb->get_results( 'SELECT DISTINCT galeria_id, numer, email FROM ' . FotoZlecenia_Wiadomosci::tabela() . " WHERE od_klienta = 0 AND email <> ''", ARRAY_A ) as $r ) {
            $out[ strtolower( (string) $r['email'] ) . '|' . $r['numer'] ] = array( 'galeria_id' => (int) $r['galeria_id'], 'numer' => (string) $r['numer'] );
        }
        return $out;
    }

    /** Ten sam mail (Message-ID) pod kilkoma UID-ami w jednej partii — zostaje pierwszy. */
    public static function jeden_na_mail( array $trafienia ) {
        $byly = array();
        foreach ( $trafienia as $uid => $t ) {
            if ( isset( $byly[ $t['message_id'] ] ) ) {
                unset( $trafienia[ $uid ] );
            }
            $byly[ $t['message_id'] ] = true;
        }
        return $trafienia;
    }

    /** Bez maili już zapisanych (po Message-ID) — np. po zmianie numeracji skrzynki — i bez powtórek w partii. */
    private static function bez_znanych( array $trafienia ) {
        global $wpdb;
        $trafienia = self::jeden_na_mail( $trafienia );
        if ( array() === $trafienia ) {
            return $trafienia;
        }
        $ids   = array_column( $trafienia, 'message_id' );
        $znane = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT message_id FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE message_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ')', $ids ) );
        return array_filter( $trafienia, static fn ( array $t ): bool => ! in_array( $t['message_id'], $znane, true ) );
    }

    private static function zapisz( FotoZlecenia_Imap $imap, array $trafienia ) {
        global $wpdb;
        $dodane = 0;
        foreach ( array_chunk( array_keys( $trafienia ), 10 ) as $paczka ) {
            foreach ( array_intersect_key( $imap->pobierz( $paczka, 'BODY.PEEK[]<0.' . self::CIALO . '>' ), $trafienia ) as $uid => $fetch ) {
                $dodane += (int) $wpdb->insert( FotoZlecenia_Wiadomosci::tabela(), self::wiersz( $trafienia[ $uid ], (string) ( $fetch['literaly'][0] ?? '' ) ) );
            }
        }
        return $dodane;
    }
}
