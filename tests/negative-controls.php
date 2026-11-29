<?php
// Kontrole negatywne: podmień DOKŁADNY fragment kodu (musi wystąpić 1×), odpal testy, przywróć plik.
// Każdy przypadek odtwarza realną wadę — test MUSI paść. Brak liczników = kontrola nieważna, nigdy „nie pada”.
// Uruchomienie z katalogu repo:  php tests/negative-controls.php "<php>"
$repo  = getcwd();
$php   = $argv[1] ?? 'php';
$cases = array(
	array( 'includes/class-pjo-qnap-client.php', "        if ( is_array( \$fp ) ) {\n            return array(\n                'host'       => trim(", "        if ( false ) {\n            return array(\n                'host'       => trim(", 'NAS: przy FotoPanelu FotoZlecenia dalej logują się własnymi danymi (dwa miejsca na hasło)' ),
	array( 'includes/class-pjo-qnap-client.php', "                'password'   => (string) ( \$fp['password'] ?? '' ),", "                'password'   => '' !== (string) ( \$fp['password'] ?? '' ) ? (string) \$fp['password'] : (string) \$haslo_wlasne,", 'NAS: nieskonfigurowany FotoPanel po cichu zastąpiony starym hasłem FotoZleceń' ),
	array( 'includes/class-fz-fotopanel.php', "            'file'         => (string) \$file, // Licencja i aktualizacje — jak FotoWybór.\n", '', 'Moduł: bez pliku wtyczki — FotoZlecenia bez licencji i aktualizacji FotoPanelu' ),
	array( 'includes/class-fz-fotopanel.php', "return \$przyjety && \$widzi_fotopanel ? self::MENU : 'fotozlecenia';", "return \$przyjety ? self::MENU : 'fotozlecenia';", 'Moduł: pracownik recepcji wrzucony pod menu FotoPanelu, którego nie widzi' ),
	array( 'includes/class-fz-fotopanel.php', "        if ( 'fotozlecenia-orders' === \$strona || 'fotozlecenia-galerie' === \$strona ) {\n            return self::STRONA;\n        }\n", '', 'Moduł: po filtrze zamówień żadna zakładka nie jest aktywna' ),
	array( 'includes/class-fz-fotopanel.php', "'fotozlecenia-galerie', 'fotozlecenia-archiwum', 'fotozlecenia-accounting-report', 'fotozlecenia-settings' );", "'fotozlecenia-archiwum', 'fotozlecenia-accounting-report', 'fotozlecenia-settings' );", 'Moduł: stary adres „Zamówienia z galerii” jako druga pozycja „Zamówienia” w menu FotoPanelu' ),
	array( 'includes/class-pjo-duplicates.php', "\$email = strtolower( trim( (string) \$r['email'] ) );", "\$email = (string) \$r['email'];", 'Duble: „Anna@Example.com” i „anna@example.com” to różni klienci' ),
	array( 'includes/class-pjo-duplicates.php', "            if ( \$name === '' ) {\n                \$name = self::normalize_name( \$r['company'] );\n            }\n", '', 'Duble: zamówienia firmy bez imienia i nazwiska nie łączą się' ),
	array( 'includes/class-pjo-duplicates.php', "        \$name = preg_replace( '/\\s+/u', ' ', \$name );\n", '', 'Duble: „Anna  Nowak” (podwójna spacja z formularza) i „Anna Nowak” to różne osoby' ),
	array( 'includes/class-fz-migracja.php', "return (int) \$new_rows === 0 ? 'kopiuj' : 'jest';", "return 'kopiuj';", 'Migracja: kopia do tabeli, która ma już wiersze (dubluje dane FotoZleceń)' ),
	array( 'includes/class-fz-migracja.php', "return array_values( array_intersect( \$new, \$old ) );", "return \$old;", 'Migracja: kolumna starej tabeli, której nowa nie ma, w INSERT (kopia pada)' ),
	array( 'includes/class-fz-migracja.php', "'pjo_print_start_number', 'pjo_print_batch_seq' );", "'pjo_print_start_number' );", 'Migracja: licznik numerów wydruków nie przechodzi (numeracja paczek od nowa)' ),
	array( 'includes/class-pjo-activator.php', "            || false !== stripos( \$name, 'PhotoJob' );", "            || false;", 'Aktywacja: stary PhotoJob o zmienionej domenie zostaje włączony obok FotoZleceń' ),
	array( 'includes/class-pjo-activator.php', "return in_array( \$domain, array( 'fotozlecenia', 'photojob-organizer' ), true )", "return true", 'Aktywacja: wyłącza wszystkie wtyczki, także FotoPanel i Photo Access' ),
	array( 'includes/class-fz-galerie.php', "            if ( 'cyfrowa' === \$linia['rodzaj'] ) {", "            if ( false ) {", 'Galerie: wersja cyfrowa drukowana jak odbitka' ),
	array( 'includes/class-fz-galerie.php', "if ( preg_match( '/(\\d+)\\s*[x×]\\s*(\\d+)/u', \$nazwa, \$m ) ) {", "if ( preg_match( '/(\\d+)\\s*x\\s*(\\d+)/u', \$nazwa, \$m ) ) {", 'Galerie: „15×23” (znak mnożenia z cennika) nie trafia do folderu 15x23 obok zamówień WooCommerce' ),
	array( 'includes/class-fz-galerie.php', "'source_dir'      => rtrim( rtrim( (string) \$zam['folder'], '/' ) . '/' . dirname( \$plik ), '/.' ),", "'source_dir'      => (string) \$zam['folder'],", 'Galerie: kopia szuka zdjęcia w folderze sesji zamiast w podfolderze dziecka' ),
	array( 'includes/class-fz-galerie.php', "        if ( ! \$nonce_ok ) {\n            return 'Formularz wygasł — odśwież stronę i potwierdź jeszcze raz.';\n        }\n", '', 'Galerie: potwierdzenie wpłaty bez ważnego formularza (nonce)' ),
	array( 'includes/class-fz-galerie-druk.php', "            if ( true === \$client->exists( \$cel ) ) {", "            if ( false ) {", 'Galerie: powtórka paczki kopiuje pliki drugi raz' ),
	array( 'includes/class-fz-galerie.php', "\$wzor = '/(?:zam[oó]wieni\\w*|nr|numer)\\.?\\s*[:#]?\\s*' . preg_quote(", "\$wzor = '/(?<!\\d)' . preg_quote(", 'Galerie: goły numer kasy (11) łapie się na numer rachunku albo datę w wyciągu' ),
	array( 'includes/class-pjo-print-batch.php', "            if ( preg_match( '/^G?[1-9]\\d*\$/', \$id ) ) {", "            if ( ctype_digit( \$id ) && \$id !== '0' ) {", 'Paczka: zamówienia z galerii (G12) gubione w rekordzie paczki' ),
	array( 'includes/class-fz-lista.php', "            if ( 'woo' === \$z['kasa'] ) {", "            if ( false ) {", 'Lista: zamówienie z galerii z kasy Woo dwa razy na liście (wiersz sklepu i osobny)' ),
	array( 'includes/class-fz-lista.php', "        if ( '1' === (string) ( \$f['wants_invoice'] ?? '' ) ) {\n            return false;\n        }\n", '', 'Lista: filtr „chce FV” pokazuje zamówienia z galerii (nie mają FV)' ),
	array( 'includes/class-fz-lista.php', "( null === \$gorna || \$ts < \$gorna )", "( null === \$gorna || \$ts <= \$gorna )", 'Lista: zamówienie z galerii na granicy stron pokazane na dwóch stronach' ),
	array( 'includes/class-fz-lista.php', "        foreach ( array_slice( \$galerie, \$i ) as \$z ) {\n            \$out[] = array( 'typ' => 'galeria', 'dane' => \$z );\n        }\n", '', 'Lista: zamówienia z galerii starsze od zamówień sklepu na stronie znikają' ),
	array( 'includes/class-fz-lista.php', "        if ( '' !== \$status && ( self::STATUS_WC[ \$status ] ?? '' ) !== \$z['status'] ) {", "        if ( false ) {", 'Lista: filtr statusu nie działa na zamówieniach z galerii' ),
	array( 'includes/class-fz-miniatury.php', "return 'd' === \$raw ? 'd' : 'm';", "return (string) \$raw;", 'Miniatury: wielkość z adresu trafia do nazwy pliku (ścieżka z adresu na dysku)' ),
	array( 'includes/class-fz-miniatury.php', "sha1( rtrim( (string) \$dir, '/' ) . '/' . (string) \$file )", "sha1( (string) \$file )", 'Miniatury: ten sam IMG_0412 z dwóch sesji pokazuje cudze zdjęcie' ),
	array( 'includes/class-fz-miniatury.php', "! is_array( \$wpis ) || '' === (string) ( \$wpis['dir'] ?? '' ) || ", "! is_array( \$wpis ) || ", 'Miniatury: wpis indeksu bez folderu → pobieranie z NAS-a pustej ścieżki' ),
	array( 'includes/class-fz-fotopanel.php', " || 'fotozlecenia-galerie' === \$strona", '', 'Moduł: stary adres zamówień z galerii bez aktywnej zakładki' ),
	array( 'includes/class-fz-lista.php', "            return \$a . '...' . \$b;", "            return '>=' . \$a . '...' . \$b;", 'Lista: zakres dat w zapisie, który Woo pomija (filtr Od/Do nie działa — jak do 2.3.0)' ),
	array( 'includes/class-fz-lista.php', "&& checkdate( (int) \$m[2], (int) \$m[3], (int) \$m[1] )", '', 'Lista: nieistniejąca data (31.02) przesuwa granicę zakresu na marzec' ),
	array( 'includes/class-fz-lista.php', "        foreach ( \$galerie['bledy'] as \$numer => \$powod ) {\n            \$czesci[] = sprintf( 'Nie usunięto zamówienia z galerii #%s: %s', \$numer, \$powod );\n        }\n", '', 'Usuwanie: odmowa kasy (opłacone zamówienie FC) przemilczana — fotograf myśli, że usunął' ),
	array( 'includes/class-fz-lista.php', " (przywrócisz w WooCommerce → Zamówienia → Kosz).", '.', 'Usuwanie: brak informacji, że zamówienie sklepu da się przywrócić z kosza' ),
	// 2.6.0 — stare zamówienia (archiwum) i raport ze wszystkich źródeł.
	array( 'includes/class-fz-archiwum.php', " + ( (int) \$ulamek[2] >= 5 ? 1 : 0 );", ';', 'Archiwum: kwota bez zaokrąglenia (10,005 zł = 10,00)' ),
	array( 'includes/class-fz-archiwum.php', " && '_' !== \$k[0]", '', 'Archiwum: ukryte pola pozycji (hasło dostępu do zdjęć) trafiają do archiwum' ),
	array( 'includes/class-fz-archiwum.php', "} elseif ( \$znane[ \$w['numer'] ] !== \$w['skrot'] ) {", '} elseif ( false ) {', 'Archiwum: zmiana w starym sklepie (wpłata) nie wchodzi przy ponownym wgraniu' ),
	array( 'includes/class-fz-archiwum.php', "return '' === \$lokalny ? (string) ( \$w['status'] ?? '' ) : \$lokalny;", "return (string) ( \$w['status'] ?? '' );", 'Archiwum: status zmieniony w FotoZleceniach przegrywa ze starym sklepem' ),
	array( 'includes/class-fz-archiwum.php', "if ( '' !== \$status && self::status( \$w ) !== \$status ) {", "if ( '' !== \$status && (string) \$w['status'] !== \$status ) {", 'Archiwum: filtr statusu listy patrzy na stary status zamiast zmienionego' ),
	array( 'includes/class-fz-archiwum-paczki.php', "return hash_equals( \$sumy[ self::PLIK ], (string) \$suma ) ? '' :", "return true ? '' :", 'Paczka: niepełna kopia (inna suma) wgrywa się' ),
	array( 'includes/class-fz-archiwum-paczki.php', "return 1 === preg_match( '/^\\d{8}-\\d{6}\$/', (string) \$nazwa );", "return 1 === preg_match( '/\\d{8}-\\d{6}/', (string) \$nazwa );", 'Paczka: nazwa z „../” albo przerwany eksport „.w-toku” przyjęte' ),
	array( 'includes/class-fz-galerie.php', " || 'woo' === ( \$z['kasa'] ?? '' )", '', 'Raport: zamówienie z galerii zapłacone w kasie Woo liczone drugi raz' ),
	array( 'includes/class-fz-archiwum.php', "html_entity_decode( strip_tags( (string) \$html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' )", "(string) \$html", 'Archiwum: HTML ceny z WAPF w opcjach pozycji (2.6.1)' ),
);
$dead = 0;
foreach ( $cases as [ $rel, $from, $to, $label ] ) {
	$file = "$repo/$rel";
	$orig = (string) file_get_contents( $file );
	$n    = substr_count( $orig, $from );
	if ( 1 !== $n ) {
		++$dead;
		echo "!! $label: fragment wystąpił {$n}× (oczekiwano 1) — kontrola NIEWAŻNA\n";
		continue;
	}
	file_put_contents( $file, str_replace( $from, $to, $orig ) );
	$out = (string) shell_exec( "$php tests/run.php 2>&1" );
	file_put_contents( $file, $orig );
	if ( ! preg_match( '/(\d+) OK, (\d+) FAIL/', $out, $m ) ) {
		++$dead;
		echo "!! KONTROLA NIEWAŻNA (testy nie ruszyły) — $label: " . substr( trim( $out ), 0, 160 ) . "\n";
		continue;
	}
	echo ( $m[2] > 0 ? 'OK  test pada' : '!! TEST NIE PADA' ) . " — $label ({$m[1]} OK, {$m[2]} FAIL)\n";
	$dead += $m[2] > 0 ? 0 : 1;
}
exit( $dead > 0 ? 1 : 0 );
