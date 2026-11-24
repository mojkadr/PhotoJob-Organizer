<?php
/**
 * Staging `foto.` — przejście PhotoJob Organizer → FotoZlecenia na żywym WordPressie:
 *   wp eval-file ~/migracja-staging.php zasiej    (włączony PhotoJob) → dane testowe w jego opcjach, tabelach i koncie
 *                                                 pracownika; oczekiwane wartości zapamiętane w opcji `fz_e2e_zasiew`
 *   (wp plugin activate fotozlecenia — aktywacja wyłącza PhotoJoba i przenosi dane)
 *   wp eval-file ~/migracja-staging.php sprawdz   → odczyt z bazy: co przeszło, czy hasło NAS-a się odszyfrowuje,
 *                                                 czy stare dane nietknięte, czy WooCommerce uznaje FotoZlecenia za zgodne z HPOS
 *   wp eval-file ~/migracja-staging.php sprzataj  → dane testowe z obu stron, konto pracownika, znacznik zasiewu
 * Hasło NAS-a w teście to napis testowy, nie prawdziwe hasło. Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage  = (string) ( $args[0] ?? '' );
$haslo  = 'E2E-haslo-testowe-' . substr( md5( (string) wp_salt() ), 0, 6 );
$login  = 'fz_e2e_pracownik';
$id_zam = array( 990001, 990002, 990003 );

if ( 'zasiej' === $stage ) {
	if ( ! class_exists( 'PhotoJob_Settings' ) ) {
		require_once PHOTOJOB_PLUGIN_DIR . 'admin/class-pjo-settings.php';
	}
	$szyfruj = new ReflectionMethod( 'PhotoJob_Settings', 'encrypt_password' );
	$szyfruj->setAccessible( true );
	$qnap = (array) get_option( 'pjo_settings_qnap', array() );
	update_option( 'pjo_settings_qnap', array( 'password_encrypted' => $szyfruj->invoke( null, $haslo ), 'user' => 'e2e-uzytkownik' ) + $qnap );
	update_option( 'pjo_settings_banks', array( 'E2E mBank', 'E2E ING' ) );
	update_option( 'pjo_print_batch_seq', '41' );
	foreach ( $id_zam as $i => $id ) {
		$wpdb->replace( $wpdb->prefix . 'pjo_order_meta', array( 'order_id' => $id, 'bank_account' => 'E2E mBank', 'pack_group' => 0 === $i ? '' : 'PACK-e2e', 'print_batch' => '26E2EW41' ) );
	}
	$wpdb->insert( $wpdb->prefix . 'pjo_print_batches', array( 'number' => '26E2EW41', 'client_initials' => 'E2E', 'order_ids' => implode( ',', $id_zam ), 'file_count' => 7, 'status' => 'built' ) );
	$uid = username_exists( $login ) ?: wp_insert_user( array( 'user_login' => $login, 'user_email' => 'fz-e2e-pracownik@example.invalid', 'user_pass' => wp_generate_password( 24 ), 'role' => 'pjo_worker' ) );
	$stan = array( 'banks' => get_option( 'pjo_settings_banks' ), 'seq' => get_option( 'pjo_print_batch_seq' ), 'qnap' => get_option( 'pjo_settings_qnap' ), 'user' => (int) $uid );
	foreach ( array( 'pjo_order_meta', 'pjo_print_batches', 'pjo_print_orders', 'pjo_reception_log', 'pjo_label_sheets' ) as $t ) {
		$stan['wiersze'][ $t ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}{$t}" );
	}
	update_option( 'fz_e2e_zasiew', $stan, false );
	echo 'zasiane: wierszy pjo_order_meta ' . $stan['wiersze']['pjo_order_meta'] . ', paczek ' . $stan['wiersze']['pjo_print_batches'] . ', licznik ' . $stan['seq'] . ', pracownik ' . $uid . PHP_EOL;
} elseif ( 'sprawdz' === $stage ) {
	$z = get_option( 'fz_e2e_zasiew' );
	if ( ! is_array( $z ) ) {
		echo 'brak zasiewu' . PHP_EOL;
		return;
	}
	$wynik = array();
	$ok    = static function ( string $co, bool $czy ) use ( &$wynik ): void {
		$wynik[] = ( $czy ? 'OK   ' : 'FAIL ' ) . $co;
	};
	$aktywne = (array) get_option( 'active_plugins' );
	$ok( 'FotoZlecenia włączone, PhotoJob wyłączony', in_array( 'fotozlecenia/fotozlecenia.php', $aktywne, true ) && ! in_array( 'photojob-organizer/photojob-organizer.php', $aktywne, true ) );
	$ok( 'FotoZlecenia 2.0.0 załadowane (klasa i wersja)', defined( 'FOTOZLECENIA_VERSION' ) && '2.0.0' === FOTOZLECENIA_VERSION && class_exists( 'FotoZlecenia_Plugin' ) );
	$m = get_option( 'fotozlecenia_migracja_photojob' );
	$ok( 'znacznik migracji zapisany, bez błędów', is_array( $m ) && array() === $m['bledy'] );
	$ok( 'banki przeszły 1:1', get_option( 'fotozlecenia_settings_banks' ) === $z['banks'] );
	$ok( 'licznik numerów wydruków przeszedł (41)', (string) get_option( 'fotozlecenia_print_batch_seq' ) === (string) $z['seq'] );
	$ok( 'ustawienia QNAP przeszły 1:1 (z zaszyfrowanym hasłem)', get_option( 'fotozlecenia_settings_qnap' ) === $z['qnap'] );
	if ( defined( 'FOTOZLECENIA_PLUGIN_DIR' ) && ! class_exists( 'FotoZlecenia_Settings' ) ) {
		require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-pjo-settings.php';
	}
	$ok( 'hasło NAS-a odszyfrowuje się w FotoZleceniach (to samo co zapisane w PhotoJobie)', class_exists( 'FotoZlecenia_Settings' ) && $haslo === FotoZlecenia_Settings::get_qnap_password() );
	foreach ( $z['wiersze'] as $t => $n ) {
		$nowa = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}" . str_replace( 'pjo_', 'fotozlecenia_', $t ) );
		$stara = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}{$t}" );
		$ok( "tabela {$t}: nowa {$nowa} = stara {$n}, stara nietknięta ({$stara})", $nowa === $n && $stara === $n );
	}
	$ok( 'wiersz zamówienia 990002 z grupą pakowania i numerem wydruku przeszedł', 'PACK-e2e|26E2EW41' === implode( '|', (array) $wpdb->get_row( "SELECT pack_group, print_batch FROM {$wpdb->prefix}fotozlecenia_order_meta WHERE order_id = 990002", ARRAY_A ) ) );
	$u = get_userdata( (int) $z['user'] );
	$ok( 'pracownik ma rolę FotoZleceń (i dalej starą)', $u && in_array( 'fotozlecenia_worker', $u->roles, true ) && in_array( 'pjo_worker', $u->roles, true ) );
	$ok( 'pracownik ma uprawnienie przyjęcia odbitek FotoZleceń', $u && user_can( $u, 'fotozlecenia_reception_check' ) && ! user_can( $u, 'fotozlecenia_manage_orders' ) );
	$ok( 'administrator ma uprawnienia FotoZleceń', (bool) get_role( 'administrator' )->has_cap( 'fotozlecenia_manage_orders' ) );
	$hpos = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class )->get_compatible_plugins_for_feature( 'custom_order_tables', true );
	$ok( 'WooCommerce: FotoZlecenia zgodne z HPOS (nie na liście niezgodnych)', in_array( 'fotozlecenia/fotozlecenia.php', (array) $hpos['compatible'], true ) && ! in_array( 'fotozlecenia/fotozlecenia.php', (array) $hpos['incompatible'], true ) );
	echo implode( PHP_EOL, $wynik ) . PHP_EOL . 'porażek: ' . count( array_filter( $wynik, static fn ( $w ) => 0 === strpos( $w, 'FAIL' ) ) ) . PHP_EOL;
} elseif ( 'sprzataj' === $stage ) {
	foreach ( array( 'pjo_', 'fotozlecenia_' ) as $p ) {
		$wpdb->query( "DELETE FROM {$wpdb->prefix}{$p}order_meta WHERE order_id IN (" . implode( ',', $id_zam ) . ')' );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}{$p}print_batches WHERE number = '26E2EW41'" );
	}
	foreach ( array( 'pjo_settings_qnap', 'fotozlecenia_settings_qnap' ) as $opcja ) {
		$q = (array) get_option( $opcja, array() );
		unset( $q['password_encrypted'], $q['user'] );
		update_option( $opcja, $q );
	}
	foreach ( array( 'pjo_settings_banks', 'fotozlecenia_settings_banks' ) as $opcja ) {
		update_option( $opcja, array( 'mBank', 'Revolut' ) );
	}
	$uid = username_exists( $login );
	if ( $uid ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( (int) $uid );
	}
	delete_option( 'fz_e2e_zasiew' );
	echo 'posprzątane: pracownik ' . ( username_exists( $login ) ? 'ZOSTAŁ' : 'usunięty' ) . ', wiersze testowe usunięte, hasło testowe wyczyszczone' . PHP_EOL;
} else {
	echo 'użycie: zasiej | sprawdz | sprzataj' . PHP_EOL;
}
