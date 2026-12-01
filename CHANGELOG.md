# CHANGELOG — FotoZlecenia (dawniej PhotoJob Organizer)

## [2.13.1] — 2026-12-01 — same JPG po wydaniu dostępu = Zrealizowane

### Changed
- Zamówienie z galerii z samymi JPG (wersja cyfrowa), opłacone i z wydanym dostępem (FotoDostęp), ma status
  „Zrealizowane” bez ręcznej zmiany — klient dostał już mail z linkiem, więc bez dodatkowej wiadomości. Ręczny status
  wygrywa; „Opłacone” da się ustawić także przy wydanym JPG. Wymaga FotoWyboru 0.2.19 (API zleceń 8: `wydanie`).

## [2.13.0] — 2026-12-01 — status realizacji zamówień z galerii, numer FC, przychód bez dubli

### Added
- **Status realizacji opłaconego zamówienia z galerii:** Opłacone → W realizacji → Zrealizowane (lista + „Zapisz”).
  Fluent Cart kończy zamówienie przy wpłacie, więc dalszy etap prowadzą FotoZlecenia. „Powiadom klienta” (zaznaczone
  domyślnie) wysyła wiadomość z numerem zamówienia tą samą drogą co „Wiadomość do klienta” — trafia do historii, a odpowiedź
  klienta wraca do panelu. Ten sam status albo powrót do „Opłacone” = bez maila. Zrealizowane mają kolor zrealizowanych.
  Tabela `fotozlecenia_realizacja` (schemat bazy 2.5.0); brak wpisu = Opłacone.
- **Kod zamówienia w kasie pod naszym numerem** („#99” i pod spodem „Fluent Cart LRZ96COHYDYY” z linkiem do zamówienia
  w panelu FC) — wymaga FotoWyboru 0.2.18 (API zleceń 7); ze starszym wiersz wygląda jak dotąd.

### Fixed
- **„Przychód” w aplikacji liczył galerie i archiwum dwa razy** — raz jako „Sklep WooCommerce”, raz jako własne źródło
  (listopad: 1160 zł zamiast 580 zł, „Sklep WooCommerce (6) 580 zł” przy zerze zamówień Woo). Raport księgowy był dobry.
- **Stare zamówienia: dwa razy „Zrealizowane”** („Zrealizowane” i „↺ jak w starym sklepie (Zrealizowane)”). Powrót do
  statusu ze sklepu pokazuje się tylko przy innym statusie; zapis statusu takiego jak w sklepie nie zostawia własnej zmiany.

## [2.12.0] — 2026-11-30 — odpowiedzi klientów w panelu

### Added
- **Odpowiedzi klientów w historii wiadomości.** Klient klika „Odpowiedz” na „Wiadomość do zamówienia #…” — odpowiedź
  idzie na Gmail sklepu (Reply-To maili sklepu), a FotoZlecenia co 10 minut (WP-Cron) przenoszą ją do historii wiadomości
  tego zamówienia z galerii: zielony wpis „↩ odpowiedź klienta · adres”, bez cytatu naszej wiadomości i bez podpisu.
  Dopasowanie: numer „#NR” w temacie i nadawca = adres, na który poszła wiadomość z tym numerem. Inne maile są pomijane.
- **Znaczek nowych odpowiedzi** przy ✉ na liście zamówień i komunikat nad listą z numerami zamówień (także spoza filtra
  dat). Otwarcie historii oznacza odpowiedzi jako przeczytane.
- **Ustawienia → „Odpowiedzi klientów”:** konto Gmail i hasło aplikacji Google (szyfrowane jak hasło NAS-a, nigdy nie
  wraca do formularza), stan ostatniego sprawdzenia, „Zapisz i sprawdź pocztę teraz”.
- Panel tylko czyta skrzynkę (IMAP `EXAMINE` + `BODY.PEEK`): w Gmailu nic się nie zmienia, mail zostaje nieprzeczytany.
  Własny klient IMAP po TLS — PHP na Hostido nie ma rozszerzenia `imap`. Maile Gmail, Outlook (Windows-1250), iPhone,
  ISO-8859-2, sam HTML.

### Changed
- Tabela `fotozlecenia_wiadomosci`: kolumny `od_klienta`, `nowa`, `message_id` (unikalny — ten sam mail nie wejdzie dwa
  razy). Schemat bazy 2.4.0. Nagłówek panelu w wierszu: „Wiadomości z klientem”.

Bez FotoWyboru (tylko sklep WooCommerce) zakładka działa, ale odpowiedzi na notatki WooCommerce nie są czytane.

## [2.11.0] — 2026-11-30 — telefon klienta przy zamówieniu z galerii

### Added
- **Telefon klienta** w kolumnie kontaktu zamówienia z galerii, pod e-mailem, jako link `tel:` — jak przy zamówieniach
  starego sklepu. Kasa Fluent Cart wymaga telefonu od 30.11.2026; starsze zamówienia i pakiet z góry go nie mają.

Wymaga FotoWyboru 0.2.16 (API zleceń 6: telefon przy zamówieniu). Ze starszym FotoWyborem kolumna pokazuje sam e-mail.

## [2.10.0] — 2026-11-30 — pakowanie zamówień z galerii

### Changed
- Zamówienie z galerii na liście „Zamówienia”: **wiersz na każde zdjęcie** — plik × sztuki — kwota tego zdjęcia,
  pod spodem rodzaj pozycji z ceną i dziecko („Odbitka 15×23 (25,00 zł, kolejna 10,00 zł) · Kacper F”,
  „Wersja elektroniczna: JPG (35,00 zł)”), jak przy zamówieniach starego sklepu. Dodatki bez zdjęcia i pakiet osobno,
  z kwotą. Kwota zdjęcia: pierwsza sztuka pozycji po cenie pierwszej, kolejne po cenie kolejnej (reguła wyceny FotoWyboru).
- **E-mail klienta** w kolumnie kontaktu zamówienia z galerii (był „—”). Telefonu kasa galerii nie zbiera.

### Fixed
- Pozycja kupiona, gdy w cenniku nazywała się samo „Odbitka” (rozmiar tylko w formacie), pokazuje i drukuje się
  z rozmiarem z cennika: „Odbitka 15×23”, folder `Wydruk odbitki/15x23` (wcześniej folder „Odbitka” bez rozmiaru).
  Także składniki pakietu („Odbitka 15×23 (w pakiecie)”).

Wymaga FotoWyboru 0.2.15 (API zleceń 5: format, ceny i kwoty przy zdjęciach, adresy listy jednym zapytaniem do kasy).
Ze starszym FotoWyborem lista działa jak dotąd, bez kwot, formatu i adresu.

## [2.9.0] — 2026-11-30 — konto klienta: co widzi w „Moich zdjęciach”

### Added
- **Zakładka „Konto klienta”**: szukanie po e-mailu, imieniu i nazwisku (słowa w dowolnej kolejności, także imię
  i nazwisko z danych rozliczeniowych) albo numerze zamówienia (stary sklep, numer kasy albo nasz numer z galerii).
  Dla każdej osoby (do 5): czy ma konto, ile zdjęć może TERAZ pobrać z konta, a przy każdym zamówieniu: nowy sklep —
  stan wersji cyfrowej, link, linie z nazwami plików (także zamówienia złożone bez logowania — kasa nie przypina ich
  do konta, więc klient ich tam nie widzi); stary sklep — galeria na QNAP-ie z kodem, nazwy zdjęć, termin.
- Linki QNAP sprawdzane na żywo ze strony udostępniania (`SSID` / `ERR_CODE`, wynik 10 minut w pamięci): „✓ link działa”,
  „✗ link nie istnieje” (zdjęcia za nim nie liczą się jako dostępne), „? nie udało się sprawdzić”.
- Ostrzeżenia tam, gdzie „zdjęcia są na koncie” byłoby nieprawdą: zakup bez logowania przy istniejącym koncie (archiwum
  nie przypięło go do konta), gość bez konta, zdjęcia z Dysku Google bez pliku, dostęp wygasły, zamówienie anulowane,
  wersja cyfrowa niewydana / w przygotowaniu / z błędem. Tylko odczyt; uprawnienie jak zarządzanie zamówieniami.

## [2.8.0] — 2026-11-30 — aplikacja na telefon

