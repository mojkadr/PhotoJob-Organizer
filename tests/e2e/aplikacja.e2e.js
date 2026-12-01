// Aplikacja na telefon (2.8.0) na stagingu foto. za bramką: panel (Edge, tymczasowy admin) pokazuje kod parowania →
// iPhone (WebKit, profil iPhone 13): bez urządzenia ekran parowania z podpowiedzią instalacji, zły kod = błąd, kod
// wpisany małymi literami z myślnikiem = połączenie → „Wpłaty” z zamówieniem testowym (wersja cyfrowa) → „Wpłata
// zaksięgowana” z arkuszem → znika z listy; POST bez nagłówka X-FZ-App = 403; „Przychód” ten miesiąc > 0, zakres
// odwrotny = błąd; ten sam kod drugi raz = odmowa (jednorazowy); panel widzi telefon; „Odłącz” → parowanie, API 401.
// Dowód z bazy: tests/staging/aplikacja-staging.php stan <id>.
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/aplikacja.e2e.js <ciasteczka admina> <zrzuty> <numer zamówienia>
const fs = require('fs');
const path = require('path');
const { chromium, webkit, devices } = require('playwright-core');

const SITE = 'https://foto.margol.xce.pl';
const APP = `${SITE}/fotozlecenia-app/`;
const [cookieFile, shotDir, numer] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const bramka = () => (process.env.FOTO_STAGING_TOKEN ? [{ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }] : []);

