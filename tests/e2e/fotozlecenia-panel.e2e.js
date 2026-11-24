// FotoZlecenia w prawdziwym kokpicie (staging `foto.`): brak ostrzeżenia WooCommerce o niezgodnych wtyczkach (HPOS),
// lista wtyczek z nową nazwą (bez „PhotoJob”), FotoZlecenia jako moduł FotoPanelu (2.2.0): jedna pozycja w menu
// FotoPanel, pięć ekranów za zakładkami, menu podświetla „FotoZlecenia”, wpis na liście modułów, bez błędów JS;
// na Przeglądzie stan przeniesienia danych z PhotoJoba; telefon 390 px bez przewijania w poziomie.
// Z ciasteczkami kierownika sklepu (opcjonalnie): własne menu FotoZleceń, bez FotoPanelu i bez zakładek.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/fotozlecenia-panel.e2e.js <ciasteczka-admina> <katalog-zrzutów> [edge|firefox] [ciasteczka-kierownika]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const ADMIN = 'https://foto.margol.xce.pl/wp-admin/';
const VERSION = '2.3.0';
const MODUL = 'fotopanel-fotozlecenia';
const [cookieFile, shotDir, engine = 'edge', workerCookieFile] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

async function openPage(browser, cookies) {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookies, 'utf8')));
  const page = await ctx.newPage();
  const errors = [];
  // Firefox: rdzeń WP zgłasza „uncaught exception: Object”, gdy nawigacja przerwie jego `users/me` (zmierzone na
  // Ustawienia → Ogólne) — odsiew po jednym takim błędzie na przerwane żądanie, nic więcej. Parowanie liczone na końcu:
  // zdarzenia przychodzą w dowolnej kolejności (24.11: `pageerror` przed `requestfailed` → nadwyżka błędów bez pary).
  let coreAborts = 0;
  const coreObjects = [];
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) coreAborts++; });
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '')) { coreObjects.push(`${page.url()} Object (bez przerwanego users/me)`); return; } errors.push(`${page.url()} ${e.message}`); });
  // `chrome://juggler/` = kod samego Playwrighta w Firefoksie (np. NS_BINDING_ABORTED przy szybkiej nawigacji) —
  // strona WordPressa nie może z tego adresu nic zgłosić, więc to nie jest błąd testowanego kodu.
  page.on('console', (m) => m.type() === 'error' && !(m.location().url || '').startsWith('chrome://juggler/') && errors.push(`${m.text()} @ ${m.location().url || ''}`));

  // Błędy strony + każde „Object” ponad liczbę przerwanych `users/me`.
  const bledy = () => errors.concat(coreObjects.slice(coreAborts));

  return { page, bledy };
}

