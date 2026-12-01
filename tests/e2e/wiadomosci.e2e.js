// „Wiadomości do klienta” (2.7.0) w prawdziwym kokpicie na stagingu `foto.` (dane: tests/staging/wiadomosci-staging.php
// prepare; maile łapie mu-plugin do pliku, żaden nie wychodzi). Sprawdza: podrobiony nonce nic nie wysyła; ✉ przy
// zamówieniu z galerii rozwija wiersz z pustą historią i adresem; pusta treść = podpowiedź bez wysyłki; wysyłka z pytaniem
// o adres → „Wysłano”, wpis w historii, pole puste, „<” i znaczniki dosłownie; to samo przy zamówieniu Woo (notatka dla
// klienta); zamówienie bez adresu = pole i przycisk wyłączone; po odświeżeniu historia z bazy; „Usuń zaznaczone” zabiera
// historię zamówienia z galerii. Dowód z bazy i z pliku maili: wiadomosci-staging.php stan.
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/wiadomosci.e2e.js <ciasteczka> <zrzuty> <WOO> <WOO_BEZ> <GAL> [edge|firefox] [etap: wyslij|usun]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const PAGE = 'https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-orders';
const [cookieFile, shotDir, woo, wooBez, gal, engine = 'edge', etap = 'wyslij'] = process.argv.slice(2);
const TRESC = 'Dzień dobry,\n\nzdjęcia z sesji są gotowe. Cena < 50 zł, <b>bez HTML-a</b>.\nPozdrawiam';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies(JSON.parse(fs.readFileSync(cookieFile, 'utf8')));
  const page = await ctx.newPage();
  const errors = [];
  let coreAborts = 0; // Firefox: przerwane `users/me` rdzenia WP przy przeładowaniu.
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) coreAborts++; });
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '') && coreAborts-- > 0) return; errors.push(e.message); });
  page.on('console', (m) => { if (m.type() === 'error' && !/admin-ajax\.php/.test(m.location().url || '')) errors.push(`${m.text()} @ ${m.location().url || ''}`); });
  const dialogs = [];
  page.on('dialog', (d) => { dialogs.push(d.message()); d.accept(); });
  const panel = (cel) => page.locator(`[data-fz-wiad="${cel}"]`);
  await page.goto(PAGE);

  if ('usun' === etap) {
    console.log(`-- usuwanie zamówienia z galerii (${engine}) --`);
    await page.locator(`tr[data-fz-galeria-wiersz="${gal}"] .pjo-pack-cb`).check();
    await Promise.all([page.waitForNavigation({ timeout: 120000 }), page.click('[data-fz-usun]')]);
    check('zamówienie z galerii usunięte z listy', 0 === await page.locator(`tr[data-fz-galeria-wiersz="${gal}"]`).count());
    check('0 błędów JS', errors.length === 0, JSON.stringify(errors));
    await browser.close();
    console.log(`${fails} porażek`);
    process.exit(fails ? 1 : 0);
  }

  console.log(`-- kontrola negatywna: podrobiony nonce (${engine}) --`);
  const podrobione = await page.evaluate(async (g) => {
    const fd = new FormData(); fd.append('action', 'fotozlecenia_wyslij_wiadomosc'); fd.append('nonce', 'podrobiony'); fd.append('cel', 'galeria:' + g); fd.append('tresc', 'nie powinno wyjść');
    const r = await fetch('/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body: fd });
    return r.status + ' ' + (await r.text()).slice(0, 40);
  }, gal);
  check('podrobiony nonce → odmowa (403 / -1)', /^(403|400)/.test(podrobione), podrobione);

  console.log('-- zamówienie z galerii: ✉ --');
  await page.locator(`tr[data-fz-galeria-wiersz="${gal}"] [data-fz-wiad-otworz]`).click();
  const pg = panel(`galeria:${gal}`);
  await pg.locator('[data-fz-wiad-pusto], [data-fz-wiad-wpis]').first().waitFor({ timeout: 30000 });
  check('✉ rozwija wiersz: panel widoczny, historia pusta, adres testowy, kursor w polu', await pg.isVisible() && 1 === await pg.locator('[data-fz-wiad-pusto]').count() && /fz-e2e-wiadomosci@example\.com/.test(await pg.locator('[data-fz-wiad-do]').innerText()) && await pg.locator('[data-fz-wiad-tresc]').evaluate((el) => el === document.activeElement), await pg.innerText());
  await pg.locator('[data-fz-wiad-wyslij]').click();
  check('pusta treść → podpowiedź, bez pytania i bez wysyłki', /Wpisz treść/.test(await pg.locator('[data-fz-wiad-komunikat]').innerText()) && 0 === dialogs.length, JSON.stringify(dialogs));
  await pg.locator('[data-fz-wiad-tresc]').fill(TRESC);
  await pg.locator('[data-fz-wiad-wyslij]').click();
  await pg.locator('[data-fz-wiad-komunikat][data-fz-wiad-wynik]').waitFor({ timeout: 30000 });
  check('pytanie przed wysyłką z adresem odbiorcy', dialogs.some((d) => d.includes('fz-e2e-wiadomosci@example.com')), JSON.stringify(dialogs));
  check('„Wysłano na …”, pole wyczyszczone', 'ok' === await pg.locator('[data-fz-wiad-komunikat]').getAttribute('data-fz-wiad-wynik') && '' === await pg.locator('[data-fz-wiad-tresc]').inputValue(), await pg.locator('[data-fz-wiad-komunikat]').innerText());
  const wpis = pg.locator('[data-fz-wiad-wpis]');
  check('historia: jeden wpis „wysłano”, „<” i <b> dosłownie jako tekst, akapit zachowany', 1 === await wpis.count() && '1' === await wpis.getAttribute('data-fz-wiad-ok') && (await wpis.locator('.fz-wiad-tresc').innerText()).includes('Cena < 50 zł, <b>bez HTML-a</b>.') && 0 === await wpis.locator('.fz-wiad-tresc b').count(), await wpis.innerText().catch(() => ''));
  await page.screenshot({ path: path.join(shotDir, `wiadomosci-galeria-${engine}.png`) });

  console.log('-- zamówienie sklepu (notatka dla klienta Woo) --');
  await page.locator(`tr:has(> td > input.pjo-pack-cb[value="${woo}"]) [data-fz-wiad-otworz]`).click();
  const pw = panel(`woo:${woo}`);
  await pw.locator('[data-fz-wiad-pusto], [data-fz-wiad-wpis]').first().waitFor({ timeout: 30000 });
  check('panel Woo: pusta historia, adres z zamówienia', 1 === await pw.locator('[data-fz-wiad-pusto]').count() && /fz-e2e-wiadomosci@example\.com/.test(await pw.locator('[data-fz-wiad-do]').innerText()));
  await pw.locator('[data-fz-wiad-tresc]').fill(TRESC);
  await pw.locator('[data-fz-wiad-wyslij]').click();
  await pw.locator('[data-fz-wiad-komunikat][data-fz-wiad-wynik]').waitFor({ timeout: 30000 });
  const wpisWoo = pw.locator('[data-fz-wiad-wpis]');
  check('Woo: „Wysłano”, notatka w historii (bez stanu poczty — wysyła WooCommerce), tekst dosłownie', 'ok' === await pw.locator('[data-fz-wiad-komunikat]').getAttribute('data-fz-wiad-wynik') && 1 === await wpisWoo.count() && '' === await wpisWoo.getAttribute('data-fz-wiad-ok') && (await wpisWoo.innerText()).includes('Cena < 50 zł, <b>bez HTML-a</b>.'), await pw.innerText());

  console.log('-- zamówienie bez adresu --');
  await page.locator(`tr:has(> td > input.pjo-pack-cb[value="${wooBez}"]) [data-fz-wiad-otworz]`).click();
  const pb = panel(`woo:${wooBez}`);
  await pb.locator('[data-fz-wiad-pusto], [data-fz-wiad-wpis]').first().waitFor({ timeout: 30000 });
  check('bez adresu: informacja, pole i przycisk wyłączone', /nie ma adresu e-mail/.test(await pb.locator('[data-fz-wiad-do]').innerText()) && await pb.locator('[data-fz-wiad-tresc]').isDisabled() && await pb.locator('[data-fz-wiad-wyslij]').isDisabled());
  const bezAdresu = await page.evaluate(async (w) => {
    const n = document.querySelector('[data-fz-wiad]') && [...document.querySelectorAll('script')].map((s) => s.textContent).join('').match(/var nonce = "([^"]+)";\s*var ajaxUrl/);
    const fd = new FormData(); fd.append('action', 'fotozlecenia_wyslij_wiadomosc'); fd.append('nonce', n ? n[1] : ''); fd.append('cel', 'woo:' + w); fd.append('tresc', 'test');
    return (await (await fetch('/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body: fd })).json());
  }, wooBez);
  check('bez adresu przez AJAX z ważnym nonce → odmowa z powodem (serwer pilnuje, nie tylko przycisk)', false === bezAdresu.success && /nie ma adresu e-mail/.test((bezAdresu.data || {}).komunikat || ''), JSON.stringify(bezAdresu));

  console.log('-- po odświeżeniu --');
  await page.reload();
  await page.locator(`tr[data-fz-galeria-wiersz="${gal}"] .pjo-expand-btn`).click();
  await pg.locator('[data-fz-wiad-wpis], [data-fz-wiad-pusto]').first().waitFor({ timeout: 30000 });
  check('„+” też ładuje historię; po odświeżeniu wpis z bazy', 1 === await pg.locator('[data-fz-wiad-wpis]').count());
  check('0 błędów JS', errors.length === 0, JSON.stringify(errors));
  await browser.close();
  console.log(`${fails} porażek`);
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e.message.split('\n')[0]); process.exit(1); });
