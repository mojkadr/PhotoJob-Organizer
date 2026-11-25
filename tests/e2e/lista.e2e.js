// Wspólna lista zamówień FotoZleceń (2.4.0) w prawdziwym kokpicie (staging `foto.`, dane z tests/staging/lista-staging.php
// prepare): bez zakładki „Zamówienia z galerii”; zamówienie z galerii z Fluent Carta (B) wplecione po dacie przed
// zamówieniami sklepu; z kasy Woo (A) — jeden wiersz sklepu z oznaczeniem; miniatury FotoPanelu przy B i A; miniatura
// z pliku na NAS-ie przy zamówieniu spoza sklepu (C) — pierwsze i drugie otwarcie (cache), powiększenie 1280 px;
// adres miniatury bez nonce → 403; podrobione „Potwierdź wpłatę” odrzucone; wyciąg → data wpłaty przy A → potwierdzenie;
// A + B zaznaczone → jedna paczka druku; stary adres listy; telefon 390 px; 0 błędów JS.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/lista.e2e.js <ciasteczka> <zrzuty> <A_WOO> <A_GAL> <B_GAL> <C_WOO> [edge|firefox]
const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const SITE = 'https://foto.margol.xce.pl/wp-admin/admin.php';
const PAGE = `${SITE}?page=fotozlecenia-orders`;
const [cookieFile, shotDir, aWoo, aGal, bGal, cWoo, engine = 'edge'] = process.argv.slice(2);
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
  // Każdy błąd zasobu się liczy — poza 403 z własnego, celowo podrobionego żądania miniatury (kontrola negatywna niżej).
  page.on('console', (m) => { const src = m.location().url || ''; if (m.type() === 'error' && !/action=fotozlecenia_miniatura&.*_wpnonce=podrobiony/.test(src)) errors.push(`${m.text()} @ ${src}`); });
  const dialogs = [];
  page.on('dialog', (d) => { dialogs.push(d.message()); d.accept(); });
  const gRow = (id) => page.locator(`tr[data-fz-galeria-wiersz="${id}"]`);
  const wRow = (id) => page.locator(`tr:has(> td > input.pjo-pack-cb[value="${id}"])`);
  const komunikat = () => page.locator('[data-fz-komunikat]').innerText().catch(() => '');
  const zaladowane = (sel) => page.locator(sel).evaluateAll((imgs) => imgs.map((i) => i.complete && i.naturalWidth > 0));

  console.log(`-- jedna lista (${engine}) --`);
  await page.goto(PAGE);
  const zakladki = await page.locator('[data-fz-zakladka]').evaluateAll((a) => a.map((x) => x.textContent.trim()));
  check('zakładki bez „Zamówienia z galerii”', !zakladki.includes('Zamówienia z galerii') && zakladki[0] === 'Zamówienia', JSON.stringify(zakladki));
  const kolejnosc = await page.evaluate(([b, a, c]) => {
    const rows = Array.from(document.querySelectorAll('.pjo-orders-table > tbody > tr:not(.pjo-line-items-row):not(.pjo-build-row)'));
    const idx = (pred) => rows.findIndex(pred);
    return [idx((r) => r.getAttribute('data-fz-galeria-wiersz') === b), idx((r) => !!r.querySelector(`input.pjo-pack-cb[value="${a}"]`)), idx((r) => !!r.querySelector(`input.pjo-pack-cb[value="${c}"]`))];
  }, [bGal, aWoo, cWoo]);
  check('wplatanie po dacie: B (galeria, Fluent Cart, sprzed 1 h) → A (sklep, 2 h) → C (spoza sklepu, 3 h)', kolejnosc[0] >= 0 && kolejnosc[0] < kolejnosc[1] && kolejnosc[1] < kolejnosc[2], JSON.stringify(kolejnosc));
  check('A z kasy Woo: jeden wiersz sklepu z oznaczeniem „z galerii”, bez osobnego wiersza galerii', 1 === await wRow(aWoo).locator(`[data-fz-galeria="${aGal}"]`).count() && 0 === await gRow(aGal).count());
  check('B: kwota, „Opłacone”, kasa „Fluent Cart”, oznaczenie z nazwą sesji', /25,00 zł/.test(await gRow(bGal).innerText()) && 1 === await gRow(bGal).locator('[data-fz-stan-galerii="paid"]').count() && /Fluent Cart/.test(await gRow(bGal).innerText()) && /TEST LISTA E2E/.test(await gRow(bGal).innerText()), await gRow(bGal).innerText().catch(() => 'brak wiersza'));

  console.log('-- miniatury --');
  await gRow(bGal).locator('.pjo-expand-btn').click();
  await page.waitForTimeout(1500);
  const mB = await zaladowane(`#pjo-items-g${bGal} img[data-fz-miniatura]`);
  check('B rozwinięte od razu (bez zapytania): miniatura FotoPanelu wczytana', mB.length === 1 && mB.every(Boolean), JSON.stringify(mB));
  await wRow(aWoo).locator('.pjo-expand-btn').click();
  await page.waitForTimeout(1500);
  const mA = await zaladowane(`#pjo-items-${aWoo} img[data-fz-miniatura]`);
  check('A: zdjęcia z galerii zamiast pozycji ceny Woo — 3 miniatury wczytane, „Pudełko” bez zdjęcia', mA.length === 3 && mA.every(Boolean) && /Pudełko Folio BOX/.test(await page.locator(`#pjo-items-${aWoo}`).innerText()), JSON.stringify(mA));
  let t0 = Date.now();
  await wRow(cWoo).locator('.pjo-expand-btn').click();
  await page.waitForFunction((id) => { const i = document.querySelector(`#pjo-items-${id} img[data-fz-miniatura-nas]`); return i && i.complete && i.naturalWidth > 0; }, cWoo, { timeout: 120000 }).catch(() => {});
  const pierwsze = Date.now() - t0;
  const mC = await zaladowane(`#pjo-items-${cWoo} img[data-fz-miniatura-nas]`);
  check(`C (spoza sklepu, bez obrazka produktu): miniatura z pliku na NAS-ie wczytana (pierwsze otwarcie ${pierwsze} ms)`, mC.length === 1 && mC.every(Boolean), JSON.stringify(mC));
  await page.screenshot({ path: path.join(shotDir, `lista-${engine}-1-miniatury.png`), fullPage: true });
  await page.locator(`#pjo-items-${cWoo} img.pjo-thumb`).click();
  await page.waitForFunction(() => { const i = document.querySelector('.pjo-lightbox img'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 60000 }).catch(() => {});
  const duza = await page.locator('.pjo-lightbox img').evaluate((i) => Math.max(i.naturalWidth, i.naturalHeight)).catch(() => 0);
  check('powiększenie C: wersja 1280 px', duza === 1280, String(duza));
  await page.keyboard.press('Escape');
  const nasUrl = await page.locator(`#pjo-items-${cWoo} img.pjo-thumb`).getAttribute('src');
  await page.reload();
  t0 = Date.now();
  await wRow(cWoo).locator('.pjo-expand-btn').click();
  await page.waitForFunction((id) => { const i = document.querySelector(`#pjo-items-${id} img[data-fz-miniatura-nas]`); return i && i.complete && i.naturalWidth > 0; }, cWoo, { timeout: 60000 }).catch(() => {});
  const drugie = Date.now() - t0;
  check(`drugie otwarcie C z cache: ${drugie} ms (pierwsze ${pierwsze} ms)`, drugie < pierwsze && drugie < 5000, `${drugie} ms`);
  const bezNonce = await page.evaluate(async (u) => (await fetch(u.replace(/_wpnonce=[^&]+/, '_wpnonce=podrobiony'), { credentials: 'same-origin' })).status, nasUrl);
  check('error: adres miniatury z podrobionym nonce → 403', bezNonce === 403, String(bezNonce));

  console.log('-- potwierdzenie wpłaty A --');
  const formA = wRow(aWoo).locator('form:has([data-fz-potwierdz])');
  await formA.evaluate((f) => { f.querySelector('input[name="_wpnonce"]').value = 'podrobiony'; });
  await Promise.all([page.waitForNavigation(), formA.locator('[data-fz-potwierdz]').click()]);
  check('error: podrobiony formularz → „Formularz wygasł”, A dalej czeka, powrót na listę', (await komunikat()).includes('Formularz wygasł') && 1 === await wRow(aWoo).locator('[data-fz-stan-galerii="pending"]').count() && page.url().includes('page=fotozlecenia'), await komunikat());
  const csv = path.join(os.tmpdir(), `fz-e2e-lista-${aWoo}.csv`);
  fs.writeFileSync(csv, `#Data operacji;#Opis operacji;#Rachunek;#Kategoria;#Kwota;#Saldo po operacji;\n2026-11-25;PRZELEW ZEWNĘTRZNY PRZYCHODZĄCY E2E RODZIC Zamówienie nr ${aWoo};'11 1111';Wpływy;75,00 PLN;1 075,00 PLN;\n`, 'utf8');
  await page.setInputFiles('[data-fz-wyciag]', csv);
  await Promise.all([page.waitForNavigation(), page.click('[data-fz-wyciag-sprawdz]')]);
  fs.unlinkSync(csv);
  check('wyciąg: 1 dopasowana wpłata, przy A „Wpłata z wyciągu: 25.11.2026”', (await page.locator('[data-fz-wyciag-wynik]').getAttribute('data-fz-wyciag-wynik')) === '1' && (await wRow(aWoo).locator('[data-fz-propozycja]').innerText()).includes('25.11.2026'), await page.locator('[data-fz-wyciag-wynik]').innerText().catch(() => 'brak'));
  await Promise.all([page.waitForNavigation(), wRow(aWoo).locator('[data-fz-potwierdz]').click()]);
  check('„Potwierdź wpłatę” pyta i potwierdza; A bez „Czeka na wpłatę”, status sklepu zmieniony', dialogs.some((d) => d.includes(`#${aWoo}`)) && (await komunikat()).includes('potwierdzona') && 0 === await wRow(aWoo).locator('[data-fz-stan-galerii="pending"]').count() && 'wc-on-hold' !== await wRow(aWoo).locator('select[data-field="status"]').inputValue(), await komunikat());

  console.log('-- paczka druku A + B --');
  await wRow(aWoo).locator('.pjo-pack-cb').check();
  await gRow(bGal).locator('.pjo-pack-cb').check();
  check('pasek: „Zaznaczone: 2”', (await page.locator('#pjo-pack-count').innerText()) === '2');
  await page.click('#pjo-pack-build');
  await page.waitForFunction(() => /Wydruk|❌/.test(document.getElementById('pjo-pack-result').textContent), null, { timeout: 180000 }).catch(() => {});
  const wynik = await page.locator('#pjo-pack-result').innerText();
  check('jedna paczka: 2 zamówienia, 4 pliki (A: 3, B: 1), bez błędów', /Wydruk \S+ — 2 zam\., skopiowano 4 /.test(wynik) && !/błędy/.test(wynik), wynik);
  await page.waitForLoadState('load');
  await page.waitForTimeout(2500);
  await page.goto(PAGE);
  check('B pokazuje numer paczki', /🖨 \S+/.test(await gRow(bGal).locator('[data-fz-w-paczce]').innerText().catch(() => '')));
  await page.screenshot({ path: path.join(shotDir, `lista-${engine}-2-paczka.png`), fullPage: true });

  console.log('-- stary adres, telefon --');
  await page.goto(`${SITE}?page=fotozlecenia-galerie`);
  check('stary adres „fotozlecenia-galerie” = wspólna lista, zakładka „Zamówienia” aktywna', 1 === await gRow(bGal).count() && (await page.locator('.nav-tab-active').innerText()).trim() === 'Zamówienia');
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(PAGE);
  check('lista na telefonie 390 px bez przewijania strony w poziomie', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), String(await page.evaluate(() => document.documentElement.scrollWidth)));
  check('0 błędów JS', errors.length === 0, JSON.stringify(errors));

  await browser.close();
  console.log(`\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e); process.exit(1); });
