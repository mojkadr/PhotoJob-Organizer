<?php
/**
 * Połączenie z NAS-em (2.3.0): przy FotoPanelu jego dane logowania, bez niego własne ustawienia FotoZleceń.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-pjo-qnap-client.php';

$wlasne = array( 'host' => ' nas-wlasny.example ', 'port' => '8443', 'use_ssl' => 1, 'verify_ssl' => 1, 'user' => 'fotozlecenia', 'source_path' => '/MójKadr/SESJE' );
$fp     = array( 'host' => 'nas-fotopanel.example', 'port' => 443, 'ssl' => true, 'username' => 'fotopanel_bot', 'password' => 'haslo-fp' );

$c = FotoZlecenia_QNAP_Client::polaczenie( $wlasne, $fp, 'haslo-fz' );
t_assert( 'z FotoPanelem: host, konto i hasło FotoPanelu', array( $c['host'], $c['user'], $c['password'], $c['zrodlo'] ), array( 'nas-fotopanel.example', 'fotopanel_bot', 'haslo-fp', 'fotopanel' ) );
t_assert( 'z FotoPanelem: port i HTTPS z FotoPanelu', array( $c['port'], $c['use_ssl'] ), array( 443, true ) );

$c = FotoZlecenia_QNAP_Client::polaczenie( $wlasne, array( 'host' => '', 'port' => 443, 'ssl' => true, 'username' => '', 'password' => '' ), 'haslo-fz' );
t_assert( 'error: FotoPanel bez skonfigurowanego NAS-a → puste dane (nie po cichu stare hasło FotoZleceń)', array( $c['host'], $c['password'], $c['zrodlo'] ), array( '', '', 'fotopanel' ) );

$c = FotoZlecenia_QNAP_Client::polaczenie( $wlasne, null, 'haslo-fz' );
t_assert( 'bez FotoPanelu: własne dane FotoZleceń (sklep przed przełączeniem)', array( $c['host'], $c['port'], $c['user'], $c['password'], $c['verify_ssl'], $c['zrodlo'] ), array( 'nas-wlasny.example', 8443, 'fotozlecenia', 'haslo-fz', true, 'fotozlecenia' ) );

$c = FotoZlecenia_QNAP_Client::polaczenie( array(), null, '' );
t_assert( 'error: bez FotoPanelu i bez ustawień → puste dane, HTTPS 443 domyślnie', array( $c['host'], $c['port'], $c['use_ssl'], $c['password'] ), array( '', 443, true, '' ) );
