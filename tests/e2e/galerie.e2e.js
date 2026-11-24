// „Zamówienia z galerii” w prawdziwym kokpicie (staging `foto.`, dane z tests/staging/galerie-staging.php prepare):
// zamówienie czeka na wpłatę → podrobiony formularz potwierdzenia odrzucony (kontrola negatywna) → wyciąg CSV pokazuje
// datę wpłaty → „Potwierdź wpłatę” → opłacone → paczka druku z zaznaczonego (3 pliki + dodatek do dołożenia) →
// dopisanie do tej samej paczki nic nie dubluje → telefon 390 px; 0 błędów JS.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/galerie.e2e.js <ciasteczka> <zrzuty> <id-zamówienia> [edge|firefox]
const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const PAGE = 'https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-galerie';
const [cookieFile, shotDir, orderId, engine = 'edge'] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookieFile, 'utf8')));
  const page = await ctx.newPage();
  const errors = [];
  let coreAborts = 0; // Firefox: przerwane `users/me` rdzenia WP przy wysłaniu formularza (zmierzone na Ustawienia → Ogólne).
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) coreAborts++; });
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '') && coreAborts-- > 0) return; errors.push(e.message); });
  page.on('console', (m) => m.type() === 'error' && errors.push(`${m.text()} @ ${m.location().url || ''}`));
  const dialogs = [];
  page.on('dialog', (d) => { dialogs.push(d.message()); d.accept(); });
  const row = () => page.locator(`tr[data-fz-galerie-wiersz="${orderId}"]`);
  const komunikat = () => page.locator('[data-fz-komunikat]').innerText().catch(() => '');

  console.log(`-- zamówienie czeka na wpłatę (${engine}) --`);
  await page.goto(PAGE);
  check('menu FotoZlecenia → „Zamówienia z galerii”, nagłówek ekranu', (await page.locator('[data-fz-galerie] h1').innerText()) === 'Zamówienia z galerii' && /Zamówienia z galerii/.test(await page.locator('#adminmenu').innerText()));
  const numer = await row().getAttribute('data-fz-numer');
  check(`zamówienie testowe #${numer}: „Czeka na wpłatę”, bez pola do druku`, (await row().getAttribute('data-fz-stan')) === 'pending' && 0 === await row().locator('[data-fz-zaznacz]').count(), await row().innerText().catch(() => 'brak wiersza'));

  console.log('-- kontrola negatywna: podrobiony formularz --');
  await row().locator('form').evaluate((f) => { f.querySelector('input[name="_wpnonce"]').value = 'podrobiony'; });
  await Promise.all([page.waitForNavigation(), row().locator('[data-fz-potwierdz]').click()]);
  check('podrobiony nonce → „Formularz wygasł”, zamówienie dalej czeka', (await komunikat()).includes('Formularz wygasł') && (await row().getAttribute('data-fz-stan')) === 'pending', await komunikat());

  console.log('-- wyciąg z banku --');
  const csv = path.join(os.tmpdir(), `fz-e2e-wyciag-${numer}.csv`);
  fs.writeFileSync(csv, `#Data operacji;#Opis operacji;#Rachunek;#Kategoria;#Kwota;#Saldo po operacji;\n2026-11-24;PRZELEW ZEWNĘTRZNY PRZYCHODZĄCY E2E RODZIC Zamówienie nr ${numer};'11 1111';Wpływy;75,00 PLN;1 075,00 PLN;\n`, 'utf8');
  await page.setInputFiles('[data-fz-wyciag]', csv);
  await Promise.all([page.waitForNavigation(), page.click('[data-fz-wyciag-sprawdz]')]);
  check('wyciąg: 1 dopasowana wpłata, przy zamówieniu „Wpłata z wyciągu: 24.11.2026”', (await page.locator('[data-fz-wyciag-wynik]').getAttribute('data-fz-wyciag-wynik')) === '1' && (await row().locator('[data-fz-propozycja]').innerText()).includes('24.11.2026'), await page.locator('[data-fz-wyciag-wynik]').innerText().catch(() => 'brak'));
  fs.unlinkSync(csv);
  await page.screenshot({ path: path.join(shotDir, `galerie-${engine}-1-wyciag.png`), fullPage: true });

  console.log('-- potwierdzenie wpłaty --');
  await Promise.all([page.waitForNavigation(), row().locator('[data-fz-potwierdz]').click()]);
  check('„Potwierdź wpłatę” pyta i potwierdza: komunikat, zamówienie opłacone, pole do druku', dialogs.some((d) => d.includes(`#${numer}`)) && (await komunikat()).includes('potwierdzona') && (await row().getAttribute('data-fz-stan')) === 'paid' && 1 === await row().locator('[data-fz-zaznacz]').count(), await komunikat());

  console.log('-- paczka druku --');
  await row().locator('[data-fz-zaznacz]').check();
  await Promise.all([page.waitForNavigation({ timeout: 120000 }), page.click('[data-fz-druk]')]);
  const wynik = page.locator('[data-fz-wynik-druku]');
  const paczka = await wynik.getAttribute('data-numer').catch(() => '');
  check('paczka: 3 pliki skopiowane, 0 błędów', 3 === await wynik.locator('[data-fz-plik="ok"]').count() && 0 === await wynik.locator('[data-fz-plik="blad"]').count(), await wynik.innerText().catch(() => 'brak wyniku'));
  check('paczka: dodatek do dołożenia „Pudełko Folio BOX × 1”', (await wynik.locator('[data-fz-dodatek]').innerText().catch(() => '')).includes('Pudełko Folio BOX × 1'));
  check('wiersz pokazuje numer paczki', (await row().locator('[data-fz-w-paczce]').innerText()).trim() === paczka && paczka !== '', paczka);
  await page.screenshot({ path: path.join(shotDir, `galerie-${engine}-2-paczka.png`), fullPage: true });

  console.log('-- powtórka do tej samej paczki --');
  await row().locator('[data-fz-zaznacz]').check();
  await page.selectOption('[data-fz-paczka]', paczka);
  await Promise.all([page.waitForNavigation({ timeout: 120000 }), page.click('[data-fz-druk]')]);
  check('dopisanie do tej samej paczki: 3 × „już było”, nic nie skopiowane drugi raz', 3 === await page.locator('[data-fz-wynik-druku] [data-fz-plik="jest"]').count() && 0 === await page.locator('[data-fz-wynik-druku] [data-fz-plik="ok"]').count(), await page.locator('[data-fz-wynik-druku]').innerText().catch(() => ''));

  console.log('-- telefon --');
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(PAGE);
  check('ekran na telefonie 390 px bez przewijania strony w poziomie', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), String(await page.evaluate(() => document.documentElement.scrollWidth)));
  check('0 błędów JS', errors.length === 0, JSON.stringify(errors));

  await browser.close();
  console.log(`\nPACZKA=${paczka}\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e); process.exit(1); });
