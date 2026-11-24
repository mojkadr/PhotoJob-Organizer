<?php
/**
 * PhotoJob Organizer → FotoZlecenia: nowe nazwy opcji i tabel, decyzja o kopii tabeli (nic nie nadpisujemy),
 * kolumny wspólne (stara wersja tabeli mogła mieć mniej kolumn), rodzina wtyczek do wyłączenia przy aktywacji.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/class-fz-migracja.php';
require_once __DIR__ . '/../includes/class-pjo-activator.php';

t_assert( 'nowe nazwy: opcje, tabele i rola dostają przedrostek fotozlecenia_', array_map( array( 'FotoZlecenia_Migration', 'new_name' ), array( 'pjo_settings_qnap', 'pjo_print_batch_seq', 'pjo_order_meta', 'pjo_worker' ) ), array( 'fotozlecenia_settings_qnap', 'fotozlecenia_print_batch_seq', 'fotozlecenia_order_meta', 'fotozlecenia_worker' ) );
t_assert( 'error: nazwa bez starego przedrostka (np. metadane zamówień _pjo_) bez zmian', array( FotoZlecenia_Migration::new_name( '_pjo_manual_order' ), FotoZlecenia_Migration::new_name( 'woocommerce_x' ) ), array( '_pjo_manual_order', 'woocommerce_x' ) );
t_assert( 'licznik numerów wydruków i hasło NAS-a (w opcji QNAP) są na liście kopiowanych opcji', array_values( array_intersect( array( 'pjo_print_batch_seq', 'pjo_settings_qnap' ), FotoZlecenia_Migration::OPTIONS ) ), array( 'pjo_print_batch_seq', 'pjo_settings_qnap' ) );
t_assert( 'wszystkie 5 tabel PhotoJoba na liście kopii', count( FotoZlecenia_Migration::TABLES ), 5 );

t_assert( 'tabela: stara z wierszami, nowa pusta → kopiuj', FotoZlecenia_Migration::table_decision( true, 12, 0 ), 'kopiuj' );
t_assert( 'error: nowa ma już wiersze → nic nie nadpisujemy („jest”)', FotoZlecenia_Migration::table_decision( true, 12, 3 ), 'jest' );
t_assert( 'error: starej tabeli nie ma (świeża instalacja) → „brak”', FotoZlecenia_Migration::table_decision( false, 0, 0 ), 'brak' );
t_assert( 'stara pusta → „pusta” (nie ma czego kopiować)', FotoZlecenia_Migration::table_decision( true, 0, 0 ), 'pusta' );

t_assert( 'kolumny wspólne w kolejności nowej tabeli, kolumna tylko w nowej pominięta', FotoZlecenia_Migration::common_columns( array( 'order_id', 'bank_account', 'production_status' ), array( 'order_id', 'production_status', 'bank_account', 'pack_group' ) ), array( 'order_id', 'production_status', 'bank_account' ) );
t_assert( 'error: kolumna tylko w starej tabeli nie trafia do INSERT (nowa by jej nie przyjęła)', FotoZlecenia_Migration::common_columns( array( 'order_id', 'stara_kolumna' ), array( 'order_id' ) ), array( 'order_id' ) );

t_assert( 'rodzina do wyłączenia: stary PhotoJob (nazwa albo domena) i druga kopia FotoZleceń', array( FotoZlecenia_Activator::is_same_family( array( 'Name' => 'PhotoJob Organizer', 'TextDomain' => 'photojob-organizer' ) ), FotoZlecenia_Activator::is_same_family( array( 'Name' => 'Coś', 'TextDomain' => 'photojob-organizer' ) ), FotoZlecenia_Activator::is_same_family( array( 'Name' => 'FotoZlecenia', 'TextDomain' => 'fotozlecenia' ) ), FotoZlecenia_Activator::is_same_family( array( 'Name' => 'PhotoJob Organizer (kopia)', 'TextDomain' => '' ) ) ), array( true, true, true, true ) );
t_assert( 'error: inne wtyczki Mój Kadr (FotoPanel, FotoWybór, Photo Access) nie są wyłączane', array( FotoZlecenia_Activator::is_same_family( array( 'Name' => 'FotoPanel', 'TextDomain' => 'fotopanel' ) ), FotoZlecenia_Activator::is_same_family( array( 'Name' => 'FotoWybór', 'TextDomain' => 'fotowybor' ) ), FotoZlecenia_Activator::is_same_family( array( 'Name' => 'Photo Access', 'TextDomain' => 'auto-download-access' ) ) ), array( false, false, false ) );
