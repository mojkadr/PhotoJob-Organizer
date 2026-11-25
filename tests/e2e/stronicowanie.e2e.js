// Stronicowanie wspólnej listy (2.4.0) w prawdziwym kokpicie (staging `foto.`, dane z tests/staging/stronicowanie-staging.php
// prepare): filtr dat działa (zamówienie spoza zakresu nie wchodzi — do 2.3.0 Woo pomijał zakres); 25 zamówień sklepu,
// 10 na stronę → 3 strony bez dubli i dziur (zapytanie od offsetu, z ostatnim zamówieniem poprzedniej strony); daty malejąco
// przez wszystkie strony; każde zamówienie z galerii na dokładnie jednej stronie: G1 w środku strony 1, G2 (między stroną 1
// a 2) na górze strony 2, G3 (starsze od zamówień sklepu) za nimi na ostatniej; licznik = sklep + galerie z zakresu.
// Na stagingu bywają inne zamówienia z galerii z wcześniejszych testów — test ich nie zakłada, ale też nie wyklucza.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/stronicowanie.e2e.js <ciasteczka> <OD> <DO> <G1> <G2> <G3> [edge|firefox]
const fs = require('fs');
const { chromium, firefox } = require('playwright-core');

const [cookieFile, od, doDnia, g1, g2, g3, engine = 'edge'] = process.argv.slice(2);
const url = (p) => `https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-orders&date_from=${od}&date_to=${doDnia}&search=&per_page=10&paged=${p}`;
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookieFile, 'utf8')));
  const page = await ctx.newPage();
  const strony = [];
  for (const p of [1, 2, 3]) {
    await page.goto(url(p));
    strony.push(await page.evaluate(() => {
      const rows = Array.from(document.querySelectorAll('.pjo-orders-table > tbody > tr:not(.pjo-line-items-row):not(.pjo-build-row)'));
      return {
        licznik: Number(document.querySelector('.pjo-dashboard .title-count').textContent.replace(/\D/g, '')),
        wiersze: rows.map((r) => (r.getAttribute('data-fz-galeria-wiersz') ? 'G' + r.getAttribute('data-fz-galeria-wiersz') : (r.querySelector('input.pjo-pack-cb') || {}).value)),
        daty: rows.map((r) => (r.children[2] ? r.children[2].textContent.trim() : '')),
      };
    }));
  }
  console.log(`-- 3 strony po 10 (${engine}) --`);
  const woo = strony.map((s) => s.wiersze.filter((w) => w && !w.startsWith('G')));
  const gal = strony.map((s) => s.wiersze.filter((w) => w && w.startsWith('G')));
  const daty = strony.flatMap((s) => s.daty);
  check(`filtr dat: wszystkie wiersze między ${od} a ${doDnia}`, daty.every((d) => d >= od && d <= doDnia), JSON.stringify(daty.filter((d) => d < od || d > doDnia)));
  check('zamówienia sklepu: 10, 10, 5 na stronach, 25 różnych (bez dubli i dziur)', JSON.stringify(woo.map((w) => w.length)) === '[10,10,5]' && new Set(woo.flat()).size === 25, JSON.stringify(woo.map((w) => w.length)));
  check('zamówienia z galerii: każde na jednej stronie; licznik = 25 + wszystkie z galerii z zakresu', new Set(gal.flat()).size === gal.flat().length && strony.every((s) => s.licznik === 25 + gal.flat().length), `licznik ${strony.map((s) => s.licznik)}, galerie ${gal.flat().length}`);
  check('daty malejąco przez wszystkie strony (sklep i galerie razem)', daty.every((d, i) => i === 0 || daty[i - 1] >= d), JSON.stringify(daty));
  const gdzie = (g) => strony.map((s) => s.wiersze.indexOf('G' + g));
  check('G1 (7,5 dnia) w środku strony 1, na pozostałych brak', JSON.stringify(gdzie(g1).map((i) => i >= 0)) === '[true,false,false]' && gdzie(g1)[0] > 0 && gdzie(g1)[0] < strony[0].wiersze.length - 1, JSON.stringify(gdzie(g1)));
  check('G2 (między stroną 1 a 2) na górze strony 2, na pozostałych brak', JSON.stringify(gdzie(g2)) === '[-1,0,-1]', JSON.stringify(gdzie(g2)));
  const ostatniSklep = strony[2].wiersze.reduce((m, w, i) => (w && !w.startsWith('G') ? i : m), -1);
  check('G3 (starsze od zamówień sklepu) na ostatniej stronie, za ostatnim zamówieniem sklepu', JSON.stringify(gdzie(g3).map((i) => i >= 0)) === '[false,false,true]' && gdzie(g3)[2] > ostatniSklep, JSON.stringify(gdzie(g3)));
  await browser.close();
  console.log(`\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e); process.exit(1); });
