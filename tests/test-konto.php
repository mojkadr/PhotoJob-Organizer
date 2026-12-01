<?php
/**
 * „Konto klienta” (2.9.0) — czysta logika: wyszukiwarka, stan linku QNAP, zamówienie starego i nowego sklepu w panelu,
 * liczba zdjęć do pobrania z konta. Ekran i dane z bazy: tests/e2e/konto.e2e.js na stagingu.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-konto.php';

/* --- wyszukiwarka */
t_assert( 'zapytanie: numer (też z # i spacjami), e-mail małymi literami, tekst', array( FotoZlecenia_Konto::zapytanie( ' #15412 ' ), FotoZlecenia_Konto::zapytanie( 'Anna.K@Example.PL' ), FotoZlecenia_Konto::zapytanie( 'Kowalska  Anna' ) ), array( array( 'typ' => 'numer', 'wartosc' => '15412' ), array( 'typ' => 'email', 'wartosc' => 'anna.k@example.pl' ), array( 'typ' => 'tekst', 'wartosc' => 'Kowalska Anna' ) ) );
t_assert( 'error: za krótko, same odstępy, zły UTF-8, tablica, null → nic do szukania', array_map( array( 'FotoZlecenia_Konto', 'zapytanie' ), array( 'ab', "  \n ", "Ann\xC3", array( 'x' ), null ) ), array_fill( 0, 5, array( 'typ' => '', 'wartosc' => '' ) ) );
t_assert( 'numer wklejony z enterem na końcu → numer; z 0 na początku albo z literą → szukany jako tekst, nie numer', array( FotoZlecenia_Konto::zapytanie( "15412\n" )['typ'], FotoZlecenia_Konto::zapytanie( '015412' )['typ'], FotoZlecenia_Konto::zapytanie( '15412a' )['typ'] ), array( 'numer', 'tekst', 'tekst' ) );
t_assert( 'error: ponad 100 znaków tekstu → nic do szukania', FotoZlecenia_Konto::zapytanie( str_repeat( 'a', 101 ) )['typ'], '' );

t_assert( 'słowa: kolejność i wielkość liter dowolne, polskie znaki', array( FotoZlecenia_Konto::zawiera_slowa( 'Anna Kowalska-Nowak anna@example.pl', 'KOWALSKA anna' ), FotoZlecenia_Konto::zawiera_slowa( 'Łucja Żak', 'łucja ŻAK' ) ), array( true, true ) );
t_assert( 'error: brak jednego słowa, puste zapytanie → nie pasuje', array( FotoZlecenia_Konto::zawiera_slowa( 'Anna Kowalska', 'Anna Nowak' ), FotoZlecenia_Konto::zawiera_slowa( 'Anna Kowalska', '' ) ), array( false, false ) );

/* --- stan linku QNAP (fragmenty stron zmierzone 30.11.2026) */
$zywy   = "var SSID = \"0A1b2C3d4\";\nvar LINK_NAME = \"x_15412\";\nvar EXPIRE_TIME = \"0\";\nvar IS_NEED_PASSWD = \"1\";";
$martwy = "var SSID = \"\";\nvar LINK_NAME = \"\";\nvar EXPIRE_TIME = \"0\";\nvar ERR_CODE = \"5\";";
t_assert( 'link QNAP: żywy (SSID), martwy (ERR_CODE + pusty SSID)', array( FotoZlecenia_Konto::stan_linku_qnap( 200, $zywy ), FotoZlecenia_Konto::stan_linku_qnap( 200, $martwy ) ), array( 'dziala', 'nie-istnieje' ) );
t_assert( 'link QNAP: pusty SSID bez ERR_CODE (inna wersja QTS) → nie istnieje', FotoZlecenia_Konto::stan_linku_qnap( 200, "var SSID = \"\";\nvar LINK_NAME = \"\";" ), 'nie-istnieje' );
t_assert( 'link QNAP: ERR_CODE przy niepustym SSID → nie istnieje (błąd wygrywa)', FotoZlecenia_Konto::stan_linku_qnap( 200, $zywy . "\nvar ERR_CODE = \"7\";" ), 'nie-istnieje' );
t_assert( 'error: NAS nie odpowiada (0), 404, strona bez zmiennych, nie-tekst → nieznany (nie „działa”)', array( FotoZlecenia_Konto::stan_linku_qnap( 0, '' ), FotoZlecenia_Konto::stan_linku_qnap( 404, $zywy ), FotoZlecenia_Konto::stan_linku_qnap( 200, '<html>Share Link</html>' ), FotoZlecenia_Konto::stan_linku_qnap( 200, null ) ), array_fill( 0, 4, 'nieznany' ) );

