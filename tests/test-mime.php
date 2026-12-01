<?php
/**
 * 2.12.0 — treść odpowiedzi klienta z surowego maila: Gmail (multipart, quoted-printable, zawinięte „napisał(a):”),
 * sam HTML z cytatem Gmaila, Outlook (Windows-1250 w base64, załącznik, blok „Od: … Wysłane:”), iPhone (cytat „>”),
 * ISO-8859-2, ucięty mail, podpis, nagłówki kodowane i adres nadawcy. Maile jak z serwera — entery CRLF.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-mime.php';

$crlf = static fn ( string $s ): string => str_replace( "\n", "\r\n", $s );

/* --- Gmail po polsku: text/plain + text/html, quoted-printable, „napisał(a):” zawinięte do osobnej linii */
$gmail = $crlf( "MIME-Version: 1.0\nFrom: =?UTF-8?Q?Anna_Kowalska?= <Anna.Kowalska@Example.com>\nMessage-ID: <CAx123@mail.gmail.com>\nSubject: =?UTF-8?Q?Re=3A_Wiadomo=C5=9B=C4=87_do_zam=C3=B3wienia_=2324_=E2=80=94_M?=\n =?UTF-8?Q?=C3=B3j_Kadr?=\nContent-Type: multipart/alternative; boundary=\"000000000000abc\"\n\n--000000000000abc\nContent-Type: text/plain; charset=\"UTF-8\"\nContent-Transfer-Encoding: quoted-printable\n\nDzi=C4=99kuj=C4=99, odbior=C4=99 w pi=C4=85tek.\nPozdrawiam, Anna\n\npon., 30 lis 2026 o 19:05 M=C3=B3j Kadr <biuro@mojkadr.eu>\nnapisa=C5=82(a):\n\n> Dzie=C5=84 dobry,\n> zdj=C4=99cia s=C4=85 gotowe.\n>\n\n--000000000000abc\nContent-Type: text/html; charset=\"UTF-8\"\nContent-Transfer-Encoding: quoted-printable\n\n<div dir=3D\"ltr\">Z HTML-a</div>\n\n--000000000000abc--\n" );
list( $h ) = FotoZlecenia_Mime::rozdziel( $gmail );
t_assert( 'nagłówki: temat zawinięty w dwóch słowach =?UTF-8?Q?…?= → jeden tekst z „#24”', FotoZlecenia_Mime::naglowek( $h['subject'] ), 'Re: Wiadomość do zamówienia #24 — Mój Kadr' );
t_assert( 'nagłówki: nadawca z imieniem kodowanym → sam adres małymi literami; Message-ID dosłownie', array( FotoZlecenia_Mime::adres( $h['from'] ), $h['message-id'] ), array( 'anna.kowalska@example.com', '<CAx123@mail.gmail.com>' ) );
t_assert( 'Gmail: wersja tekstowa przed HTML-em, polskie znaki z quoted-printable', str_starts_with( FotoZlecenia_Mime::tekst( $gmail ), "Dziękuję, odbiorę w piątek.\nPozdrawiam, Anna" ), true );
t_assert( 'Gmail: cytat od zawiniętego „… <biuro@…>⏎napisał(a):” odcięty razem z linią daty', FotoZlecenia_Mime::bez_cytatu( FotoZlecenia_Mime::tekst( $gmail ) ), "Dziękuję, odbiorę w piątek.\nPozdrawiam, Anna" );
t_assert( 'Gmail: „napisał(a):” w jednej linii z datą też tnie', FotoZlecenia_Mime::bez_cytatu( "Tak, poproszę.\n\npon., 30 lis 2026 o 19:05 Mój Kadr <biuro@mojkadr.eu> napisał(a):\n> Dzień dobry" ), 'Tak, poproszę.' );

/* --- sam HTML (bez text/plain): cytat Gmaila odcięty, akapity i encje */
$html = $crlf( "From: a@example.com\nContent-Type: text/html; charset=utf-8\nContent-Transfer-Encoding: 8bit\n\n<html><head><style>p{color:red}</style></head><body><p>Poproszę&nbsp;o fakturę</p><p>Firma A&amp;B<br>NIP 123</p><div class=\"gmail_quote\"><div class=\"gmail_attr\">pon., 30 lis 2026 napisał(a):</div><blockquote>Dzień dobry</blockquote></div></body></html>" );
t_assert( 'HTML: bez znaczników i stylu, <p> i <br> jako entery, &nbsp; i &amp; zdekodowane, div gmail_quote odcięty', FotoZlecenia_Mime::tekst( $html ), "Poproszę o fakturę\nFirma A&B\nNIP 123" );

