<?php
/**
 * Treść odpowiedzi klienta z surowego maila (2.12.0): nagłówki (zawijane, kodowane „=?UTF-8?…?=”), drzewo MIME
 * (multipart do 4 poziomów, załączniki pomijane), base64 / quoted-printable, strony kodowe (ISO-8859-2, Windows-1250)
 * → UTF-8, HTML bez znaczników, gdy nie ma wersji tekstowej, i obcięcie cytatu naszej wiadomości („… napisał(a):”,
 * „> …”, „Od: … Wysłane: …”). Czysta logika — bez WordPressa. Odczyt skrzynki: class-fz-odpowiedzi.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Mime {

    const GLEBOKOSC = 4; // Poziomów multipart — głębiej to nie odpowiedź klienta, tylko zagnieżdżone przekazania.

    /** Początki cytatu poprzedniej wiadomości; tnie się na najwcześniejszym. */
    const CYTAT = array(
        '/^.*[@\d].*\b(?:napisał\(a\)|napisała|napisał|wrote)\s*:\s*$/mu', // Gmail, Thunderbird: „pon., 30 lis 2026 o 19:05 Mój Kadr <…> napisał(a):”.
        '/^(?:napisał\(a\)|napisała|napisał|wrote)\s*:\s*$/mu',           // To samo zawinięte: „napisał(a):” w osobnej linii.
        '/^Wiadomość napisana przez .*$/mu',                                // Apple Mail po polsku.
        '/^-{2,} ?(?:Original Message|Oryginalna wiadomość|Wiadomość oryginalna|Forwarded message|Wiadomość przekazana dalej) ?-{2,}/miu',
        '/^(?:Od|From): .+\n(?:.*\n){0,3}?(?:Wysłano|Wysłane|Sent|Data|Date): /mu', // Outlook: blok nagłówków cytatu.
        '/^_{10,}\s*$/m',                                                   // Outlook: kreska nad blokiem „Od:”.
        '/^>.*\n>/m',                                                       // Dwie linie „>” z rzędu (jedna to może być „> 50 zł”).
        '/^-- $/m',                                                         // Separator podpisu.
    );

    /**
     * Nagłówki (zawinięcia rozwinięte, nazwy małymi literami, pierwszy wygrywa) i ciało; entery jako "\n".
     *
     * @return array{0: array<string, string>, 1: string}
     */
    public static function rozdziel( $surowy ) {
        $surowy = str_replace( "\r\n", "\n", (string) $surowy );
        if ( "\n" === substr( $surowy, 0, 1 ) ) {
            return array( array(), substr( $surowy, 1 ) ); // Część bez nagłówków.
        }
        $p        = strpos( $surowy, "\n\n" );
        $glowa    = false === $p ? $surowy : substr( $surowy, 0, $p );
        $naglowki = array();
        foreach ( explode( "\n", (string) preg_replace( '/\n[ \t]+/', ' ', $glowa ) ) as $linia ) {
            $d = strpos( $linia, ':' );
            if ( false === $d || 0 === $d ) {
                continue;
            }
            $naglowki[ strtolower( trim( substr( $linia, 0, $d ) ) ) ] ??= trim( substr( $linia, $d + 1 ) );
        }
        return array( $naglowki, false === $p ? '' : substr( $surowy, $p + 2 ) );
    }

    /** Wartość nagłówka po zdekodowaniu słów „=?charset?B|Q?…?=” do UTF-8. */
    public static function naglowek( $wartosc ) {
        $d = iconv_mime_decode( (string) $wartosc, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' );
        return false === $d ? (string) $wartosc : $d;
    }

    /** Adres e-mail z „From:” („Anna <a@x.pl>”, „a@x.pl”), małymi literami; '' = brak poprawnego adresu. */
    public static function adres( $from ) {
        $from  = self::naglowek( $from );
        $email = preg_match( '/<([^<>\s]+)>/', $from, $m ) ? $m[1] : trim( $from );
        return false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ? '' : strtolower( $email );
    }

    /** Treść maila jako tekst: pierwsza część text/plain, bez niej text/html bez znaczników; '' = brak tekstu. */
    public static function tekst( $surowy ) {
        $czesci = self::czesci( $surowy, 0 );
        $plain  = self::pierwsza( $czesci, 'text/plain' );
        if ( null !== $plain && '' !== trim( $plain ) ) {
            return trim( $plain );
        }
        $html = self::pierwsza( $czesci, 'text/html' );
        return null === $html ? trim( (string) $plain ) : self::z_html( $html );
    }

    /** Odpowiedź bez cytatu poprzedniej wiadomości i bez podpisu; same cytaty (nic przed nimi) = całość. */
    public static function bez_cytatu( $tekst ) {
        $tekst  = str_replace( "\r\n", "\n", (string) $tekst );
        $ciecie = strlen( $tekst );
        foreach ( self::CYTAT as $wzor ) {
            if ( 1 === preg_match( $wzor, $tekst, $m, PREG_OFFSET_CAPTURE ) ) {
                $ciecie = min( $ciecie, self::poczatek_cytatu( $tekst, $m[0][1] ) );
            }
        }
        $krotki = trim( substr( $tekst, 0, $ciecie ) );
        return '' === $krotki ? trim( $tekst ) : $krotki;
    }

    /** HTML maila → tekst: cytat Gmaila / Apple / Outlooka odcięty, akapity i <br> jako entery, encje zdekodowane. */
    public static function z_html( $html ) {
        $html = (string) preg_replace( '/<(?:div|blockquote)\b[^>]*(?:gmail_quote|type="cite"|divRplyFwdMsg|appendonsend)[\s\S]*$/i', '', (string) $html );
        $html = (string) preg_replace( '/<blockquote\b[\s\S]*$/i', '', $html );
        $html = (string) preg_replace( '/<(style|script|head|title)\b[\s\S]*?<\/\1>/i', '', $html );
        $html = (string) preg_replace( '/<br\s*\/?>|<\/(?:p|div|li|tr|h\d)>/i', "\n", $html );
        $t    = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $t    = (string) preg_replace( '/[ \t\x{00A0}]+/u', ' ', $t );
        $t    = (string) preg_replace( '/ *\n */', "\n", $t );
        return trim( (string) preg_replace( '/\n{3,}/', "\n\n", $t ) );
    }

    /* ---------------------------------------------------------------- wnętrze */

    /** Linia „napisał(a):” zawinięta z poprzedniej → cięcie od początku poprzedniej linii (data i adres). */
    private static function poczatek_cytatu( $tekst, $poz ) {
        if ( $poz < 2 || 1 !== preg_match( '/^(?:napisał|wrote)/u', substr( $tekst, $poz ) ) ) {
            return $poz;
        }
        $p = strrpos( substr( $tekst, 0, $poz - 1 ), "\n" );
        return false === $p ? 0 : $p + 1;
    }

    /** @param list<array{typ: string, tresc: string}> $czesci */
    private static function pierwsza( array $czesci, $typ ) {
        foreach ( $czesci as $c ) {
            if ( $typ === $c['typ'] ) {
                return $c['tresc'];
            }
        }
        return null;
    }

    /**
     * Liście drzewa MIME z tekstem, po kolei; załączniki i inne typy pominięte.
     *
     * @return list<array{typ: string, tresc: string}>
     */
    private static function czesci( $surowy, $glebokosc ) {
        list( $h, $cialo ) = self::rozdziel( $surowy );
        $ct  = $h['content-type'] ?? 'text/plain';
        $typ = strtolower( trim( (string) strtok( $ct, ';' ) ) );
        if ( 0 === strpos( $typ, 'multipart/' ) ) {
            return self::multipart( $cialo, self::parametr( $ct, 'boundary' ), $glebokosc );
        }
        if ( ! in_array( $typ, array( 'text/plain', 'text/html' ), true ) || 0 === stripos( $h['content-disposition'] ?? '', 'attachment' ) ) {
            return array();
        }
        return array( array( 'typ' => $typ, 'tresc' => self::dekoduj( $cialo, $h['content-transfer-encoding'] ?? '', self::parametr( $ct, 'charset' ) ) ) );
    }

    /** Części multipart; ucięty mail (bez „--granica--”) też — ostatni kawałek bywa niepełnym załącznikiem. */
    private static function multipart( $cialo, $granica, $glebokosc ) {
        if ( '' === $granica || $glebokosc >= self::GLEBOKOSC ) {
            return array();
        }
        $out = array();
        foreach ( array_slice( preg_split( '/^--' . preg_quote( $granica, '/' ) . '(?:--)?[ \t]*$/m', $cialo ), 1 ) as $kawalek ) {
            if ( '' !== trim( $kawalek ) ) {
                $out = array_merge( $out, self::czesci( (string) preg_replace( '/^\n/', '', $kawalek ), $glebokosc + 1 ) );
            }
        }
        return $out;
    }

    /** Parametr nagłówka („charset”, „boundary”), w cudzysłowie albo bez. */
    private static function parametr( $naglowek, $nazwa ) {
        return 1 === preg_match( '/;\s*' . $nazwa . '\s*=\s*(?:"([^"]*)"|([^;\s]+))/i', (string) $naglowek, $m ) ? ( '' !== $m[1] ? $m[1] : $m[2] ) : '';
    }

    private static function dekoduj( $cialo, $kodowanie, $charset ) {
        $kodowanie = strtolower( trim( (string) $kodowanie ) );
        if ( 'base64' === $kodowanie ) {
            $cialo = (string) base64_decode( (string) preg_replace( '/[^A-Za-z0-9+\/=]/', '', $cialo ) );
        } elseif ( 'quoted-printable' === $kodowanie ) {
            $cialo = quoted_printable_decode( $cialo );
        }
        return str_replace( "\r\n", "\n", self::utf8( $cialo, $charset ) );
    }

    /** Tekst w stronie kodowej z nagłówka → UTF-8. Nieznana strona kodowa = bajty spoza UTF-8 zamienione na „?”. */
    private static function utf8( $s, $charset ) {
        $cs = strtoupper( trim( (string) $charset ) );
        if ( in_array( $cs, array( '', 'UTF-8', 'UTF8', 'US-ASCII', 'ASCII' ), true ) ) {
            return mb_scrub( $s, 'UTF-8' );
        }
        try {
            return mb_convert_encoding( $s, 'UTF-8', $cs );
        } catch ( ValueError $e ) { // mbstring nie zna Windows-1250 — zna go iconv.
            $u = @iconv( $cs, 'UTF-8', $s ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- nieznana strona kodowa = false, obsłużone niżej.
            return false === $u ? mb_scrub( $s, 'UTF-8' ) : $u;
        }
    }
}