/* --- stary sklep */
$teraz = 1764500000; // 30.11.2025
$row   = array(
    'old_order_id' => 15412, 'order_status' => 'wc-completed', 'order_date' => '2026-06-30 11:17:19', 'user_id' => 7,
    'gallery_url' => 'https://nas.example/share.cgi?ssid=abc', 'gallery_code' => 'KOD1', 'expires_at' => $teraz + 86400,
    'items' => array(
        array( 'name' => 'A', 'url' => 'https://nas.example/share.cgi?ssid=abc', 'manual_link' => '', 'electronic' => true ),
        array( 'name' => 'B', 'url' => 'https://nas.example/share.cgi?ssid=abc', 'manual_link' => '', 'electronic' => true ),
        array( 'name' => 'C', 'url' => '', 'manual_link' => '', 'electronic' => false ),
    ),
);
$w = FotoZlecenia_Konto::stary_sklep( $row, $teraz, true );
t_assert( 'stary sklep: zrealizowane z kontem i galerią → widoczne, aktywne, 2 zdjęcia w galerii z kodem, odbitka osobno, bez uwag', array( $w['numer'], $w['data'], $w['status'], $w['widoczne'], $w['aktywny'], $w['galeria'], $w['odbitki'], $w['uwagi'] ), array( '#15412', '2026-06-30', 'zrealizowane', true, true, array( 'url' => 'https://nas.example/share.cgi?ssid=abc', 'kod' => 'KOD1', 'zdjecia' => array( 'A', 'B' ) ), 1, array() ) );
$drive = $row;
$drive['items'][] = array( 'name' => 'D #1958', 'url' => '', 'manual_link' => '', 'electronic' => true );
$drive['items'][] = array( 'name' => 'E', 'url' => '', 'manual_link' => 'https://drive.example/e', 'electronic' => true );
$w = FotoZlecenia_Konto::stary_sklep( $drive, $teraz, true );
t_assert( 'stary sklep: cyfrowa bez linku → „bez pliku” z uwagą o Dysku; link ręczny → pojedynczy', array( $w['bez_pliku'], $w['pojedyncze'], $w['uwagi'] ), array( array( 'D #1958' ), array( array( 'nazwa' => 'E', 'url' => 'https://drive.example/e' ) ), array( '1 zdj. bez pliku (były na Dysku Google) — klient ich nie dostanie, dopóki nie trafią na QNAP.' ) ) );
$gosc = array_merge( $row, array( 'user_id' => 0 ) );
t_assert( 'stary sklep: zakup bez logowania, a konto z tym e-mailem jest → niewidoczne i uwaga „na koncie tego NIE widać”', array( FotoZlecenia_Konto::stary_sklep( $gosc, $teraz, true )['widoczne'], FotoZlecenia_Konto::stary_sklep( $gosc, $teraz, true )['uwagi'] ), array( false, array( 'Kupione bez logowania — na koncie z tym e-mailem tego NIE widać; dostęp tylko z linku w mailu.' ) ) );
t_assert( 'stary sklep: gość bez konta → uwaga „kupione bez konta”', FotoZlecenia_Konto::stary_sklep( $gosc, $teraz, false )['uwagi'], array( 'Kupione bez konta — w „Moich zdjęciach” tego nie ma; dostęp tylko z linku w mailu.' ) );
$anul = array_merge( $row, array( 'order_status' => 'wc-cancelled' ) );
t_assert( 'error: anulowane → niewidoczne, „anulowane — klient go nie widzi” (bez uwagi o koncie)', array( FotoZlecenia_Konto::stary_sklep( $anul, $teraz, false )['widoczne'], FotoZlecenia_Konto::stary_sklep( $anul, $teraz, false )['uwagi'] ), array( false, array( 'Zamówienie anulowane — klient go nie widzi.' ) ) );
$stare = array_merge( $row, array( 'expires_at' => $teraz - 1 ) );
t_assert( 'error: termin minął → nieaktywne, uwaga z datą', array( FotoZlecenia_Konto::stary_sklep( $stare, $teraz, true )['aktywny'], FotoZlecenia_Konto::stary_sklep( $stare, $teraz, true )['uwagi'] ), array( false, array( 'Dostęp wygasł 30.11.2025.' ) ) ); // 1764500000 − 1 s = 30.11.2025 10:53 UTC
$bez_galerii = array_merge( $row, array( 'gallery_url' => '' ) );
$w = FotoZlecenia_Konto::stary_sklep( $bez_galerii, $teraz, true );
t_assert( 'error: link przy pozycji, ale bez galerii → klient tego nie widzi (jak client_view): bez pliku, niewidoczne', array( $w['galeria'], $w['bez_pliku'], $w['widoczne'] ), array( null, array( 'A', 'B' ), false ) );

