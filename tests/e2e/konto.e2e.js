// „Konto klienta” (2.9.0) na stagingu foto. za bramką, Edge 1280, tymczasowy admin (fotopanel tests/staging/tmp-admin.sh).
// Przypadki ze stagingu (numery i liczby policzone wprost z bazy, bez nazwisk): galeria z kontem i żywym linkiem,
// zamówienie ze zdjęciami z Dysku (bez pliku), zakup bez logowania przy istniejącym koncie. Plus: za krótkie zapytanie,
// brak wyników, znaczniki HTML w zapytaniu, szukanie loginem i e-mailem konta testowego. Opcjonalnie: numer zamówienia
// z martwym linkiem (kontrola negatywna — link podmieniony na stagingu na nieistniejący).
// Na wyjściu tylko etykiety i liczby (bez danych klientów).
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/konto.e2e.js <ciasteczka> <zrzuty> \
//     <nr galerii> <zdjęć w galerii> <nr z Dysku> <bez pliku> <nr gościa> [nr z martwym linkiem]
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright-core');

const SITE = 'https://foto.margol.xce.pl';
const [cookieFile, shotDir, nrGal, zdjGal, nrDysk, bezPliku, nrGosc, nrMartwy] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const bramka = () => (process.env.FOTO_STAGING_TOKEN ? [{ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }] : []);

(async () => {
  const edge = await chromium.launch({ channel: 'msedge' });
  const ctx = await edge.newContext({ viewport: { width: 1280, height: 900 } });
  await ctx.addCookies([...JSON.parse(fs.readFileSync(cookieFile, 'utf8')), ...bramka()]);
  const p = await ctx.newPage();
  const errors = [];
  p.on('pageerror', (e) => errors.push(e.message));
  const szukaj = async (q) => { await p.goto(`${SITE}/wp-admin/admin.php?page=fotozlecenia-konto&q=${encodeURIComponent(q)}`); };
  const zam = (nr) => p.locator(`[data-fz-konto-zamowienie="#${nr}"]`);

  console.log('-- ekran i formularz --');
  await p.goto(`${SITE}/wp-admin/admin.php?page=fotozlecenia-konto`);
  check('zakładka „Konto klienta” aktywna, pole szukania', 1 === await p.locator('[data-fz-zakladka="fotozlecenia-konto"].nav-tab-active').count() && await p.locator('[data-fz-konto-q]').isVisible());
  await p.fill('[data-fz-konto-q]', ` #${nrGal} `);
  await Promise.all([p.waitForNavigation(), p.click('[data-fz-konto-szukaj]')]);
  check(`formularz: „ #${nrGal} ” → jedna osoba z zamówieniem #${nrGal}`, 1 === await p.locator('[data-fz-konto-osoba]').count() && 1 === await zam(nrGal).count(), `osób ${await p.locator('[data-fz-konto-osoba]').count()}`);

  console.log('-- stary sklep: galeria z kontem --');
  const g = zam(nrGal);
  const doPobrania = Number(await p.locator('[data-fz-konto-osoba]').getAttribute('data-fz-konto-do-pobrania'));
  check(`#${nrGal}: ${zdjGal} zdjęć w galerii, link „działa”, kod widoczny, widać w „Moich zdjęciach”, bez uwag`,
    1 === await g.locator(`[data-fz-konto-zdjecia="${zdjGal}"]`).count() && 1 === await g.locator('[data-fz-konto-link="dziala"]').count()
    && '' !== (await g.locator('[data-fz-konto-kod]').innerText()).trim() && /widać w „Moich zdjęciach”/.test(await g.innerText()) && !/NIE widać/.test(await g.innerText())
    && 0 === await g.locator('[data-fz-konto-uwaga]').count(), await g.locator('[data-fz-konto-link]').getAttribute('data-fz-konto-link').catch(() => 'brak linku'));
  check(`osoba: konto jest, do pobrania ≥ ${zdjGal}`, /konto: jest/.test(await p.locator('[data-fz-konto-osoba]').innerText()) && doPobrania >= Number(zdjGal), `do pobrania ${doPobrania}`);

  console.log('-- stary sklep: zdjęcia z Dysku Google --');
  await szukaj(nrDysk);
  const d = zam(nrDysk);
  check(`#${nrDysk}: ${bezPliku} bez pliku, uwaga o Dysku, NIE widać w „Moich zdjęciach”`, 1 === await d.locator(`[data-fz-konto-bez-pliku="${bezPliku}"]`).count()
    && /Dysku Google/.test(await d.locator('[data-fz-konto-uwaga]').allInnerTexts().then((t) => t.join(' '))) && /NIE widać/.test(await d.innerText()), (await d.innerText().catch(() => 'brak')).length + ' znaków');

  console.log('-- stary sklep: zakup bez logowania przy istniejącym koncie --');
  await szukaj(nrGosc);
  const s = zam(nrGosc);
  check(`#${nrGosc}: uwaga „Kupione bez logowania … NIE widać”, zamówienie NIE widać w „Moich zdjęciach”`, /Kupione bez logowania/.test(await s.innerText()) && /NIE widać w „Moich zdjęciach”/.test(await s.innerText()), (await s.count()) + ' wierszy');

  console.log('-- zapytania brzegowe --');
  await szukaj('ab');
  check('„ab” → prośba o dłuższe zapytanie, bez wyników', await p.locator('[data-fz-konto-za-krotko]').isVisible() && 0 === await p.locator('[data-fz-konto-osoba]').count());
  await szukaj('999999999');
  check('nieistniejący numer → „Nic nie znaleziono”', await p.locator('[data-fz-konto-brak]').isVisible());
  await szukaj('"><img src=x onerror="window.__fz=1">');
  check('znaczniki HTML w zapytaniu → bez <img> na stronie, bez wykonania skryptu', 0 === await p.locator('[data-fz-konto] img').count() && undefined === await p.evaluate(() => window.__fz));
  await szukaj('fp_e2e_tmp');
  check('login konta testowego (tekst) → konto jest, 0 zamówień, do pobrania 0', 1 === await p.locator('[data-fz-konto-osoba]').count() && /konto: jest/.test(await p.locator('[data-fz-konto-osoba]').innerText()) && '0' === await p.locator('[data-fz-konto-osoba]').getAttribute('data-fz-konto-do-pobrania'));
  await p.screenshot({ path: path.join(shotDir, 'konto-tekst.png'), fullPage: true });
  await szukaj('FP-E2E-TMP@example.invalid');
  check('e-mail wielkimi literami → to samo konto', 1 === await p.locator('[data-fz-konto-osoba]').count() && /konto: jest/.test(await p.locator('[data-fz-konto-osoba]').innerText()));

  if (nrMartwy) {
    console.log('-- kontrola negatywna: link podmieniony na nieistniejący --');
    await szukaj(nrMartwy);
    const m = zam(nrMartwy);
    check(`#${nrMartwy}: „✗ link nie istnieje”, uwaga o „strona nie istnieje”, zdjęcia za linkiem nie liczą się do pobrania`, 1 === await m.locator('[data-fz-konto-link="nie-istnieje"]').count()
      && /strona nie istnieje/.test(await m.innerText()) && '0' === await p.locator('[data-fz-konto-osoba]').first().getAttribute('data-fz-konto-do-pobrania'),
      await m.locator('[data-fz-konto-link]').getAttribute('data-fz-konto-link').catch(() => 'brak'));
  }

  check('bez błędów JS', 0 === errors.length, errors.join(' | '));
  await edge.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK');
  process.exit(fails ? 1 : 0);
})();
