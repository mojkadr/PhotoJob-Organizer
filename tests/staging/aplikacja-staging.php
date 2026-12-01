<?php
/**
 * Staging `foto.` — dowód z bazy po tests/e2e/aplikacja.e2e.js (zamówienie testowe z kasy, sprzedaz-kasa-widok-e2e.sh):
 *   wp eval-file ~/aplikacja-staging.php stan <id zamówienia sprzedaży>  → status w FotoWyborze, dziennik („(aplikacja)”),
 *                                                                        wydanie wersji cyfrowej, urządzenia
 *   wp eval-file ~/aplikacja-staging.php wydaj <id>                      → zadanie wydania z kolejki WP-Cron (na stagingu
 *                                                                        cron jest wyłączony), stan wydania po nim
 *   wp eval-file ~/aplikacja-staging.php cleanup                         → urządzenia testowe („iPhone E2E”)
 * Bez danych klientów na wyjściu. Bez declare(strict_types) — eval-file.
 */

global $wpdb;
$stage = (string) ( $args[0] ?? '' );
$id    = (int) ( $args[1] ?? 0 );
$wyd   = static function () use ( $wpdb, $id ) {
	$t = $wpdb->prefix . 'fotodostep_deliveries';
	if ( $t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
		return 'brak tabeli wydań';
	}
	$w = $wpdb->get_row( $wpdb->prepare( "SELECT status, error, share_url FROM {$t} WHERE module = 'fotowybor' AND order_id = %d", $id ), ARRAY_A );
	return is_array( $w ) ? 'status=' . $w['status'] . ( '' === (string) $w['error'] ? '' : ' błąd=' . mb_substr( (string) $w['error'], 0, 80 ) ) . ' link=' . (int) ( '' !== (string) $w['share_url'] ) : 'brak wydania';
};

if ( 'stan' === $stage ) {
	$z = \FotoWybor\Sprzedaz\Api\zamowienia_do_zlecen( array( 'ids' => array( $id ), 'limit' => 1 ) );
	echo 'fotowybor: ' . ( is_array( $z ) && $z ? $z[0]['status'] . ' (kasa ' . $z[0]['kasa'] . ', numer ' . $z[0]['numer'] . ')' : 'brak' ) . PHP_EOL;
	$log = \FotoWybor\Sprzedaz\oplacone_log( $id );
	echo 'dziennik: ' . implode( ' | ', array_map( static fn ( $l ) => ( str_contains( $l['kto'], '(aplikacja)' ) ? 'kto=…(aplikacja)' : 'kto=inny' ) . ' źródło=' . $l['zrodlo'], $log ) ) . PHP_EOL;
	echo 'wydanie cyfrowej: ' . $wyd() . PHP_EOL;
	echo 'zaplanowane zadania wydania: ' . count( array_filter( (array) _get_cron_array(), static fn ( $ev ) => isset( $ev['fotodostep_wydanie_tick'] ) ) ) . PHP_EOL;
	echo 'urządzenia aktywne: ' . (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Aplikacja_Urzadzenia::tabela() . ' WHERE odlaczone IS NULL' ) . ', odłączone: ' . (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Aplikacja_Urzadzenia::tabela() . ' WHERE odlaczone IS NOT NULL' ) . PHP_EOL;
} elseif ( 'wydaj' === $stage ) {
	foreach ( (array) _get_cron_array() as $ts => $ev ) {
		foreach ( (array) ( $ev['fotodostep_wydanie_tick'] ?? array() ) as $e ) {
			do_action_ref_array( 'fotodostep_wydanie_tick', $e['args'] );
			wp_unschedule_event( $ts, 'fotodostep_wydanie_tick', $e['args'] );
		}
	}
	echo 'wydanie po zadaniu: ' . $wyd() . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . FotoZlecenia_Aplikacja_Urzadzenia::tabela() . ' WHERE nazwa = %s', 'iPhone E2E' ) );
	echo 'urządzenia testowe usunięte: ' . (int) $n . PHP_EOL;
} else {
	echo 'użycie: stan <id> | wydaj <id> | cleanup' . PHP_EOL;
}
