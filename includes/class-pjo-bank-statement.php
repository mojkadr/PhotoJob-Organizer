<?php
/**
 * Parser wyciągu bankowego (PDF / CSV) → mapa numer zamówienia => data wpłaty.
 *
 * Samodzielny, bez zewnętrznych zależności. Obsługuje elektroniczne
 * zestawienie operacji mBanku (PDF z fontami subset + ToUnicode CMap)
 * oraz eksport CSV. Matchowanie jest robustne: nie zgaduje numerów regexem,
 * tylko szuka KONKRETNYCH numerów zamówień (z raportu) jako tokenów w tekście
 * przelewu — dzięki temu kody pocztowe, IBAN-y i kwoty nie dają fałszywych trafień.
 *
 * @package FotoZlecenia
 * @since   1.8.0
 */

// Zabezpieczenie przed bezpośrednim dostępem
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasa FotoZlecenia_Bank_Statement
 */
class FotoZlecenia_Bank_Statement {

    /** Maksymalny rozmiar wgrywanego pliku (20 MB). */
    const MAX_FILE_SIZE = 20971520;

    /**
     * Sparsuj plik wyciągu do listy transakcji.
     *
     * @param string $path Ścieżka do pliku (np. $_FILES['...']['tmp_name']).
     * @param string $ext  Rozszerzenie w lowercase ('pdf' | 'csv' | 'txt').
     * @return array|WP_Error Lista transakcji [ ['date'=>'Y-m-d','text'=>str], ... ] lub błąd.
     */
    public static function parse_file( $path, $ext ) {
        if ( ! is_readable( $path ) ) {
            return new WP_Error( 'fotozlecenia_bank_unreadable', __( 'Nie można odczytać wgranego pliku.', 'fotozlecenia' ) );
        }
        if ( filesize( $path ) > self::MAX_FILE_SIZE ) {
            return new WP_Error( 'fotozlecenia_bank_too_big', __( 'Plik wyciągu jest za duży (limit 20 MB).', 'fotozlecenia' ) );
        }

        $ext = strtolower( $ext );
        if ( $ext === 'pdf' ) {
            return self::parse_pdf( $path );
        }
        if ( $ext === 'csv' || $ext === 'txt' ) {
            return self::parse_csv( $path );
        }

        return new WP_Error( 'fotozlecenia_bank_bad_type', __( 'Nieobsługiwany typ pliku. Dozwolone: PDF, CSV.', 'fotozlecenia' ) );
    }

