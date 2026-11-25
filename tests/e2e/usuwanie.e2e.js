// „Usuń zaznaczone” na liście zamówień (2.5.0) w prawdziwym kokpicie (staging `foto.`, dane z tests/staging/usuwanie-staging.php
// prepare): podrobiony nonce nic nie usuwa; pięć zaznaczonych → pytanie z informacją o koszu → komunikat po odświeżeniu:
// W (sklep) w koszu Woo, A (galeria, kasa Woo), F (galeria, FC testowe) i P (pakiet z góry) usunięte, L (FC „na żywo”,
// opłacone) — odmowa Fluent Carta z powodem i wiersz zostaje. Dowód z bazy: usuwanie-staging.php stan.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/usuwanie.e2e.js <ciasteczka> <zrzuty> <W_WOO> <A_WOO> <A_GAL> <F_GAL> <L_GAL> <P_GAL> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const PAGE = 'https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-orders';
const [cookieFile, shotDir, wWoo, aWoo, aGal, fGal, lGal, pGal, engine = 'edge'] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookieFile, 'utf8')));
  const page = await ctx.newPage();
  const errors = [];
  let coreAborts = 0; // Firefox: przerwane `users/me` rdzenia WP przy przeładowaniu (zmierzone na Ustawienia → Ogólne).
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) coreAborts++; });
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '') && coreAborts-- > 0) return; errors.push(e.message); });
  // Błąd zasobu liczy się każdy — poza odpowiedzią na własne, celowo podrobione żądanie (kontrola negatywna niżej).
  page.on('console', (m) => { if (m.type() === 'error' && !/admin-ajax\.php/.test(m.location().url || '')) errors.push(`${m.text()} @ ${m.location().url || ''}`); });
  const dialogs = [];
  page.on('dialog', (d) => { dialogs.push(d.message()); d.accept(); });
  const wooRow = (id) => page.locator(`tr:has(> td > input.pjo-pack-cb[value="${id}"])`);
  const galRow = (id) => page.locator(`tr[data-fz-galeria-wiersz="${id}"]`);
  const obecne = async () => ({ W: await wooRow(wWoo).count(), A: await wooRow(aWoo).count(), F: await galRow(fGal).count(), L: await galRow(lGal).count(), P: await galRow(pGal).count() });

  console.log(`-- przed (${engine}) --`);
  await page.goto(PAGE);
  check('wszystkie pięć zamówień testowych na liście', JSON.stringify(await obecne()) === '{"W":1,"A":1,"F":1,"L":1,"P":1}', JSON.stringify(await obecne()));
  const lNumer = await galRow(lGal).getAttribute('data-fz-numer');

  console.log('-- kontrola negatywna: podrobiony nonce --');
  const podrobione = await page.evaluate(async (l) => {
    const fd = new FormData(); fd.append('action', 'fotozlecenia_usun_zamowienia'); fd.append('nonce', 'podrobiony'); fd.append('galeria_ids[]', l);
    const r = await fetch('/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body: fd });
    return r.status + ' ' + (await r.text()).slice(0, 40);
  }, lGal);
  await page.reload();
  check('podrobiony nonce → odmowa (403 / -1), zamówienie dalej na liście', /^(403|400)/.test(podrobione) && 1 === await galRow(lGal).count(), podrobione);

  console.log('-- usuwanie --');
  for (const cb of [wooRow(wWoo), wooRow(aWoo), galRow(fGal), galRow(lGal), galRow(pGal)]) await cb.locator('.pjo-pack-cb').check();
  check('pasek: „Zaznaczone: 5”, przycisk „Usuń zaznaczone”', (await page.locator('#pjo-pack-count').innerText()) === '5' && await page.locator('[data-fz-usun]').isVisible());
  await Promise.all([page.waitForNavigation({ timeout: 120000 }), page.click('[data-fz-usun]')]);
  check('pytanie przed usunięciem: liczba, kosz WooCommerce, Fluent Cart na stałe', dialogs.some((d) => d.includes('(5)') && d.includes('kosza WooCommerce') && d.includes('Fluent Carcie usuwa się na stałe')), JSON.stringify(dialogs));
  const wynik = page.locator('[data-fz-usun-wynik]');
  const tekst = await wynik.innerText().catch(() => '');
  check(`komunikat po odświeżeniu: 1 do kosza, 3 z galerii usunięte, odmowa L z numerem z listy (#${lNumer}) i powodem`, (await wynik.getAttribute('data-fz-usun-wynik').catch(() => '')) === 'bledy' && tekst.includes('Do kosza WooCommerce: 1') && tekst.includes('Usunięte zamówienia z galerii: 3') && tekst.includes(`Nie usunięto zamówienia z galerii #${lNumer}:`), tekst);
  check('na liście zostało tylko L (opłacone „na żywo” — Fluent Cart odmówił)', JSON.stringify(await obecne()) === '{"W":0,"A":0,"F":0,"L":1,"P":0}', JSON.stringify(await obecne()));
  await page.screenshot({ path: path.join(shotDir, `usuwanie-${engine}.png`), fullPage: false });
  await page.reload();
  check('komunikat znika po kolejnym odświeżeniu', 0 === await page.locator('[data-fz-usun-wynik]').count());
  check('0 błędów JS', errors.length === 0, JSON.stringify(errors));

  await browser.close();
  console.log(`\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e); process.exit(1); });
