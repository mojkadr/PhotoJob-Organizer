<?php
/**
 * Ładowane przez `wp --require=~/perf-tylko-odczyt.php …` PRZED WordPressem (tylko na stronach z prawdziwymi danymi):
 * - blokada zapisu na CAŁY proces, także start wtyczek: filtr `query` wpięty jako hak wstępny (WP_Hook
 *   build_preinitialized_hooks) — przechodzi tylko SELECT / SHOW / SET, reszta zatrzymana i policzona;
 * - tryb kokpitu (WP_ADMIN), żeby wtyczki zachowywały się jak w panelu (np. wc_change_term_counts działa tylko poza nim);
 * - znacznik czasu startu do pomiaru, ile trwa uruchomienie WordPressa z wtyczkami.
 */

define( 'WP_ADMIN', true );
$GLOBALS['pjo_ro_start']       = microtime( true );
$GLOBALS['pjo_ro_zablokowane'] = array();
$GLOBALS['wp_filter']['query'][ PHP_INT_MAX ][] = array(
	'function'      => static function ( $q ) {
		if ( preg_match( '/^\s*(SELECT|SHOW|SET)\b/i', (string) $q ) ) {
			return $q;
		}
		$GLOBALS['pjo_ro_zablokowane'][] = substr( preg_replace( '/\s+/', ' ', (string) $q ), 0, 80 );
		return '';
	},
	'accepted_args' => 1,
);
