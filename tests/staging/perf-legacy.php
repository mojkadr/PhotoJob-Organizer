<?php
/**
 * Staging `foto.` (HPOS) — czy gałąź SQL dubli dla klasycznych tabel (wpisy + postmeta) daje to samo co gałąź HPOS:
 *   wp eval-file ~/perf-legacy.php kopiuj   → otwarte zamówienia serii `_pjo_perf` przepisane do klasycznych tabel
 *                                             (wc hpos backfill), wynik: ile przepisano
 *   wp eval-file ~/perf-legacy.php porownaj → fetch_active_contacts() w obu trybach + build_clusters(), równość wierszy
 *                                             (tylko zamówienia serii) i klastrów
 *   wp eval-file ~/perf-legacy.php sprzataj → kopie w klasycznych tabelach z powrotem jako znaczniki HPOS, bez meta
 * Tryb klasyczny wymuszony filtrem opcji TYLKO w tym procesie. Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
$stage  = (string) ( $args[0] ?? '' );
$opcja  = 'woocommerce_custom_orders_table_enabled';
$otwarte = static function () use ( $wpdb ): array {
	return array_map( 'intval', $wpdb->get_col( "SELECT o.id FROM {$wpdb->prefix}wc_orders o JOIN {$wpdb->prefix}wc_orders_meta m ON m.order_id = o.id AND m.meta_key = '_pjo_perf' WHERE o.type = 'shop_order' AND o.status IN ('wc-processing','wc-on-hold','wc-pending')" ) );
};
$seria = static function ( array $rows, array $ids ): array {
	$ids = array_flip( $ids );
	return array_values( array_filter( $rows, static fn ( $r ) => isset( $ids[ (int) $r['id'] ] ) ) );
};

if ( 'kopiuj' === $stage ) {
	$ids   = $otwarte();
	$lista = implode( ',', array_merge( array( 0 ), $ids ) );
	// Zrzut stanu sprzed kopii: wiersze wpisów (znaczniki HPOS) i istniejące meta — `sprzataj` przywraca dokładnie to.
	add_option( 'fotozlecenia_perf_legacy_zrzut', array( 'posts' => $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE ID IN ({$lista})", ARRAY_A ), 'meta_ids' => array_map( 'intval', $wpdb->get_col( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id IN ({$lista})" ) ) ), '', false );
	foreach ( $ids as $id ) {
		WP_CLI::runcommand( "wc hpos backfill {$id} --from=hpos --to=posts", array( 'launch' => false, 'return' => 'all', 'exit_error' => false ) );
	}
	$w = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND ID IN (" . implode( ',', array_merge( array( 0 ), $ids ) ) . ')' );
	echo 'otwartych w serii: ' . count( $ids ) . ' | w klasycznych tabelach jako shop_order: ' . $w . PHP_EOL;
} elseif ( 'porownaj' === $stage ) {
	$ids  = $otwarte();
	$hpos = $seria( FotoZlecenia_Duplicates::fetch_active_contacts(), $ids );
	add_filter( 'pre_option_' . $opcja, static fn () => 'no' );
	$klasyczne = $seria( FotoZlecenia_Duplicates::fetch_active_contacts(), $ids );
	$blad      = $wpdb->last_error;
	remove_all_filters( 'pre_option_' . $opcja );
	$norm = static fn ( array $rows ): array => array_map( static fn ( $r ) => array( (int) $r['id'], (string) $r['email'], (string) $r['first_name'], (string) $r['last_name'], (string) $r['company'] ), $rows );
	echo 'błąd SQL w trybie klasycznym: ' . ( '' === $blad ? 'brak' : $blad ) . PHP_EOL;
	echo 'wierszy HPOS: ' . count( $hpos ) . ' | wierszy klasycznych: ' . count( $klasyczne ) . PHP_EOL;
	echo 'te same wiersze w tej samej kolejności: ' . ( $norm( $hpos ) === $norm( $klasyczne ) ? 'TAK' : 'NIE' ) . PHP_EOL;
	echo 'te same klastry dubli: ' . ( FotoZlecenia_Duplicates::build_clusters( $hpos ) === FotoZlecenia_Duplicates::build_clusters( $klasyczne ) ? 'TAK' : 'NIE' ) . ' (' . count( FotoZlecenia_Duplicates::build_clusters( $hpos ) ) . ' zamówień z dublem)' . PHP_EOL;
} elseif ( 'sprzataj' === $stage ) {
	$zrzut = get_option( 'fotozlecenia_perf_legacy_zrzut' );
	if ( ! is_array( $zrzut ) ) {
		echo 'brak zrzutu — nic nie przywracam' . PHP_EOL;
		return;
	}
	$ids   = array_map( static fn ( $p ) => (int) $p['ID'], $zrzut['posts'] );
	$lista = implode( ',', array_merge( array( 0 ), $ids ) );
	$stare = implode( ',', array_merge( array( 0 ), $zrzut['meta_ids'] ) );
	$meta  = (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$lista}) AND meta_id NOT IN ({$stare})" );
	foreach ( $zrzut['posts'] as $p ) {
		$wpdb->update( $wpdb->posts, $p, array( 'ID' => (int) $p['ID'] ) );
	}
	foreach ( $ids as $id ) {
		clean_post_cache( $id );
	}
	$zgodne = 0;
	foreach ( $zrzut['posts'] as $p ) {
		$zgodne += $p === $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", (int) $p['ID'] ), ARRAY_A ) ? 1 : 0;
	}
	delete_option( 'fotozlecenia_perf_legacy_zrzut' );
	echo 'wpisów przywróconych 1:1: ' . $zgodne . ' z ' . count( $ids ) . ' | skasowane meta z kopii: ' . $meta . ' | meta tych wpisów teraz: ' . (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id IN ({$lista})" ) . ' (przed: ' . count( $zrzut['meta_ids'] ) . ')' . PHP_EOL;
} else {
	echo 'użycie: kopiuj | porownaj | sprzataj' . PHP_EOL;
}
