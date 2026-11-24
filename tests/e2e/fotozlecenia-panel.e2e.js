// FotoZlecenia w prawdziwym kokpicie (staging `foto.`): brak ostrzeżenia WooCommerce o niezgodnych wtyczkach (HPOS),
// lista wtyczek z nową nazwą (bez „PhotoJob”), menu FotoZlecenia z czterema ekranami bez błędów JS, na Przeglądzie
// stan przeniesienia danych z PhotoJoba, telefon 390 px bez przewijania w poziomie.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/fotozlecenia-panel.e2e.js <plik-ciasteczek> <katalog-zrzutów> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const ADMIN = 'https://foto.margol.xce.pl/wp-admin/';
const [cookieFile, shotDir, engine = 'edge'] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookieFile, 'utf8')));
  const page = await ctx.newPage();
  const errors = [];
  // Firefox: rdzeń WP zgłasza „uncaught exception: Object”, gdy nawigacja przerwie jego `users/me` (zmierzone na
  // Ustawienia → Ogólne) — odsiew po jednym takim błędzie na przerwane żądanie, nic więcej.
  let coreAborts = 0;
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) coreAborts++; });
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '') && coreAborts-- > 0) return; errors.push(`${page.url()} ${e.message}`); });
  page.on('console', (m) => m.type() === 'error' && errors.push(`${m.text()} @ ${m.location().url || ''}`));
  const body = () => page.evaluate(() => document.body.innerText);

  console.log(`-- kokpit i lista wtyczek (${engine}) --`);
  await page.goto(`${ADMIN}index.php`);
  check('kokpit bez ostrzeżenia WooCommerce o niezgodnych wtyczkach', !/niezgodnych z obecnie włączonymi funkcjami WooCommerce|incompatible with currently enabled WooCommerce features/i.test(await body()));
  await page.goto(`${ADMIN}plugins.php`);
  const row = page.locator('tr[data-plugin="fotozlecenia/fotozlecenia.php"]');
  check('lista wtyczek: FotoZlecenia 2.0.0 włączone', (await row.count()) === 1 && /FotoZlecenia/.test(await row.locator('.plugin-title').innerText()) && /Wersja 2\.0\.0|Version 2\.0\.0/.test(await row.innerText()) && (await row.getAttribute('class')).includes('active'), await row.innerText().catch(() => 'brak wiersza'));
  check('lista wtyczek: nazwa „PhotoJob Organizer” nigdzie jako wtyczka', 0 === await page.locator('tr[data-plugin*="photojob"]').count());
  await page.screenshot({ path: path.join(shotDir, `fz-${engine}-1-wtyczki.png`), fullPage: true });

  console.log('-- ekrany FotoZleceń --');
  for (const [slug, title] of [['fotozlecenia', 'FotoZlecenia'], ['fotozlecenia-orders', 'Zamówienia'], ['fotozlecenia-accounting-report', 'Raport księgowy'], ['fotozlecenia-settings', 'FotoZlecenia — Ustawienia']]) {
    const res = await page.goto(`${ADMIN}admin.php?page=${slug}`);
    check(`${slug}: HTTP 200 i nagłówek „${title}”`, res.status() === 200 && (await page.locator('.wrap h1').first().innerText()).trim().startsWith(title), `${res.status()} ${await page.locator('.wrap h1').first().innerText().catch(() => '')}`);
  }
  check('menu boczne: „FotoZlecenia” z podstronami, bez „PhotoJob”', /FotoZlecenia/.test(await page.locator('#adminmenu').innerText()) && !/PhotoJob/.test(await page.locator('#adminmenu').innerText()));
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia`);
  const mig = (await page.locator('[data-fz-migracja]').innerText().catch(() => '')).trim();
  check('Przegląd: stan przeniesienia danych z PhotoJob Organizer', /Dane z PhotoJob Organizer przeniesione \d{4}-\d{2}-\d{2}/.test(mig), mig);
  await page.screenshot({ path: path.join(shotDir, `fz-${engine}-2-przeglad.png`), fullPage: true });

  console.log('-- telefon --');
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-orders`);
  check('Zamówienia na telefonie 390 px bez przewijania strony w poziomie', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), String(await page.evaluate(() => document.documentElement.scrollWidth)));
  check('0 błędów JS', errors.length === 0, JSON.stringify(errors));

  await browser.close();
  console.log(`\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e); process.exit(1); });
