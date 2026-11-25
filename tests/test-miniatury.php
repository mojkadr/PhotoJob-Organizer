<?php
/**
 * Miniatury z NAS-a (2.4.0): wielkość z adresu, klucz pozycji w indeksie magazynu (nazwa produktu = nazwa pliku bez
 * rozszerzenia), miejsce zdjęcia w indeksie i nazwa pliku miniatury zależna od ścieżki źródła.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-pjo-qnap-client.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-miniatury.php';

t_assert( 'wielkość: „d” = powiększenie, wszystko inne = lista', array( FotoZlecenia_Miniatury::wariant( 'd' ), FotoZlecenia_Miniatury::wariant( 'm' ), FotoZlecenia_Miniatury::wariant( '../x' ), FotoZlecenia_Miniatury::wariant( null ) ), array( 'd', 'm', 'm', 'm' ) );
t_assert( 'klucz: nazwa pozycji bez rozszerzenia i bez wielkości liter (jak indeks magazynu)', array( FotoZlecenia_Miniatury::klucz( ' IMG_0412 ' ), FotoZlecenia_Miniatury::klucz( 'Zosia_K-03.JPG' ) ), array( 'img_0412', 'zosia_k-03' ) );

$indeks = array(
	'img_0412' => array( 'dir' => '/MójKadr/SESJE/Motylki/Zosia K', 'file' => 'IMG_0412.jpg' ),
	'zepsuty'  => array( 'dir' => '', 'file' => 'x.jpg' ),
	'tekst'    => 'nie tablica',
);
t_assert( 'źródło: zdjęcie z indeksu po nazwie pozycji z rozszerzeniem', FotoZlecenia_Miniatury::zrodlo( $indeks, 'IMG_0412.jpg' ), array( 'dir' => '/MójKadr/SESJE/Motylki/Zosia K', 'file' => 'IMG_0412.jpg' ) );
t_assert( 'error: brak w indeksie, wpis bez folderu i wpis uszkodzony → null (404, „?” zamiast miniatury)', array( FotoZlecenia_Miniatury::zrodlo( $indeks, 'IMG_9999' ), FotoZlecenia_Miniatury::zrodlo( $indeks, 'zepsuty' ), FotoZlecenia_Miniatury::zrodlo( $indeks, 'tekst' ) ), array( null, null, null ) );

$a = FotoZlecenia_Miniatury::plik( '/MójKadr/SESJE/Motylki/Zosia K', 'IMG_0412.jpg', 'm' );
t_assert( 'plik miniatury: sha1 ścieżki + wielkość, zawsze .jpg (bez nazwy dziecka w adresie pliku)', 1 === preg_match( '/^[a-f0-9]{40}-m\.jpg$/', $a ), true );
t_assert( 'ten sam plik w dwóch sesjach = dwie różne miniatury; ukośnik na końcu folderu nie zmienia nazwy', array( $a === FotoZlecenia_Miniatury::plik( '/MójKadr/SESJE/Inna sesja', 'IMG_0412.jpg', 'm' ), $a === FotoZlecenia_Miniatury::plik( '/MójKadr/SESJE/Motylki/Zosia K/', 'IMG_0412.jpg', 'm' ) ), array( false, true ) );
t_assert( 'error: nieznana wielkość w nazwie pliku → lista (bez ścieżki z adresu w nazwie)', FotoZlecenia_Miniatury::plik( '/a', 'b.jpg', '../../x' ) === FotoZlecenia_Miniatury::plik( '/a', 'b.jpg', 'm' ), true );
