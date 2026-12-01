// Odpowiedzi klientów w panelu (2.12.0) w prawdziwym kokpicie na stagingu `foto.` (dane: tests/staging/odpowiedzi-staging.php
// prepare — odpowiedź wczytana przez prawdziwy kod odczytu z podrobionego Gmaila do prawdziwej bazy). Sprawdza: komunikat
// nad listą z numerem zamówienia, znaczek „1” przy ✉, po kliknięciu ✉ odpowiedź w historii (oznaczona, nad wiadomością
// do klienta, bez cytatu), znaczek znika; po odświeżeniu brak komunikatu i znaczka (przeczytane w bazie); zakładka
// „Odpowiedzi klientów”: stan z błędem ostatniego sprawdzenia, pole hasła puste, hasła nie ma w HTML-u; 0 błędów JS.
// Kontrola negatywna: na stagingu bez `przeczytane()` test MUSI paść (znaczek wraca po odświeżeniu).
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/odpowiedzi.e2e.js <ciasteczka> <zrzuty> <GAL> <NUMER>
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright-core');

const BASE = 'https://foto.margol.xce.pl/wp-admin/admin.php';
const LISTA = `${BASE}?page=fotozlecenia-orders`;
const USTAWIENIA = `${BASE}?page=fotozlecenia-settings&tab=odpowiedzi`;
const ADRES = 'fz-odp-e2e@example.com';
const [cookieFile, shotDir, gal, numer] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  fs.mkdirSync(shotDir, { recursive: true });
  const browser = await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const bramka = process.env.FOTO_STAGING_TOKEN ? [{ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }] : [];
  await ctx.addCookies([...JSON.parse(fs.readFileSync(cookieFile, 'utf8')), ...bramka]);
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(`${m.text()} @ ${m.location().url || ''}`); });
  const wiersz = page.locator(`tr[data-fz-galeria-wiersz="${gal}"]`);
  const znaczek = wiersz.locator('[data-fz-wiad-otworz] [data-fz-wiad-nowe]');
  const komunikat = page.locator('[data-fz-nowe-odpowiedzi]');

  console.log('-- lista: nowa odpowiedź --');
  await page.goto(LISTA);
  check('wiersz zamówienia testowego na liście', 1 === await wiersz.count());
  const tekstKom = (await komunikat.count()) ? await komunikat.innerText() : '';
  check(`komunikat nad listą z numerem #${numer}`, tekstKom.includes(`#${numer}`), tekstKom);
  check('znaczek „1” przy ✉', 1 === await znaczek.count() && '1' === (await znaczek.innerText()).trim(), String(await znaczek.count()));
  await page.screenshot({ path: path.join(shotDir, '1-lista-znaczek.png') });

  console.log('-- ✉: historia z odpowiedzią --');
  await wiersz.locator('[data-fz-wiad-otworz]').click();
  const panel = page.locator(`[data-fz-wiad="galeria:${gal}"]`);
  await panel.locator('[data-fz-wiad-wpis]').first().waitFor({ timeout: 20000 });
  const wpisy = panel.locator('[data-fz-wiad-wpis]');
  const odp = panel.locator('[data-fz-wiad-klient]');
  check('odpowiedź klienta w historii (1) obok wiadomości do klienta (razem 2)', 1 === await odp.count() && 2 === await wpisy.count(), `${await odp.count()}/${await wpisy.count()}`);
  const tOdp = (await odp.count()) ? await odp.first().innerText() : '';
  check('odpowiedź na górze (najnowsza), podpisana adresem nadawcy', 'true' === String(await wpisy.first().evaluate((li) => li.hasAttribute('data-fz-wiad-klient'))) && tOdp.includes(`↩ odpowiedź klienta · ${ADRES}`), tOdp);
  check('treść bez cytatu naszej wiadomości', tOdp.includes('Dziękuję, odbiorę w piątek. Czy można dopłacić za odbitkę 20×30?') && !/napisał|Zdjęcia gotowe do odbioru\.\s*>/.test(tOdp), tOdp);
  check('znaczek przy ✉ znika po otwarciu', 0 === await znaczek.count());
  await panel.screenshot({ path: path.join(shotDir, '2-historia.png') });

  console.log('-- odświeżenie: przeczytane w bazie --');
  await page.goto(LISTA);
  check('po odświeżeniu bez znaczka', 0 === await znaczek.count(), String(await znaczek.count()));
  const poKom = (await komunikat.count()) ? await komunikat.innerText() : '';
  check(`po odświeżeniu komunikat bez #${numer}`, !poKom.includes(`#${numer}`), poKom);

  console.log('-- ustawienia: zakładka „Odpowiedzi klientów” --');
  const r = await page.goto(USTAWIENIA);
  const html = await r.text();
  const stan = page.locator('[data-fz-odp-stan]');
  check('stan „błąd” z odpowiedzią Gmaila z ostatniego sprawdzenia', 'blad' === await stan.getAttribute('data-fz-odp-stan') && (await stan.innerText()).includes('Gmail nie przyjął logowania'), await stan.innerText());
  check('konto w polu, pole hasła puste, hasła nie ma w HTML-u', ADRES === await page.locator('[data-fz-odp-login]').inputValue() && '' === await page.locator('[data-fz-odp-haslo]').inputValue() && !html.includes('testhaslo'));
  await page.screenshot({ path: path.join(shotDir, '3-ustawienia.png'), fullPage: true });

  check('0 błędów JS', 0 === errors.length, JSON.stringify(errors));
  await browser.close();
  console.log(`${fails} porażek`);
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(2); });
