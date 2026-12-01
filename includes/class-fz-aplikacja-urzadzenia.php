<?php
/**
 * Aplikacja na telefon (2.8.0) — urządzenia: kod parowania z panelu (jednorazowy, 10 minut, jeden na użytkownika),
 * urządzenie = token w ciasteczku `fz_app` (HttpOnly, Secure, SameSite=Strict, 400 dni — ikona na ekranie głównym
 * iPhone'a ma własne ciasteczka, więc paruje się w zainstalowanej aplikacji), w bazie tylko skrót tokenu.
 * Odłączenie w panelu albo w aplikacji działa od następnego żądania. Limit prób parowania z jednego IP.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Aplikacja_Urzadzenia {

    const CIASTKO    = 'fz_app';
    const CAP        = 'fotozlecenia_manage_orders';
    const KOD_TTL    = 600;
    const PROBY_MAX  = 10;
    const PROBY_OKNO = 900;
    const DNI        = 400;

    public static function tabela() {
        global $wpdb;
        return $wpdb->prefix . 'fotozlecenia_urzadzenia';
    }

    /** Definicja tabeli dla dbDelta (aktywator, DB_VERSION 2.3.0). Czasy w GMT. */
    public static function sql_tabeli( $charset_collate ) {
        return 'CREATE TABLE ' . self::tabela() . " (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            nazwa VARCHAR(60) NOT NULL DEFAULT '',
            token_hash CHAR(64) NOT NULL,
            utworzone DATETIME NOT NULL,
            ostatnio DATETIME NOT NULL,
            odlaczone DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY user_id (user_id)
        ) {$charset_collate};";
    }

    /** Nowy kod parowania dla użytkownika — poprzedni (jeśli był) przestaje działać. */
    public static function nowy_kod( $user_id ) {
        $user_id   = (int) $user_id;
        $poprzedni = get_transient( 'fz_app_kod_u' . $user_id );
        if ( is_string( $poprzedni ) && '' !== $poprzedni ) {
            delete_transient( 'fz_app_kod_' . $poprzedni );
        }
        $kod   = FotoZlecenia_Aplikacja::kod();
        $skrot = FotoZlecenia_Aplikacja::skrot( $kod );
        set_transient( 'fz_app_kod_' . $skrot, $user_id, self::KOD_TTL );
        set_transient( 'fz_app_kod_u' . $user_id, $skrot, self::KOD_TTL );
        return $kod;
    }

    /** Limit prób parowania z jednego IP (wejście bez logowania). true = wolno próbować. */
    public static function proba_wolna( $ip ) {
        $klucz = 'fz_app_proby_' . md5( (string) $ip );
        $n     = (int) get_transient( $klucz );
        if ( $n >= self::PROBY_MAX ) {
            return false;
        }
        set_transient( $klucz, $n + 1, self::PROBY_OKNO );
        return true;
    }

    /** Parowanie kodem → array{token: string, id: int} albo WP_Error (kod jednorazowy — znika także przy odmowie konta). */
    public static function paruj( $kod_raw, $nazwa_raw ) {
        global $wpdb;
        $kod = FotoZlecenia_Aplikacja::normalizuj_kod( $kod_raw );
        if ( '' === $kod ) {
            return new WP_Error( 'fz_app_kod', 'Kod ma 8 znaków, np. ABCD-EFGH.', array( 'status' => 400 ) );
        }
        $skrot = FotoZlecenia_Aplikacja::skrot( $kod );
        $user  = (int) get_transient( 'fz_app_kod_' . $skrot );
        if ( $user <= 0 ) {
            return new WP_Error( 'fz_app_kod', 'Nieznany albo nieaktualny kod. Wygeneruj nowy w panelu: FotoZlecenia → Aplikacja na telefon.', array( 'status' => 400 ) );
        }
        delete_transient( 'fz_app_kod_' . $skrot );
        delete_transient( 'fz_app_kod_u' . $user );
        if ( ! user_can( $user, self::CAP ) ) {
            return new WP_Error( 'fz_app_konto', 'To konto nie ma dostępu do zamówień.', array( 'status' => 403 ) );
        }
        $token = bin2hex( random_bytes( 32 ) );
        $nazwa = mb_substr( sanitize_text_field( is_string( $nazwa_raw ) ? $nazwa_raw : '' ), 0, 60 );
        $teraz = current_time( 'mysql', true );
        $ok    = $wpdb->insert( self::tabela(), array( 'user_id' => $user, 'nazwa' => '' === $nazwa ? 'Telefon' : $nazwa, 'token_hash' => FotoZlecenia_Aplikacja::skrot( $token ), 'utworzone' => $teraz, 'ostatnio' => $teraz ) );
        return false === $ok ? new WP_Error( 'fz_app_zapis', 'Nie udało się zapisać urządzenia — spróbuj jeszcze raz.', array( 'status' => 500 ) ) : array( 'token' => $token, 'id' => (int) $wpdb->insert_id );
    }

    /** Urządzenie z ciasteczka (ustawia bieżącego użytkownika) albo null: brak, odłączone, konto bez uprawnień. */
    public static function z_ciasteczka() {
        global $wpdb;
        $token = $_COOKIE[ self::CIASTKO ] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sprawdzany wzorcem niżej.
        if ( ! FotoZlecenia_Aplikacja::token_poprawny( $token ) ) {
            return null;
        }
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabela() . ' WHERE token_hash = %s AND odlaczone IS NULL', FotoZlecenia_Aplikacja::skrot( $token ) ), ARRAY_A );
        if ( ! is_array( $row ) || ! user_can( (int) $row['user_id'], self::CAP ) ) {
            return null;
        }
        wp_set_current_user( (int) $row['user_id'] );
        if ( strtotime( $row['ostatnio'] . ' UTC' ) < time() - HOUR_IN_SECONDS ) {
            $wpdb->update( self::tabela(), array( 'ostatnio' => current_time( 'mysql', true ) ), array( 'id' => (int) $row['id'] ) );
        }
        return $row;
    }

    public static function ustaw_ciasteczko( $token ) {
        setcookie( self::CIASTKO, (string) $token, array( 'expires' => time() + self::DNI * DAY_IN_SECONDS, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict' ) );
    }

    public static function usun_ciasteczko() {
        setcookie( self::CIASTKO, '', array( 'expires' => time() - DAY_IN_SECONDS, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict' ) );
    }

    /** Odłączenie urządzenia (od następnego żądania aplikacja wraca do parowania). */
    public static function odlacz( $id ) {
        global $wpdb;
        return false !== $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::tabela() . ' SET odlaczone = %s WHERE id = %d AND odlaczone IS NULL', current_time( 'mysql', true ), (int) $id ) );
    }

    /** Podłączone urządzenia (do ekranu w panelu). @return list<array> */
    public static function lista() {
        global $wpdb;
        return (array) $wpdb->get_results( 'SELECT id, user_id, nazwa, utworzone, ostatnio FROM ' . self::tabela() . ' WHERE odlaczone IS NULL ORDER BY ostatnio DESC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- bez danych z wejścia.
    }
}