/* --- Outlook: multipart/mixed z załącznikiem, tekst w Windows-1250 i base64, blok „Od: … Wysłane:” */
$cp1250  = base64_encode( (string) iconv( 'UTF-8', 'CP1250', "Czy mogę dopłacić za odbitkę 20×30?\n\nOd: Mój Kadr <biuro@mojkadr.eu>\nWysłane: poniedziałek, 30 listopada 2026 19:05\nDo: anna@example.com\nTemat: Wiadomość do zamówienia #24 — Mój Kadr\n\nDzień dobry" ) );
$outlook = $crlf( "From: \"Kowalska, Anna\" <anna@example.com>\nContent-Type: multipart/mixed; boundary=zew\n\n--zew\nContent-Type: multipart/alternative; boundary=\"wew\"\n\n--wew\nContent-Type: text/plain; charset=\"windows-1250\"\nContent-Transfer-Encoding: base64\n\n" . chunk_split( $cp1250, 76, "\n" ) . "\n--wew\nContent-Type: text/html; charset=\"windows-1250\"\n\n<p>x</p>\n--wew--\n\n--zew\nContent-Type: image/jpeg; name=\"IMG_1.jpg\"\nContent-Disposition: attachment; filename=\"IMG_1.jpg\"\nContent-Transfer-Encoding: base64\n\n/9j/4AAQSkZJRg==\n--zew--\n" );
t_assert( 'Outlook: Windows-1250 w base64 z zagnieżdżonego multipart → UTF-8, blok „Od: … Wysłane:” odcięty', FotoZlecenia_Mime::bez_cytatu( FotoZlecenia_Mime::tekst( $outlook ) ), 'Czy mogę dopłacić za odbitkę 20×30?' );
t_assert( 'nadawca w cudzysłowie z przecinkiem → adres', FotoZlecenia_Mime::adres( '"Kowalska, Anna" <anna@example.com>' ), 'anna@example.com' );
t_assert( 'Outlook: kreska „____” nad „Od:” nie zostaje w treści', FotoZlecenia_Mime::bez_cytatu( "Dziękuję.\n\n________________________________\nOd: Mój Kadr <biuro@mojkadr.eu>\nWysłano: 30 listopada\n" ), 'Dziękuję.' );

/* --- iPhone po polsku: cytat w „>” (z linią „Wiadomość napisana przez …”) */
$iphone = $crlf( "From: anna@example.com\nContent-Type: text/plain; charset=utf-8\nContent-Transfer-Encoding: 8bit\n\nSuper, dziękujemy!\n\nWysłane z iPhone’a\n\n> Wiadomość napisana przez Mój Kadr <biuro@mojkadr.eu> w dniu 30.11.2026, o godz. 19:05:\n> \n> Dzień dobry,\n" );
t_assert( 'iPhone: cytat „>” odcięty, „Wysłane z iPhone’a” zostaje', FotoZlecenia_Mime::bez_cytatu( FotoZlecenia_Mime::tekst( $iphone ) ), "Super, dziękujemy!\n\nWysłane z iPhone’a" );
t_assert( 'Apple Mail bez „>”: od „Wiadomość napisana przez …” odcięte', FotoZlecenia_Mime::bez_cytatu( "Dzięki!\n\nWiadomość napisana przez Mój Kadr <biuro@mojkadr.eu> w dniu 30.11.2026:\n\nDzień dobry" ), 'Dzięki!' );

