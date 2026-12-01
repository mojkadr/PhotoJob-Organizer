<?php
/**
 * FotoZlecenia jako moduł FotoPanelu (2.2.0): opis modułu, zakładki, wybór menu dla administratora i pracownika.
 * Opis sprawdza też prawdziwy walidator rejestru rdzenia, gdy repo FotoPanelu leży obok (../fotopanel).
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-fotopanel.php';

$render = static function (): void {};
$opis   = FotoZlecenia_FotoPanel::opis( '2.2.0', '/wp/plugins/fotozlecenia/fotozlecenia.php', $render );

t_assert( 'opis: identyfikator modułu = slug wydań na serwerze aktualizacji', $opis['id'], 'fotozlecenia' );
t_assert( 'opis: plik wtyczki podany — rdzeń daje licencję i aktualizacje (jak FotoWybór)', $opis['file'], '/wp/plugins/fotozlecenia/fotozlecenia.php' );
t_assert( 'opis: wersja z wtyczki', $opis['version'], '2.2.0' );
t_assert( 'opis: bez własnego uprawnienia — strona modułu na `manage_options` jak menu FotoPanelu', array_key_exists( 'capability', $opis ), false );

$rejestr = dirname( __DIR__, 2 ) . '/fotopanel/fotopanel/includes/fotopanel-module-registry.php';
if ( is_file( $rejestr ) ) {
	require_once $rejestr;
	t_assert( 'opis przyjęty przez walidator rejestru FotoPanelu (API 1)', \FotoPanel\ModuleRegistry::validate( $opis, 1, array( 'fotowybor', 'fotodostep' ) ), null );
	t_assert( 'error: druga kopia FotoZleceń odrzucona przez rejestr', is_string( \FotoPanel\ModuleRegistry::validate( $opis, 14, array( 'fotozlecenia' ) ) ), true );
} else {
	echo "  --   walidator rejestru pominięty: brak repo FotoPanelu obok ($rejestr)\n";
}

t_assert( 'zakładka: Zamówienia po filtrach (`fotozlecenia-orders`) = Zamówienia', FotoZlecenia_FotoPanel::aktywna( 'fotozlecenia-orders' ), FotoZlecenia_FotoPanel::STRONA );
t_assert( 'zakładka: stary adres „Zamówienia z galerii” = Zamówienia (jedna lista od 2.4.0)', FotoZlecenia_FotoPanel::aktywna( 'fotozlecenia-galerie' ), FotoZlecenia_FotoPanel::STRONA );
t_assert( 'zakładki: bez osobnej „Zamówienia z galerii”; 2.6.0: „Stare zamówienia” zaraz po Zamówieniach; 2.8.0: „Aplikacja na telefon” przed Ustawieniami; 2.9.0: „Konto klienta” po Starych zamówieniach', array_values( FotoZlecenia_FotoPanel::ZAKLADKI ), array( 'Zamówienia', 'Stare zamówienia', 'Konto klienta', 'Raport księgowy', 'Aplikacja na telefon', 'Ustawienia', 'Przegląd' ) );
t_assert( 'stary adres zamówień z galerii schowany w menu FotoPanelu (inaczej druga pozycja „Zamówienia”)', in_array( 'fotozlecenia-galerie', FotoZlecenia_FotoPanel::SCHOWANE, true ), true );
t_assert( 'zakładka: obcy ekran = żadna', FotoZlecenia_FotoPanel::aktywna( 'fotowybor' ), '' );

$bez_menu = array_diff( array_keys( FotoZlecenia_FotoPanel::ZAKLADKI ), FotoZlecenia_FotoPanel::SCHOWANE, array( FotoZlecenia_FotoPanel::STRONA ) );
t_assert( 'każda zakładka poza stroną modułu schowana w menu FotoPanelu (bez dubli w menu)', array_values( $bez_menu ), array() );

t_assert( 'menu: administrator z FotoPanelem → menu FotoPanelu', FotoZlecenia_FotoPanel::rodzic_dla( true, true ), 'fotopanel' );
t_assert( 'menu: pracownik recepcji (nie widzi FotoPanelu) → własne menu FotoZleceń', FotoZlecenia_FotoPanel::rodzic_dla( true, false ), 'fotozlecenia' );
t_assert( 'menu: sklep bez FotoPanelu → własne menu FotoZleceń', FotoZlecenia_FotoPanel::rodzic_dla( false, true ), 'fotozlecenia' );
