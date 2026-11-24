<?php
/**
 * Staging `foto.` — dane do pomiaru wydajności FotoZleceń (TYLKO staging):
 *   wp eval-file ~/perf-dane.php produkty            → 400 produktów-zdjęć z miniaturą w kategoriach sezon › placówka
 *   wp eval-file ~/perf-dane.php zamowienia <od> <ile> → zamówienia nr od..od+ile-1 z 24 miesięcy (deterministycznie)
 *   wp eval-file ~/perf-dane.php meta               → wiersze fotozlecenia_order_meta (bank, uwagi, FV, grupy, wydruki)
 *   wp eval-file ~/perf-dane.php stan               → liczby z bazy (dowód, nie komunikat)
 *   wp eval-file ~/perf-dane.php sprzataj           → kasuje wszystko z tej serii (znacznik `_pjo_perf`)
 * Wszystko oznaczone `_pjo_perf`, e-maile `@example.com`, poczta zablokowana. Haki zamówień Woo (stany, nowe
 * zamówienie, płatność) wyłączone TYLKO w tym procesie — automat FotoDostępu i maile Woo nie ruszają.
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
mt_srand( 20261124 );

$stage  = (string) ( $args[0] ?? '' );
$teraz  = (int) current_time( 'timestamp' );
$marker = '_pjo_perf';

$wycisz_haki = static function (): void {
	$statusy = array_map( static fn ( $s ) => substr( $s, 3 ), array_keys( wc_get_order_statuses() ) );
	foreach ( array( 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_after_order_object_save', 'woocommerce_order_status_changed', 'woocommerce_payment_complete', 'woocommerce_delete_order', 'woocommerce_before_delete_order' ) as $h ) {
		remove_all_actions( $h );
	}
	foreach ( $statusy as $a ) {
		remove_all_actions( 'woocommerce_order_status_' . $a );
		foreach ( $statusy as $b ) {
			remove_all_actions( "woocommerce_order_status_{$a}_to_{$b}" );
		}
	}
};

$perf_ids = static function () use ( $marker ): array {
	return array_map( 'intval', wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'meta_query' => array( array( 'key' => $marker, 'value' => '1' ) ) ) ) );
};

if ( 'produkty' === $stage ) {
	$kat = array();
	foreach ( array( 'Wiosna 2025', 'Jesień 2025', 'Wiosna 2026', 'Jesień 2026' ) as $sezon ) {
		$s = wp_insert_term( 'PERF ' . $sezon, 'product_cat' );
		$s_id = is_wp_error( $s ) ? (int) $s->get_error_data( 'term_exists' ) : (int) $s['term_id'];
		update_term_meta( $s_id, $marker, '1' );
		foreach ( array( 'Motylki', 'Biedronki', 'Słoneczko', 'Kubuś' ) as $plac ) {
			$p = wp_insert_term( 'PERF ' . $plac . ' ' . $sezon, 'product_cat', array( 'parent' => $s_id ) );
			$p_id = is_wp_error( $p ) ? (int) $p->get_error_data( 'term_exists' ) : (int) $p['term_id'];
			update_term_meta( $p_id, $marker, '1' );
			$kat[] = $p_id;
		}
	}
	$imiona = array( 'Zosia', 'Janek', 'Antoni', 'Pola', 'Gabriel', 'Lena', 'Kuba', 'Maja', 'Staś', 'Hania' );
	for ( $i = 1; $i <= 400; $i++ ) {
		$nazwa = sprintf( '%02d_%s_%s %s', $i % 60 + 1, strtoupper( substr( md5( (string) $i ), 0, 4 ) ), $imiona[ $i % 10 ], chr( 65 + $i % 26 ) );
		$prod  = new WC_Product_Simple();
		$prod->set_name( $nazwa );
		$prod->set_regular_price( '25' );
		$prod->set_category_ids( array( $kat[ $i % count( $kat ) ] ) );
		$prod->update_meta_data( $marker, '1' );
		$pid = $prod->save();
		$att = wp_insert_attachment( array( 'post_title' => $nazwa, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), 'pjo-perf/' . $i . '.jpg', $pid );
		update_post_meta( $att, $marker, '1' );
		wp_update_attachment_metadata( $att, array( 'width' => 4000, 'height' => 6000, 'file' => 'pjo-perf/' . $i . '.jpg', 'sizes' => array( 'thumbnail' => array( 'file' => $i . '-150x150.jpg', 'width' => 150, 'height' => 150, 'mime-type' => 'image/jpeg' ), 'large' => array( 'file' => $i . '-683x1024.jpg', 'width' => 683, 'height' => 1024, 'mime-type' => 'image/jpeg' ) ) ) );
		set_post_thumbnail( $pid, $att );
	}
	echo 'produkty: 400, kategorie: ' . ( count( $kat ) + 4 ) . PHP_EOL;
} elseif ( 'zamowienia' === $stage ) {
	$wycisz_haki();
	$od  = max( 1, (int) ( $args[1] ?? 1 ) );
	$ile = max( 1, (int) ( $args[2] ?? 100 ) );
	$produkty = array_map( 'intval', get_posts( array( 'post_type' => 'product', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => $marker, 'meta_value' => '1', 'orderby' => 'ID', 'order' => 'ASC' ) ) );
	if ( array() === $produkty ) {
		echo 'najpierw: produkty' . PHP_EOL;
		return;
	}
	$imiona   = array( 'Anna', 'Katarzyna', 'Magdalena', 'Joanna', 'Agnieszka', 'Monika', 'Ewa', 'Paulina', 'Tomasz', 'Piotr', 'Michał', 'Marta' );
	$nazwiska = array( 'Nowak', 'Kowalska', 'Wiśniewska', 'Wójcik', 'Kamińska', 'Lewandowska', 'Zielińska', 'Szymańska', 'Woźniak', 'Dąbrowska', 'Kozłowska', 'Jankowska', 'Mazur', 'Krawczyk', 'Piotrowska', 'Grabowska', 'Pawłowska', 'Michalska', 'Król', 'Wieczorek' );
	$wydruki  = array( '15x23cm (25 zł)', '20x30cm (35 zł)', '10x15cm (15 zł)', 'Wersja elektroniczna (35 zł)', 'Karta Folio BOX (45 zł)' );
	$t0 = microtime( true );
	for ( $n = $od; $n < $od + $ile; $n++ ) {
		mt_srand( 1000 + $n );
		// Ok. 6% zamówień w bieżącym miesiącu (sezon), reszta rozłożona na 24 miesiące.
		$dni = 0 === $n % 16 ? mt_rand( 0, (int) gmdate( 'j', $teraz ) - 1 ) : mt_rand( 0, 730 );
		$kiedy = $teraz - $dni * DAY_IN_SECONDS - mt_rand( 0, 86399 );
		$r = mt_rand( 1, 100 );
		$status = $dni > 60 ? ( $r <= 92 ? 'completed' : ( $r <= 96 ? 'cancelled' : ( $r <= 97 ? 'refunded' : 'processing' ) ) ) : ( $r <= 40 ? 'processing' : ( $r <= 65 ? 'on-hold' : ( $r <= 90 ? 'completed' : 'pending' ) ) );
		$rodzina = $n % 900; // 1500 zamówień, 900 rodzin → powtórki nazwisk i maili jak w prawdziwym sklepie.
		$order = new WC_Order();
		$order->set_billing_first_name( $imiona[ $rodzina % 12 ] );
		$order->set_billing_last_name( $nazwiska[ $rodzina % 20 ] . ( $rodzina > 240 ? '-' . ( $rodzina % 37 ) : '' ) );
		$order->set_billing_email( 'pjo-perf-' . $rodzina . '@example.com' );
		$order->set_billing_phone( '500' . sprintf( '%06d', $rodzina ) );
		$order->set_payment_method( mt_rand( 1, 10 ) <= 8 ? 'bacs' : 'cod' );
		$order->set_payment_method_title( 'bacs' === $order->get_payment_method() ? 'Przelew bankowy' : 'Za pobraniem' );
		$order->set_currency( 'PLN' );
		if ( mt_rand( 1, 100 ) <= 15 ) {
			$order->set_customer_note( mt_rand( 1, 3 ) === 1 ? 'Proszę o fakturę, NIP 1234563218' : 'Proszę o szybką wysyłkę' );
		}
		for ( $j = 0, $k = mt_rand( 1, 6 ); $j < $k; $j++ ) {
			$p    = wc_get_product( $produkty[ mt_rand( 0, count( $produkty ) - 1 ) ] );
			$qty  = mt_rand( 1, 3 );
			$item = new WC_Order_Item_Product();
			$item->set_product( $p );
			$item->set_quantity( $qty );
			$item->set_subtotal( 25 * $qty );
			$item->set_total( 25 * $qty );
			$item->add_meta_data( 'Wydruk odbitki', $wydruki[ mt_rand( 0, count( $wydruki ) - 1 ) ] );
			if ( mt_rand( 1, 4 ) === 1 ) {
				$item->add_meta_data( 'Ilość dodatkowych odbitek', (string) mt_rand( 1, 2 ) );
			}
			$order->add_item( $item );
		}
		$order->update_meta_data( $marker, '1' );
		$order->calculate_totals( false );
		$order->set_date_created( $kiedy );
		$order->set_status( $status );
		$order->save();
	}
	printf( "zamówienia %d–%d: %.1f s\n", $od, $od + $ile - 1, microtime( true ) - $t0 );
} elseif ( 'meta' === $stage ) {
	$ids   = $perf_ids();
	$tab   = $wpdb->prefix . 'fotozlecenia_order_meta';
	$banki = array( 'mBank', 'PKO BP', 'ING' );
	$wpdb->query( 'DELETE FROM ' . $tab . ' WHERE order_id IN (' . implode( ',', array_merge( array( 0 ), $ids ) ) . ')' );
	foreach ( array_chunk( $ids, 200 ) as $paczka ) {
		$wiersze = array();
		foreach ( $paczka as $id ) {
			mt_srand( $id );
			$fv   = mt_rand( 1, 100 ) <= 5 ? 1 : 0;
			$wiersze[] = $wpdb->prepare( '(%d,%s,%d,%s,%s,%s)', $id, mt_rand( 1, 100 ) <= 70 ? $banki[ $id % 3 ] : '', $fv, $fv ? 'Proszę o fakturę, NIP 1234563218' : '', mt_rand( 1, 100 ) <= 3 ? 'PACK-perf' . ( $id % 20 ) : '', mt_rand( 1, 100 ) <= 60 ? '26PERFW' . ( $id % 30 ) : '' );
		}
		$wpdb->query( "INSERT INTO {$tab} (order_id, bank_account, wants_invoice, customer_note_cached, pack_group, print_batch) VALUES " . implode( ',', $wiersze ) );
	}
	echo 'fotozlecenia_order_meta: ' . count( $ids ) . ' wierszy' . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	$ids = $perf_ids();
	$st  = array();
	foreach ( $ids as $id ) {
		$s        = wc_get_order( $id )->get_status();
		$st[ $s ] = ( $st[ $s ] ?? 0 ) + 1;
	}
	ksort( $st );
	$mies = count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'status' => array_keys( wc_get_order_statuses() ), 'date_created' => '>=' . gmdate( 'Y-m-01', $teraz ), 'meta_query' => array( array( 'key' => $marker, 'value' => '1' ) ) ) ) );
	echo 'zamówień: ' . count( $ids ) . ' | w tym miesiącu: ' . $mies . ' | statusy: ' . http_build_query( $st, '', ', ' ) . PHP_EOL;
	echo 'pozycji: ' . (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "woocommerce_order_items WHERE order_item_type='line_item' AND order_id IN (" . implode( ',', array_merge( array( 0 ), $ids ) ) . ')' ) . ' | produktów: ' . count( get_posts( array( 'post_type' => 'product', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => $marker ) ) ) . ' | meta pjo: ' . (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'fotozlecenia_order_meta WHERE order_id IN (' . implode( ',', array_merge( array( 0 ), $ids ) ) . ')' ) . PHP_EOL;
} elseif ( 'sprzataj' === $stage ) {
	$wycisz_haki();
	$ids = $perf_ids();
	$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'fotozlecenia_order_meta WHERE order_id IN (' . implode( ',', array_merge( array( 0 ), $ids ) ) . ')' );
	foreach ( $ids as $id ) {
		wc_get_order( $id )->delete( true );
	}
	$posty = get_posts( array( 'post_type' => array( 'product', 'attachment' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => $marker ) );
	foreach ( $posty as $pid ) {
		wp_delete_post( $pid, true );
	}
	$terminy = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'ids', 'meta_key' => $marker ) );
	foreach ( $terminy as $tid ) {
		wp_delete_term( $tid, 'product_cat' );
	}
	delete_transient( 'fotozlecenia_dup_clusters' );
	echo 'skasowane: zamówień ' . count( $ids ) . ', wpisów ' . count( $posty ) . ', kategorii ' . count( $terminy ) . ' | zostało zamówień serii: ' . count( $perf_ids() ) . PHP_EOL;
} else {
	echo 'użycie: produkty | zamowienia <od> <ile> | meta | stan | sprzataj' . PHP_EOL;
}