const h1 = (page) => page.locator('.wrap h1').first().innerText().then((t) => t.trim()).catch(() => '');

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const { page, bledy } = await openPage(browser, cookieFile);
  const body = () => page.evaluate(() => document.body.innerText);

  console.log(`-- kokpit i lista wtyczek (${engine}) --`);
  await page.goto(`${ADMIN}index.php`);
  check('kokpit bez ostrzeżenia WooCommerce o niezgodnych wtyczkach', !/niezgodnych z obecnie włączonymi funkcjami WooCommerce|incompatible with currently enabled WooCommerce features/i.test(await body()));
  await page.goto(`${ADMIN}plugins.php`);
  const row = page.locator('tr[data-plugin="fotozlecenia/fotozlecenia.php"]');
  const wersja = new RegExp(`(Wersja|Version) ${VERSION.replace(/\./g, '\\.')}`);
  check(`lista wtyczek: FotoZlecenia ${VERSION} włączone`, (await row.count()) === 1 && /FotoZlecenia/.test(await row.locator('.plugin-title').innerText()) && wersja.test(await row.innerText()) && (await row.getAttribute('class')).includes('active'), await row.innerText().catch(() => 'brak wiersza'));
  check('lista wtyczek: nazwa „PhotoJob Organizer” nigdzie jako wtyczka', 0 === await page.locator('tr[data-plugin*="photojob"]').count());
  await page.screenshot({ path: path.join(shotDir, `fz-${engine}-1-wtyczki.png`), fullPage: true });

  console.log('-- FotoPanel: menu i lista modułów --');
  await page.goto(`${ADMIN}admin.php?page=fotopanel`);
  const fp = page.locator('#toplevel_page_fotopanel');
  check('menu FotoPanel: pozycja „FotoZlecenia” prowadzi do strony modułu', 1 === await fp.locator(`.wp-submenu a[href$="page=${MODUL}"]`, { hasText: 'FotoZlecenia' }).count(), await fp.innerText().catch(() => 'brak menu FotoPanel'));
  const dubli = await fp.locator('.wp-submenu a').evaluateAll((as) => as.map((a) => a.getAttribute('href')).filter((h) => /page=fotozlecenia(-|$)/.test(h)));
  check('menu FotoPanel: ekrany FotoZleceń schowane (dostęp tylko z zakładek)', 0 === dubli.length, JSON.stringify(dubli));
  check('menu: brak osobnego menu „FotoZlecenia” obok FotoPanelu', 0 === await page.locator('#toplevel_page_fotozlecenia').count());
  check('menu boczne bez „PhotoJob”', !/PhotoJob/.test(await page.locator('#adminmenu').innerText()));
  const moduly = await page.locator('.fotopanel-modules').innerText().catch(() => '');
  check(`Start FotoPanelu: „FotoZlecenia — wersja ${VERSION}” na liście zainstalowanych modułów`, moduly.includes(`FotoZlecenia — wersja ${VERSION}`), moduly);

  console.log('-- ekrany FotoZleceń za zakładkami --');
  const ekrany = [
    [MODUL, 'Zamówienia', MODUL],
    ['fotozlecenia-orders', 'Zamówienia', MODUL],
    ['fotozlecenia-galerie', 'Zamówienia z galerii', 'fotozlecenia-galerie'],
    ['fotozlecenia-accounting-report', 'Raport księgowy', 'fotozlecenia-accounting-report'],
    ['fotozlecenia-settings', 'FotoZlecenia — Ustawienia', 'fotozlecenia-settings'],
    ['fotozlecenia', 'FotoZlecenia', 'fotozlecenia'],
  ];
  for (const [slug, title, tab] of ekrany) {
    const res = await page.goto(`${ADMIN}admin.php?page=${slug}`);
    const naglowek = await h1(page);
    check(`${slug}: HTTP 200 i nagłówek „${title}”`, res.status() === 200 && naglowek.startsWith(title), `${res.status()} ${naglowek} ${(await body()).slice(0, 120)}`);
    const tabs = await page.locator('[data-fz-zakladki] a').count();
    const aktywna = await page.locator('[data-fz-zakladki] a.nav-tab-active').getAttribute('data-fz-zakladka').catch(() => null);
    check(`${slug}: 5 zakładek, aktywna „${tab}”`, 5 === tabs && tab === aktywna, `${tabs} zakładek, aktywna ${aktywna}`);
    const otwarte = await fp.getAttribute('class').catch(() => '');
    const biezaca = await fp.locator('.wp-submenu li.current a').getAttribute('href').catch(() => '');
    check(`${slug}: menu FotoPanel rozwinięte, podświetlona „FotoZlecenia”`, /wp-has-current-submenu/.test(otwarte) && (biezaca || '').endsWith(`page=${MODUL}`), `${otwarte} | ${biezaca}`);
  }
  await page.screenshot({ path: path.join(shotDir, `fz-${engine}-2-zakladki.png`), fullPage: true });

  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-orders`);
  await page.locator('[data-fz-zakladka="fotozlecenia-galerie"]').click();
  await page.waitForLoadState('domcontentloaded');
  check('klik w zakładkę „Zamówienia z galerii” → ten ekran', /page=fotozlecenia-galerie/.test(page.url()) && (await h1(page)).startsWith('Zamówienia z galerii'), page.url());
  await page.goto(`${ADMIN}admin.php?page=${MODUL}`);
  await Promise.all([page.waitForNavigation(), page.locator('#pjo-filters').evaluate((f) => f.requestSubmit())]);
  check('filtr zamówień (formularz GET) → Zamówienia z aktywną zakładką', /page=fotozlecenia-orders/.test(page.url()) && MODUL === await page.locator('[data-fz-zakladki] a.nav-tab-active').getAttribute('data-fz-zakladka').catch(() => null), page.url());

  console.log('-- Ustawienia, NAS przez FotoPanel, kolumna „Płatność” (2.3.0) --');
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-settings`);
  const zakl = (await page.locator('.pjo-settings h2.nav-tab-wrapper a').allInnerTexts()).map((t) => t.trim());
  check('Ustawienia: Firma, NAS i ścieżki, Etykiety, Sklepy zewnętrzne (bez Banków, Sezonów, Placówek)', JSON.stringify(zakl) === JSON.stringify(['Firma', 'NAS i ścieżki', 'Etykiety', 'Sklepy zewnętrzne']), JSON.stringify(zakl));
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-settings&tab=qnap`);
  check('NAS: połączenie z FotoPanelu (link), bez pól host/hasło i bez testu', 1 === await page.locator('[data-fz-nas-fotopanel] a[href*="page=fotopanel-nas"]').count() && 0 === await page.locator('#qnap_host, #qnap_user, #qnap_password, #pjo-qnap-test').count());
  check('NAS: ścieżki klientów, magazynu i budowania druku zostają', 3 === await page.locator('#qnap_share_path, #qnap_source_path, #qnap_print_build_path').count());
  await page.locator('#pjo-qnap-browse').click();
  await page.waitForFunction(() => { const b = document.getElementById('pjo-qnap-browse-result'); return b && b.innerText.trim() !== '' && !b.innerText.includes('Listuję'); }, null, { timeout: 45000 }).catch(() => {});
  const lista = (await page.locator('#pjo-qnap-browse-result').innerText().catch(() => '')).trim();
  check('NAS: „Przeglądaj” magazyn kontem FotoPanelu — ścieżka i lista bez błędu', /Ścieżka:/.test(lista) && !/❌/.test(lista), lista.slice(0, 200));
  await page.screenshot({ path: path.join(shotDir, `fz-${engine}-3-nas.png`), fullPage: true });
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-orders`);
  const kolumny = (await page.locator('.pjo-dashboard table thead th').allInnerTexts()).map((t) => t.trim());
  check('Zamówienia: kolumna „Płatność” zamiast „Bank”, bez listy banków do wyboru', kolumny.includes('Płatność') && !kolumny.includes('Bank') && 0 === await page.locator('select[data-field="bank"]').count(), JSON.stringify(kolumny));
  const platnosci = (await page.locator('[data-fz-platnosc]').allInnerTexts()).map((t) => t.trim());
  check('Zamówienia: metoda płatności z zamówienia w każdym wierszu', platnosci.length > 0 && platnosci.every((t) => t !== ''), JSON.stringify(platnosci.slice(0, 6)));

  await page.goto(`${ADMIN}admin.php?page=fotozlecenia`);
  const mig = (await page.locator('[data-fz-migracja]').innerText().catch(() => '')).trim();
  check('Przegląd: stan przeniesienia danych z PhotoJob Organizer', /Dane z PhotoJob Organizer przeniesione \d{4}-\d{2}-\d{2}/.test(mig), mig);
  await page.screenshot({ path: path.join(shotDir, `fz-${engine}-4-przeglad.png`), fullPage: true });

  console.log('-- telefon --');
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-orders`);
  check('Zamówienia z zakładkami na telefonie 390 px bez przewijania strony w poziomie', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), String(await page.evaluate(() => document.documentElement.scrollWidth)));
  await page.screenshot({ path: path.join(shotDir, `fz-${engine}-5-telefon.png`), fullPage: false });
  check('0 błędów JS (administrator)', bledy().length === 0, JSON.stringify(bledy()));

  if (workerCookieFile) {
    // Kierownik sklepu (shop_manager): wszystkie uprawnienia FotoZleceń, ale bez `manage_options` — menu FotoPanelu nie widzi.
    // (Rola „Pracownik Foto” do kokpitu nie wchodzi wcale: WooCommerce przekierowuje ją na „Moje konto” — tak od 1.4.0.)
    console.log('-- kierownik sklepu (bez menu FotoPanelu) --');
    const w = await openPage(browser, workerCookieFile);
    for (const [slug, title] of [['fotozlecenia-orders', 'Zamówienia'], ['fotozlecenia-galerie', 'Zamówienia z galerii'], ['fotozlecenia-settings', 'FotoZlecenia — Ustawienia']]) {
      const res = await w.page.goto(`${ADMIN}admin.php?page=${slug}`);
      check(`kierownik: ${slug} HTTP 200 i nagłówek „${title}”`, res.status() === 200 && (await h1(w.page)).startsWith(title), `${res.status()} ${await h1(w.page)}`);
    }
    const menu = w.page.locator('#toplevel_page_fotozlecenia');
    check('kierownik: własne menu „FotoZlecenia” z „Zamówieniami z galerii”, bez menu FotoPanel', 1 === await menu.count() && 1 === await menu.locator('a[href$="page=fotozlecenia-galerie"]').count() && 0 === await w.page.locator('#toplevel_page_fotopanel').count(), await w.page.locator('#adminmenu').innerText().catch(() => ''));
    check('kierownik: bez zakładek FotoPanelu', 0 === await w.page.locator('[data-fz-zakladki]').count());
    await w.page.screenshot({ path: path.join(shotDir, `fz-${engine}-6-kierownik.png`), fullPage: true });
    check('0 błędów JS (kierownik)', w.bledy().length === 0, JSON.stringify(w.bledy()));
  }

  await browser.close();
  console.log(`\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e); process.exit(1); });
