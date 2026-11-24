// Lista zamówień FotoZleceń w prawdziwej przeglądarce (staging `foto.` z danymi z tests/staging/perf-dane.php):
// licznik i stronicowanie z jednego zapytania (paginate), rozwinięcie wiersza (AJAX pozycji z kategoriami
// i miniaturą), duble oznaczone, 0 błędów JS na ekranie FotoZleceń.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/zamowienia.e2e.js <plik-ciasteczek> <katalog-zrzutów> [edge|firefox] [oczekiwana-liczba-w-miesiącu]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const BASE = 'https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-orders';
const [cookieFile, shotDir, engine = 'edge', expectMonth = ''] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const day = (d) => d.toISOString().slice(0, 10);

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookieFile, 'utf8')));
  const page = await ctx.newPage();
  const errors = [];
  // Firefox: rdzeń WP (paleta Ctrl+K) zgłasza „uncaught exception: Object”, gdy nawigacja przerwie jego `users/me`
  // (zmierzone też na Ustawienia → Ogólne). Odsiewamy po jednym takim błędzie na przerwane żądanie, nic więcej.
  let coreAborts = 0;
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) coreAborts++; });
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '') && coreAborts-- > 0) return; errors.push(e.message); });
  // Załączniki z perf-dane.php nie mają plików — ich 404 to artefakt danych testowych, nie wada ekranu.
  page.on('console', (m) => { const src = m.location().url || ''; if (m.type() === 'error' && !/\/uploads\/pjo-perf\//.test(src)) errors.push(`${m.text()} @ ${src}`); });

  console.log(`-- bieżący miesiąc (${engine}) --`);
  await page.goto(BASE);
  const count = Number((await page.locator('.pjo-dashboard .title-count').innerText()).replace(/\D/g, ''));
  const rows = await page.locator('.pjo-orders-table tbody tr[class^="status-wc-"]').count();
  check('licznik w nagłówku = liczba zamówień miesiąca z bazy', '' === expectMonth || count === Number(expectMonth), `${count} ≠ ${expectMonth}`);
  check('na stronie 30 wierszy (albo wszystkie, gdy mniej)', rows === Math.min(30, count), `${rows} wierszy przy ${count}`);
  check('stronicowanie: liczba wyników i ostatnia strona = ceil(licznik/30)', count <= 30 || ((await page.locator('.tablenav-pages .displaying-num').first().innerText()).includes(String(count)) && (await page.locator('.tablenav-pages .pagination-links a.button').last().innerText()) === String(Math.ceil(count / 30))));
  check('duble oznaczone 👥 (otwarte zamówienia tych samych rodzin)', (await page.locator('.pjo-dup-badge').count()) > 0);

  console.log('-- rozwinięcie wiersza (AJAX) --');
  const first = page.locator('.pjo-expand-btn').first();
  const oid = await first.getAttribute('data-order');
  await first.click();
  const box = page.locator(`#pjo-items-${oid} .pjo-line-items-content`);
  await page.waitForFunction((id) => document.querySelector(`#pjo-items-${id} .pjo-line-items-content`)?.getAttribute('data-loaded') === '1', oid, { timeout: 30000 }).catch(() => {});
  const items = box.locator('.pjo-line-item');
  check('pozycje załadowane (co najmniej jedna)', (await items.count()) > 0, await box.innerText().catch(() => ''));
  check('pozycja ma kategorię „PERF … › …” albo „PERF …” i miniaturę', /PERF /.test(await items.first().innerText()) && (await items.first().locator('img.pjo-thumb').count()) === 1, await items.first().innerText().catch(() => ''));
  await page.screenshot({ path: path.join(shotDir, `pjo-${engine}-1-miesiac.png`) });

  console.log('-- 2 lata, strona 20 --');
  const now = new Date();
  await page.goto(`${BASE}&date_from=${day(new Date(now - 730 * 864e5))}&date_to=${day(now)}&paged=20`);
  const total = Number((await page.locator('.pjo-dashboard .title-count').innerText()).replace(/\D/g, ''));
  check('2 lata: licznik ≥ 1400 (cała seria), strona 20 ma 30 wierszy, bieżąca = 20', total >= 1400 && (await page.locator('.pjo-orders-table tbody tr[class^="status-wc-"]').count()) === 30 && (await page.locator('.tablenav-pages .current').first().innerText()) === '20', String(total));
  check('0 błędów JS na ekranie FotoZleceń', errors.length === 0, JSON.stringify(errors));

  await browser.close();
  console.log(`\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e); process.exit(1); });