/* --- strony kodowe i kodowania */
$iso = $crlf( "Content-Type: text/plain; charset=ISO-8859-2\nContent-Transfer-Encoding: quoted-printable\n\nProsz=EA o faktur=EA, =BF=F3=B3w.\n" );
t_assert( 'ISO-8859-2 w quoted-printable → „Proszę o fakturę, żółw.”', FotoZlecenia_Mime::tekst( $iso ), 'Proszę o fakturę, żółw.' );
t_assert( 'error: nieznana strona kodowa → bez błędu, bajty spoza UTF-8 zastąpione', FotoZlecenia_Mime::tekst( "Content-Type: text/plain; charset=x-nieznana\r\n\r\nOK \xEA koniec" ), 'OK ? koniec' );
t_assert( 'error: zły UTF-8 w mailu „utf-8” → zastąpiony, nie psuje bazy', FotoZlecenia_Mime::tekst( "Content-Type: text/plain; charset=utf-8\r\n\r\nzle \xC3\x28 dalej" ), 'zle ?( dalej' );
t_assert( 'mail bez nagłówka Content-Type → zwykły tekst', FotoZlecenia_Mime::tekst( "From: a@example.com\r\n\r\nSam tekst." ), 'Sam tekst.' );

/* --- ucięty mail (pobieramy do 256 KB) i zagnieżdżenie */
$uciety = $crlf( "Content-Type: multipart/mixed; boundary=\"b1\"\n\n--b1\nContent-Type: text/plain; charset=utf-8\n\nZdjęcie w załączniku.\n--b1\nContent-Type: image/jpeg\nContent-Transfer-Encoding: base64\n\n/9j/4AAQSkZJRgABAQ" );
t_assert( 'ucięty w połowie załącznika (bez „--b1--”) → tekst jest', FotoZlecenia_Mime::tekst( $uciety ), 'Zdjęcie w załączniku.' );
$gleboki = 'Content-Type: text/plain' . "\r\n\r\n" . 'Za głęboko';
for ( $i = 5; $i >= 1; $i-- ) {
    $gleboki = "Content-Type: multipart/mixed; boundary=g{$i}\r\n\r\n--g{$i}\r\n{$gleboki}\r\n--g{$i}--\r\n";
}
t_assert( 'error: multipart głębiej niż 4 poziomy → brak tekstu (bez pętli bez końca)', FotoZlecenia_Mime::tekst( $gleboki ), '' );
$txt = $crlf( "Content-Type: multipart/mixed; boundary=m\n\n--m\nContent-Type: text/plain; name=\"lista.txt\"\nContent-Disposition: attachment; filename=\"lista.txt\"\n\nZałącznik: lista dzieci\n--m\nContent-Type: text/html; charset=utf-8\n\n<p>Lista w załączniku.</p>\n--m--\n" );
t_assert( 'załącznik .txt (text/plain) to nie treść — treścią jest HTML maila', FotoZlecenia_Mime::tekst( $txt ), 'Lista w załączniku.' );
t_assert( 'error: multipart bez granicy i sam załącznik → pusto', array( FotoZlecenia_Mime::tekst( "Content-Type: multipart/mixed\r\n\r\nx" ), FotoZlecenia_Mime::tekst( "Content-Type: image/png\r\n\r\nPNG" ) ), array( '', '' ) );

/* --- cięcie cytatu nie zjada słów klienta */
t_assert( 'jedna linia „> 50 zł” i „Jak pani napisała:” (bez daty i adresu) zostają', FotoZlecenia_Mime::bez_cytatu( "Wolę odbitki.\n> 50 zł to za dużo\nJak pani napisała:\nprzyjadę jutro." ), "Wolę odbitki.\n> 50 zł to za dużo\nJak pani napisała:\nprzyjadę jutro." );
t_assert( 'sam cytat bez słowa od klienta → cała treść (lepiej za dużo niż nic)', FotoZlecenia_Mime::bez_cytatu( "> Dzień dobry\n> zdjęcia gotowe" ), "> Dzień dobry\n> zdjęcia gotowe" );
t_assert( 'podpis po „-- ” odcięty', FotoZlecenia_Mime::bez_cytatu( "Dziękuję\n-- \nAnna Kowalska\ntel. 600 100 200" ), 'Dziękuję' );
t_assert( 'error: adres nadawcy zły albo pusty → ""', array( FotoZlecenia_Mime::adres( 'Anna Kowalska' ), FotoZlecenia_Mime::adres( '' ), FotoZlecenia_Mime::adres( '<a@b' ) ), array( '', '', '' ) );