    /**
     * Wyciąg z formularza (pole pliku z $_FILES): walidacja wgrania, typu (rozszerzenie + MIME) i parsowanie.
     * Wspólne dla raportu księgowego i „Zamówień z galerii”. Plik nie jest nigdzie zapisywany.
     *
     * @param mixed $file wpis z $_FILES albo null
     * @return array|null|WP_Error transakcje, null gdy nie wybrano pliku, WP_Error gdy plik jest błędny
     */
    public static function parse_upload( $file ) {
        if ( ! is_array( $file ) || ! isset( $file['error'] ) || $file['error'] === UPLOAD_ERR_NO_FILE ) {
            return null;
        }
        if ( $file['error'] !== UPLOAD_ERR_OK ) {
            return new WP_Error( 'fotozlecenia_upload_error', __( 'Błąd podczas wgrywania pliku.', 'fotozlecenia' ) );
        }
        if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
            return new WP_Error( 'fotozlecenia_upload_invalid', __( 'Nieprawidłowy plik.', 'fotozlecenia' ) );
        }
        // Walidacja typu po rozszerzeniu + rzeczywistym MIME (wp_check_filetype_and_ext).
        $check = wp_check_filetype_and_ext( $file['tmp_name'], (string) $file['name'], array(
            'pdf' => 'application/pdf',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
        ) );
        $ext = $check['ext'] ? $check['ext'] : strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'pdf', 'csv', 'txt' ), true ) ) {
            return new WP_Error( 'fotozlecenia_upload_type', __( 'Dozwolone formaty wyciągu: PDF lub CSV.', 'fotozlecenia' ) );
        }
        return self::parse_file( $file['tmp_name'], $ext );
    }

    /**
     * Zbuduj mapę numer zamówienia => data wpłaty (Y-m-d).
     *
     * Przebieg 1: dla każdego numeru zamówienia z raportu szuka jego
     * wystąpienia jako samodzielnego tokenu w tekście transakcji (granice
     * cyfr). Wygrywa pierwsza chronologicznie transakcja, która go zawiera.
     *
     * Przebieg 2 (fallback): klienci potrafią wysłać przelew BEZ numeru
     * zamówienia w tytule (np. "Opłata za zdjęcia Pola P"). Zamówienia
     * niedopasowane w przebiegu 1 dopasowujemy po imieniu i nazwisku
     * klienta ORAZ kwocie — oba warunki naraz, wyłącznie wśród transakcji
     * niezużytych przez dopasowanie numerowe. Każda transakcja może pokryć
     * najwyżej jedno zamówienie.
     *
     * @param array $transactions  Lista [ ['date'=>'Y-m-d','text'=>str], ... ].
     * @param array $order_numbers Numery zamówień z raportu (stringi).
     * @param array $orders_meta   Opcjonalnie [ number => ['customer'=>str,
     *                             'amounts'=>float[]] ] — włącza fallback.
     * @return array [ order_number => 'Y-m-d' ].
     */
    public static function build_payment_map( array $transactions, array $order_numbers, array $orders_meta = array() ) {
        $map     = array();
        $used_tx = array();

        // Unikalne, niepuste numery; dłuższe najpierw (żeby "15273" nie było
        // przysłonięte przez krótszy prefiks przy współdzielonym tekście).
        $unique = array_values( array_unique( array_filter( array_map( 'strval', $order_numbers ), 'strlen' ) ) );
        usort( $unique, function ( $a, $b ) {
            return strlen( $b ) - strlen( $a );
        } );

        foreach ( $unique as $number ) {
            $pattern = '/(?<!\d)' . preg_quote( $number, '/' ) . '(?!\d)/';
            foreach ( $transactions as $idx => $tx ) {
                if ( empty( $tx['text'] ) || empty( $tx['date'] ) ) {
                    continue;
                }
                if ( preg_match( $pattern, $tx['text'] ) ) {
                    $map[ $number ]  = $tx['date'];
                    $used_tx[ $idx ] = true;
                    break;
                }
            }
        }

        foreach ( $unique as $number ) {
            if ( isset( $map[ $number ] ) || empty( $orders_meta[ $number ] ) ) {
                continue;
            }
            $meta = $orders_meta[ $number ];
            $name_patterns = self::name_token_patterns( isset( $meta['customer'] ) ? $meta['customer'] : '' );
            $amount_pattern = self::amounts_pattern( isset( $meta['amounts'] ) ? (array) $meta['amounts'] : array() );
            if ( empty( $name_patterns ) || $amount_pattern === null ) {
                continue;
            }

            foreach ( $transactions as $idx => $tx ) {
                if ( isset( $used_tx[ $idx ] ) || empty( $tx['text'] ) || empty( $tx['date'] ) ) {
                    continue;
                }
                $folded = self::fold_text( $tx['text'] );
                if ( ! preg_match( $amount_pattern, $folded ) ) {
                    continue;
                }
                $all_names = true;
                foreach ( $name_patterns as $np ) {
                    if ( ! preg_match( $np, $folded ) ) {
                        $all_names = false;
                        break;
                    }
                }
                if ( $all_names ) {
                    $map[ $number ]  = $tx['date'];
                    $used_tx[ $idx ] = true;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Zbuduj wzorce dla tokenów imienia i nazwiska klienta.
     *
     * Tekst z PDF ma znaki spoza ASCII zamienione na '?', a klienci piszą
     * nazwiska raz z polskimi znakami, raz bez ("Zlamaniec" vs "ZŁAMANIEC"),
     * więc każda litera mogąca nosić ogonek dopasowuje też swój odpowiednik
     * z '?'. Tokeny dopasowujemy BEZ granic słów, bo tekst zdekodowany
     * z PDF bywa sklejony ("PIKKAROLINAUL...") — przed fałszywymi
     * trafieniami chroni wymóg wszystkich tokenów ORAZ kwoty w tej samej
     * transakcji. Tokeny krótsze niż 3 znaki (inicjały) pomijamy; wymagane
     * są minimum 2 tokeny — samo imię to za słaby sygnał.
     *
     * @param string $customer Imię i nazwisko z zamówienia.
     * @return array Lista wzorców preg (pusta gdy za mało danych).
     */
    private static function name_token_patterns( $customer ) {
        $tokens = preg_split( '/[\s,]+/', self::fold_text( $customer ), -1, PREG_SPLIT_NO_EMPTY );
        $patterns = array();
        foreach ( $tokens as $token ) {
            if ( strlen( $token ) < 3 || strpos( $token, '@' ) !== false ) {
                continue;
            }
            $pattern = '';
            $len = strlen( $token );
            for ( $i = 0; $i < $len; $i++ ) {
                $c = $token[ $i ];
                // Litery, które w oryginale mogły mieć znak diakrytyczny —
                // w tekście z PDF występują jako '?'.
                $pattern .= ( strpos( 'acelnosz', $c ) !== false )
                    ? '[' . $c . '?]'
                    : preg_quote( $c, '/' );
            }
            $patterns[] = '/' . $pattern . '/';
        }
        return ( count( $patterns ) >= 2 ) ? $patterns : array();
    }

    /**
     * Zbuduj wzorzec dopasowujący którąkolwiek z kwot zamówienia
     * (brutto/netto) w formacie polskim lub z kropką: "145,00" / "145.00",
     * z opcjonalnym odstępem tysięcy ("1 200,00").
     *
     * @param array $amounts Kwoty (float).
     * @return string|null Wzorzec preg lub null gdy brak kwot.
     */
    private static function amounts_pattern( array $amounts ) {
        $alternatives = array();
        foreach ( $amounts as $amount ) {
            $amount = (float) $amount;
            if ( $amount <= 0 ) {
                continue;
            }
            $whole   = (string) floor( $amount );
            $decimal = sprintf( '%02d', round( ( $amount - floor( $amount ) ) * 100 ) );
            // Odstęp tysięcy opcjonalny (spacja, NBSP lub brak).
            $whole_pattern = preg_replace( '/(\d)(?=(\d{3})+$)/', '$1[ \x{00A0}]?', $whole );
            $alternatives[] = $whole_pattern . '[,.]' . $decimal;
        }
        if ( empty( $alternatives ) ) {
            return null;
        }
        return '/(?<![\d,.])(?:' . implode( '|', $alternatives ) . ')(?!\d)/u';
    }

    /**
     * Znormalizuj tekst do porównań: lowercase + polskie znaki → ASCII.
     *
     * @param string $text
     * @return string
     */
    private static function fold_text( $text ) {
        $text = mb_strtolower( (string) $text, 'UTF-8' );
        return strtr( $text, array(
            'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
            'ó' => 'o', 'ś' => 's', 'ż' => 'z', 'ź' => 'z',
        ) );
    }

    // ---------------------------------------------------------------------
    // PDF
    // ---------------------------------------------------------------------

    /**
     * Sparsuj PDF: dekoduje strumienie tekstu z użyciem ToUnicode CMap
     * per-font, po czym dzieli tekst na segmenty wg dat.
     *
     * @param string $path Ścieżka do PDF.
     * @return array|WP_Error
     */
    private static function parse_pdf( $path ) {
        $raw = file_get_contents( $path );
        if ( $raw === false || strncmp( $raw, '%PDF', 4 ) !== 0 ) {
            return new WP_Error( 'fotozlecenia_bank_not_pdf', __( 'To nie jest prawidłowy plik PDF.', 'fotozlecenia' ) );
        }

        // Tablica obiektów: numer => ciało obiektu.
        if ( ! preg_match_all( '/(\d+)\s+0\s+obj(.*?)endobj/s', $raw, $obj_matches, PREG_SET_ORDER ) ) {
            return new WP_Error( 'fotozlecenia_bank_pdf_empty', __( 'Nie znaleziono treści w PDF (możliwe: zaszyfrowany lub skanowany).', 'fotozlecenia' ) );
        }

        $objects = array();
        foreach ( $obj_matches as $m ) {
            $objects[ (int) $m[1] ] = $m[2];
        }

        // Mapa: nazwa fontu (np. "/Font-0") => [ kod glyphu => znak ].
        $font_cmaps = self::build_font_cmaps( $objects );

        // Dekoduj strumienie tekstu w kolejności numerów obiektów.
        $text_parts = array();
        ksort( $objects );
        foreach ( $objects as $body ) {
            $stream = self::get_stream( $body );
            if ( $stream === null ) {
                continue;
            }
            // Pomiń strumienie CMap i te bez operatorów tekstu.
            if ( strpos( $stream, 'beginbfchar' ) !== false ) {
                continue;
            }
            if ( strpos( $stream, 'TJ' ) === false && strpos( $stream, 'Tj' ) === false ) {
                continue;
            }
            $text_parts[] = self::decode_content_stream( $stream, $font_cmaps );
        }

        $text = implode( "\n", $text_parts );
        if ( trim( $text ) === '' ) {
            return new WP_Error( 'fotozlecenia_bank_pdf_notext', __( 'Nie udało się odczytać tekstu z PDF.', 'fotozlecenia' ) );
        }

        return self::segment_by_dates( $text );
    }

    /**
     * Zbuduj mapy CMap dla każdego fontu z ToUnicode.
     *
     * @param array $objects numer => ciało obiektu.
     * @return array [ "/Font-X" => [ int kod => string znak ] ].
     */
    private static function build_font_cmaps( array $objects ) {
        $cmaps = array();

        foreach ( $objects as $body ) {
            if ( strpos( $body, '/Type /Font' ) === false && strpos( $body, '/Type/Font' ) === false ) {
                continue;
            }
            if ( ! preg_match( '#/Name\s*/([A-Za-z0-9\-]+)#', $body, $nm ) ) {
                continue;
            }
            if ( ! preg_match( '#/ToUnicode\s+(\d+)\s+0\s+R#', $body, $tu ) ) {
                continue;
            }
            $cmap_obj = isset( $objects[ (int) $tu[1] ] ) ? $objects[ (int) $tu[1] ] : '';
            $cmap_stream = self::get_stream( $cmap_obj );
            if ( $cmap_stream === null ) {
                continue;
            }
            $cmaps[ '/' . $nm[1] ] = self::parse_cmap( $cmap_stream );
        }

        return $cmaps;
    }

    /**
     * Sparsuj ToUnicode CMap (bfchar + bfrange) → [ kod => znak ].
     * Znaki spoza ASCII (np. polskie) mapowane na '?' — nieistotne dla
     * dopasowania po numerach zamówień, które są ASCII.
     *
     * @param string $cmap Zawartość strumienia CMap.
     * @return array
     */
    private static function parse_cmap( $cmap ) {
        $map = array();

        // bfchar: <src> <dst>
        if ( preg_match_all( '/beginbfchar(.*?)endbfchar/s', $cmap, $blocks ) ) {
            foreach ( $blocks[1] as $block ) {
                if ( preg_match_all( '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER ) ) {
                    foreach ( $pairs as $p ) {
                        $map[ hexdec( $p[1] ) ] = self::uni_to_char( $p[2] );
                    }
                }
            }
        }

        // bfrange: <lo> <hi> <dst>
        if ( preg_match_all( '/beginbfrange(.*?)endbfrange/s', $cmap, $blocks ) ) {
            foreach ( $blocks[1] as $block ) {
                if ( preg_match_all( '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $ranges, PREG_SET_ORDER ) ) {
                    foreach ( $ranges as $r ) {
                        $lo   = hexdec( $r[1] );
                        $hi   = hexdec( $r[2] );
                        $base = hexdec( substr( $r[3], 0, 4 ) );
                        // Sanity: unikaj ogromnych zakresów przy uszkodzonym pliku.
                        if ( $hi < $lo || ( $hi - $lo ) > 65535 ) {
                            continue;
                        }
                        for ( $i = 0; $lo + $i <= $hi; $i++ ) {
                            $cp = $base + $i;
                            $map[ $lo + $i ] = ( $cp < 128 ) ? chr( $cp ) : '?';
                        }
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Zamień 4-hex punkt Unicode na znak (tylko ASCII; reszta → '?').
     *
     * @param string $hex
     * @return string
     */
    private static function uni_to_char( $hex ) {
        $cp = hexdec( substr( $hex, 0, 4 ) );
        return ( $cp < 128 ) ? chr( $cp ) : '?';
    }

    /**
     * Zdekoduj strumień treści strony do tekstu, śledząc aktywny font
     * (operator "/Font-X ... Tf") i dekodując hex-stringi Tj / TJ.
     *
     * @param string $stream     Zawartość (rozpakowana) strumienia treści.
     * @param array  $font_cmaps Mapy fontów.
     * @return string
     */
    private static function decode_content_stream( $stream, array $font_cmaps ) {
        $out     = '';
        $current = null;

        $regex = '#/([A-Za-z0-9\-]+)\s+[-0-9.]+\s+Tf|\[(.*?)\]\s*TJ|<([0-9A-Fa-f]+)>\s*Tj#s';
        if ( ! preg_match_all( $regex, $stream, $tokens, PREG_SET_ORDER ) ) {
            return '';
        }

        foreach ( $tokens as $t ) {
            if ( isset( $t[1] ) && $t[1] !== '' && ! isset( $t[2][0] ) && ! isset( $t[3][0] ) ) {
                // Operator wyboru fontu.
                $name    = '/' . $t[1];
                $current = isset( $font_cmaps[ $name ] ) ? $font_cmaps[ $name ] : null;
                continue;
            }

            if ( isset( $t[2] ) && $t[2] !== '' ) {
                // Tablica TJ — dekoduj wszystkie hex-tokeny.
                if ( preg_match_all( '/<([0-9A-Fa-f]+)>/', $t[2], $hexes ) ) {
                    foreach ( $hexes[1] as $hx ) {
                        $out .= self::decode_hex_string( $hx, $current );
                    }
                }
                $out .= ' ';
                continue;
            }

            if ( isset( $t[3] ) && $t[3] !== '' ) {
                // Pojedynczy Tj.
                $out .= self::decode_hex_string( $t[3], $current );
                $out .= ' ';
            }
        }

        return $out;
    }

    /**
     * Zdekoduj hex-string (2 bajty na glyph) przez mapę aktywnego fontu.
     *
     * @param string     $hex
     * @param array|null $cmap
     * @return string
     */
    private static function decode_hex_string( $hex, $cmap ) {
        if ( $cmap === null ) {
            return '';
        }
        $out = '';
        $len = strlen( $hex );
        for ( $i = 0; $i + 4 <= $len; $i += 4 ) {
            $code = hexdec( substr( $hex, $i, 4 ) );
            if ( isset( $cmap[ $code ] ) ) {
                $out .= $cmap[ $code ];
            }
        }
        return $out;
    }

    /**
     * Rozpakuj strumień obiektu (FlateDecode lub surowy).
     *
     * @param string $body Ciało obiektu.
     * @return string|null
     */
    private static function get_stream( $body ) {
        if ( strpos( $body, 'stream' ) === false ) {
            return null;
        }
        if ( ! preg_match( '/stream\r?\n(.*?)\r?\nendstream/s', $body, $m ) ) {
            return null;
        }
        $data = $m[1];

        // FlateDecode.
        $inflated = @gzuncompress( $data );
        if ( $inflated === false ) {
            $inflated = @gzinflate( $data );
        }
        if ( $inflated !== false ) {
            return $inflated;
        }

        // Strumień nieskompresowany.
        return $data;
    }

    // ---------------------------------------------------------------------
    // CSV
    // ---------------------------------------------------------------------

    /**
     * Sparsuj CSV (eksport operacji z banku). Odporny na kodowanie i układ
     * kolumn: wierszem transakcji jest każdy wiersz zaczynający się od daty,
     * a numeru zamówienia szukamy w całym (sklejonym) wierszu.
     *
     * @param string $path Ścieżka do CSV.
     * @return array|WP_Error
     */
    private static function parse_csv( $path ) {
        $raw = file_get_contents( $path );
        if ( $raw === false ) {
            return new WP_Error( 'fotozlecenia_bank_csv_read', __( 'Nie można odczytać pliku CSV.', 'fotozlecenia' ) );
        }

        // Normalizuj kodowanie do UTF-8 (mBank eksportuje zwykle w CP1250).
        if ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
            if ( function_exists( 'iconv' ) ) {
                $conv = @iconv( 'CP1250', 'UTF-8//TRANSLIT', $raw );
                if ( $conv !== false ) {
                    $raw = $conv;
                }
            } elseif ( function_exists( 'mb_convert_encoding' ) ) {
                $raw = mb_convert_encoding( $raw, 'UTF-8', 'CP1250' );
            }
        }
        // Usuń BOM.
        $raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );

        // Wykryj separator: ';' (typowe dla PL) vs ','.
        $delimiter = ( substr_count( $raw, ';' ) >= substr_count( $raw, ',' ) ) ? ';' : ',';

        $lines = preg_split( '/\r\n|\r|\n/', $raw );
        $transactions = array();

        foreach ( $lines as $line ) {
            if ( trim( $line ) === '' ) {
                continue;
            }
            $cells = str_getcsv( $line, $delimiter );
            if ( empty( $cells ) ) {
                continue;
            }

            $date = self::normalize_date( trim( $cells[0], " \t\"'" ) );
            if ( $date === null ) {
                continue; // Nie wiersz transakcji (nagłówek / preambuła).
            }

            $transactions[] = array(
                'date' => $date,
                'text' => self::clean_text( implode( ' ', $cells ) ),
            );
        }

        if ( empty( $transactions ) ) {
            return new WP_Error( 'fotozlecenia_bank_csv_empty', __( 'Nie znaleziono transakcji w pliku CSV.', 'fotozlecenia' ) );
        }

        return $transactions;
    }

    // ---------------------------------------------------------------------
    // Wspólne
    // ---------------------------------------------------------------------

    /**
     * Podziel zdekodowany tekst PDF na transakcje wg dat: każda data zaczyna
     * segment trwający do następnej daty. Numer zamówienia w opisie należy do
     * najbliższej poprzedzającej go daty (data księgowania/operacji).
     *
     * @param string $text
     * @return array
     */
    private static function segment_by_dates( $text ) {
        $clean = self::clean_text( $text );

        if ( ! preg_match_all( '/\d{4}-\d{2}-\d{2}/', $clean, $m, PREG_OFFSET_CAPTURE ) ) {
            return array();
        }

        $transactions = array();
        $count = count( $m[0] );
        for ( $i = 0; $i < $count; $i++ ) {
            $date  = $m[0][ $i ][0];
            $start = $m[0][ $i ][1] + strlen( $date );
            $end   = ( $i + 1 < $count ) ? $m[0][ $i + 1 ][1] : strlen( $clean );
            $transactions[] = array(
                'date' => $date,
                'text' => substr( $clean, $start, $end - $start ),
            );
        }

        return $transactions;
    }

    /**
     * Wyczyść tekst przed matchowaniem: usuń długie ciągi cyfr (numery kont,
     * telefony) i kody pocztowe, żeby nie tworzyły fałszywych trafień.
     *
     * @param string $text
     * @return string
     */
    private static function clean_text( $text ) {
        $text = preg_replace( '/\d{11,}/', ' ', $text );   // numery rachunków, długie ciągi
        $text = preg_replace( '/\b\d{2}-\d{3}\b/', ' ', $text ); // kody pocztowe (35-604)
        return $text;
    }

    /**
     * Znormalizuj datę do 'Y-m-d' (akceptuje ISO oraz d.m.Y / d-m-Y).
     *
     * @param string $value
     * @return string|null
     */
    private static function normalize_date( $value ) {
        if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value ) ) {
            return $value;
        }
        if ( preg_match( '#^(\d{2})[.\-/](\d{2})[.\-/](\d{4})$#', $value, $m ) ) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        return null;
    }
}
