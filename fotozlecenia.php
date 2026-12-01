<?php
/**
 * Plugin Name: FotoZlecenia
 * Plugin URI: https://github.com/mojkadr/PhotoJob-Organizer
 * Description: Zlecenia fotograficzne: zamówienia, paczki druku na NAS-ie, grupy pakowania, raport księgowy z datami wpłat. Dawniej PhotoJob Organizer — przy włączeniu wyłącza go i przejmuje jego dane.
 * Version: 2.12.0
 * Author: Mój Kadr
 * Author URI: https://mojkadr.eu
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: fotozlecenia
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * WC tested up to: 11.3
 */

// Zabezpieczenie przed bezpośrednim dostępem
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Strażnik drugiej kopii: ta sama wtyczka w drugim folderze (np. `fotozlecenia-2`) nie startuje — inaczej dwa razy te same klasy.
if ( defined( 'FOTOZLECENIA_VERSION' ) ) {
    $fotozlecenia_druga_kopia = plugin_basename( __FILE__ );
    add_action( 'admin_notices', function () use ( $fotozlecenia_druga_kopia ) {
        if ( current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-error"><p><strong>FotoZlecenia</strong> są włączone dwa razy: działa <code>' . esc_html( FOTOZLECENIA_PLUGIN_BASENAME ) . '</code>, pominięta <code>' . esc_html( $fotozlecenia_druga_kopia ) . '</code>. Wyłącz i usuń jedną z nich.</p></div>';
        }
    } );
    return;
}

// Definicje stałych
define( 'FOTOZLECENIA_VERSION', '2.12.0' );
define( 'FOTOZLECENIA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FOTOZLECENIA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FOTOZLECENIA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'FOTOZLECENIA_PLUGIN_FILE', __FILE__ );

// Cały kod dopiero po strażniku: funkcje i klasy w tym pliku PHP deklarowałby przy kompilacji, więc druga kopia
// wywaliłaby stronę („Cannot redeclare”), zanim strażnik zdążyłby zadziałać.
require_once FOTOZLECENIA_PLUGIN_DIR . 'includes/fotozlecenia-start.php';
