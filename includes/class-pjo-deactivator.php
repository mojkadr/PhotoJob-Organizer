<?php
/**
 * Deaktywacja wtyczki
 *
 * Tabele bazy i ustawienia zostawiamy — pełen cleanup jest w uninstall.php
 * (gdyby kiedyś powstał). Tu tylko flush rewrite.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Deactivator {

    public static function deactivate() {
        flush_rewrite_rules();
        wp_clear_scheduled_hook( 'fotozlecenia_odpowiedzi' ); // 2.12.0: odczyt odpowiedzi klientów z Gmaila.
    }
}