(async () => {
  const edge = await chromium.launch({ channel: 'msedge' });
  const wk = await webkit.launch();
  const admin = await edge.newContext({ viewport: { width: 1280, height: 900 } });
  await admin.addCookies([...JSON.parse(fs.readFileSync(cookieFile, 'utf8')), ...bramka()]);
  const panel = await admin.newPage();
  const telefon = async () => { const c = await wk.newContext({ ...devices['iPhone 13'] }); await c.addCookies(bramka()); return c; };
  const tel = await telefon();
  const app = await tel.newPage();
  const errors = [];
  app.on('pageerror', (e) => errors.push(e.message));
  app.on('console', (m) => { if (m.type() === 'error' && !/(401|400|403|409) \(/.test(m.text()) && !/status of 4\d\d/.test(m.text())) errors.push(m.text()); });
  const shot = (n) => app.screenshot({ path: path.join(shotDir, `aplikacja-${n}.png`) });

  console.log('-- panel: kod parowania --');
  await panel.goto(`${SITE}/wp-admin/admin.php?page=fotozlecenia-aplikacja`);
  check('panel: zakładka „Aplikacja na telefon”, adres aplikacji', 1 === await panel.locator('[data-fz-zakladka="fotozlecenia-aplikacja"].nav-tab-active').count() && (await panel.locator('[data-fz-aplikacja-adres]').innerText()) === APP, await panel.locator('[data-fz-aplikacja-adres]').innerText().catch(() => 'brak'));
  await Promise.all([panel.waitForNavigation(), panel.click('[data-fz-aplikacja-nowy]')]);
  const kod = (await panel.locator('[data-fz-aplikacja-kod]').innerText()).trim();
  check('kod parowania XXXX-XXXX bez O/0/I/1/L', /^[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/.test(kod), kod);

  console.log('-- telefon: parowanie --');
  await app.goto(APP);
  await app.locator('[data-ekran="paruj"]').waitFor({ state: 'visible', timeout: 20000 });
  check('bez urządzenia: ekran parowania, bez zakładek; w Safari (nie z ikony) podpowiedź „dodaj do ekranu początkowego”', await app.locator('[data-zakladki]').isHidden() && await app.locator('[data-instaluj]').isVisible());
  await shot('1-parowanie');
  await app.fill('[data-kod]', 'ZZZZ-ZZZZ');
  await app.click('[data-paruj]');
  await app.locator('[data-paruj-blad]').waitFor({ state: 'visible' });
  check('zły kod → komunikat z podpowiedzią, gdzie wziąć nowy', /Wygeneruj nowy w panelu/.test(await app.locator('[data-paruj-blad]').innerText()));
  await app.fill('[data-kod]', kod.toLowerCase());
  await app.fill('[data-nazwa]', 'iPhone E2E');
  await app.click('[data-paruj]');
  await app.locator('[data-ekran="wplaty"]').waitFor({ state: 'visible', timeout: 20000 });
  check('kod wpisany małymi literami z myślnikiem → połączono, ekran „Wpłaty” z zakładkami', await app.locator('[data-zakladki]').isVisible() && (await app.locator('[data-tytul]').innerText()) === 'Wpłaty');
  const ciastko = (await tel.cookies(SITE)).find((c) => c.name === 'fz_app');
  check('ciasteczko urządzenia: HttpOnly, Secure, ważne ~400 dni', !!ciastko && ciastko.httpOnly && ciastko.secure && ciastko.expires * 1000 - Date.now() > 390 * 86400000, JSON.stringify(ciastko && { httpOnly: ciastko.httpOnly, secure: ciastko.secure, dni: Math.round((ciastko.expires * 1000 - Date.now()) / 86400000) }));

  console.log('-- telefon: wpłata zaksięgowana --');
  const karta = app.locator('[data-wplata]', { has: app.locator('.nr', { hasText: new RegExp(`^#${numer}$`) }) });
  await karta.waitFor({ timeout: 20000 }).catch(() => {});
  check(`zamówienie #${numer} na liście, z kwotą i znacznikiem „wersja cyfrowa”`, 1 === await karta.count() && /120,00/.test(await karta.locator('.kwota').innerText()) && 1 === await karta.locator('.znacznik.cyfrowa').count(), await app.locator('[data-wplaty]').innerText().catch(() => ''));
  await shot('2-wplaty');
  const id = await karta.getAttribute('data-wplata');
  const bezNaglowka = await app.evaluate(async (u) => (await fetch(u, { method: 'POST', credentials: 'same-origin' })).status, `${SITE}/wp-json/fotozlecenia/v1/app/wplaty/${id}`);
  check('kontrola negatywna: POST z ciasteczkiem urządzenia, ale bez nagłówka X-FZ-App → 403 (formularz z obcej strony nic nie zaksięguje)', 403 === bezNaglowka, String(bezNaglowka));
  await karta.locator('[data-zaksieguj]').click();
  await app.locator('[data-arkusz]').waitFor({ state: 'visible' });
  check('arkusz: kwota, numer i „Wersja cyfrowa pójdzie do klienta od razu”', /120,00.*#/.test(await app.locator('[data-arkusz-tytul]').innerText()) && /Wersja cyfrowa pójdzie do klienta od razu/.test(await app.locator('[data-arkusz-opis]').innerText()));
  await shot('3-arkusz');
  await app.click('[data-arkusz-tak]');
  await app.locator('[data-toast]').waitFor({ state: 'visible', timeout: 30000 });
  check('tost: opłacone, wersja cyfrowa idzie do klienta', /opłacone.*Wersja cyfrowa idzie do klienta/.test(await app.locator('[data-toast]').innerText()), await app.locator('[data-toast]').innerText());
  await app.waitForTimeout(1500);
  check(`#${numer} zniknęło z listy czekających`, 0 === await karta.count());

  console.log('-- telefon: przychód --');
  await app.click('[data-zakladka="przychod"]');
  await app.locator('[data-zrodlo="galerie"]').waitFor({ timeout: 20000 });
  const razem = await app.locator('[data-przychod-razem]').innerText();
  check('przychód: ten miesiąc z kwotą, źródła: galerie, sklep, stary sklep', /\d/.test(razem) && 3 === await app.locator('[data-przychod-zrodla] dd').count(), razem);
  await shot('4-przychod');
  await app.click('[data-okres="zakres"]');
  await app.fill('[data-od]', '2026-11-30');
  await app.fill('[data-do]', '2026-11-01');
  await app.locator('[data-zakres] button').click();
  await app.locator('[data-przychod-blad]').waitFor({ state: 'visible' });
  check('error: zakres odwrotny → komunikat serwera, bez liczb z innego okresu', /Nieprawidłowy okres/.test(await app.locator('[data-przychod-blad]').innerText()));

  console.log('-- kod jednorazowy, panel, odłączenie --');
  const drugi = await (await telefon()).newPage();
  await drugi.goto(APP);
  await drugi.locator('[data-ekran="paruj"]').waitFor({ state: 'visible', timeout: 20000 });
  await drugi.fill('[data-kod]', kod);
  await drugi.click('[data-paruj]');
  await drugi.locator('[data-paruj-blad]').waitFor({ state: 'visible' });
  check('ten sam kod na drugim telefonie → odmowa (kod jednorazowy)', /nieaktualny kod/.test(await drugi.locator('[data-paruj-blad]').innerText()));
  await panel.goto(`${SITE}/wp-admin/admin.php?page=fotozlecenia-aplikacja`);
  check('panel: podłączony „iPhone E2E” na liście urządzeń', 1 === await panel.locator('[data-fz-aplikacja-lista] tr', { hasText: 'iPhone E2E' }).count());
  await app.click('[data-zakladka="urzadzenie"]');
  await app.locator('[data-ja] dd', { hasText: 'iPhone E2E' }).waitFor({ timeout: 20000 });
  await shot('5-telefon');
  await app.click('[data-odlacz]');
  await app.click('[data-arkusz-tak]');
  await app.locator('[data-ekran="paruj"]').waitFor({ state: 'visible', timeout: 20000 });
  const poOdlaczeniu = await app.evaluate(async (u) => (await fetch(u, { credentials: 'same-origin' })).status, `${SITE}/wp-json/fotozlecenia/v1/app/ja`);
  check('„Odłącz” → ekran parowania; API po odłączeniu → 401', 401 === poOdlaczeniu, String(poOdlaczeniu));
  await panel.reload();
  check('panel: telefonu nie ma już na liście', 0 === await panel.locator('[data-fz-aplikacja-lista] tr', { hasText: 'iPhone E2E' }).count());
  check('0 błędów JS w aplikacji', 0 === errors.length, JSON.stringify(errors.slice(0, 5)));

  await edge.close();
  await wk.close();
  console.log(`ID=${id}`);
  console.log(`${fails} porażek`);
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e.message.split('\n')[0]); process.exit(1); });