### Added
- **Aplikacja na telefon** pod `/fotozlecenia-app/` (ikona na ekranie głównym iPhone'a, manifest, ciemny motyw):
  **Wpłaty** — zamówienia z galerii czekające na wpłatę (numer, kwota, dziecko, sesja, „wersja cyfrowa”) i „Wpłata
  zaksięgowana” z pytaniem; potwierdzenie idzie tą samą ścieżką co „Potwierdź wpłatę” w panelu (kontrakt FotoWyboru:
  kasa, dziennik z dopiskiem „(aplikacja)”, wydanie wersji cyfrowej — od razu, bo API kopie WP-Cron).
  **Przychód** — ten miesiąc / poprzedni / ten rok / własny zakres (do 400 dni) ze wszystkich źródeł raportu księgowego:
  galerie, sklep WooCommerce, stary sklep z archiwum; sumy w groszach. **Telefon** — konto, nazwa, „Odłącz”.
- **Parowanie kodem**: panel FotoZlecenia → „Aplikacja na telefon” → „Pokaż kod parowania” (8 znaków bez O/0/I/1/L,
  10 minut, jednorazowy, nowy unieważnia poprzedni); lista podłączonych telefonów z „Odłącz”. Urządzenie = token
  w ciasteczku `fz_app` (HttpOnly, Secure, SameSite=Strict, 400 dni), w bazie tylko SHA-256 tokenu
  (tabela `fotozlecenia_urzadzenia`, schemat 2.3.0). Zmiany (POST) tylko z nagłówkiem `X-FZ-App`; limit 10 prób
  parowania na 15 minut z jednego IP; odpowiedzi bez pamięci podręcznej (także LiteSpeed).
- Do telefonu nie trafiają ścieżki ani pliki z NAS-a — karta wpłaty ma tylko numer, kwotę, dziecko, sesję i liczbę sztuk.

## [2.7.0] — 2026-11-30 — wiadomości do klienta przy zamówieniu

### Added
- **„Wiadomości do klienta”** w rozwiniętym wierszu zamówienia (jak „Notatka dla klienta” w WooCommerce): historia
  (najnowsze u góry), pole treści, „Wyślij do klienta” z pytaniem o adres; przycisk ✉ w akcjach wiersza rozwija wiersz
  i stawia kursor w polu. Tylko dla zarządzających zamówieniami — pracownik recepcji panelu nie widzi.
- Zamówienie sklepu: notatka dla klienta WooCommerce — mail „Notatka dla klienta” wysyła WooCommerce, historia to
  notatki zamówienia (widać je też w edycji zamówienia Woo). Wyłączony w Woo mail = komunikat, że klient nic nie dostał.
- Zamówienie z galerii (Fluent Cart, pakiet z góry): mail wysyłają FotoZlecenia w wyglądzie maili sklepu (karta: sklep,
  „Wiadomość do zamówienia #N · sesja”, treść, „Odpowiedz na tego maila”) na adres z kontraktu FotoWyboru
  (`email_zamowienia`, API zleceń 4 — z kasy, a przy pakiecie z góry pierwsza osoba zaproszona do sesji). Historia
  w tabeli `fotozlecenia_wiadomosci`, także wiadomość, której poczta nie przyjęła („nie wysłano — błąd poczty”).
  „Usuń zaznaczone” zabiera historię usuniętych zamówień z galerii. Stare zamówienia (archiwum) — bez wiadomości.
- Treść jako czysty tekst: pusta linia = akapit, HTML z pola zostaje dosłownie (escapowany przy wyświetleniu), bez
  znaków sterujących, do 5000 znaków. Zamówienie bez adresu = odmowa z podpowiedzią.
- Wymaga FotoWyboru 0.2.14 (`API_ZLECENIA` 4) dla zamówień z galerii; starszy = komunikat w panelu, zamówienia sklepu
  działają. Schemat bazy 2.2.0 (nowa tabela).

### Pomiar
- `tests/run.php` 136 OK; kontrole negatywne: 10 nowych (cel z formularza, pusta i za długa treść, brak adresu, HTML
  w mailu i w historii, akapity, stan „nie wysłano”, znaki sterujące, entery z Windows) — każda pada. Test złapał
  „galeria:7⏎” przechodzące przez `$` w wyrażeniu (poprawione na `\z`).
- Staging `foto.`: `wiadomosci.e2e.js` Edge i Firefox po 12/12 + etap usuwania 2/2 — podrobiony nonce → 403; ✉ rozwija
  wiersz z pustą historią i adresem; pusta treść bez wysyłki; wysyłka z pytaniem o adres → „Wysłano”, wpis w historii,
  „<” i `<b>` dosłownie; notatka Woo; zamówienie bez adresu — pole wyłączone, a AJAX z ważnym nonce odmawia. Dowód z bazy
  i z pliku przechwyconych maili (`wiadomosci-staging.php stan`): wiersz historii ok=1, notatka dla klienta Woo, dwa maile
  na adres testowy, „Cena &lt; 50 zł” raz escapowane (bez `&amp;lt;`); po „Usuń zaznaczone” historia z galerii 1 → 0.
  Mail z galerii w 390 i 1280 px: karta mieści się w ekranie, dwa akapity. Pliki na serwerze = paczki (172/172).

## [2.6.1] — 2026-11-29 — miniatury i czyste opcje w starych zamówieniach

### Fixed
- Opcje pozycji ze starego sklepu bez HTML-a ceny z WAPF: „15x23cm (25,00 zł)” zamiast `<span class="woocommerce-Price-amount…`.
  Ponowne „Wgraj” tej samej paczki poprawia już wgrane zamówienia (status zmieniony w panelu zostaje).

### Added
- Miniatury zdjęć przy pozycjach starych zamówień — po nazwie pozycji (= nazwa pliku) z magazynu na NAS-ie, ten sam
  mechanizm co przy zamówieniach spoza sklepu; ładują się dopiero po rozwinięciu wiersza, brak pliku = „?”.

## [2.6.0] — 2026-11-29 — „Stare zamówienia” i raport ze wszystkich źródeł

### Added
- Zakładka **„Stare zamówienia”**: zamówienia starego sklepu z paczki eksportu (`sesje-eksport`, repo `fotopanel`)
  wgrywane do osobnej tabeli `fotozlecenia_archiwum` — **bez zamówień WooCommerce i Fluent Carta**, więc bez maili do
  klientów i bez automatów wydania. Paczka leży w `<katalog domeny>/fotozlecenia-paczki/<RRRRMMDD-GGMMSS>/` (obok
  katalogu WWW; PHP strony na Hostido widzi tylko katalog domeny — open_basedir, zmierzone). Przed wgraniem: suma
  `zamowienia.json` zgodna z `SUMY.sha256` (niepełna kopia = odmowa), podgląd nowe / zmienione / bez zmian / po
  miesiącach. Wgranie powtarzalne — nowsza paczka dogrywa nowe i nadpisuje zmienione polami ze sklepu.
- Stare zamówienia na liście **„Zamówienia”** (wplecione po dacie, te same filtry: daty, status, FV, szukaj) z oznaczeniem
  „🗄 archiwum”, pozycjami (format, dodatkowe odbitki, wersja cyfrowa) i zmianą statusu — zmieniony status zostaje przy
  kolejnym wgraniu. Ukryte pola pozycji (np. hasło dostępu Photo Access) nie trafiają do archiwum.
- **Raport księgowy ze wszystkich źródeł** (`FotoZlecenia_Raport_Zrodla`): do 2.5.0 liczył tylko WooCommerce, a nowy sklep
  sprzedaje przez galerie. Dochodzą opłacone zamówienia z galerii (Fluent Cart, pakiet z góry; z kasy Woo są już jako
  zamówienia sklepu) i opłacone zamówienia z archiwum — z podpisem źródła w kolumnie płatności.
- Schemat bazy 2.1.0 (nowa tabela).

### Pomiar
- `tests/run.php` 114 OK; kontrole negatywne 42/42 (8 nowych: zaokrąglenie kwot, ukryte pola, zmiana w sklepie przy
  ponownym wgraniu, status z panelu, filtr statusu, suma paczki, nazwa katalogu, podwójne liczenie kasy Woo).
- Staging `foto.`: `archiwum.e2e.js` Edge i Firefox — etap a 13/13 (podgląd, wgranie, zła suma → odmowa, lista, pozycje
  bez hasła, zmiana statusu, filtry), etap b 4/4 (zmiana w starym sklepie → nowa kwota, status z panelu zostaje). Odczyt z
  bazy i z generatora raportu: anulowane w panelu i wstrzymane poza raportem. Pliki na serwerze = paczka (38/38).
- Prawdziwa paczka `20261128-180726` (tylko `zamowienia.json`, `manifest.json`, `SUMY.sha256`): 297 zamówień wgranych,
  0 błędów; w archiwum 0 pól z „_ada_” (dosłownie) i 0 kluczy opcji z „_”. Kopia bazy przed:
  `~/foto-kopie/foto-przed-archiwum-zamowien-20261129-203805.sql.gz`.

## [2.5.0] — 2026-11-25 — „Usuń zaznaczone” na liście zamówień

### Added
- Przycisk **„Usuń zaznaczone”** w pasku zaznaczonych (np. zamówienia testowe), z pytaniem, co się stanie. Zamówienia
  sklepu i spoza sklepu → kosz WooCommerce (WooCommerce → Zamówienia → Kosz). Zamówienia z galerii usuwa FotoWybór
  (kontrakt `usun_z_galerii`, API zleceń 3): najpierw w kasie — z kasy Woo do kosza, z Fluent Carta na stałe jego API
  (prawdziwego opłaconego zamówienia FC nie usuwa, testowe zawsze), pakiet z góry wraca do wolnych — potem jego dane;
  moduł wydający zapomina wydania. Odmowa kasy = zamówienie zostaje, powód w komunikacie nad listą (po odświeżeniu).
  Usunięte zamówienia z galerii znikają ze znaczników „w paczce” (pliki paczki na NAS-ie zostają).
- Wymaga FotoWyboru 0.2.2 (`API_ZLECENIA` 3); starszy = komunikat „Zaktualizuj FotoWybór”, nic nie znika.

### Pomiar
- `tests/run.php` 87 OK, kontrole negatywne 34/34; FotoWybór: 1502 OK, 5 nowych kontroli usuwania padają.
- Staging `foto.`: `usuwanie.e2e.js` Edge i Firefox po 8/8 — podrobiony nonce → 403, nic nie znika; z pięciu zaznaczonych
  sklep i galeria z kasy Woo w koszu, FC testowe usunięte w FC, pakiet z góry usunięty i pakiet sesji wolny, FC „na żywo”
  opłacone — odmowa FC z numerem z listy, wiersz zostaje (odczyt z bazy: `usuwanie-staging.php stan`). Kontrola
  negatywna E2E (FotoWybór kasuje mimo odmowy kasy) → 2 porażki. Pliki na serwerze = repo (327/327).

## [2.4.0] — 2026-11-25 — Jedna lista zamówień, miniatury z NAS-a, działający filtr dat

### Changed
- **„Zamówienia” i „Zamówienia z galerii” = jedna lista.** Zamówienie z galerii opłacane w kasie WooCommerce jest
  jednym wierszem sklepu z oznaczeniem „🖼 z galerii” (sesja, zdjęcia z galerii w rozwinięciu, „Potwierdź wpłatę”);
  z Fluent Carta i pakietu z góry — wiersz wpleciony po dacie. Stronicowanie zostaje po zamówieniach sklepu, a zamówienie
  z galerii trafia na stronę, na której stałoby po dacie (okno między ostatnim zamówieniem sklepu poprzedniej strony
  a ostatnim tej strony — każde na dokładnie jednej stronie). Filtry działają na obu rodzajach (status sklepu → stan
  galerii, „FV: tak” bez galerii, szukaj po numerze, dzieciach i sesji). Licznik = sklep + galerie z zakresu dat.
- Wyciąg z banku nad listą: data wpłaty przy zamówieniach z galerii, które na nią czekają.
- Paczka druku z zaznaczonych: sklep i galerie pod jednym numerem (najpierw sklep, galerie dopisane do jego numeru;
  same galerie — nowy numer z nazwy sesji).
- Kontrakt FotoWyboru `API_ZLECENIA` ≥ 2 (zakres dat, miniatury); starszy FotoWybór = komunikat „Zaktualizuj FotoWybór”.

### Added
- **Miniatury z pliku na NAS-ie** dla pozycji bez obrazka produktu (zamówienie spoza sklepu, produkt bez zdjęcia
  w Mediach): plik odszukany po nazwie w indeksie magazynu (jak paczka druku), pobrany raz i zmniejszony do 320
  i 1280 px; katalog o losowej nazwie z `.htaccess`, wydaje go tylko `admin-ajax` z uprawnieniem i nonce. NAS nie ma
  własnych miniatur magazynu (`get_thumb` oddaje obrazek zastępczy — sprawdzone na `/MójKadr/SESJE`).
- Przy zamówieniach z galerii — gotowe miniatury FotoPanelu (podpisane adresy z kontraktu).

### Fixed
- **Filtr dat „Od/Do” na liście nie działał** (od zawsze na HPOS): zakres `>=OD...DO 23:59:59` WooCommerce odrzucał
  w całości i lista pokazywała wszystkie zamówienia. Teraz znaczniki czasu w strefie strony (zmierzone: 26 → 25).

### Removed
- Zakładka „Zamówienia z galerii” (stary adres `fotozlecenia-galerie` pokazuje wspólną listę) i jej osobny formularz
  paczki druku.

### Pomiar
- `tests/run.php` 84 OK (`test-lista.php`, `test-miniatury.php`), kontrole negatywne 32/32 (11 nowych).
- Staging `foto.`: `lista.e2e.js` Edge i Firefox po 19/19 (wplatanie, oznaczenie wiersza Woo, miniatury FotoPanelu,
  miniatura z NAS-a: pierwsze otwarcie 4–5 s, z cache 0,55 s, powiększenie 1280 px; podrobiony nonce miniatury → 403;
  wyciąg → „Potwierdź wpłatę”; paczka A+B: 4 pliki na NAS-ie, rekord `G57,G56`); kontrola negatywna E2E (bez miniatury
  z NAS-a) → porażka. `stronicowanie.e2e.js` Edge i Firefox po 7/7; na kodzie 2.3.0 pada na filtrze dat.
  Plik miniatury i katalog wprost przez HTTP → 403. Pliki na serwerze = repo (325/325 razem z FotoPanelem i FotoWyborem).

## [2.3.0] — 2026-11-24 — Ustawienia bez dubli: NAS z FotoPanelu, bez banków, sezonów i placówek

### Changed
- **Połączenie z NAS-em przy FotoPanelu = jego „Połączenie z NAS”** (host, konto, hasło) — jedno miejsce dla wszystkich
  modułów. Zakładka „QNAP” → „NAS i ścieżki”: przy FotoPanelu bez pól logowania i testu (link do FotoPanelu), zostają
  ścieżki folderów klientów, magazynu zdjęć i budowania druku, formaty odbitek, numeracja wydruków. Dawne dane logowania
  zostają w opcji nietknięte; bez FotoPanelu (sklep przed przełączeniem) — formularz jak dotąd.
  Nieskonfigurowany NAS w FotoPanelu = komunikat „FotoPanel → Połączenie z NAS”, bez cichego powrotu do starego hasła.
- Lista zamówień: kolumna **„Płatność”** = metoda płatności z zamówienia (ustawiana w kasie — FotoWybór → Kasa
  i płatności) zamiast ręcznej listy banków; bank wpisany ręcznie przed 2.3.0 widać pod spodem.

### Removed
- Zakładki **Banki, Sezony, Placówki** i przycisk „Odśwież z WooCommerce” (sezony i placówki były tylko podglądem kategorii
  produktów WooCommerce — w galeriach FotoPanelu produktów nie ma; filtry listy zamówień dalej je wykrywają same).
- Ręczny wybór banku przy zamówieniu (akcja `bank`) i domyślna lista banków przy aktywacji.

### Pomiar
- `tests/run.php` 60 OK (`test-polaczenie-nas.php`), kontrole negatywne 21/21.
- Staging `foto.`: klient NAS FotoZleceń loguje się kontem FotoPanelu i widzi magazyn `/MójKadr/SESJE`; E2E
  `fotozlecenia-panel.e2e.js` Edge i Firefox po 43/43 (zakładki ustawień, NAS bez pól logowania, „Przeglądaj” magazyn
  przez FotoPanel, kolumna „Płatność”). Kontrola negatywna E2E (FotoPanel „niewidoczny”) → 2 porażki.
- E2E: odsiew szumu Firefoksa „Object” parowany z przerwanym `users/me` na końcu testu, nie w chwili błędu — zdarzenia
  przychodzą w dowolnej kolejności.

## [2.2.0] — 2026-11-24 — moduł FotoPanelu: menu, licencja, aktualizacje

### Changed
- Przy włączonym FotoPanelu FotoZlecenia rejestrują się jako jego moduł (`fotopanel_register_modules`, API 1):
  pozycja „FotoZlecenia” w menu FotoPanel i na liście „Zainstalowane moduły”, ekrany (Zamówienia, Zamówienia
  z galerii, Raport księgowy, Ustawienia, Przegląd) przełączane zakładkami, menu FotoPanelu podświetla „FotoZlecenia”.
  Adresy ekranów bez zmian (`admin.php?page=fotozlecenia-*`) — formularze, filtry i zakładki przeglądarki działają dalej.
- **Licencja i aktualizacje na kluczu FotoPanelu** (pole `file` modułu → sprawdzacz aktualizacji rdzenia z kluczem,
  serwer potwierdza moduł `fotozlecenia`) — jak FotoWybór.
- Podstrony chowane w menu FotoPanelu dopiero w `admin_head`: usunięte w `admin_menu` tracą rodzica przy
  sprawdzaniu dostępu i WordPress odmawia wejścia.
- Własne menu FotoZleceń zostaje: bez FotoPanelu (sklep przed przełączeniem) i dla każdego, kto nie widzi menu
  FotoPanelu (pracownik recepcji — rdzeń wymaga `manage_options`).

### Pomiar
- `tests/run.php` 55 OK (13 nowych w `test-fotopanel-modul.php`, w tym opis modułu przez prawdziwy walidator rejestru
  FotoPanelu), kontrole negatywne 19/19.
- Staging `foto.` (`tests/e2e/fotozlecenia-panel.e2e.js`), Edge i Firefox po 37/37: menu FotoPanel z jedną pozycją,
  6 adresów ekranów z właściwą zakładką i podświetleniem, klik w zakładkę, filtr GET, lista modułów, telefon 390 px;
  kierownik sklepu (bez `manage_options`) — własne menu, bez zakładek. Rdzeń zbudował sprawdzacz aktualizacji
  `fotozlecenia` z kluczem licencji. Kontrola negatywna E2E: chowanie podstron w `admin_menu` → 403 na każdym ekranie.

## [2.1.0] — 2026-11-24 — Zamówienia z galerii FotoWyboru (plan FotoPanelu, etap 4 / U6)

### Added
- **FotoZlecenia → „Zamówienia z galerii”**: zamówienia rodziców z galerii FotoWyboru (FotoPanel) — wyłącznie przez
  kontrakt FotoWyboru `API_ZLECENIA` 1, bez jego tabel. Filtr stanu, zawartość zamówienia, numer paczki.
- **Wpłaty:** wgrany wyciąg (PDF/CSV, ten sam parser co raport księgowy; walidacja wydzielona do
  `FotoZlecenia_Bank_Statement::parse_upload()`) pokazuje „Wpłata z wyciągu: data” przy zamówieniach czekających.
  Numer liczy się tylko w kontekście „Zamówienie nr N” / „nr N” — numery kasy przy galeriach bywają małe (FC: 11, 24)
  i goła liczba łapała numer rachunku albo datę (złapane w E2E na stagingu). Bez numeru: dziecko + kwota (matcher raportu).
  **„Potwierdź wpłatę”** osobno przy każdym zamówieniu (nonce + uprawnienie + zamówienie czeka; masowego nie ma) →
  FotoWybór oznacza opłacone w kasie, dziennik ze źródłem „fotozlecenia”.
- **Paczka druku z zamówień z galerii:** te same foldery i nazwy plików co zamówienia WooCommerce
  (`{Wydruk}/{Nr}/{Typ}/{Rozmiar}/{rozmiar}-{ilość}x_{nrZam}_{nazwa}`; „Odbitka 15×23” → `Wydruk odbitki/15x23`,
  „Karta Folio BOX — biała ramka” → `Karta Folio BOX/biała ramka`), numer wydruku z tego samego licznika, nowy folder
  albo dopisanie do istniejącego. Kopia połączeniem FotoPanelu z NAS-em (zdjęcia galerii leżą na tym NAS-ie — bez
  drugiego hasła). Wersja cyfrowa pominięta (wydaje FotoDostęp), dodatki bez zdjęć na liście do dołożenia, zdjęcie
  usunięte z galerii = wiersz z błędem. Powtórka nie dubluje plików.
- Rekord paczki trzyma zamówienia WooCommerce (liczby) i z galerii (`G<id>`) obok siebie — wcześniej dopisanie
  gubiło wszystko, co nie było liczbą.

### Pomiar
- `tests/run.php` 42 OK (charakterystyka nazewnictwa paczki z WooCommerce bez zmian), kontrole negatywne 15/15.
- Staging `foto.` (`tests/staging/galerie-staging.php` + `tests/e2e/galerie.e2e.js`), Edge i Firefox po 11/11:
  podrobiony formularz odrzucony (kontrola negatywna), wyciąg CSV → 1 dopasowanie mimo innych zamówień z małymi
  numerami, potwierdzenie → opłacone w FotoWyborze, Woo „Zrealizowane”, dziennik „fotozlecenia”; paczka na NAS-ie
  3 pliki pod poprawnymi nazwami (odczyt `list_directory`), powtórka 3 × „już było”, telefon 390 px; sprzątanie
  z NAS-a i bazy potwierdzone.

## [2.0.0] — 2026-11-24 — PhotoJob Organizer → FotoZlecenia, zgodność z HPOS

Ta sama wtyczka (kod 1.9.0) pod nową nazwą, w rodzinie FotoPanelu.

### Changed
- **Nazwa i trwałe nazwy:** folder i plik `fotozlecenia/fotozlecenia.php`, domena tłumaczeń `fotozlecenia`, ekrany
  `fotozlecenia*`, opcje, tabele (`{prefix}fotozlecenia_*`), uprawnienia i rola „Pracownik Foto” (`fotozlecenia_*`),
  klasy `FotoZlecenia_*`, stałe `FOTOZLECENIA_*`. Bez zmian: metadane zamówień `_pjo_*` (dane na zamówieniach),
  katalog pamięci podręcznej `uploads/pjo-cache`, klasy CSS `pjo-` (nietrwałe), klucz szyfrujący hasło NAS-a.
- **Przejście z PhotoJoba przy włączeniu:** aktywacja wyłącza PhotoJob Organizer (i drugą kopię FotoZleceń) i kopiuje
  jego dane (`FotoZlecenia_Migration`): 7 opcji z licznikiem numerów wydruków i zaszyfrowanym hasłem NAS-a, 5 tabel
  (wspólne kolumny, liczba wierszy sprawdzona), konta pracowników dostają nową rolę. Stare dane zostają (powrót możliwy),
  migracja powtarzalna bez dublowania. Stan na ekranie „Przegląd”.
- **Strażniki:** włączony obok stary PhotoJob → FotoZlecenia czekają z komunikatem (nie ładują kodu); druga kopia
  w innym folderze → komunikat zamiast błędu krytycznego (cały kod ładowany dopiero po strażniku w `fotozlecenia.php`).
- **HPOS:** deklaracja zgodności z `custom_order_tables` i kasą blokową — znika ostrzeżenie WooCommerce
  o niezgodnej wtyczce. Linki „Edytuj zamówienie” z `$order->get_edit_order_url()` (działały tylko przy HPOS).
- `build-zip.py` → `releases/fotozlecenia-<wersja>.zip`; kontrola ukośników czyta `orig_filename` (była ślepa).

### Pomiar
- `tests/run.php` 19 OK, kontrole negatywne 8/8; staging `foto.` (`tests/staging/migracja-e2e.sh`): migracja 17/17,
  kontrola negatywna przed aktywacją 13 porażek, strażnik PhotoJoba i drugiej kopii, powtórka bez dublowania;
  E2E `fotozlecenia-panel.e2e.js` Edge i Firefox 11/11 + kontrola negatywna (deklaracja HPOS cofnięta → ostrzeżenie wraca).

## [1.9.0] — 2026-11-24 — Szybciej: lista zamówień, duble, raport, rozwinięcie wiersza

Te same ekrany co w 1.8.2, bajt w bajt (sumy kontrolne wyników przed i po zmianie równe), mniej pracy bazy i PHP.
Pomiar na stagingu `foto.margol.xce.pl` (WooCommerce 11.3 z HPOS, 1500 zamówień z 24 miesięcy, 208 otwartych),
mediana z 5 przebiegów, pusta pamięć podręczna obiektów jak na początku żądania:

| Ekran | 1.8.2 | 1.9.0 |
|---|---|---|
| Lista zamówień, duble liczone od zera | 186 ms, 42 zapytania | 38 ms, 28 zapytań |
| Lista, 200 na stronę | 178 ms | 132 ms |
| Wykrywanie dubli | 136 ms, 23 zapytania | 2 ms, 5 zapytań |
| Raport księgowy, 12 miesięcy | 535 ms, 2179 zapytań | 400 ms, 20 zapytań |
| Rozwinięcie wiersza (6 pozycji) | 10 ms, 47 zapytań | 6 ms, 31 zapytań |

Pełne żądanie strony „Zamówienia” przez przeglądarkę na tym hostingu: 0,6–0,8 s przed i po — tyle samo trwa pusty
kokpit WordPressa, więc zysk ginie w rozrzucie hostingu przy tej skali; rośnie z liczbą otwartych zamówień i historii.

### Changed
- **Duble (grupy pakowania)**: dane kontaktowe otwartych zamówień jednym zapytaniem SQL (HPOS albo klasyczne
  wpisy — obie gałęzie porównane na tych samych 208 zamówieniach: te same wiersze, kolejność i klastry) zamiast
  wczytywania każdego zamówienia jako pełnego obiektu. Logika klastrów wydzielona do `build_clusters()` (testy).
- **Lista zamówień**: strona i liczba wszystkich wyników z jednego `wc_get_orders( paginate )` — wcześniej drugie
  zapytanie pobierało identyfikatory wszystkich pasujących zamówień tylko po to, żeby je policzyć.
- **Raport księgowy**: zamówienia czytane hurtem (`return => objects`) zamiast `wc_get_order()` na każde (N+1).
- **Rozwinięcie wiersza**: produkty, kategorie i miniatury pozycji do pamięci podręcznej kilkoma zapytaniami;
  kategorie z `get_the_terms()` (ta sama kolejność po nazwie).

### Fixed
- **Kategoria produktu w rozwiniętym wierszu znów widoczna** — serwer wysyłał `categories`, a skrypt czytał
  nieistniejące `it.cats` (błąd od 1.4.0).

### Added
- `tests/`: `run.php` (logika bez WordPressa), `negative-controls.php` (każda kontrola wywraca test),
  `staging/perf-*.php` (dane do pomiaru, pomiar z sumami kontrolnymi, porównanie gałęzi SQL, czas żądań HTTP),
  `e2e/zamowienia.e2e.js` (Edge i Firefox). `.gitignore` przestał wycinać `tests/`.

## [1.8.2] — 2026-08-18 — Data wpłaty: fallback po kliencie i kwocie

### Added
- **Dopasowanie przelewów BEZ numeru zamówienia w tytule** („Opłata za zdjęcia
  Pola P Żłobek Zielony Motylek", „ZDJĘCIA GABRIEL KOSTEK"). Zamówienia
  niedopasowane po numerze przechodzą przez drugi przebieg: dopasowanie po
  **wszystkich tokenach imienia i nazwiska klienta ORAZ kwocie** (brutto/netto)
  — wyłącznie wśród przelewów niezużytych przez match numerowy, każdy przelew
  pokrywa najwyżej jedno zamówienie.
- Odporność na warianty zapisu: polskie znaki vs ich brak („Zlamaniec" vs
  „ZŁAMANIEC"), tekst sklejony bez spacji z PDF („PIKKAROLINAUL…"), znaki
  spoza ASCII zdegradowane do `?` w PDF, drugie imię w danych nadawcy
  („ILONA KATARZYNA KOSTEK" vs „Ilona Kostek"), kwoty `145,00`/`145.00`.
- Bonus: fallback ratuje też numery sklejone z resztą tytułu w PDF
  („1535801_26WZG…" — granica cyfr ubijała match numerowy).

### Weryfikacja (E2E na realnym wyciągu, sesja wiosenna 2026)
- CSV mBank (01.05–12.08): 57 po numerze + 2 fallbackiem = **59/59 zamówień**.
- PDF mBank (01.06–31.07): 56 po numerze + 3 fallbackiem = **59/59**, w tym
  15358 ze sklejonym numerem; zero regresji, zero fałszywych dopasowań
  (daty 1:1 z wcześniejszym raportem tam, gdzie obie metody widzą przelew).

## [1.8.1] — 2026-08-16 — Fix nagłówka miesiąca w raporcie

### Fixed
- **Nagłówek raportu (XLSX i CSV) pokazywał zawsze miesiąc z daty początkowej** —
  raport za zakres wielomiesięczny (np. 2026-01-01 – 2026-08-16) miał w nagłówku
  „Miesiąc: STYCZEŃ 2026". Teraz zakres w obrębie jednego miesiąca daje
  „Miesiąc: CZERWIEC 2026", a dłuższy — „Okres: CZERWIEC 2026 – LIPIEC 2026"
  (nowy helper `get_period_label()` w `class-excel-exporter.php`).

## [1.8.0] — 2026-08-05 — Raport księgowy: kolumna „Data wpłaty" z wyciągu bankowego

### Added — dopasowanie rzeczywistych dat wpłat
- **Upload wyciągu bankowego** na stronie „Raport księgowy" (PDF lub CSV, opcjonalny).
  Gdy wgrany, do raportu dochodzi kolumna **„Data wpłaty"** (tuż po „Data zakupu") =
  rzeczywista data zaksięgowania przelewu za dane zamówienie.
- **Parser `PJO_Bank_Statement`** (`includes/class-pjo-bank-statement.php`), samodzielny,
  bez zewnętrznych zależności:
  - **PDF** (elektroniczne zestawienie operacji mBanku): dekoduje strumienie tekstu
    z ToUnicode CMap **per-font** (subset ArialMT/ArialBoldMT), po czym dzieli tekst na
    transakcje wg dat (data księgowania/operacji poprzedza opis z numerem zamówienia).
  - **CSV** (eksport operacji): autodetekcja kodowania (CP1250→UTF-8), separatora (`;`/`,`)
    i formatu daty; wierszem transakcji jest każdy wiersz zaczynający się od daty.
- **Dopasowanie po numerze**, nie regexem: dla każdego zamówienia z raportu szukamy
  jego numeru jako samodzielnego tokenu w treści przelewu (granice cyfr). Przed matchem
  wycinane są długie ciągi cyfr (IBAN-y) i kody pocztowe → zero fałszywych trafień.
  Obsługiwane różne formaty opisu: „Zamówienie numer 15273", „NUMER ZAMÓWIENIA: 15274",
  sama liczba „15278", „OPLATA ZA ZAMOWIENIE: 15277…". Wygrywa pierwsza chronologicznie wpłata.
- Podsumowanie raportu pokazuje „Dopasowano wpłat z wyciągu: X z Y".

### Bezpieczeństwo
- Upload waliduje typ (`wp_check_filetype_and_ext`: pdf/csv/txt), rozmiar (limit 20 MB),
  `is_uploaded_file`; plik parsowany z tmp, nie zapisywany na dysk. Nonce + capability
  (`pjo_export_accounting`) jak dotychczas.

## [1.7.2] — 2026-07-18 — Format odbitki 10x15 + formaty edytowalne w ustawieniach

### Added
- **Format `10x15`** w domyślnej liście formatów odbitek (klient zamawiający tylko 10x15).
- **Pole „Formaty odbitek" w Ustawienia → QNAP** — lista po przecinku, koniec z filtrem/kodem
  przy kolejnym formacie. Parser normalizuje wpisy do `NxM` („10 x 15 cm" → `10x15`),
  odrzuca śmieci i duplikaty; puste pole = domyślne z kodu (10x15, 15x23, 20x30).

### Uwaga (legacy „po jednej krawędzi")
- Scalanie starych etykiet jednokrawędziowych działa dalej: `10`→10x15, `23`→15x23,
  `30`→20x30. Krawędź `15` jest teraz niejednoznaczna (10x15 i 15x23) → celowo
  NIE jest zgadywana (zachowanie bezpieczne, bez zmian dla realnych danych).

## [1.7.1] — 2026-07-18 — Zamówienia spoza sklepu: picker zdjęć z magazynu QNAP

### Changed — pozycje wybierane z dysku zamiast wolnego tekstu
- Textarea „Pozycje" zastąpiona **przeglądarką magazynu zdjęć (QNAP)** w modalu:
  breadcrumb + drill-down po folderach sesji, zdjęcia z przyciskiem „➕ Dodaj";
  wybrane lądują w tabelce z **formatem** (lista znanych formatów odbitek,
  `pjo_settings_qnap['print_formats']` / filtr `pjo_print_formats`) i **ilością** per zdjęcie.
- Pozycja zapisuje się z meta w konwencji WAPF ze sklepu (`Wydruk odbitki` = format,
  `Ilość dodatkowych odbitek {format}` = ilość−1), a nazwa pozycji = nazwa pliku bez
  rozszerzenia → **Folder Builder dopasuje pliki źródłowe i policzy kopie identycznie
  jak przy zamówieniach ze sklepu** (wie skąd brać pliki przy budowaniu folderu druku).
- Nowy AJAX `pjo_manual_browse` (cap `pjo_manage_orders` + nonce): listuje foldery
  i obrazy wskazanej ścieżki; ścieżka **przycinana do magazynu źródłowego** (`source_root`,
  blokada `..`) — nie da się wyjść wyżej po NAS-ie. `known_formats()` upubliczniony.

## [1.7.0] — 2026-07-18 — Zamówienia spoza sklepu + porządki w dashboardzie

### Added — zamówienia spoza WooCommerce (żeby nic nie zginęło przy pakowaniu)
- Przycisk **„➕ Dodaj zamówienie spoza sklepu"** nad tabelą → modal (imię i nazwisko*,
  email, telefon, kwota, pozycje — jedna na linię z opcjonalnym `x2` na końcu, uwagi).
- Tworzy **prawdziwe zamówienie WC** (`created_via=pjo-manual`, status „W trakcie realizacji",
  meta `_pjo_manual_order`), więc działa cała reszta dashboardu: statusy, checkboxy,
  grupy pakowania, filtry i raport księgowy. W kolumnie Klient badge **„✍ spoza sklepu"**.
- Pozycje bez produktów WC — Folder Builder poprawnie je pomija (brak meta WAPF = skip),
  a uwagi/heurystyka FV lecą tym samym `sync_order_meta()` co dla zamówień ze sklepu.

### Removed — kolumna „Etap produkcji" (powielała status WC)
- Z dashboardu znikają: kolumna Etap produkcji, filtr etapu, przycisk
  „Zsynchronizuj etapy z Photo Access" oraz automat `PhotoJob_Access_Sync`
  (plik usunięty; auto-domykanie e-only zamówień było częścią etapu).
- Kolumna `production_status` w tabeli `pjo_order_meta` **zostaje** (dane historyczne
  nietracone; dbDelta nie dropuje kolumn).

### Changed — checkbox zaznaczania na skraju lewej strony
- Checkbox zamówienia = **pierwsza kolumna** tabeli (przed przyciskiem rozwijania),
  select-all w nagłówku tej kolumny. Koniec z checkboxem wciśniętym w kolumnę Klient.

### Performance
- **Koniec z N+1**: meta wszystkich zamówień strony pobierane JEDNYM zapytaniem
  (`fetch_page_meta()`), zamiast `SELECT *` per wiersz (30/stronę) + osobnego zapytania
  o pack_group przy klastrowaniu. Przy 200/stronę = ~201 zapytań mniej.

### Audyt (bez zmian w kodzie — wynik przeglądu 2026-07-18)
- `php -l` na wszystkich plikach: **0 błędów**.
- AJAX-y: komplet `current_user_can` + `check_ajax_referer`; SQL przez `$wpdb->prepare`;
  output eskejpowany (`esc_*` w PHP, `esc()`/`&lt;` w JS). Hasło QNAP AES-256-CBC
  kluczem pochodnym od `AUTH_KEY`. Bez zmian.

## [1.6.10] — 2026-07-07 — Fix śmieciowego folderu formatu (legacy „23cm")

### Fixed — stary zapis formatu po jednej krawędzi tworzył osobny folder
- Stare zamówienia zapisywały format odbitki po **długim boku** (np. `23cm` = 15x23, `30cm` = 20x30).
  `normalize_size()` rozpoznawał tylko format dwuwymiarowy (`15x23cm` → `15x23`), więc wartość
  z jedną liczbą przechodziła surowa → powstawał **śmieciowy folder `23cm`** obok `15x23`/`20x30`.
- Teraz etykieta po jednej krawędzi jest **dopasowywana do znanego formatu** (`23` → `15x23`,
  `30` → `20x30`) i pliki lądują w tym samym folderze co reszta. Dopasowanie tylko gdy
  **jednoznaczne** — przy kolizji krawędzi kod nie zgaduje (zostawia po staremu).
- Lista formatów konfigurowalna: opcja `pjo_settings_qnap['print_formats']` lub filtr
  `pjo_print_formats` (default: `15x23`, `20x30` = oferta sklepu).

> Uwaga: dotyczy PRZYSZŁYCH builderów. Folder `23cm` z wcześniejszego testu skasuj/przebuduj —
> te 4 zamówienia (15330, 15358, 15368, 15404) wpadną teraz do `15x23`.

## [1.6.9] — 2026-06-25 — Poprawna ilość odbitek + wiele wydruków na zdjęcie (Folio BOX)

### Fixed — ilość kopii w nazwie pliku
- Nazwa pliku miała zawsze `-1x` (brało `get_quantity()` z koszyka = 1). Teraz liczba kopii =
  **1 (bazowa) + „Ilość dodatkowych odbitek …"** z meta WAPF. Czyli `15x23-3x_…` gdy zamówiono
  1 + 2 dodatkowe, `15x23-5x_…` gdy 1 + 4 itd.

### Fixed — wiele wydruków na jednym zdjęciu (Folio BOX nie powstawał)
- Parser brał tylko meta o wartości wyglądającej jak rozmiar (`\dx\d`), więc **„Karty Folio BOX"
  (wartość „Biała ramka") były pomijane** — nie powstawał folder. Teraz jedno zdjęcie generuje
  **tyle plików, ile ma typów wydruku**: np. `Wydruk odbitki/15x23/…` ORAZ
  `Karty Folio BOX/Biała ramka/…` (ten sam plik źródłowy do obu folderów, własna ilość każdy).
- „Wersja elektroniczna" (cyfrowa) pomijana — nie trafia do druku.

## [1.6.8] — 2026-06-25 — Koniec folderów per zamówienie + dopisywanie do istniejącej paczki

### Fixed — budowanie tylko zbiorczo → JEDEN folder
- Per-wiersz **🗂** budował osobny numer/folder za każdym kliknięciem (`26ZiNMW5`, `W6`, `W7`…
  jeden na zamówienie). Teraz **🗂 w wierszu = tylko PODGLĄD planu** — kopiowanie na QNAP
  odbywa się wyłącznie **zbiorczo**: zaznacz zamówienia (1 lub wiele) i u góry kliknij
  **„🗂 Zbuduj NOWY folder druku"** → wszystko trafia pod jeden numer. Per-order fragmentacja
  jest teraz niemożliwa.
- Podgląd ma przycisk **„✓ Zaznacz do druku"** (odhacza checkbox + przewija do paska zbiorczego).

### Added — dodawanie zamówień do ISTNIEJĄCEGO folderu wydruku
- W pasku zbiorczym: **➕ Dodaj** + lista ostatnich paczek (`26ZiNMW4 · N plik. · data`).
  Zaznaczone zamówienia dopisują się do wybranego numeru, do tych samych podfolderów
  `{Typ}/{Rozmiar}` — bez nowego numeru. Rekord paczki scala listę zamówień i dolicza pliki.
- **Grupy pakowania** rozwijane automatycznie przy budowaniu/dopisywaniu (zaznaczenie jednego
  dubla pociąga bliźniaka — idą do tego samego folderu).

## [1.6.7] — 2026-06-20 — Bulk = jeden folder akcji + select-all + numeracja od N

### Changed — grupowe budowanie = JEDEN folder akcji (poprawiony zamysł)
- **🗂 Zbuduj foldery druku** kładzie WSZYSTKIE zaznaczone zamówienia pod **JEDNYM numerem
  wydruku** (jeden folder akcji), pogrupowane po `{Typ}/{Rozmiar}`. Wchodząc w folder formatu
  (np. `15x23`) masz wszystkie zdjęcia do druku z wielu zamówień razem — gotowe do labu.
  Wcześniej (1.6.6) bulk tworzył osobny numer per zamówienie — błędny zamysł.

### Added
- **Zaznacz wszystkie** — checkbox w nagłówku kolumny „Klient" zaznacza/odznacza wszystkie
  zamówienia na stronie (po filtrze) jednym kliknięciem.
- **Numer startowy wydruku** w Ustawienia → QNAP — od jakiej liczby startuje końcówka numeru.
  Sam zapis podbija licznik tylko w górę (nigdy nie cofa). **♻ Resetuj numerację** zeruje
  licznik do numeru startowego i czyści historię (rekordy + stemple 🖨 na zamówieniach) — do testów.

## [1.6.6] — 2026-06-20 — Grupowe budowanie folderów + cache indeksu w pliku

### Added — grupowe budowanie folderów druku
- Zaznacz zamówienia (checkboxy) → pasek u góry → **🗂 Zbuduj foldery druku**. Buduje
  wszystkie zaznaczone w JEDNYM żądaniu: **jedno logowanie + jeden skan magazynu** na całą
  paczkę (zamiast login+skan per zlecenie). Każde zamówienie/grupa dostaje swój numer wydruku.
  Pasek pokazuje się już przy 1 zaznaczonym; „Połącz w grupę pakowania" od 2.

### Fixed — cache indeksu nie trzymał się między zleceniami
- Cache indeksu magazynu przeniesiony z **transient (DB)** na **plik** (`uploads/pjo-cache/`).
  Mapa ~5700 plików (1–2 MB) bywała za duża dla `wp_options` (max_allowed_packet) i przy
  wyłączonym object cache transient cicho się nie zapisywał → re-skan przy KAŻDYM zleceniu.
  Plik JSON jest pewny → skan leci raz na 15 min, kolejne zlecenia z cache.

## [1.6.5] — 2026-06-20 — Cache indeksu magazynu + krótsza ścieżka druku

### Performance
- **Cache indeksu magazynu** (transient 15 min, klucz root+host+user). Skan ~5700 plików
  po całym drzewie magazynu (jeden HTTP get_list na folder przez DDNS) leci teraz RAZ —
  podgląd → wykonaj i kolejne zamówienia z tej samej sesji idą z cache (błyskawicznie).
- Przycisk **🔄 Odśwież indeks** w panelu planu — wymusza świeży skan po dodaniu nowych sesji
  (czyści transient). Cache utrwalany tylko gdy skan coś znalazł (pusty/błąd = nie cache'uje).

### Changed — krótsza ścieżka druku
- Struktura folderu druku spłaszczona: `{Wydruk}/{NUMER}/{Typ}/{Rozmiar}/…` — wycięte
  `{Sezon}/{NrZam}` (numer zamówienia i sezon są w NAZWIE pliku, więc folderów nie dublujemy).
  Było: `…/26ZiNMW1/2026-Wiosenna/15273/Wydruk odbitki/15x23`. Jest: `…/26ZiNMW1/Wydruk odbitki/15x23`.
  Krótsza ścieżka = mniej `createdir` = szybsze wykonanie.

## [1.6.4] — 2026-06-20 — Autor MójKadr + instant-save ścieżki magazynu

### Fixed
- Nagłówek wtyczki: **Author = MójKadr** (było „Twoje Imię"), Plugin URI / Author URI
  ustawione na realne.
- **Magazyn 0 plików = case-sensitive ścieżka.** Realna ścieżka to `/MójKadr/SESJE/…`
  (`SESJE` wielkimi literami), a domyślne/zapisane `/MójKadr/Sesje` na QNAP (Linux) to
  inny folder → 0 plików. Przeglądarka ścieżki to teraz pokazuje.

### Changed
- Przycisk **„✅ Użyj tej ścieżki jako magazynu"** w przeglądarce QNAP **zapisuje od ręki**
  (AJAX `pjo_set_source_path`) — koniec szukania „Zapisz zmiany" na dole. Jeden klik =
  ścieżka ustawiona i zapisana, wracasz do dashboardu i Folder Builder już ją widzi.

## [1.6.3] — 2026-06-20 — Auto-etap tylko dla zrealizowanych + przeglądarka ścieżki QNAP

### Changed
- Auto-etap produkcji (`PhotoJob_Access_Sync`) działa teraz **tylko dla zamówień
  ZREALIZOWANYCH** (status `completed`). Photo Access auto-grantuje też na „W realizacji"
  — te są pomijane. `auto_set_stage_on_grant()` zwraca bool → backfill liczy dokładnie.

### Added — przeglądarka ścieżki magazynu (znajdź właściwą ścieżkę File Station)
- Ustawienia → QNAP: przycisk **📂 Przeglądaj** przy polu „Ścieżka magazynu zdjęć".
  Listuje zawartość ścieżki na NAS (zapisane credentialsy), foldery klikalne (drill-down),
  „⬆ do góry", licznik plików, przycisk **✅ Użyj tej ścieżki**. Koniec zgadywania —
  widać dokładnie co File Station widzi i ustawia się właściwą ścieżkę magazynu.
  > Uwaga: „0 plików" na planie druku = magazyn źródłowy ma ZŁĄ ścieżkę — ustaw ją tutaj.

## [1.6.2] — 2026-06-20 — Auto-etap produkcji po grancie Photo Access

### Added — automatyczny etap produkcji
- **PhotoJob_Access_Sync** (zawsze ładowana) — nasłuchuje na post-meta
  `_ada_access_granted = yes`, którą Photo Access zapisuje w KAŻDEJ ścieżce grantu
  (procesor / legacy Drive / ręczne przypisanie / wymuszony reprocess). Bez edycji tamtej
  wtyczki. Po przyznaniu dostępu ustawia etap produkcji:
  - zamówienie **tylko elektroniczne** (brak odbitek) → **📧 Link wysłany**,
  - zamówienie **z odbitkami do druku** (JPG + wydruk) → **⚠ Niekompletne** (druk dalej do zrobienia).
  - Niedestrukcyjne: nie cofa ręcznie zaawansowanego etapu (działa tylko gdy etap pusty / „pending").
  - Dodaje notatkę do zamówienia z ustawionym etapem.
- **Backfill**: przycisk „🔄 Zsynchronizuj etapy z Photo Access" w dashboardzie — ustawia etap
  dla zamówień, które JUŻ mają przyznany dostęp (automat działa od teraz na nowe granty).
- Logika „tylko elektroniczne" scalona w jednym miejscu (`PhotoJob_Access_Sync::is_electronic_only`);
  dashboard deleguje, żeby heurystyka się nie rozjechała.

## [1.6.1] — 2026-06-20 — Poprawki: diagnostyka magazynu, dubel obok siebie, re-grant

### Fixed — #1 Magazyn źródłowy „0 plików" był cichy
- `PhotoJob_QNAP_Client::get_list()` rozróżnia teraz **pusty folder** od **błędu API**
  (ścieżka nie istnieje / brak dostępu) — błąd zwraca `false` + `last_error` zamiast
  cichej pustej listy.
- Folder Builder pokazuje **jasne ostrzeżenie** gdy magazyn zwróci 0 plików lub jest
  niedostępny, z nazwą ścieżki i podpowiedzią („to ścieżka File Station, np.
  `/SESJE/Zielony i Niebieski Motylek`"). Koniec mylącego „Plik nie znaleziony" przy
  złej ścieżce magazynu.
- Ustawienia → QNAP: pole „Ścieżka magazynu zdjęć" ma placeholder + opis tłumaczący,
  że to ścieżka File Station od nazwy zasobu (`M:\SESJE\…` = `/SESJE/…`).

### Added — #2 Szybki re-grant dostępu w dashboardzie
- Przycisk **🔓** w kolumnie Akcje każdego zamówienia → „wymuś ponowne przyznanie
  dostępu" bez wchodzenia w ekran zamówienia WC. Odpala **ten sam hook**
  (`woocommerce_order_action_ada_force_reprocess`) co akcja Photo Access (alpha16) —
  zero duplikacji logiki; gdy wtyczka nieaktywna, czytelny błąd.

### Changed — #3 Duble i grupy pakowania obok siebie
- Lista zamówień układa członków grupy pakowania / klastra dubli (mail/nazwisko) zaraz
  pod „kotwicą" (pierwszym w kolejności daty) — ułatwia pakowanie. Działa w obrębie
  bieżącej strony (jeśli bliźniak na innej stronie → zwiększ „/strona" lub zawęź filtr).

## [1.6.0] — 2026-06-18 — Grupy pakowania (#3) + Wydruki/numeracja (#4)

### Added — #3 Grupy pakowania (wykrywanie dubli)
- **PhotoJob_Duplicates** — wykrywa zamówienia W REALIZACJI dzielące ten sam e-mail
  LUB imię+nazwisko → klastry (cache 5 min). Niedestrukcyjne łączenie w **grupę
  pakowania** (`pack_group` w `pjo_order_meta`) — zamówienia zostają osobne w WC.
- **Dashboard**: checkbox przy kliencie + pasek „📦 Połącz w grupę pakowania",
  badge **👥 dubel** (tooltip z numerami bliźniaków), badge **📦 PACK-xxxx** (klik = rozłącz).

### Added — #4 Wydruki + numeracja
- **PhotoJob_Print_Batch** — numer wydruku `YY + inicjały firmy + litera sezonu +
  GLOBALNY licznik` → `26ZiNMW1`. Licznik atomowy (ON DUPLICATE KEY), nigdy się nie resetuje.
- **Integracja z Folder Builderem**: „Wykonaj na QNAP" nadaje numer wydruku, buduje pod
  `/Druk/{numer}/{Sezon}/{NrZam}/...`, **buduje CAŁĄ grupę pakowania** pod jednym numerem
  (jedna koperta), stempluje `print_batch` przy każdym zamówieniu, zapisuje rekord wydruku.
- **Dashboard**: badge **🖨 26ZiNMW1** przy zamówieniu (szybka kontrola „zamówione do druku");
  panel buildera pokazuje plany wszystkich zamówień grupy + nadany numer po wykonaniu.
- Tabela **pjo_print_batches** (number unikalny, order_ids, file_count, qnap_path).
- Memoizacja indeksu magazynu w kliencie QNAP (grupa N zamówień = 1 skan źródła).

### DB
- DB_VERSION → 1.5.0: `pjo_order_meta` +`pack_group` +`print_batch` (+indeksy);
  nowa tabela `pjo_print_batches`.

## [1.5.1] — 2026-06-18 — Dashboard UX (uwagi do panelu)

### Added
- **Bank domyślny** — gdy zamówienie nie ma przypisanego banku, dropdown pokazuje
  domyślnie pierwszy z listy (np. mBank) zamiast „— wybierz —”. *(Pod bramki płatnicze
  BLIK/Stripe/Montonio — osobne zadanie roadmapy.)*
- **Wersja elektroniczna → auto-zamknięcie** — nowy etap produkcji **📧 Link wysłany**;
  gdy zamówienie zawiera WYŁĄCZNIE wersje elektroniczne (brak odbitek do druku), ustawienie
  tego etapu od razu zmienia status WC na **Zrealizowane** (helper `order_is_electronic_only()`).
- **Lightbox miniatur** — w rozwiniętym zamówieniu klik w miniaturę otwiera duży podgląd
  (overlay, Esc/klik zamyka) — szybka wizualna identyfikacja zdjęcia.

## [1.5.0] — 2026-06-18 — Faza C: Folder Builder (QNAP)

### Added
- **Folder Builder** — generuje strukturę druku na QNAP wprost z zamówienia WC, eliminuje
  ręczne dopisywanie prefiksów `15x23-1x_10316_`. Konwencja:
  `{Sezon}/{NrZam}/{Typ}/{Rozmiar}/{rozmiar}-{ilość}x_{nrZam}_{nazwa}.{ext}`
- **PhotoJob_QNAP_Client** (`includes/class-pjo-qnap-client.php`) — klient File Station API:
  - login (reużyty wzorzec auth z testu QNAP: `authLogin.cgi` → `authSid`)
  - `make_path` (mkdir -p), `copy_file`, `rename_file`, `get_list`, `folder_exists`
  - **`index_source_files`** — rekurencyjny indeks magazynu źródłowego (basename→ścieżka),
    z limitami bezpieczeństwa (200k plików / głębokość 14)
  - bezpośredni cURL (omija WP HTTP middleware — lekcja v1.3.3), obsługa formatów v4/v5
- **PhotoJob_Folder_Builder** (`includes/class-pjo-folder-builder.php`) — silnik:
  - `build_plan()` — zamówienie → plan (sezon z kategorii, Typ+Rozmiar z meta WAPF,
    nazwa pliku = nazwa produktu WC); **dry-run** dopasowuje pliki źródłowe na QNAP
  - `execute_plan()` — tworzy foldery + kopiuje + przemianowuje pliki na QNAP
  - zapis bazowej ścieżki do `pjo_order_meta.qnap_folder_path`
- **Dashboard zamówień**: przycisk **🗂** w kolumnie Akcje → panel z planem (podgląd
  dopasowania źródeł) + przycisk **▶ Wykonaj na QNAP**; flaga ✅ gdy folder już zbudowany
- **Ustawienia → QNAP**: nowe pole **Ścieżka budowania druku** (`print_build_path`, default `/MójKadr/Druk`)

### Decisions (2026-06-18)
- Wykonanie: **fizycznie na QNAP** przez File Station API (nie sam plan)
- Nazwa pliku: **nazwa produktu WC = nazwa pliku zdjęcia** (tak tworzy je photo-adder)
- Bezpiecznik: **dry-run/podgląd przed wykonaniem** — każdy plik źródłowy weryfikowany
  w magazynie zanim cokolwiek się kopiuje

### DB
- DB_VERSION → 1.4.0 (migracja seeduje `print_build_path` do istniejącego `pjo_settings_qnap`;
  bez zmian schematu tabel — `qnap_folder_path` istniał od v1.3.0)

## [1.4.0] — 2026-06-09 — Faza B: Dashboard zamówień

### Added
- **Strona "Zamówienia"** w menu PhotoJob (`PhotoJob_Orders_Dashboard`)
- **Tabela 11 kolumn** wg Excela "Zestawienie zamówień":
  - Data | Nr | Klient | Email+Tel | Kwota | Status WC | Bank | Etap produkcji | Uwagi/FV | Akcje
  - Pracownik widzi okrojony zestaw (bez kwot/email/telefonu/banku) — moduł Reception ma swój focus
- **Filtry:** zakres dat, status WC, etap produkcji, FV (tak/nie), search (klient/nr/email)
- **Inline edit przez AJAX** (`pjo_update_order_field`):
  - Status WC (dropdown) → `$order->update_status()`
  - Bank (dropdown z `pjo_settings_banks`) → `pjo_order_meta.bank_account`
  - Etap produkcji (6 stanów: pending/sent_to_lab/received_from_lab/incomplete/ready_to_pack/shipped) → `pjo_order_meta.production_status`
- **Expand row** (przycisk +): AJAX (`pjo_get_line_items`) ładuje line items zamówienia z:
  - Thumbnail produktu
  - Nazwa + kategoria (ścieżka kategorii)
  - **Meta WAPF "Wydruk odbitki"** (typ + rozmiar, np. "15x23cm")
  - Ilość + kwota
- **Badge FV 🧾** + **badge uwagi 📝** z tooltip pokazującym treść `customer_note`
- **Kolory wierszy per status WC** (zielony processing, szary completed, czerwony cancelled)
- **Pagination** smart (1 … current-1 current current+1 … last) + per_page configurable (10-200)

### Notes
- HPOS (High Performance Orders Storage) wspierany — `wc_get_orders()` jest HPOS-safe
- Helper `production_status_label()` z emoji statusami (⏳📤📥⚠📦✅)

## [1.3.3] — 2026-06-09 — QNAP fix: bezpośredni cURL

### Fixed
- **QNAP test: puste body w AJAX context** — debug v1.3.2 ujawnił że na `sesje.mojkadr.eu` `wp_remote_post()` zwraca **puste body** w AJAX wp-admin, mimo że ten sam call z PHP CLI dostaje pełne 1100 bajtów XML. Coś z lokalnych wtyczek (W3TC? Cart Editor APF?) hookuje WP HTTP middleware. **Fix:** używamy bezpośrednio PHP cURL (`curl_init`/`curl_exec`) — bez middleware WP. Test wykonany przez `plink + curl + php-cli` na hostido potwierdził że QNAP odpowiada poprawnym XML auth, problem był tylko po stronie WP HTTP layer
- Dodatkowy parser `<authPassed>` obsługujący CDATA (`<authPassed><![CDATA[0]]></authPassed>`)
- Konkretne podpowiedzi cURL errno: #28 (timeout), #60 (SSL cert)

## [1.3.2] — 2026-06-09 — Hotfix QNAP debug + performance

### Added
- **DEBUG mode w QNAP teście** — gdy login się nie udaje, pod komunikatem pojawia się `<details>` "🔍 DEBUG" z URL/HTTP code/Content-Type/Body excerpt. Pozwala zdiagnozować dlaczego authPassed=brak (HTML zamiast XML? rate limit? inny endpoint?)
- **Cache `term_counts`** in-memory na request — zamiast WP_Query per term, 1 SQL po wszystkie kategorie

### Fixed
- **Performance zakładek Sezony/Placówki** — `count_products_in_category_tree()` robił `WP_Query` per term (100+ queries dla placówek). Zamienione na 1 SQL z `wp_term_taxonomy.count` (WP utrzymuje to automatycznie) + rekurencyjna suma poddrzewa w PHP. Zakładka powinna ładować się <500ms (poprzednio ~3s+)
- **QNAP authSid parsing** dodana obsługa CDATA (`<authSid><![CDATA[...]]></authSid>`)
- **QNAP error messages** — różne hinty dla różnych przypadków: HTML response → "to strona panelu, sprawdź port", authPassed=0 → "credentials wrong", brak XML → "endpoint nie odpowiada standardowo"

## [1.3.1] — 2026-06-09 — Hotfixy v1.3.0

### Fixed
- **Excel księgowy: brakujące dane firmy** — `get_company_info()` w `class-accounting-report-page.php` czytał TYLKO z WC settings (`get_bloginfo('name')`, `WC()->countries->get_base_*()`, `woocommerce_store_vat_number`), ignorując nowe `pjo_settings_company` z Settings PJO. Priority zmieniony: PJO Settings → fallback WC. Dorzucony REGON jako 4. pole nagłówka
- **Excel: puste linie "NIP: " gdy pole puste** — `isset()` → `! empty()` w exporterze
- **QNAP test: HTTP 404** — endpoint `/cgi-bin/filemanager/wfm2Login.cgi` nie istnieje na QTS 5+. Zmienione na `/cgi-bin/authLogin.cgi` (wzorzec z Photo Access alpha35 który działa)
- **QNAP: brak toggle HTTPS** — dodany checkbox **HTTPS** + checkbox **Weryfikuj certyfikat SSL** (default: HTTPS=on, verify=off — QNAP `*.myqnapcloud.com` ma self-signed)
- **QNAP test: niejasna obsługa response** — teraz precyzyjne parsing `<authSid>` + `<authPassed>` z XML, błąd HTTP 404 daje podpowiedź "sprawdź host/port"

## [1.3.0] — 2026-06-08 noc — Faza A.2: Auto-detect z WC + QNAP password

### Added
- **PhotoJob_WC_Inspector** — nowa klasa czytająca strukturę WC:
  - `get_seasons()` — auto-wykrycie sezonów z `product_cat` (kategorie 2. poziomu zawierające "Wiosenna"/"Zimowa"/"Letnia"/"Jesienna")
  - `get_facilities()` — auto-wykrycie placówek z hierarchii kategorii (Klient → Rok → Sezon → Oddział → Typ → Grupa)
  - `get_detected_sizes()` — skan line items WC, wyciąga unikalne wartości meta typu "Wydruk odbitki" (z wtyczki WAPF)
  - Cache 1h w `transient`, manualny refresh przyciskiem
- **Pole hasła QNAP** (`<input type="password">`) — wpisujesz hasło bezpośrednio, szyfrowane AES-256-CBC z kluczem pochodnym od `AUTH_KEY` z `wp-config.php`. Z bazy nie da się odczytać bez WP secrets
- **Test QNAP z form values** — AJAX bierze AKTUALNE wartości formularza (nie z bazy) — test działa od razu bez Save. Wskazuje skąd brane hasło: pole / zapisane / stała PHP
- **Helper `PhotoJob_Settings::get_qnap_password()`** — used przez Folder Builder w Fazie C
- **Przycisk "🔄 Odśwież z WooCommerce"** na zakładkach Sezony/Placówki

### Changed
- **Zakładka Sezony** — READ-ONLY auto-detect zamiast wpisywania (user explicit: "powinny być zczytywane z zamówień woo i kategorii"). Pokazuje wykryte sezony + rok + slug + liczba produktów + link do edycji term w WP
- **Zakładka Placówki** — READ-ONLY auto-detect z `product_cat` hierarchy. Drzewo: Klient → Rok → Sezon → Oddział → Typ grupy → Grupa. Filtr live + licznik. Bez CRUD
- **Zakładka Mapowanie produktów USUNIĘTA** — rozmiar/typ jest w meta line items WC (wtyczka WAPF: "Wydruk odbitki": "15x23cm (25 zł)"). Folder Builder w Fazie C parsuje to bezpośrednio z order, mapowanie ręczne niepotrzebne

### Removed
- Tabela `pjo_facilities` — przestaje być tworzona (auto-detect z product_cat). Stara tabela z v1.2.0 zostaje, ale ignorowana
- Option `pjo_settings_seasons` (lista sezonów) — auto z WC
- Option `pjo_settings_product_map` (mapowanie produktów) — niepotrzebne
- Handler `pjo_facility_action`, `pjo_auto_detect_products`, `pjo_search_products` — bezużyteczne po refactorze

### Fixed
- Test połączenia QNAP nie działał bez Save formularza (alerted "Host lub użytkownik nie jest ustawiony"). Teraz AJAX bierze wartości z form na żywo.

## [1.2.0] — 2026-06-08 wieczór — Faza A.1: Feedback iteration

### Added
- **Zakładka Placówki** (klienci instytucjonalni: Zielony Motylek/Bałtycka/żłobek). CRUD: dodaj/edytuj/usuń. Pola: klient, oddział, typ grupy, nazwa grupy, kod (dopasowanie do nazwy zdjęcia), adres, kontakt
- **Tabela `pjo_facilities`** w bazie
- **Pola `wants_invoice` + `invoice_data` + `customer_note_cached` + `facility_id`** w `pjo_order_meta`
- **Sync uwag klienta** — przy każdym `woocommerce_new_order` / `woocommerce_update_order` cache'ujemy `customer_note` do `pjo_order_meta.customer_note_cached`. Heurystyka: jeśli uwagi zawierają "faktur"/"FV"/"NIP" → ustawiamy `wants_invoice=1` i kopiujemy treść do `invoice_data` (do dopracowania w panelu zamówienia w Fazie B)
- **Auto-wykrycie mapowania produktów** — przycisk "⚡ Auto-wykryj z nazw produktów" parsuje WC produkty regexem: rozpoznaje Odbitka/Karta Folio BOX/Eco Gift BOX/Wersja elektroniczna/JPG/Fotoalbum/Wall Decor + rozmiar `WxH`. Wypełnia puste pola, user zatwierdza Save
- **Test połączenia QNAP** — przycisk "🔌 Testuj połączenie" → AJAX login do File Station API → zielony/czerwony wynik
- **Rozbudowa zakładki Etykiety:**
  - Co drukować (checkboxy): imię/adres/nr zam./telefon/email/data/kod kreskowy/własny tekst
  - Własny tekst (textarea)
  - URL grafiki + przycisk "📁 Wybierz z biblioteki" (WP Media Library)
  - Pozycja grafiki: lewy/prawy górny/dolny, środek, tło (znak wodny)
  - Wielkość grafiki w % szerokości etykiety
  - Obramowanie: toggle, grubość, styl (solid/dashed/dotted/double), kolor
  - **Podgląd HTML** etykiety na sample data (live preview, bez F5)
- **Paginacja Mapowania produktów** — zamiast 200 produktów ładujemy: wszystkie zmapowane + 50 najnowszych. Reszta przez live search AJAX (`pjo_search_products`). Fix wolnego ładowania zakładki przy 2200 produktów

### Changed
- Zakładka **Sezony** dostała tooltip wyjaśniający że "sezon" = pora roku/edycja (Wiosenna 2026), wg schematu `25WMP3` — bo było mylące. Placówki (np. Zielony Motylek) są w nowej zakładce
- **Activator deaktywuje stare wersje wtyczki** (`PhotoJob_Activator::deactivate_old_versions`) — fix błędu krytycznego przy instalacji nowej wersji obok starej v1.0.5 (kolizja klas)
- WP Media Library auto-enqueue na stronie Settings (potrzebne dla wyboru grafiki etykiety)

### Removed
- **LookAt Gallery** usunięty z zakładki Sklepy zewnętrznych i z `pjo_settings_labs` — user explicit: "napewno nie będziemy z tej aplikacji korzystać. Chodzi mi i szybkie i tanie zamawianie zdjęć, a nie płacenie dodatkowo za możliwość ich zamawiania przez klienta"

### Fixed
- Wolne ładowanie zakładek (Mapowanie produktów przy 2200 produktów WC)
- Kolizja klas `PhotoJob_*` przy aktualizacji z v1.0.5 → v1.1.0

## [1.1.0] — 2026-06-08 — Faza A: Fundament rozszerzenia

### Added
- **Tabele bazy danych** (4) — `pjo_order_meta`, `pjo_print_orders`, `pjo_reception_log`, `pjo_label_sheets`
- **Rola `pjo_worker`** ("Pracownik Foto") z capabilities `pjo_reception_check` + `pjo_print_labels`
- **Capabilities `pjo_*`** dla admin/shop_manager: `pjo_view_finance`, `pjo_export_accounting`, `pjo_manage_settings`, `pjo_manage_orders`, `pjo_reception_check`, `pjo_print_labels`
- **Strona Ustawienia** z 7 zakładkami (multi-tenant lite — nic hardcoded):
  - Firma (nazwa, NIP, REGON, adres)
  - Banki (lista)
  - Sezony (lista — domyślnie "Wiosenna", "Zimowa")
  - Mapowanie produktów WC → typ/rozmiar
  - QNAP (host, port, user, ścieżki — hasło z stałej PHP)
  - Etykiety (template Avery, capacity, sender)
  - Sklepy zewnętrzne (nphoto: export_zip/browser_bot/api; lookat)
- **Activator** (`PhotoJob_Activator`) z `register_activation_hook` + `dbDelta` + auto-upgrade DB schemy
- **Deactivator** (`PhotoJob_Deactivator`) z `flush_rewrite_rules`
- Strona główna **dostosowana per rola** (pracownik widzi tylko swoje moduły) + status systemu (WC + DB schema + worker role)

### Changed
- Capability dla Raportu księgowego: `manage_woocommerce` → `pjo_export_accounting` (z fallback na `manage_woocommerce` dla wstecznej kompatybilności)
- Menu główne PJO ma teraz capability rozróżniającą admin vs worker (`pjo_manage_orders` || `pjo_reception_check`)

### Notes
- Faza A buduje fundament dla Faz B-F. Pełne moduły (Dashboard, Folder Builder QNAP, Reception, Etykiety, Print Export) dorzucamy w kolejnych release'ach.
- Decision log: nphoto i lookat.gallery NIE mają publicznego API (research czerwiec 2026) — zostajemy przy MVP "export ZIP do panelu online".

## [1.0.5] — 2026-01-14
- Naprawiono format pliku Excel XLSX (prawdziwy XLSX zamiast CSV z rozszerzeniem)
- Dodano bibliotekę SimpleXLSXGen (single-file PHP, bez Composer)

## [1.0.4] — 2026-01-14
- Stabilizacja przed v1.1.0

## [1.0.2] — 2026-01-13
- Poprawiono strukturę archiwum ZIP (folder `photojob-organizer/` w korzeniu)
- Inicjalizacja modułów admin na hooku `plugins_loaded`

## [1.0.1] — 2026-01-13
- Naprawiono rejestrację hooka eksportu (`admin_post_*`)

## [1.0.0] — 2026-01-13
- Pierwsza wersja: Raport księgowy Excel/CSV
