<?php
/**
 * „Wiadomości do klienta” na liście zamówień (2.7.0): panel w rozwiniętym wierszu (historia + pole + „Wyślij do klienta”),
 * przycisk ✉ w akcjach wiersza i AJAX (historia, wysyłka). Tylko dla zarządzających zamówieniami — pracownik recepcji
 * panelu nie dostaje. Logika, baza i wysyłka: includes/class-fz-wiadomosci.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Wiadomosci_Panel {

    const CAP   = 'fotozlecenia_manage_orders';
    const NONCE = 'fotozlecenia_wiadomosci';

    public static function boot() {
        add_action( 'wp_ajax_fotozlecenia_wiadomosci', array( __CLASS__, 'ajax_historia' ) );
        add_action( 'wp_ajax_fotozlecenia_wyslij_wiadomosc', array( __CLASS__, 'ajax_wyslij' ) );
    }

    /** Wspólne wejście AJAX: uprawnienie, nonce, zamówienie. @return array{0: string, 1: int} */
    private static function wejscie() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_send_json_error( array( 'komunikat' => __( 'Brak uprawnień.', 'fotozlecenia' ) ), 403 );
        }
        check_ajax_referer( self::NONCE, 'nonce' );
        $cel = FotoZlecenia_Wiadomosci::cel( wp_unslash( $_POST['cel'] ?? '' ) );
        if ( null === $cel ) {
            wp_send_json_error( array( 'komunikat' => __( 'Nieznane zamówienie.', 'fotozlecenia' ) ), 400 );
        }
        return $cel;
    }

    public static function ajax_historia() {
        list( $zrodlo, $id ) = self::wejscie();
        $email = FotoZlecenia_Wiadomosci::adres( $zrodlo, $id );
        if ( is_wp_error( $email ) ) {
            wp_send_json_error( array( 'komunikat' => $email->get_error_message() ) );
        }
        $historia = FotoZlecenia_Wiadomosci::historia_html( FotoZlecenia_Wiadomosci::historia( $zrodlo, $id ) );
        if ( 'galeria' === $zrodlo ) {
            FotoZlecenia_Wiadomosci::przeczytane( $id ); // 2.12.0: otwarta historia = odpowiedzi klienta przeczytane.
        }
        wp_send_json_success( array( 'historia' => $historia, 'do' => $email ) );
    }

    /** Nad listą: zamówienia z nieprzeczytaną odpowiedzią klienta (2.12.0) — także spoza filtra dat listy. */
    public static function powiadomienie() {
        $nowe = FotoZlecenia_Wiadomosci::nowe_odpowiedzi();
        if ( array() === $nowe ) {
            return;
        }
        $numery = implode( ', ', array_map( static fn ( array $n ): string => '#' . $n['numer'], $nowe ) );
        echo '<div class="notice notice-info inline" data-fz-nowe-odpowiedzi="' . (int) array_sum( array_column( $nowe, 'ile' ) ) . '"><p>' . esc_html( sprintf( 'Nowe odpowiedzi klientów do zamówień: %s. Kliknij ✉ przy zamówieniu, żeby przeczytać.', $numery ) ) . '</p></div>';
    }

    public static function ajax_wyslij() {
        list( $zrodlo, $id ) = self::wejscie();
        $tresc = FotoZlecenia_Wiadomosci::tekst( wp_unslash( $_POST['tresc'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- czysty tekst, escapowany przy wyświetleniu.
        $wynik = FotoZlecenia_Wiadomosci::wyslij( $zrodlo, $id, $tresc, get_current_user_id() );
        if ( is_wp_error( $wynik ) ) {
            wp_send_json_error( array( 'komunikat' => $wynik->get_error_message() ) );
        }
        wp_send_json_success( $wynik + array( 'historia' => FotoZlecenia_Wiadomosci::historia_html( FotoZlecenia_Wiadomosci::historia( $zrodlo, $id ) ) ) );
    }

    /** Panel w rozwiniętym wierszu — obok pozycji (te nadpisuje ładowanie pozycji), ładuje się przy pierwszym rozwinięciu. */
    public static function panel( $zrodlo, $id ) {
        $html  = '<div class="fz-wiad" data-fz-wiad="' . esc_attr( $zrodlo . ':' . (int) $id ) . '" data-loaded="0"><h4>' . esc_html__( 'Wiadomości z klientem', 'fotozlecenia' ) . '</h4>';
        $html .= '<div data-fz-wiad-historia></div><p class="fz-wiad-do" data-fz-wiad-do></p>';
        $html .= '<textarea rows="3" maxlength="' . (int) FotoZlecenia_Wiadomosci::MAX . '" placeholder="' . esc_attr__( 'Treść wiadomości — pójdzie mailem na adres z zamówienia.', 'fotozlecenia' ) . '" data-fz-wiad-tresc></textarea>';
        return $html . '<p><button type="button" class="button button-primary" data-fz-wiad-wyslij>' . esc_html__( 'Wyślij do klienta', 'fotozlecenia' ) . '</button> <span data-fz-wiad-komunikat></span></p></div>';
    }

    /**
     * Przycisk ✉ w akcjach: rozwija wiersz (`$wiersz` = `data-order` przycisku „+”) i stawia kursor w polu wiadomości.
     * `$nowe` > 0 (2.12.0): znaczek z liczbą nieprzeczytanych odpowiedzi klienta.
     */
    public static function przycisk( $wiersz, $nowe = 0 ) {
        $znaczek = (int) $nowe > 0 ? ' <span class="fz-wiad-nowe" data-fz-wiad-nowe>' . (int) $nowe . '</span>' : '';
        $tytul   = (int) $nowe > 0 ? __( 'Nowa odpowiedź klienta', 'fotozlecenia' ) : __( 'Wiadomość do klienta', 'fotozlecenia' );
        return '<button type="button" class="button button-small" data-fz-wiad-otworz="' . esc_attr( $wiersz ) . '" title="' . esc_attr( $tytul ) . '">✉' . $znaczek . '</button>';
    }

    /** Styl i skrypt panelu — raz na stronie listy, po tabeli. */
    public static function skrypt() {
        ?>
        <style>
        .fz-wiad { margin-top:12px; padding-top:10px; border-top:1px solid #dcdcde; max-width:760px; }
        .fz-wiad h4 { margin:0 0 8px; }
        .fz-wiad-lista { margin:0 0 10px; padding:0; list-style:none; }
        .fz-wiad-lista li { margin:0 0 8px; padding:8px 10px; background:#f6f7f7; border-left:3px solid #2271b1; }
        .fz-wiad-meta { font-size:12px; color:#646970; margin-bottom:2px; }
        .fz-wiad-ok { color:#007017; } .fz-wiad-blad { color:#b32d2e; font-weight:600; }
        .fz-wiad-lista li.fz-wiad-klient { background:#edfaef; border-left-color:#00a32a; }
        .fz-wiad-nowe { display:inline-block; min-width:16px; margin-left:2px; padding:0 4px; border-radius:8px; background:#d63638; color:#fff; font-size:11px; line-height:16px; text-align:center; }
        .fz-wiad-do { margin:0 0 4px; color:#646970; }
        .fz-wiad textarea { width:100%; }
        </style>
        <script>
        (function () {
            var nonce = <?php echo wp_json_encode( wp_create_nonce( self::NONCE ) ); ?>;
            var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
            function post(dane) {
                var fd = new FormData();
                fd.append('nonce', nonce);
                Object.keys(dane).forEach(function (k) { fd.append(k, dane[k]); });
                return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
                    return r.json().catch(function () { return { success: false, data: { komunikat: 'Błąd serwera (' + r.status + ').' } }; });
                });
            }
            function zaladuj(box) {
                if (box.fzLaduje) return box.fzLaduje;
                var hist = box.querySelector('[data-fz-wiad-historia]');
                hist.textContent = '⏳ Ładuję wiadomości…';
                box.fzLaduje = post({ action: 'fotozlecenia_wiadomosci', cel: box.getAttribute('data-fz-wiad') }).then(function (j) {
                    if (!j.success) { hist.textContent = '❌ ' + ((j.data && j.data.komunikat) || 'Błąd'); box.fzLaduje = null; return; }
                    hist.innerHTML = j.data.historia;
                    box.setAttribute('data-loaded', '1');
                    var znaczek = document.querySelector('[data-fz-wiad-otworz="' + box.closest('tr').id.replace('pjo-items-', '') + '"] [data-fz-wiad-nowe]');
                    if (znaczek) znaczek.remove(); // Odpowiedzi przeczytane — serwer już je oznaczył.
                    box.setAttribute('data-fz-wiad-adres', j.data.do);
                    var bez = !j.data.do;
                    box.querySelector('[data-fz-wiad-do]').textContent = bez ? 'To zamówienie nie ma adresu e-mail klienta — napisz z poczty albo zadzwoń.' : 'Do: ' + j.data.do;
                    box.querySelector('[data-fz-wiad-tresc]').disabled = bez;
                    box.querySelector('[data-fz-wiad-wyslij]').disabled = bez;
                });
                return box.fzLaduje;
            }
            function wyslij(btn) {
                var box = btn.closest('[data-fz-wiad]'), ta = box.querySelector('[data-fz-wiad-tresc]'), kom = box.querySelector('[data-fz-wiad-komunikat]');
                if (!ta.value.trim()) { kom.textContent = 'Wpisz treść wiadomości.'; ta.focus(); return; }
                if (!window.confirm('Wysłać wiadomość na adres ' + box.getAttribute('data-fz-wiad-adres') + '?')) return;
                btn.disabled = true;
                kom.textContent = '⏳ Wysyłam…';
                post({ action: 'fotozlecenia_wyslij_wiadomosc', cel: box.getAttribute('data-fz-wiad'), tresc: ta.value }).then(function (j) {
                    var d = j.data || {};
                    btn.disabled = false;
                    kom.setAttribute('data-fz-wiad-wynik', j.success ? (d.ok ? 'ok' : 'nie-wyszlo') : 'odmowa');
                    kom.textContent = (j.success && d.ok ? '✅ ' : '⚠️ ') + (d.komunikat || 'Błąd');
                    if (j.success) box.querySelector('[data-fz-wiad-historia]').innerHTML = d.historia;
                    if (j.success && d.ok) ta.value = '';
                }).catch(function (e) { btn.disabled = false; kom.textContent = '❌ ' + e.message; });
            }
            document.addEventListener('click', function (e) {
                var t = e.target.closest ? e.target : null;
                var rozwin = t && t.closest('.pjo-expand-btn');
                if (rozwin) {
                    var row = document.getElementById('pjo-items-' + rozwin.getAttribute('data-order'));
                    var box = row && row.querySelector('[data-fz-wiad]');
                    if (box && 'table-row' === row.style.display) zaladuj(box);
                    return;
                }
                var otworz = t && t.closest('[data-fz-wiad-otworz]');
                if (otworz) {
                    var id = otworz.getAttribute('data-fz-wiad-otworz'), wiersz = document.getElementById('pjo-items-' + id);
                    if ('table-row' !== wiersz.style.display) document.querySelector('.pjo-expand-btn[data-order="' + id + '"]').click();
                    var b = wiersz.querySelector('[data-fz-wiad]');
                    zaladuj(b).then(function () { var ta = b.querySelector('[data-fz-wiad-tresc]'); b.scrollIntoView({ block: 'center' }); if (!ta.disabled) ta.focus(); });
                    return;
                }
                var w = t && t.closest('[data-fz-wiad-wyslij]');
                if (w) wyslij(w);
            });
        })();
        </script>
        <?php
    }
}
