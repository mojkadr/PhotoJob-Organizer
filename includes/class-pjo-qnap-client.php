<?php
/**
 * FotoZlecenia_QNAP_Client — klient QNAP File Station API (QTS 5+)
 *
 * Reużywa wzorzec auth z testu połączenia (Settings → QNAP):
 *  - login: POST /cgi-bin/authLogin.cgi  (user + pwd=base64) → <authSid>
 *  - operacje: /cgi-bin/filemanager/utilRequest.cgi?func=...&sid=...
 *
 * Bezpośredni cURL (NIE wp_remote_*) — bo na sesje.mojkadr.eu wtyczki (W3TC/Cart Editor)
 * hookują WP HTTP middleware i zwracają puste body w AJAX context (lekcja z v1.3.3).
 *
 * Obsługa OBU formatów odpowiedzi File Station (lekcja feedback_qnap_v5_api_lesson):
 *  - v4: { "status": 1, ... }
 *  - v5: { "success": "true", "status": 25, ... }
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_QNAP_Client {

    /** @var string */
    private $host;
    /** @var int */
    private $port;
    /** @var bool */
    private $use_ssl;
    /** @var bool */
    private $verify_ssl;
    /** @var string */
    private $user;
    /** @var string */
    private $password;

    /** @var string Zalogowany SID (pusty = brak sesji) */
    private $sid = '';

    /** @var string Ostatni błąd (dla diagnostyki) */
    public $last_error = '';

    /** @var array Surowe logi requestów (dla debug w UI) */
    public $log = array();

    /** Limity bezpieczeństwa przy rekurencyjnym indeksowaniu źródła */
    const MAX_INDEX_FILES = 200000;
    const MAX_INDEX_DEPTH = 14;

    /**
     * @param array|null $settings Nadpisanie ustawień (domyślnie z fotozlecenia_settings_qnap).
     */
    public function __construct( $settings = null ) {
        $c = self::polaczenie(
            $settings ?: get_option( 'fotozlecenia_settings_qnap', array() ),
            $settings ? null : self::z_fotopanelu(), // Test z formularza (wartości z pól) = zawsze własne dane.
            class_exists( 'FotoZlecenia_Settings' ) ? FotoZlecenia_Settings::get_qnap_password() : ''
        );
        $this->host       = $c['host'];
        $this->port       = $c['port'];
        $this->use_ssl    = $c['use_ssl'];
        $this->verify_ssl = $c['verify_ssl'];
        $this->user       = $c['user'];
        $this->password   = $c['password'];
        $this->zrodlo     = $c['zrodlo'];
    }

    /** @var string Skąd dane logowania: 'fotopanel' albo 'fotozlecenia'. */
    public $zrodlo = 'fotozlecenia';

    /**
     * Dane połączenia (2.3.0): przy FotoPanelu jego „Połączenie z NAS” — jedno miejsce na host, konto i hasło dla
     * wszystkich modułów; bez FotoPanelu własne ustawienia FotoZleceń, jak dotąd. Czysta logika (testy bez WP).
     *
     * @param array      $wlasne       Opcja `fotozlecenia_settings_qnap`.
     * @param array|null $fp           null = brak FotoPanelu; inaczej host, port, ssl, username, password (odszyfrowane).
     * @param string     $haslo_wlasne Hasło z ustawień FotoZleceń.
     */
    public static function polaczenie( array $wlasne, $fp, $haslo_wlasne ) {
        if ( is_array( $fp ) ) {
            return array(
                'host'       => trim( (string) ( $fp['host'] ?? '' ) ),
                'port'       => (int) ( $fp['port'] ?? 443 ),
                'use_ssl'    => (bool) ( $fp['ssl'] ?? true ),
                'verify_ssl' => false, // Jak dotąd w FotoZleceniach: NAS z własnym certyfikatem (przypinanie klucza ma tylko FotoPanel).
                'user'       => (string) ( $fp['username'] ?? '' ),
                'password'   => (string) ( $fp['password'] ?? '' ),
                'zrodlo'     => 'fotopanel',
            );
        }

        return array(
            'host'       => isset( $wlasne['host'] ) ? trim( (string) $wlasne['host'] ) : '',
            'port'       => isset( $wlasne['port'] ) ? abs( (int) $wlasne['port'] ) : 443,
            'use_ssl'    => isset( $wlasne['use_ssl'] ) ? (bool) $wlasne['use_ssl'] : true,
            'verify_ssl' => isset( $wlasne['verify_ssl'] ) ? (bool) $wlasne['verify_ssl'] : false,
            'user'       => isset( $wlasne['user'] ) ? trim( (string) $wlasne['user'] ) : '',
            'password'   => (string) $haslo_wlasne,
            'zrodlo'     => 'fotozlecenia',
        );
    }

    /** Czy FotoPanel jest włączony z funkcjami połączenia — wtedy FotoZlecenia logują się jego kontem. */
    public static function przez_fotopanel() {
        return function_exists( 'FotoPanel\\Qnap\\settings' ) && function_exists( 'FotoPanel\\Crypto\\decrypt' ) && function_exists( 'FotoPanel\\Crypto\\site_key' );
    }

    /** Dane połączenia FotoPanelu; hasło nieczytelne (np. po przeniesieniu strony) = puste → „nie skonfigurowany”. */
    private static function z_fotopanelu() {
        if ( ! self::przez_fotopanel() ) {
            return null;
        }
        $s     = \FotoPanel\Qnap\settings();
        $haslo = '' === $s['password_enc'] ? null : \FotoPanel\Crypto\decrypt( $s['password_enc'], \FotoPanel\Crypto\site_key() );

        return array( 'host' => $s['host'], 'port' => $s['port'], 'ssl' => $s['ssl'], 'username' => $s['username'], 'password' => (string) $haslo );
    }

    public function is_configured() {
        return $this->host !== '' && $this->user !== '' && $this->password !== '';
    }

    public function base_url() {
        $proto = $this->use_ssl ? 'https' : 'http';
        return sprintf( '%s://%s:%d', $proto, $this->host, $this->port );
    }

    /** ============ AUTH ============ */

    public function login() {
        if ( $this->sid !== '' ) {
            return true;
        }
        if ( ! $this->is_configured() ) {
            $this->last_error = 'fotopanel' === $this->zrodlo
                ? __( 'Połączenie z NAS-em nie jest skonfigurowane — FotoPanel → Połączenie z NAS.', 'fotozlecenia' )
                : __( 'QNAP nie jest skonfigurowany (host / użytkownik / hasło).', 'fotozlecenia' );
            return false;
        }
        $url = $this->base_url() . '/cgi-bin/authLogin.cgi';
        $res = $this->raw_request( $url, 'POST', array(
            'user' => $this->user,
            'pwd'  => base64_encode( $this->password ),
        ), array( 'Accept: text/xml, application/xml' ) );

        if ( $res === false ) {
            return false; // last_error ustawiony
        }
        $body = $res['body'];
        $sid = '';
        if ( preg_match( '#<authSid>(<!\[CDATA\[)?([^<\]]+)(\]\]>)?</authSid>#', $body, $m ) ) {
            $sid = $m[2];
        } elseif ( preg_match( '#<authSid>([^<]+)</authSid>#', $body, $m ) ) {
            $sid = $m[1];
        }
        $passed = '';
        if ( preg_match( '#<authPassed>(?:<!\[CDATA\[)?([^<\]]*)#', $body, $m ) ) {
            $passed = $m[1];
        }
        if ( $sid === '' || $passed !== '1' ) {
            $this->last_error = sprintf(
                __( 'Logowanie do QNAP nie powiodło się (authPassed=%s).', 'fotozlecenia' ),
                $passed !== '' ? $passed : 'brak'
            );
            return false;
        }
        $this->sid = $sid;
        return true;
    }

    public function logout() {
        if ( $this->sid === '' ) {
            return;
        }
        $url = $this->base_url() . '/cgi-bin/authLogout.cgi?sid=' . rawurlencode( $this->sid );
        $this->raw_request( $url, 'GET' );
        $this->sid = '';
    }

    /** ============ FILE STATION OPS ============ */

    /**
     * Wywołanie File Station utilRequest.cgi.
     *
     * @param string $func  np. get_list, createdir, copy, rename, stat
     * @param array  $params
     * @param string $method
     * @return array|false  Zdekodowany JSON lub false (last_error ustawiony).
     */
    private function fs_request( $func, $params = array(), $method = 'GET' ) {
        if ( ! $this->login() ) {
            return false;
        }
        $params = array_merge( array( 'func' => $func, 'sid' => $this->sid ), $params );
        $url = $this->base_url() . '/cgi-bin/filemanager/utilRequest.cgi';

        if ( $method === 'GET' ) {
            $url .= '?' . $this->build_query( $params );
            $res = $this->raw_request( $url, 'GET', null, array( 'Accept: application/json, text/xml' ) );
        } else {
            $res = $this->raw_request( $url, 'POST', $params, array( 'Accept: application/json, text/xml' ) );
        }
        if ( $res === false ) {
            return false;
        }
        $json = json_decode( $res['body'], true );
        if ( ! is_array( $json ) ) {
            $this->last_error = sprintf(
                __( 'QNAP zwrócił nie-JSON dla func=%s (HTTP %d): %s', 'fotozlecenia' ),
                $func, $res['code'], substr( wp_strip_all_tags( $res['body'] ), 0, 200 )
            );
            return false;
        }
        return $json;
    }

    /**
     * Czy odpowiedź File Station to sukces? Obsługuje formaty v4 i v5.
     */
    private function is_ok( $json ) {
        if ( ! is_array( $json ) ) {
            return false;
        }
        if ( isset( $json['success'] ) ) {
            $s = $json['success'];
            if ( $s === true || $s === 'true' || $s === 1 || $s === '1' ) {
                return true;
            }
        }
        if ( isset( $json['status'] ) ) {
            $st = (int) $json['status'];
            // v4: status=1 OK. v5: status 0/25 spotykane jako OK przy success.
            if ( $st === 1 ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Lista zawartości folderu.
     *
     * @return array|false  Lista wpisów [ ['filename'=>, 'isfolder'=>0/1], ... ]
     */
    public function get_list( $path ) {
        $json = $this->fs_request( 'get_list', array(
            'path'      => $path,
            'list_mode' => 'all',
            'start'     => 0,
            'limit'     => 100000,
            'sort'      => 'filename',
            'dir'       => 'ASC',
        ), 'GET' );
        if ( $json === false ) {
            return false;
        }
        // datas (v5) lub data (v4) → lista (także pusty folder = pusta tablica).
        if ( isset( $json['datas'] ) && is_array( $json['datas'] ) ) {
            return $json['datas'];
        }
        if ( isset( $json['data'] ) && is_array( $json['data'] ) ) {
            return $json['data'];
        }
        // Brak listy danych. Jeśli odpowiedź NIE jest OK → realny błąd (ścieżka nie
        // istnieje / brak dostępu) — sygnalizujemy false, a nie cichą pustą listę.
        if ( ! $this->is_ok( $json ) ) {
            $this->last_error = sprintf(
                __( 'Nie można wylistować "%s" (QNAP: %s)', 'fotozlecenia' ),
                $path, substr( wp_json_encode( $json ), 0, 200 )
            );
            return false;
        }
        return array();
    }

    /**
     * Czy ścieżka (folder) istnieje? Sprawdza przez get_list rodzica.
     */
    public function folder_exists( $path ) {
        $parent = rtrim( dirname( $path ), '/' );
        $name = basename( $path );
        if ( $parent === '' ) {
            $parent = '/';
        }
        $items = $this->get_list( $parent );
        if ( $items === false ) {
            return false;
        }
        foreach ( $items as $it ) {
            if ( isset( $it['filename'] ) && $it['filename'] === $name && ! empty( $it['isfolder'] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Utwórz pojedynczy folder (idempotentnie — "już istnieje" traktujemy jako OK).
     */
    public function createdir( $parent_path, $folder_name ) {
        $json = $this->fs_request( 'createdir', array(
            'dest_path'   => $parent_path,
            'dest_folder' => $folder_name,
        ), 'GET' );
        if ( $json === false ) {
            return false;
        }
        if ( $this->is_ok( $json ) ) {
            return true;
        }
        // Folder już istnieje → OK. QNAP zwraca różne kody, więc weryfikujemy realnie.
        if ( $this->folder_exists( rtrim( $parent_path, '/' ) . '/' . $folder_name ) ) {
            return true;
        }
        $this->last_error = sprintf(
            __( 'Nie udało się utworzyć folderu "%s" w "%s": %s', 'fotozlecenia' ),
            $folder_name, $parent_path, wp_json_encode( $json )
        );
        return false;
    }

    /**
     * Utwórz zagnieżdżoną ścieżkę (mkdir -p). $full_path absolutny od share, np.
     * /MójKadr/Druk/2025-Zimowa/10316/Odbitki/15x23
     */
    public function make_path( $full_path ) {
        $full_path = '/' . trim( $full_path, '/' );
        $parts = explode( '/', trim( $full_path, '/' ) );
        $current = '';
        foreach ( $parts as $part ) {
            if ( $part === '' ) {
                continue;
            }
            $parent = $current === '' ? '/' : $current;
            if ( ! $this->createdir( $parent, $part ) ) {
                return false;
            }
            $current = $parent === '/' ? '/' . $part : $parent . '/' . $part;
        }
        return true;
    }

    /**
     * Skopiuj pojedynczy plik do folderu docelowego (zachowuje nazwę).
     *
     * @param string $source_dir   katalog źródłowy
     * @param string $source_file  nazwa pliku
     * @param string $dest_dir     katalog docelowy
     * @param bool   $overwrite
     */
    public function copy_file( $source_dir, $source_file, $dest_dir, $overwrite = true ) {
        $json = $this->fs_request( 'copy', array(
            'source_total' => 1,
            'source_path'  => $source_dir,
            'source_file'  => $source_file,
            'dest_path'    => $dest_dir,
            'mode'         => 1,
            'dup'          => $overwrite ? 'overwrite' : 'skip',
        ), 'GET' );
        if ( $json === false ) {
            return false;
        }
        if ( $this->is_ok( $json ) ) {
            return true;
        }
        // Weryfikacja realna: plik pojawił się w docelowym?
        if ( $this->file_exists_in( $dest_dir, $source_file ) ) {
            return true;
        }
        $this->last_error = sprintf(
            __( 'Kopiowanie "%s" → "%s" nie powiodło się: %s', 'fotozlecenia' ),
            $source_dir . '/' . $source_file, $dest_dir, wp_json_encode( $json )
        );
        return false;
    }

    /**
     * Zmień nazwę pliku w katalogu.
     */
    public function rename_file( $dir, $old_name, $new_name ) {
        if ( $old_name === $new_name ) {
            return true;
        }
        $json = $this->fs_request( 'rename', array(
            'path'        => $dir,
            'source_name' => $old_name,
            'dest_name'   => $new_name,
        ), 'GET' );
        if ( $json === false ) {
            return false;
        }
        if ( $this->is_ok( $json ) ) {
            return true;
        }
        if ( $this->file_exists_in( $dir, $new_name ) ) {
            return true;
        }
        $this->last_error = sprintf(
            __( 'Zmiana nazwy "%s" → "%s" w "%s" nie powiodła się: %s', 'fotozlecenia' ),
            $old_name, $new_name, $dir, wp_json_encode( $json )
        );
        return false;
    }

    public function file_exists_in( $dir, $filename ) {
        $items = $this->get_list( $dir );
        if ( $items === false ) {
            return false;
        }
        foreach ( $items as $it ) {
            if ( isset( $it['filename'] ) && $it['filename'] === $filename ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Zbuduj indeks plików źródłowych: basename(bez rozszerzenia, lowercase) → pełna ścieżka.
     * Rekurencyjnie przechodzi drzewo $root. Wynik cache'owany w instancji.
     *
     * @return array  [ 'dsc_4821' => array('dir'=>'/MójKadr/Sesje/...', 'file'=>'DSC_4821.JPG'), ... ]
     */
    /** @var array Memoizacja indeksu per root (jeden request = jeden skan magazynu) */
    private $index_cache = array();

    /** Czas życia trwałego cache indeksu magazynu */
    const INDEX_TTL = 900; // 15 min

    /**
     * Katalog cache (uploads/pjo-cache). Cache trzymamy w PLIKU, nie w transient/DB —
     * mapa ~5700 plików (1–2 MB) bywa zbyt duża dla wp_options (max_allowed_packet)
     * i przy wyłączonym object cache transient cicho nie zapisuje się → re-skan za każdym
     * razem. Plik JSON jest pewny i szybki w odczycie.
     */
    private function index_cache_dir() {
        $u = wp_upload_dir();
        $dir = trailingslashit( $u['basedir'] ) . 'pjo-cache';
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
            @file_put_contents( $dir . '/index.html', '' ); // brak listingu
        }
        return $dir;
    }

    private function index_cache_file( $root ) {
        return $this->index_cache_dir() . '/srcidx-' . md5( $root . '|' . $this->host . '|' . $this->user ) . '.json';
    }

    /**
     * @param string $root
     * @param bool   $force  true → pomiń cache i przeskanuj od nowa.
     */
    public function index_source_files( $root, $force = false ) {
        if ( ! $force && isset( $this->index_cache[ $root ] ) ) {
            return $this->index_cache[ $root ];
        }
        $file = $this->index_cache_file( $root );
        if ( ! $force && is_readable( $file ) && ( time() - filemtime( $file ) ) < self::INDEX_TTL ) {
            $map = json_decode( (string) file_get_contents( $file ), true );
            if ( is_array( $map ) ) {
                $this->index_cache[ $root ] = $map;
                return $map;
            }
        }
        $map = array();
        $count = 0;
        $this->index_recurse( $root, $map, $count, 0 );
        $this->index_cache[ $root ] = $map;
        // Cache tylko niepusty wynik (pusty = zła ścieżka/błąd → nie utrwalaj).
        if ( ! empty( $map ) ) {
            @file_put_contents( $file, wp_json_encode( $map ) );
        }
        return $map;
    }

    /**
     * Indeks magazynu dla miniatur (2.4.0): plik cache bez względu na wiek (zdjęcia w magazynie się nie przenoszą,
     * a pełne skanowanie trwa); bez cache — jedno skanowanie pod blokadą, równoległe żądania czekają i czytają wynik.
     *
     * @return array<string, array{dir: string, file: string}>
     */
    public function cached_or_build_index( $root ) {
        $file = $this->index_cache_file( $root );
        $map  = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
        if ( is_array( $map ) ) {
            return $map;
        }
        $lock = fopen( $file . '.lock', 'c' );
        if ( false === $lock || ! flock( $lock, LOCK_EX ) ) {
            return array();
        }
        $map = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
        $map = is_array( $map ) ? $map : $this->index_source_files( $root, true );
        flock( $lock, LOCK_UN );
        fclose( $lock );
        return $map;
    }

    /**
     * Pobranie jednego pliku z NAS-a prosto na dysk (bez trzymania 26 MB w pamięci). Sukces = HTTP 200 i niepusty
     * plik; czy to obraz, sprawdza dopiero edytor obrazów (NAS potrafi oddać JSON z błędem i kodem 200).
     */
    public function download_to( $dir, $file, $target ) {
        if ( ! $this->login() ) {
            return false;
        }
        $url = $this->base_url() . '/cgi-bin/filemanager/utilRequest.cgi?' . $this->build_query( array( 'func' => 'download', 'sid' => $this->sid, 'isfolder' => 0, 'compress' => 0, 'source_path' => $dir, 'source_file' => $file, 'source_total' => 1 ) );
        $fh  = fopen( $target, 'wb' );
        if ( false === $fh ) {
            $this->last_error = __( 'Nie da się zapisać pliku tymczasowego.', 'fotozlecenia' );
            return false;
        }
        $ch = curl_init( $url );
        curl_setopt_array( $ch, array( CURLOPT_FILE => $fh, CURLOPT_SSL_VERIFYPEER => $this->verify_ssl, CURLOPT_SSL_VERIFYHOST => $this->verify_ssl ? 2 : 0, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_FOLLOWLOCATION => false ) );
        curl_exec( $ch );
        $errno = curl_errno( $ch );
        $code  = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        $err   = curl_error( $ch );
        curl_close( $ch );
        fclose( $fh );
        if ( $errno || 200 !== $code || 0 === (int) filesize( $target ) ) {
            $this->last_error = $errno ? sprintf( __( 'Błąd cURL #%d: %s', 'fotozlecenia' ), $errno, $err ) : sprintf( __( 'NAS nie oddał pliku (HTTP %d).', 'fotozlecenia' ), $code );
            return false;
        }
        return true;
    }

    /**
     * Wyczyść trwały cache indeksu magazynu (po dodaniu nowych sesji).
     */
    public function clear_source_index( $root ) {
        unset( $this->index_cache[ $root ] );
        $file = $this->index_cache_file( $root );
        if ( file_exists( $file ) ) {
            @unlink( $file );
        }
        // sprzątanie po starym transiencie (z 1.6.5)
        delete_transient( 'fotozlecenia_srcidx_' . md5( $root . '|' . $this->host . '|' . $this->user ) );
    }

    private function index_recurse( $dir, &$map, &$count, $depth ) {
        if ( $depth > self::MAX_INDEX_DEPTH || $count >= self::MAX_INDEX_FILES ) {
            return;
        }
        $items = $this->get_list( $dir );
        if ( $items === false ) {
            return;
        }
        foreach ( $items as $it ) {
            $name = $it['filename'] ?? '';
            if ( $name === '' || $name === '.' || $name === '..' ) {
                continue;
            }
            $full = rtrim( $dir, '/' ) . '/' . $name;
            if ( ! empty( $it['isfolder'] ) ) {
                $this->index_recurse( $full, $map, $count, $depth + 1 );
            } else {
                $base = self::strip_ext( $name );
                $key = mb_strtolower( $base );
                // Pierwsze trafienie wygrywa (nie nadpisujemy — gdyby był duplikat nazwy w 2 sesjach).
                if ( ! isset( $map[ $key ] ) ) {
                    $map[ $key ] = array( 'dir' => $dir, 'file' => $name );
                }
                $count++;
                if ( $count >= self::MAX_INDEX_FILES ) {
                    return;
                }
            }
        }
    }

    public static function strip_ext( $filename ) {
        return preg_replace( '/\.[^.]+$/', '', $filename );
    }

    public static function get_ext( $filename ) {
        if ( preg_match( '/\.([^.]+)$/', $filename, $m ) ) {
            return $m[1];
        }
        return '';
    }

    /** ============ LOW-LEVEL cURL ============ */

    /**
     * @return array{body:string,code:int,content_type:string}|false
     */
    private function raw_request( $url, $method = 'GET', $post = null, $headers = array() ) {
        if ( ! function_exists( 'curl_init' ) ) {
            $this->last_error = __( 'PHP cURL niedostępne na serwerze.', 'fotozlecenia' );
            return false;
        }
        $ch = curl_init( $url );
        $opts = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_SSL_VERIFYPEER => $this->verify_ssl,
            CURLOPT_SSL_VERIFYHOST => $this->verify_ssl ? 2 : 0,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_USERAGENT      => 'FotoZlecenia/' . ( defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '0' ) . ' (FolderBuilder)',
            CURLOPT_FOLLOWLOCATION => false,
        );
        if ( ! empty( $headers ) ) {
            $opts[ CURLOPT_HTTPHEADER ] = $headers;
        }
        if ( $method === 'POST' ) {
            $opts[ CURLOPT_POST ] = true;
            $opts[ CURLOPT_POSTFIELDS ] = is_array( $post ) ? $this->build_query( $post ) : (string) $post;
        }
        curl_setopt_array( $ch, $opts );
        $raw = curl_exec( $ch );
        $errno = curl_errno( $ch );
        $err = curl_error( $ch );
        $code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        $content_type = (string) curl_getinfo( $ch, CURLINFO_CONTENT_TYPE );
        $header_size = (int) curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
        curl_close( $ch );

        if ( $errno ) {
            $hint = '';
            if ( $errno === 28 ) {
                $hint = ' ' . __( '(timeout)', 'fotozlecenia' );
            } elseif ( $errno === 60 ) {
                $hint = ' ' . __( '(certyfikat SSL — odznacz "Weryfikuj" w ustawieniach QNAP)', 'fotozlecenia' );
            }
            $this->last_error = sprintf( __( 'Błąd cURL #%d: %s', 'fotozlecenia' ), $errno, $err ) . $hint;
            return false;
        }
        $body = $header_size > 0 ? substr( $raw, $header_size ) : $raw;
        $this->log[] = array( 'url' => $url, 'method' => $method, 'code' => $code, 'len' => strlen( (string) $body ) );
        return array( 'body' => (string) $body, 'code' => $code, 'content_type' => $content_type );
    }

    /**
     * http_build_query z rawurlencode (poprawne kodowanie UTF-8 i spacji w ścieżkach QNAP).
     */
    private function build_query( $params ) {
        $pairs = array();
        foreach ( $params as $k => $v ) {
            $pairs[] = rawurlencode( $k ) . '=' . rawurlencode( (string) $v );
        }
        return implode( '&', $pairs );
    }
}
