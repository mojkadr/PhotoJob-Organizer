// Pakowanie zamówienia z galerii na liście FotoZleceń (2.10.0) w prawdziwym kokpicie (staging `foto.`, dane:
// tests/staging/pakowanie-staging.php prepare): e-mail klienta z kasy Fluent Cart w kolumnie kontaktu, wiersz na każde
// zdjęcie z kwotą (pierwsza sztuka 25 zł + kolejna 10 zł), rodzaj z formatem z cennika („Odbitka” kupiona bez rozmiaru →
// „Odbitka 20×30”), „Wersja elektroniczna: JPG (35,00 zł)”, dodatek z kwotą; telefon 390 px; 0 błędów JS.
// Kontrola negatywna: ten sam test na FotoZleceniach 2.9.0 MUSI paść.
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/pakowanie.e2e.js <ciasteczka> <zrzuty> <G_ID> <EMAIL> <PLIKI po przecinku>
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright-core');

const PAGE = 'https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-orders';
const [cookieFile, shotDir, gId, email, plikiArg = ''] = process.argv.slice(2);
const pliki = plikiArg.split(',');
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const bramka = process.env.FOTO_STAGING_TOKEN ? [{ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }] : [];
  await ctx.addCookies([...JSON.parse(fs.readFileSync(cookieFile, 'utf8')), ...bramka]);
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(`${m.text()} @ ${m.location().url || ''}`); });

  await page.goto(PAGE);
  const row = page.locator(`tr[data-fz-galeria-wiersz="${gId}"]`);
  check('zamówienie z galerii jest na liście', 1 === await row.count(), `wierszy: ${await row.count()}`);

  const mail = row.locator('a[data-fz-email]');
  check('kolumna kontaktu: e-mail klienta z kasy Fluent Cart', 1 === await mail.count() && email === (await mail.innerText()).trim(), `${await mail.count()} / ${await mail.innerText().catch(() => '')}`);
  check('e-mail jako link mailto', `mailto:${email}` === await mail.getAttribute('href').catch(() => ''), await mail.getAttribute('href').catch(() => 'brak'));

  await row.locator('.pjo-expand-btn').click();
  const box = page.locator(`#pjo-items-g${gId}`);
  await box.waitFor({ state: 'visible' });
  const zdjecia = await box.locator('[data-fz-zdjecie]').evaluateAll((els) => els.map((e) => e.innerText.replace(/\s+/g, ' ').trim()));
  check('wiersz na każde zdjęcie: 2 odbitki + 1 cyfrowa', 3 === zdjecia.length, JSON.stringify(zdjecia));
  const z = (i) => zdjecia[i] || '';
  check('1. zdjęcie: plik × 2 — 35,00 zł (pierwsza sztuka 25 zł + kolejna 10 zł)', z(0).startsWith(`${pliki[0]} × 2 — 35,00 zł`), z(0));
  check('2. zdjęcie: plik × 1 — 10,00 zł (po cenie kolejnej)', z(1).startsWith(`${pliki[1]} × 1 — 10,00 zł`), z(1));
  check('rodzaj odbitek z formatem z cennika: „Odbitka 20×30 (25,00 zł, kolejna 10,00 zł)” i dziecko', z(0).includes('Odbitka 20×30 (25,00 zł, kolejna 10,00 zł) · Zosia K') && z(1).includes('Odbitka 20×30'), z(0));
  check('wersja cyfrowa: plik × 1 — 35,00 zł, „Wersja elektroniczna: JPG (35,00 zł)”', z(2).startsWith(`${pliki[2]} × 1 — 35,00 zł`) && z(2).includes('Wersja elektroniczna: JPG (35,00 zł)'), z(2));
  const dodatek = (await box.locator('[data-fz-pozycja]').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ').trim());
  check('dodatek bez zdjęcia: nazwa × 1 — 30,00 zł', 1 === dodatek.length && dodatek[0].startsWith('Opakowanie BOX — Eco Gift Box × 1 — 30,00 zł'), JSON.stringify(dodatek));
  // Miniatury mają loading="lazy" — po rozwinięciu wiersza ładują się chwilę (jak w lista.e2e.js: czekamy, potem liczymy).
  await page.waitForFunction((id) => { const imgs = [...document.querySelectorAll(`#pjo-items-g${id} img[data-fz-miniatura]`)]; return imgs.length > 0 && imgs.every((i) => i.complete && i.naturalWidth > 0); }, gId, { timeout: 30000 }).catch(() => {});
  const miniatury = await box.locator('img[data-fz-miniatura]').evaluateAll((imgs) => imgs.map((i) => i.complete && i.naturalWidth > 0));
  check('miniatura przy każdym zdjęciu', 3 === miniatury.length && miniatury.every(Boolean), JSON.stringify(miniatury));
  fs.mkdirSync(shotDir, { recursive: true });
  await box.screenshot({ path: path.join(shotDir, 'pakowanie-1440.png') });

  await page.setViewportSize({ width: 390, height: 844 });
  await page.waitForTimeout(300);
  const szer = await box.evaluate((el) => ({ el: el.scrollWidth, okno: document.documentElement.clientWidth }));
  check('telefon 390 px: kwoty widoczne w wierszach zdjęć', (await box.locator('[data-fz-zdjecie]').first().innerText({ timeout: 5000 }).catch(() => '')).includes('35,00 zł'), JSON.stringify(szer));
  await box.screenshot({ path: path.join(shotDir, 'pakowanie-390.png') });

  check('0 błędów JS i zasobów', 0 === errors.length, errors.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
