// Stare zamówienia FotoZleceń (2.6.0) w prawdziwym kokpicie (staging `foto.`, dane z tests/staging/archiwum-staging.php).
//   etap a (po `prepare`): zakładka „Stare zamówienia” → podgląd paczki (3 nowe, miesiąc) → „Wgraj” → komunikat i
//          „już w archiwum”; paczka ze złą sumą → odmowa; lista „Zamówienia”: 3 wiersze z oznaczeniem archiwum,
//          pozycje z opcją formatu i bez ukrytego hasła; zmiana statusu A na „Anulowane”; filtr statusu i szukaj;
//   etap b (po `wersja2`): podgląd = 1 zmienione → „Wgraj” → A ma nową kwotę, a status „Anulowane” zostaje.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/archiwum.e2e.js <ciasteczka> <zrzuty> <a|b> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const SITE = 'https://foto.margol.xce.pl/wp-admin/admin.php';
const TAB = `${SITE}?page=fotozlecenia-archiwum`;
const LISTA = `${SITE}?page=fotozlecenia-orders&date_from=2026-11-01&date_to=2026-11-30&search=example.invalid`;
const [cookieFile, shotDir, etap, engine = 'edge'] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookieFile, 'utf8')));
  const page = await ctx.newPage();
  const errors = [];
  let coreErrors = 0; // Firefox: przerwane `users/me` rdzenia WP przy nawigacji — błąd rdzenia, liczony osobno.
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '')) { coreErrors++; return; } errors.push(e.message); });
  page.on('console', (m) => { if (m.type() === 'error' && !/\/favicon\.ico$/.test(m.location().url || '')) errors.push(`${m.text()} @ ${m.location().url}`); });
  const komunikat = async () => (await page.locator('[data-fz-komunikat]').first().innerText().catch(() => '')).trim();
  const plan = async () => page.locator('[data-fz-plan]').getAttribute('data-fz-plan');
  const wiersz = (n) => page.locator(`tr[data-fz-archiwum-wiersz][data-fz-numer="${n}"]`);

  if ('a' === etap) {
    console.log(`-- etap a: wgranie paczki (${engine}) --`);
    await page.goto(TAB);
    check('zakładka „Stare zamówienia” aktywna w zakładkach FotoZleceń', 1 === await page.locator('[data-fz-zakladka="fotozlecenia-archiwum"].nav-tab-active').count());
    check('podgląd paczki: 3 nowe, 0 zmienionych, 0 bez zmian, 0 błędnych', '3|0|0|0' === await plan(), await plan());
    check('liczby po miesiącach: 2026-11 = 3', /2026-11\s*3/.test(await page.locator('[data-fz-miesiace]').innerText()));
    await Promise.all([page.waitForNavigation(), page.locator('[data-fz-wgraj]').click()]);
    check('komunikat: wgrane nowe 3', /wgrane nowe 3, zaktualizowane 0/.test(await komunikat()), await komunikat());
    check('po wgraniu: wszystko już w archiwum, bez przycisku „Wgraj”', '0|0|3|0' === await plan() && 0 === await page.locator('[data-fz-wgraj]').count(), await plan());
    await page.goto(`${TAB}&paczka=20990101-000000`);
    check('error: paczka ze złą sumą kontrolną → odmowa z wyjaśnieniem, bez „Wgraj”', /inną sumę kontrolną/.test(await page.locator('[data-fz-paczka-blad]').innerText().catch(() => '')) && 0 === await page.locator('[data-fz-wgraj]').count());

    console.log('-- lista „Zamówienia” --');
    await page.goto(LISTA);
    check('3 wiersze archiwum z oznaczeniem i źródłem', 3 === await page.locator('tr[data-fz-archiwum-wiersz]').count() && 3 === await page.locator('[data-fz-archiwum-znacznik]').count());
    await wiersz('990001').locator('.pjo-expand-btn').click();
    const poz = await page.locator('#pjo-items-a' + await wiersz('990001').getAttribute('data-fz-archiwum-wiersz')).innerText();
    check('pozycje: zdjęcie, kwota, „Wydruk odbitki: 15x23”, bez ukrytego hasła', /IMG_0001_TestowaA/.test(poz) && /95,00/.test(poz) && /Wydruk odbitki: 15x23/.test(poz) && !/TAJNE/.test(poz), poz);
    await wiersz('990001').locator('[data-fz-archiwum-status]').selectOption('wc-cancelled');
    await Promise.all([page.waitForNavigation(), wiersz('990001').locator('[data-fz-archiwum-zapisz]').click()]);
    check('zmiana statusu A → „Anulowane” zapisana', /990001 z archiwum: Anulowane/.test(await komunikat()) && 'wc-cancelled' === await wiersz('990001').locator('[data-fz-archiwum-status]').inputValue(), await komunikat());
    await page.goto(`${LISTA}&status=wc-cancelled`);
    check('filtr „Anulowane” = tylko A (status zmieniony w panelu)', 1 === await page.locator('tr[data-fz-archiwum-wiersz]').count() && 1 === await wiersz('990001').count());
    await page.goto(`${LISTA}&wants_invoice=1`);
    check('filtr „FV: tak” = tylko C', 1 === await page.locator('tr[data-fz-archiwum-wiersz]').count() && 1 === await wiersz('990003').count());
    await page.goto(`${LISTA.replace('search=example.invalid', 'search=%23990002')}`);
    check('szukaj „#990002” = tylko B', 1 === await page.locator('tr[data-fz-archiwum-wiersz]').count() && 1 === await wiersz('990002').count());
    await page.screenshot({ path: path.join(shotDir, `archiwum-lista-${engine}.png`), fullPage: false });
  } else {
    console.log(`-- etap b: ponowne wgranie po zmianie w starym sklepie (${engine}) --`);
    await page.goto(TAB);
    check('podgląd: 0 nowych, 1 zmienione (A), 2 bez zmian', '0|1|2|0' === await plan(), await plan());
    await Promise.all([page.waitForNavigation(), page.locator('[data-fz-wgraj]').click()]);
    check('komunikat: zaktualizowane 1, bez zmian 2', /wgrane nowe 0, zaktualizowane 1, bez zmian 2/.test(await komunikat()), await komunikat());
    await page.goto(LISTA);
    const a = await wiersz('990001').innerText();
    check('A: nowa kwota 120,00 zł ze starego sklepu, a status „Anulowane” z panelu zostaje', /120,00/.test(a) && 'wc-cancelled' === await wiersz('990001').locator('[data-fz-archiwum-status]').inputValue(), a);
  }

  check(`bez błędów JS (błędy rdzenia WP w Firefoksie odsiane: ${coreErrors})`, 0 === errors.length, errors.join(' | '));
  await browser.close();
  console.log(fails ? `WYNIK: ${fails} FAIL` : 'WYNIK: wszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
