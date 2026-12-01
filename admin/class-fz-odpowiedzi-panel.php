<?php
/**
 * Zakładka „Odpowiedzi klientów” w ustawieniach FotoZleceń (2.12.0): konto Gmail sklepu, hasło aplikacji Google
 * (zapisane szyfrowane, nigdy nie wraca do formularza), stan ostatniego sprawdzenia i „Zapisz i sprawdź pocztę teraz”.
 * Zapis idzie przez FotoZlecenia_Settings::handle_save (uprawnienie `fotozlecenia_manage_settings` i nonce już
 * sprawdzone). Odczyt skrzynki: includes/class-fz-odpowiedzi.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Odpowiedzi_Panel {

    const WYNIK = 'fotozlecenia_odpowiedzi_wynik_'; // + id użytkownika: komunikat po przekierowaniu.

    /** Hasło aplikacji z formularza: bez spacji (Google pokazuje je czwórkami), same drukowalne znaki ASCII; zły = null. */
    public static function haslo( $raw ) {
        $h = (string) preg_replace( '/\s+/', '', is_string( $raw ) ? $raw : '' );
        return '' === $h || 1 === preg_match( '/^[\x21-\x7e]{1,100}\z/', $h ) ? $h : null;
    }

    /** @return bool false = nic nie zapisano (zły adres albo hasło). */
    public static function zapisz() {
        $login = trim( (string) wp_unslash( $_POST['fz_odp_login'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- is_email niżej.
        $haslo = self::haslo( wp_unslash( $_POST['fz_odp_haslo'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- self::haslo() waliduje.
        if ( ( '' !== $login && ! is_email( $login ) ) || null === $haslo ) {
            self::komunikat( array( 'ok' => false, 'komunikat' => '' !== $login && ! is_email( $login ) ? 'To nie jest adres e-mail — nic nie zapisano.' : 'Hasło aplikacji ma niedozwolone znaki — nic nie zapisano.' ) );
            return false;
        }
        FotoZlecenia_Odpowiedzi::zapisz_ustawienia( strtolower( $login ), $haslo, ! empty( $_POST['fz_odp_usun'] ) );
        if ( ! empty( $_POST['fz_odp_sprawdz'] ) ) {
            self::komunikat( FotoZlecenia_Odpowiedzi::sprawdz() );
        }
        return true;
    }

    private static function komunikat( array $wynik ) {
        set_transient( self::WYNIK . get_current_user_id(), $wynik, 300 );
    }

    /** Stan odczytu jednym zdaniem: wyłączone / sprawdzane co 10 minut, ostatnio kiedy i z jakim skutkiem. */
    public static function stan_tekst( $gotowe, array $stan ) {
        if ( ! $gotowe ) {
            return 'Wyłączone — wpisz konto Gmail i hasło aplikacji.';
        }
        if ( empty( $stan['sprawdzono'] ) ) {
            return 'Włączone, sprawdzane co 10 minut — jeszcze nie sprawdzano.';
        }
        $kiedy = get_date_from_gmt( (string) $stan['sprawdzono'], 'd.m.Y H:i' );
        if ( '' !== (string) ( $stan['blad'] ?? '' ) ) {
            return sprintf( 'Ostatnie sprawdzenie %s nie wyszło: %s', $kiedy, $stan['blad'] );
        }
        return sprintf( 'Sprawdzane co 10 minut. Ostatnio %s — w porządku, nowe odpowiedzi: %d.', $kiedy, (int) ( $stan['dodane'] ?? 0 ) );
    }

    public static function formularz() {
        $u      = FotoZlecenia_Odpowiedzi::ustawienia();
        $stan   = FotoZlecenia_Odpowiedzi::stan();
        $wynik  = get_transient( self::WYNIK . get_current_user_id() );
        $blad   = '' !== (string) ( $stan['blad'] ?? '' ) && FotoZlecenia_Odpowiedzi::gotowe( $u );
        delete_transient( self::WYNIK . get_current_user_id() );
        if ( is_array( $wynik ) ) {
            echo '<div class="notice notice-' . ( $wynik['ok'] ? 'success' : 'error' ) . ' inline" data-fz-odp-wynik="' . ( $wynik['ok'] ? 'ok' : 'blad' ) . '"><p>' . esc_html( $wynik['komunikat'] ) . '</p></div>';
        }
        ?>
        <p class="description">Klient odpowiada na „Wiadomość do zamówienia #…” — odpowiedź trafia na Gmail sklepu, a FotoZlecenia co 10 minut przenoszą ją do historii wiadomości zamówienia (znaczek przy ✉ na liście). Panel tylko czyta skrzynkę: w Gmailu nic się nie zmienia, mail zostaje nieprzeczytany. Inne maile są pomijane.</p>
        <table class="form-table">
            <tr><th><label for="fz_odp_login">Konto Gmail</label></th>
                <td><input type="email" class="regular-text" id="fz_odp_login" name="fz_odp_login" value="<?php echo esc_attr( $u['login'] ); ?>" placeholder="sklep@gmail.com" autocomplete="off" data-fz-odp-login>
                <p class="description">Skrzynka, na którą przychodzą odpowiedzi klientów (adres „Odpowiedz do” w mailach sklepu).</p></td></tr>
            <tr><th><label for="fz_odp_haslo">Hasło aplikacji</label></th>
                <td><input type="password" class="regular-text" id="fz_odp_haslo" name="fz_odp_haslo" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' === $u['haslo'] ? 'xxxx xxxx xxxx xxxx' : 'zapisane — wpisz nowe, żeby zmienić' ); ?>" data-fz-odp-haslo>
                <?php if ( '' !== $u['haslo'] ) : ?>
                    <label><input type="checkbox" name="fz_odp_usun" value="1" data-fz-odp-usun> usuń zapisane hasło (wyłącza odczyt)</label>
                <?php endif; ?>
                <p class="description">Nie hasło do Gmaila, tylko hasło aplikacji: Konto Google → Bezpieczeństwo → Weryfikacja dwuetapowa → Hasła aplikacji. Google wydaje je tylko przy włączonej weryfikacji dwuetapowej.</p></td></tr>
            <tr><th>Stan</th>
                <td><span<?php echo $blad ? ' style="color:#b32d2e"' : ''; ?> data-fz-odp-stan="<?php echo esc_attr( $blad ? 'blad' : ( FotoZlecenia_Odpowiedzi::gotowe( $u ) ? 'wlaczone' : 'wylaczone' ) ); ?>"><?php echo esc_html( self::stan_tekst( FotoZlecenia_Odpowiedzi::gotowe( $u ), $stan ) ); ?></span></td></tr>
        </table>
        <p><button type="submit" class="button" name="fz_odp_sprawdz" value="1" data-fz-odp-sprawdz>Zapisz i sprawdź pocztę teraz</button></p>
        <?php
    }
}