/* --- nowy sklep */
$zam = array( 'numer' => '89', 'status' => 'paid', 'utworzone' => '2026-11-30 08:10:00', 'linie' => array(
    array( 'rodzaj' => 'cyfrowa', 'nazwa' => 'Wersja elektroniczna', 'zdjecia' => array( array( 'plik' => 'Grupa/Hania/IMG_1.jpg' ), array( 'plik' => '' ) ) ),
    array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka 15×23', 'zdjecia' => array( array( 'plik' => 'Grupa/Hania/IMG_2.jpg' ) ) ),
) );
$wyd = array( 'key' => 'active', 'label' => 'wydana', 'link' => 'https://nas.example/share.cgi?ssid=new', 'expires' => '30.11.2027' );
$w   = FotoZlecenia_Konto::nowy_sklep( $zam, $wyd, true, true );
t_assert( 'nowy sklep: numer kasy z #, data, status słownie, wydana cyfrowa aktywna z linkiem, pliki bez ścieżki, usunięte opisane, bez uwag', array( $w['numer'], $w['data'], $w['status'], $w['widoczne'], $w['aktywny'], $w['cyfrowa'], $w['linie'][0]['zdjecia'], $w['linie'][1]['zdjecia'], $w['uwagi'] ), array( '#89', '2026-11-30', 'opłacone', true, true, array( 'stan' => 'wydana', 'url' => 'https://nas.example/share.cgi?ssid=new' ), array( 'IMG_1.jpg', '(zdjęcie usunięte z galerii)' ), array( 'IMG_2.jpg' ), array() ) );
t_assert( 'nowy sklep: cyfrowa w przygotowaniu / z błędem / niewydana → uwaga dla fotografa', array_map( static fn ( $k ) => FotoZlecenia_Konto::nowy_sklep( $zam, array_merge( $wyd, array( 'key' => $k ) ), true, true )['uwagi'], array( 'pending', 'error', 'none' ) ), array( array( FotoZlecenia_Konto::CYFROWA_UWAGI['pending'] ), array( FotoZlecenia_Konto::CYFROWA_UWAGI['error'] ), array( FotoZlecenia_Konto::CYFROWA_UWAGI['none'] ) ) );
t_assert( 'nowy sklep: same odbitki → bez uwagi o cyfrowej (nie ma czego wydawać)', FotoZlecenia_Konto::nowy_sklep( array_merge( $zam, array( 'linie' => array( $zam['linie'][1] ) ) ), array( 'key' => 'none' ), true, true )['uwagi'], array() );
$poza = FotoZlecenia_Konto::nowy_sklep( $zam, $wyd, false, true );
t_assert( 'error: złożone bez logowania, a konto z tym e-mailem jest → NIE widać, uwaga „na koncie tego NIE widać”', array( $poza['widoczne'], $poza['uwagi'] ), array( false, array( 'Złożone bez logowania — na koncie z tym e-mailem tego NIE widać; wersja cyfrowa tylko z linku w mailu.' ) ) );
t_assert( 'error: kupione bez konta → uwaga „kupione bez konta”', FotoZlecenia_Konto::nowy_sklep( $zam, $wyd, false, false )['uwagi'], array( 'Kupione bez konta — w „Moich zdjęciach” tego nie ma; wersja cyfrowa tylko z linku w mailu.' ) );
t_assert( 'error: anulowane z niewydaną cyfrową → „anulowane”, bez prośby o ponowienie wydania', FotoZlecenia_Konto::nowy_sklep( array_merge( $zam, array( 'status' => 'cancelled' ) ), array( 'key' => 'none' ), true, true )['uwagi'], array( 'Zamówienie anulowane.' ) );

/* --- zdjęcia do pobrania z konta */
$stary = FotoZlecenia_Konto::stary_sklep( $drive, $teraz, true ); // 2 w galerii + 1 pojedynczy, 1 bez pliku
$nowy  = FotoZlecenia_Konto::nowy_sklep( $zam, $wyd, true, true ); // 2 w cyfrowej, odbitka się nie liczy
t_assert( 'do pobrania: galeria + pojedyncze + cyfrowa nowego sklepu; bez pliku i odbitki się nie liczą', FotoZlecenia_Konto::do_pobrania( array( $stary, $nowy ) ), 5 );
t_assert( 'do pobrania: martwy link galerii nie daje zdjęć do pobrania', FotoZlecenia_Konto::do_pobrania( array( $stary, $nowy ), array( 'https://nas.example/share.cgi?ssid=abc' ) ), 3 );
t_assert( 'error: zamówienie gościa, wygasłe, anulowane i złożone bez logowania → 0 do pobrania z konta', FotoZlecenia_Konto::do_pobrania( array( FotoZlecenia_Konto::stary_sklep( $gosc, $teraz, true ), FotoZlecenia_Konto::stary_sklep( $stare, $teraz, true ), FotoZlecenia_Konto::stary_sklep( $anul, $teraz, true ), $poza ) ), 0 );
