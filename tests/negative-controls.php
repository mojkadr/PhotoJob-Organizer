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
	array( 'includes/class-fz-fotopanel.php', "'fotozlecenia-galerie', 'fotozlecenia-archiwum', 'fotozlecenia-accounting-report', 'fotozlecenia-konto', 'fotozlecenia-aplikacja', 'fotozlecenia-settings' );", "'fotozlecenia-archiwum', 'fotozlecenia-accounting-report', 'fotozlecenia-konto', 'fotozlecenia-aplikacja', 'fotozlecenia-settings' );", 'Moduł: stary adres „Zamówienia z galerii” jako druga pozycja „Zamówienia” w menu FotoPanelu' ),
	array( 'includes/class-pjo-duplicates.php', "\$email = strtolower( trim( (string) \$r['email'] ) );", "\$email = (string) \$r['email'];", 'Duble: „Anna@Example.com” i „anna@example.com” to różni klienci' ),
	array( 'includes/class-pjo-duplicates.php', "            if ( \$name === '' ) {\n                \$name = self::normalize_name( \$r['company'] );\n            }\n", '', 'Duble: zamówienia firmy bez imienia i nazwiska nie łączą się' ),
	array( 'includes/class-pjo-duplicates.php', "        \$name = preg_replace( '/\\s+/u', ' ', \$name );\n", '', 'Duble: „Anna  Nowak” (podwójna spacja z formularza) i „Anna Nowak” to różne osoby' ),
	array( 'includes/class-fz-migracja.php', "return (int) \$new_rows === 0 ? 'kopiuj' : 'jest';", "return 'kopiuj';", 'Migracja: kopia do tabeli, która ma już wiersze (dubluje dane FotoZleceń)' ),
	array( 'includes/class-fz-migracja.php', "return array_values( array_intersect( \$new, \$old ) );", "return \$old;", 'Migracja: kolumna starej tabeli, której nowa nie ma, w INSERT (kopia pada)' ),
	array( 'includes/class-fz-migracja.php', "'pjo_print_start_number', 'pjo_print_batch_seq' );", "'pjo_print_start_number' );", 'Migracja: licznik numerów wydruków nie przechodzi (numeracja paczek od nowa)' ),
	array( 'includes/class-pjo-activator.php', "            || false !== stripos( \$name, 'PhotoJob' );", "            || false;", 'Aktywacja: stary PhotoJob o zmienionej domenie zostaje włączony obok FotoZleceń' ),
	array( 'includes/class-pjo-activator.php', "return in_array( \$domain, array( 'fotozlecenia', 'photojob-organizer' ), true )", "return true", 'Aktywacja: wyłącza wszystkie wtyczki, także FotoPanel i Photo Access' ),
	array( 'includes/class-fz-galerie.php', "            if ( 'cyfrowa' === \$linia['rodzaj'] ) {", "            if ( false ) {", 'Galerie: wersja cyfrowa drukowana jak odbitka' ),
	array( 'includes/class-fz-galerie.php', "const ROZMIAR     = '/(\\d+)\\s*[x×]\\s*(\\d+)/u';", "const ROZMIAR     = '/(\\d+)\\s*x\\s*(\\d+)/u';", 'Galerie: „15×23” (znak mnożenia z cennika) nie trafia do folderu 15x23 obok zamówień WooCommerce' ),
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
	// 2.7.0 — wiadomości do klienta.
	array( 'includes/class-fz-wiadomosci.php', "const CEL     = '/^(woo|galeria):([1-9]\\d{0,18})\\z/';", "const CEL     = '/^(woo|galeria):(\\d+)\$/';", 'Wiadomości: zamówienie 0 i „galeria:7⏎” z formularza przyjęte' ),
	array( 'includes/class-fz-wiadomosci.php', "        if ( '' === trim( (string) \$tresc ) ) {\n            return 'Wpisz treść wiadomości.';\n        }\n", '', 'Wiadomości: pusty mail do klienta' ),
	array( 'includes/class-fz-wiadomosci.php', "        if ( \$dlugosc > self::MAX ) {", "        if ( false ) {", 'Wiadomości: treść ponad limit idzie do bazy i do maila' ),
	array( 'includes/class-fz-wiadomosci.php', "return '' === (string) \$email ? 'To zamówienie nie ma adresu e-mail klienta — napisz z poczty albo zadzwoń.' : null;", 'return null;', 'Wiadomości: wysyłka bez adresu (mail donikąd, w historii „wysłano”)' ),
	array( 'includes/class-fz-wiadomosci.php', "nl2br( self::e( trim( \$akapit ) ), false )", "nl2br( trim( \$akapit ), false )", 'Wiadomości: HTML z formularza (link, skrypt) w mailu do klienta' ),
	array( 'includes/class-fz-wiadomosci.php', "preg_split( '/\\R\\s*\\R/u', trim( (string) \$tresc ) )", "array( trim( (string) \$tresc ) )", 'Wiadomości: cała treść w jednym akapicie (puste linie znikają)' ),
	array( 'includes/class-fz-wiadomosci.php', "nl2br( self::e( \$w['tresc'] ), false )", "nl2br( \$w['tresc'], false )", 'Wiadomości: treść w historii panelu jako HTML (XSS w kokpicie)' ),
	array( 'includes/class-fz-wiadomosci.php', "' · <span class=\"fz-wiad-blad\">nie wysłano — błąd poczty</span>'", "''", 'Wiadomości: niewysłana wiadomość w historii bez śladu, że nie wyszła' ),
	array( 'includes/class-fz-wiadomosci.php', "\$t = preg_replace( '/[^\\P{Cc}\\n\\t]/u', '', str_replace( array( \"\\r\\n\", \"\\r\" ), \"\\n\", \$raw ) );", "\$t = str_replace( array( \"\\r\\n\", \"\\r\" ), \"\\n\", \$raw );", 'Wiadomości: znaki sterujące i zły UTF-8 z formularza w mailu' ),
	array( 'includes/class-fz-wiadomosci.php', "\$t = preg_replace( '/[^\\P{Cc}\\n\\t]/u', '', str_replace( array( \"\\r\\n\", \"\\r\" ), \"\\n\", \$raw ) );", "\$t = preg_replace( '/[^\\P{Cc}\\n\\t]/u', '', \$raw );", 'Wiadomości: entery z Windows (\\r\\n) w treści — podwójne odstępy w mailu' ),
	// 2.9.0 — konto klienta.
	array( 'includes/class-fz-konto.php', "return array( 'typ' => 'email', 'wartosc' => mb_strtolower( \$q ) );", "return array( 'typ' => 'email', 'wartosc' => \$q );", 'Konto: e-mail z wielkimi literami nie znajduje konta (Anna@… ≠ anna@…)' ),
	array( 'includes/class-fz-konto.php', "        if ( 1 === preg_match( '/\\bvar\\s+ERR_CODE\\s*=\\s*\"[^\"]+\"/', \$html ) ) {\n            return 'nie-istnieje';\n        }\n", "", 'Konto: strona QNAP z ERR_CODE uznana za działający link' ),
	array( 'includes/class-fz-konto.php', "return '' === \$m[1] ? 'nie-istnieje' : 'dziala';", "return 'dziala';", 'Konto: martwy link QNAP (pusty SSID) pokazany jako „działa”' ),
	array( 'includes/class-fz-konto.php', "if ( 200 !== (int) \$kod_http || ! is_string( \$html ) ) {", "if ( ! is_string( \$html ) ) {", 'Konto: odpowiedź 404 / brak odpowiedzi NAS-a oceniana jak strona linku' ),
	array( 'includes/class-fz-konto.php', "\$uwagi[] = \$konto_z_emailem ? 'Kupione bez logowania", "\$uwagi[] = false ? 'Kupione bez logowania", 'Konto: zakup bez logowania przy istniejącym koncie opisany jak zwykły gość' ),
	array( 'includes/class-fz-konto.php', "\$uwagi[] = \$konto_z_emailem ? 'Złożone bez logowania", "\$uwagi[] = false ? 'Złożone bez logowania", 'Konto: nowe zamówienie bez logowania przy istniejącym koncie opisane jak zakup gościa' ),
	array( 'includes/class-fz-konto.php', "        if ( ! \$na_koncie ) {", "        if ( false ) {", 'Konto: nowe zamówienie spoza konta bez ostrzeżenia (fotograf odpisze „masz na koncie”)' ),
	array( 'includes/class-fz-konto.php', "'widoczne' => (bool) \$na_koncie,", "'widoczne' => true,", 'Konto: nowe zamówienie spoza konta oznaczone jako widoczne' ),
	array( 'includes/class-fz-konto.php', "        if ( 'cancelled' === \$status ) {\n            \$uwagi[] = 'Zamówienie anulowane.';\n        } elseif", "        if", 'Konto: anulowane zamówienie z prośbą o ponowienie wydania cyfrowej' ),
	array( 'includes/class-fz-konto.php', "'widoczne'   => \$widac && \$konto && \$ma_cos,", "'widoczne'   => \$widac && \$ma_cos,", 'Konto: zamówienie gościa oznaczone jako widoczne w „Moich zdjęciach”' ),
	array( 'includes/class-fz-konto.php', "} elseif ( \$jest_galeria && '' !== (string) ( \$i['url'] ?? '' ) ) {", "} elseif ( '' !== (string) ( \$i['url'] ?? '' ) ) {", 'Konto: zdjęcia z linkiem przy pozycji, ale bez galerii, liczone jako dostępne (klient ich nie widzi)' ),
	array( 'includes/class-fz-konto.php', "        if ( array() !== \$z['bez_pliku'] ) {\n            \$uwagi[] = count( \$z['bez_pliku'] ) . ' zdj. bez pliku (były na Dysku Google) — klient ich nie dostanie, dopóki nie trafią na QNAP.';\n        }\n", "", 'Konto: zdjęcia z Dysku Google bez pliku przemilczane' ),
	array( 'includes/class-fz-konto.php', "'aktywny'    => \$ma_cos && \$do > \$now,", "'aktywny'    => \$ma_cos,", 'Konto: wygasły dostęp starego sklepu pokazany jako aktywny' ),
	array( 'includes/class-fz-konto.php', "} elseif ( \$cyfrowa && 'active' !== \$klucz ) {", "} elseif ( 'active' !== \$klucz ) {", 'Konto: uwaga o niewydanej cyfrowej przy zamówieniu samych odbitek' ),
	array( 'includes/class-fz-konto.php', "\$n += null === \$w['galeria'] || in_array( \$w['galeria']['url'], \$martwe, true ) ? 0 : count( \$w['galeria']['zdjecia'] );", "\$n += null === \$w['galeria'] ? 0 : count( \$w['galeria']['zdjecia'] );", 'Konto: zdjęcia za martwym linkiem QNAP liczone jako do pobrania' ),
	array( 'includes/class-fz-konto.php', "\$n += 'cyfrowa' === \$l['rodzaj'] && ! in_array(", "\$n += ! in_array(", 'Konto: odbitki liczone jako zdjęcia do pobrania z konta' ),
	array( 'includes/class-fz-konto.php', "        return array() !== \$slowa;\n", "        return true;\n", 'Konto: puste zapytanie pasuje do każdej osoby' ),
	// 2.8.0 — aplikacja na telefon.
	array( 'includes/class-fz-aplikacja.php', "const ALFABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';", "const ALFABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';", 'Aplikacja: kod parowania z O/0 i I/1/L (pomyłki przy przepisywaniu)' ),
	array( 'includes/class-fz-aplikacja.php', "preg_match( '/^[0-9a-f]{64}\\z/', \$token )", "preg_match( '/^[0-9a-f]{64}\$/', \$token )", 'Aplikacja: token z doklejonym enterem przyjęty' ),
	array( 'includes/class-fz-aplikacja.php', "\$p = \$dzis->modify( 'first day of previous month' );", "\$p = \$dzis->modify( '-1 month' );", 'Aplikacja: „poprzedni miesiąc” 31 marca = marzec (przychód z niewłaściwego okresu)' ),
	array( 'includes/class-fz-aplikacja.php', "null === \$a || null === \$b || \$a > \$b || ", "null === \$a || null === \$b || ", 'Aplikacja: zakres odwrotny (od > do) przyjęty' ),
	array( 'includes/class-fz-aplikacja.php', " || \$a->diff( \$b )->days > self::ZAKRES_MAX_DNI", '', 'Aplikacja: zakres przychodu bez limitu dni (wiele lat zamówień w jednym żądaniu)' ),
	array( 'includes/class-fz-aplikacja.php', " && checkdate( (int) \$m[2], (int) \$m[3], (int) \$m[1] ) ?", ' ?', 'Aplikacja: 31 lutego w zakresie przychodu przyjęte' ),
	array( 'includes/class-fz-aplikacja.php', "\$kwota += (int) round( (float) ( \$w['total_gross'] ?? 0 ) * 100 );", "\$kwota += (int) ( (float) ( \$w['total_gross'] ?? 0 ) * 100 );", 'Aplikacja: grosze obcięte zamiast zaokrąglone (0,29 zł = 28 gr)' ),
	array( 'includes/class-fz-aplikacja.php', "\$sztuk  += 'pakiet' === ( \$l['rodzaj'] ?? '' ) ? 0 : (int) ( \$l['sztuki'] ?? 0 );", "\$sztuk  += (int) ( \$l['sztuki'] ?? 0 );", 'Aplikacja: cena pakietu liczona jako sztuka zdjęcia' ),
	array( 'includes/class-fz-aplikacja.php', "            'pozycji' => \$sztuk,\n        );", "            'pozycji' => \$sztuk,\n        ) + \$z;", 'Aplikacja: do telefonu idą folder i pliki zdjęć z NAS-a' ),
	// 2.10.0 — pakowanie zamówień z galerii.
	array( 'includes/class-fz-galerie.php', "return '' === \$format || preg_match( self::ROZMIAR, \$nazwa ) ? \$nazwa : \$nazwa . ' ' . \$format;", 'return $nazwa;', 'Pakowanie: format z cennika pominięty (samo „Odbitka” bez rozmiaru)' ),
	array( 'includes/class-fz-galerie.php', "return '' === \$format || preg_match( self::ROZMIAR, \$nazwa ) ? \$nazwa : \$nazwa . ' ' . \$format;", "return '' === \$format ? \$nazwa : \$nazwa . ' ' . \$format;", 'Pakowanie: rozmiar dopisany drugi raz („Odbitka 20x30 20×30”)' ),
	array( 'includes/class-fz-galerie.php', "if ( '' !== \$format && self::W_PAKIECIE === substr( \$nazwa, -strlen( self::W_PAKIECIE ) ) ) {", 'if ( false ) {', 'Pakowanie: format składnika pakietu za „(w pakiecie)”' ),
	array( 'includes/class-fz-galerie.php', '$pozycja = self::nazwa_pozycji( $linia );', "\$pozycja = \$linia['nazwa'];", 'Druk: „Odbitka” bez rozmiaru trafia do folderu „Odbitka” zamiast Wydruk odbitki/15x23' ),
	array( 'admin/class-fz-lista-galerie.php', "\$kwota = isset( \$zd['kwota'] ) ? ' — ' . self::zl( \$zd['kwota'] ) : '';", "\$kwota = '';", 'Pakowanie: brak kwoty przy zdjęciu' ),
	array( 'admin/class-fz-lista-galerie.php', "\$tekst = 'cyfrowa' === \$l['rodzaj'] ? __( 'Wersja elektroniczna', 'fotozlecenia' ) . ': ' . \$nazwa : \$nazwa;", '$tekst = $nazwa;', 'Pakowanie: wersja cyfrowa nieodróżniona od odbitki („JPG” bez „Wersja elektroniczna”)' ),
	array( 'admin/class-fz-lista-galerie.php', "        return \$tekst . ' (' . self::zl(", "        return \$tekst; ' (' . self::zl(",'Pakowanie: brak ceny pozycji przy rodzaju' ),
	array( 'admin/class-fz-lista-galerie.php', "<strong>' . esc_html( \$nazwa ) . '</strong> × '", "<strong>' . \$nazwa . '</strong> × '", 'Pakowanie: nazwa pliku bez escapowania (HTML z nazwy pliku w panelu)' ),
	array( 'admin/class-fz-lista-galerie.php', "        if ( '' !== \$email ) {", '        if ( false ) {', 'Lista: e-mail klienta z galerii nie trafia do kolumny kontaktu' ),
	// 2.11.0 — telefon klienta z kasy galerii (API zleceń 6).
	array( 'admin/class-fz-lista-galerie.php', "        if ( '' !== \$telefon ) {", '        if ( false ) {', 'Lista: telefon klienta z kasy nie trafia do kolumny kontaktu' ),
	array( 'admin/class-fz-lista-galerie.php', "esc_attr( (string) preg_replace( '/[^\\d+]/', '', \$telefon ) )", 'esc_attr( $telefon )', 'Lista: w adresie tel: spacje i HTML z pola telefonu' ),
	array( 'admin/class-fz-lista-galerie.php', "'\" data-fz-telefon>' . esc_html( \$telefon ) . '</a>'", "'\" data-fz-telefon>' . \$telefon . '</a>'", 'Lista: telefon z kasy bez escapowania (HTML z formularza w panelu)' ),
	array( 'admin/class-fz-lista-galerie.php', "\$telefon = trim( (string) ( \$z['telefon'] ?? '' ) );", "\$telefon = (string) ( \$z['telefon'] ?? '' );", 'Lista: pole telefonu ze spacjami pokazane jako pusty link zamiast „—”' ),
	array( 'admin/class-fz-lista-galerie.php', "\$html .= array() === \$l['zdjecia'] ? self::pozycja_html( \$l ) : self::zdjecia_html( \$l );", "\$html .= array() === \$l['zdjecia'] ? '' : self::zdjecia_html( \$l );", 'Pakowanie: dodatek bez zdjęcia (pudełko) znika z listy' ),
	// 2.12.0 — odpowiedzi klientów z Gmaila: dekodowanie maila, klient IMAP, dopasowanie, panel.
	array( 'includes/class-fz-mime.php', '\'/^(?:napisał\(a\)|napisała|napisał|wrote)\s*:\s*$/mu\',', '', 'Mime: Gmail zawija „… <biuro@…>⏎napisał(a):” — cały cytat zostaje w historii' ),
	array( 'includes/class-fz-mime.php', 'return false === $p ? 0 : $p + 1;', 'return $poz;', 'Mime: po cięciu na zawiniętym „napisał(a):” zostaje linia z datą i adresem sklepu' ),
	array( 'includes/class-fz-mime.php', '\'/^>.*\n>/m\'', '\'/^>/m\'', 'Mime: jedna linia klienta zaczęta od „>” („> 50 zł”) ucina resztę odpowiedzi' ),
	array( 'includes/class-fz-mime.php', '\'/^.*[@\d].*\b(?:napisał', '\'/^.*\b(?:napisał', 'Mime: zdanie klienta „Jak pani napisała:” brane za początek cytatu' ),
	array( 'includes/class-fz-mime.php', '            return mb_convert_encoding( $s, \'UTF-8\', $cs );', '            return mb_scrub( $s, \'UTF-8\' );', 'Mime: ISO-8859-2 bez konwersji — „Prosz? o faktur?”' ),
	array( 'includes/class-fz-mime.php', '$u = @iconv( $cs, \'UTF-8\', $s );', '$u = false;', 'Mime: Windows-1250 z Outlooka (mbstring go nie zna) bez polskich liter' ),
	array( 'includes/class-fz-mime.php', ' || 0 === stripos( $h[\'content-disposition\'] ?? \'\', \'attachment\' )', '', 'Mime: załącznik .txt pokazany jako treść odpowiedzi' ),
	array( 'includes/class-fz-mime.php', '$glebokosc >= self::GLEBOKOSC', 'false', 'Mime: zagnieżdżanie multipart bez limitu' ),
	array( 'includes/class-fz-mime.php', '(?:gmail_quote|type="cite"|divRplyFwdMsg|appendonsend)', '(?:nic_takiego)', 'Mime: mail tylko w HTML — cytat Gmaila (data, „napisał(a):”) w treści' ),
	array( 'includes/class-fz-mime.php', '(string) preg_replace( \'/\n[ \t]+/\', \' \', $glowa )', '$glowa', 'Mime: zawinięty temat urwany po pierwszej linii (numer zamówienia w drugiej ginie)' ),
	array( 'includes/class-fz-imap.php', '        if ( 1 === preg_match( \'/[\r\n\0]/\', (string) $s ) ) {', '        if ( false ) {', 'IMAP: enter w haśle wstrzykuje polecenie do serwera poczty' ),
	array( 'includes/class-fz-imap.php', 'addcslashes( (string) $s, \'"\\\\\' )', '(string) $s', 'IMAP: cudzysłów w haśle psuje LOGIN' ),
	array( 'includes/class-fz-imap.php', '            if ( (int) $m[1] > self::LITERAL_MAX ) {', '            if ( false ) {', 'IMAP: serwer może kazać czytać dowolnie duży fragment do pamięci' ),
	array( 'includes/class-fz-imap.php', '$this->polecenie( \'EXAMINE \' . self::napis( $skrzynka )', '$this->polecenie( \'SELECT \' . self::napis( $skrzynka )', 'IMAP: skrzynka otwarta do zapisu (SELECT) zamiast tylko do odczytu' ),
	array( 'includes/class-fz-imap.php', '            if ( 1 === preg_match( \'/^\' . $tag . \' OK\b/i\', $o[\'tekst\'] ) ) {', '            if ( true ) {', 'IMAP: odmowa serwera (złe hasło) brana za sukces' ),
	array( 'includes/class-fz-imap.php', 'return empty( $meta[\'timed_out\'] ) ?', 'return true ?', 'IMAP: milczący serwer opisany jako „zamknął połączenie”' ),
	array( 'includes/class-fz-odpowiedzi.php', "        \$email = strtolower( trim( (string) \$nadawca ) );\n", "        \$email = strtolower( trim( (string) \$nadawca ) );\n        foreach ( \$wyslane as \$v ) { \$wyslane[ \$email . '|' . \$v['numer'] ] = \$v; }\n", 'Odpowiedzi: obcy mail z „#24” w temacie trafia do historii zamówienia 24' ),
	array( 'includes/class-fz-odpowiedzi.php', '\'/#([A-Za-z0-9-]{1,20})(?![A-Za-z0-9-])/\'', '\'/#(\d{1,2})/\'', 'Odpowiedzi: „#240” dopasowany do zamówienia 24' ),
	array( 'includes/class-fz-odpowiedzi.php', '        if ( (int) ( $stan[\'waznosc\'] ?? 0 ) === (int) $waznosc && (int) ( $stan[\'ostatni\'] ?? 0 ) > 0 ) {', '        if ( (int) ( $stan[\'ostatni\'] ?? 0 ) > 0 ) {', 'Odpowiedzi: po zmianie numeracji skrzynki (UIDVALIDITY) stare UID-y — odpowiedzi przepadają' ),
	array( 'includes/class-fz-odpowiedzi.php', 'static fn ( int $u ): bool => $u > (int) $ostatni', 'static fn ( int $u ): bool => true', 'Odpowiedzi: ostatni przeczytany mail czytany co 10 minut od nowa' ),
	array( 'includes/class-fz-odpowiedzi.php', 'return array_slice( $nowe, 0, self::PARTIA );', 'return $nowe;', 'Odpowiedzi: pierwsze sprawdzenie ciągnie nagłówki całej skrzynki naraz' ),
	array( 'includes/class-fz-odpowiedzi.php', 'mb_strlen( $t ) > self::TRESC_MAX ?', 'false ?', 'Odpowiedzi: długi mail (np. wklejony regulamin) w całości w historii' ),
	array( 'includes/class-fz-odpowiedzi.php', '\'nowa\'       => 1,', '\'nowa\'       => 0,', 'Odpowiedzi: nowa odpowiedź bez znaczka — nikt jej nie zauważy' ),
	array( 'admin/class-fz-odpowiedzi-panel.php', '$h = (string) preg_replace( \'/\s+/\', \'\', is_string( $raw ) ? $raw : \'\' );', '$h = is_string( $raw ) ? $raw : \'\';', 'Odpowiedzi: hasło aplikacji wklejone tak, jak pokazuje je Google (ze spacjami), odrzucone' ),
	array( 'includes/class-fz-wiadomosci.php', '\'↩ odpowiedź klienta · \' . self::e( $w[\'kto\'] )', '\'↩ odpowiedź klienta · \' . $w[\'kto\']', 'Odpowiedzi: adres nadawcy z maila jako HTML w kokpicie (XSS)' ),
	array( 'includes/class-fz-odpowiedzi.php', "                unset( \$trafienia[ \$uid ] );\n", '', 'Odpowiedzi: kopia odpowiedzi (ten sam Message-ID) w partii — drugi zapis odbija się od klucza unikalnego' ),
	array( 'admin/class-fz-wiadomosci-panel.php', '$znaczek = (int) $nowe > 0 ?', '$znaczek = false ?', 'Odpowiedzi: brak znaczka nowych odpowiedzi przy ✉' ),
	array( 'includes/class-fz-realizacja.php', "return is_string( \$raw ) && isset( self::STATUSY[ \$raw ] ) ? \$raw : null;", "return is_string( \$raw ) ? \$raw : null;", 'Realizacja: status spoza listy z formularza trafia do bazy' ),
	array( 'includes/class-fz-realizacja.php', "sprintf( self::TRESCI[ \$status ], (string) \$numer )", "self::TRESCI[ \$status ]", 'Realizacja: wiadomość do klienta bez numeru zamówienia (z „%s”)' ),
	array( 'includes/class-fz-realizacja.php', "? \$zapis : self::DOMYSLNY;", "? \$zapis : '';", 'Realizacja: uszkodzony albo brak zapisu = pusty status na liście' ),
	array( 'includes/class-fz-realizacja.php', "return 'zrealizowane' === \$status ? 'status-wc-completed' : '';", "return '';", 'Realizacja: zrealizowane zamówienie bez koloru zrealizowanych' ),
	array( 'includes/class-fz-realizacja.php', "return 'paid' === ( \$z['status'] ?? '' ) && \$jpg && 'done' === ( \$z['wydanie'] ?? '' ) ? 'zrealizowane' : self::DOMYSLNY;", "return 'paid' === ( \$z['status'] ?? '' ) && \$jpg ? 'zrealizowane' : self::DOMYSLNY;", 'Realizacja 2.13.1: JPG „Zrealizowane”, zanim klient dostał dostęp (wydanie w kolejce albo z błędem)' ),
	array( 'includes/class-fz-realizacja.php', "\$jpg   = array() !== \$linie && array( 'cyfrowa' ) === array_values( array_unique( array_column( \$linie, 'rodzaj' ) ) );", "\$jpg   = array() !== \$linie && in_array( 'cyfrowa', array_column( \$linie, 'rodzaj' ), true );", 'Realizacja 2.13.1: zamówienie z JPG i odbitką „Zrealizowane” przed wydrukiem' ),
	array( 'includes/class-fz-realizacja.php', 'return $status === $domyslny ? null : $status;', 'return self::DOMYSLNY === $status ? null : $status;', 'Realizacja 2.13.1: „Opłacone” przy wydanym JPG nie da się ustawić (wraca wyliczone)' ),
	array( 'includes/class-fz-archiwum.php', "return '' !== \$lokalny && (string) ( \$w['status'] ?? '' ) !== \$lokalny;", "return '' !== \$lokalny;", 'Archiwum: dubel „Zrealizowane” / „↺ jak w starym sklepie (Zrealizowane)” przy tym samym statusie' ),
	array( 'includes/class-fz-archiwum.php', "return null === \$status || (string) ( \$w['status'] ?? '' ) === \$status ? null : \$status;", "return \$status;", 'Archiwum: zapis statusu takiego jak w sklepie jako własna zmiana (dubel wraca po „Zapisz”)' ),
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
