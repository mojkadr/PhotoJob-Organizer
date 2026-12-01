// FotoZlecenia — aplikacja na telefon (2.8.0). Bez bibliotek; treść tylko przez textContent (dane z zamówień nie trafiają
// do HTML). Dostęp: ciasteczko urządzenia (HttpOnly) — 401 = ekran parowania. Zmiany z nagłówkiem X-FZ-App.
(() => {
  const API = document.body.dataset.api;
  const $ = (s, el = document) => el.querySelector(s);
  const zl = (grosze) => (grosze / 100).toLocaleString('pl-PL', { style: 'currency', currency: 'PLN' });
  const TYTULY = { paruj: 'Połącz telefon', wplaty: 'Wpłaty', przychod: 'Przychód', urzadzenie: 'Telefon', start: 'FotoZlecenia' };
  let ekran = 'start';
  let okres = 'miesiac';

  class BrakPolaczenia extends Error {}

  async function zapytaj(sciezka, opcje = {}) {
    let r;
    try {
      r = await fetch(API + sciezka, { credentials: 'same-origin', cache: 'no-store', method: opcje.method || 'GET', body: opcje.body ? JSON.stringify(opcje.body) : undefined, headers: { 'X-FZ-App': '1', ...(opcje.body ? { 'Content-Type': 'application/json' } : {}) } });
    } catch (e) {
      throw new Error('Brak połączenia z internetem — spróbuj za chwilę.');
    }
    let dane = null;
    try { dane = await r.json(); } catch (e) { dane = null; }
    if (r.status === 401 && sciezka !== 'paruj') { pokaz('paruj'); throw new BrakPolaczenia(); }
    if (!r.ok) throw new Error((dane && dane.message) || `Błąd serwera (${r.status}).`);
    return dane;
  }

  function toast(tekst, blad = false) {
    const t = $('[data-toast]');
    t.textContent = tekst;
    t.classList.toggle('blad', blad);
    t.hidden = false;
    clearTimeout(toast.czas);
    toast.czas = setTimeout(() => { t.hidden = true; }, blad ? 6000 : 3500);
  }
  const pokazBlad = (e) => { if (!(e instanceof BrakPolaczenia)) toast(e.message, true); };

  function pokaz(nazwa) {
    ekran = nazwa;
    document.querySelectorAll('[data-ekran]').forEach((s) => { s.hidden = s.dataset.ekran !== nazwa; });
    $('[data-tytul]').textContent = TYTULY[nazwa];
    const polaczony = nazwa !== 'paruj' && nazwa !== 'start';
    $('[data-zakladki]').hidden = !polaczony;
    $('[data-odswiez]').hidden = !polaczony;
    document.querySelectorAll('[data-zakladka]').forEach((b) => { b.toggleAttribute('aria-current', b.dataset.zakladka === nazwa); if (b.dataset.zakladka === nazwa) b.setAttribute('aria-current', 'page'); });
    if (nazwa === 'paruj') {
      const ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
      $('[data-instaluj]').hidden = !(ios && !navigator.standalone);
    }
  }

  function arkusz(tytul, opis, tak) {
    return new Promise((ok) => {
      $('[data-arkusz-tytul]').textContent = tytul;
      $('[data-arkusz-opis]').textContent = opis;
      $('[data-arkusz-tak]').textContent = tak;
      $('[data-arkusz]').hidden = false;
      $('[data-arkusz-tlo]').hidden = false;
      const zamknij = (wynik) => { $('[data-arkusz]').hidden = true; $('[data-arkusz-tlo]').hidden = true; ok(wynik); };
      $('[data-arkusz-tak]').onclick = () => zamknij(true);
      $('[data-arkusz-nie]').onclick = () => zamknij(false);
      $('[data-arkusz-tlo]').onclick = () => zamknij(false);
    });
  }

  /* ---- wpłaty ---- */
  function karta(w) {
    const li = document.createElement('li');
    li.className = 'karta';
    li.dataset.wplata = w.id;
    const gora = document.createElement('div');
    gora.className = 'karta-gora';
    const nr = document.createElement('span'); nr.className = 'nr'; nr.textContent = `#${w.numer}`;
    const kw = document.createElement('span'); kw.className = 'kwota'; kw.textContent = zl(w.kwota);
    gora.append(nr, kw);
    const kto = document.createElement('div'); kto.className = 'kto'; kto.textContent = w.klient || 'Pakiet / bez nazwy dziecka';
    const sesja = document.createElement('div'); sesja.className = 'szary'; sesja.textContent = `${w.sesja} · ${w.kiedy}`;
    const zn = document.createElement('div');
    if (w.cyfrowa) { const c = document.createElement('span'); c.className = 'znacznik cyfrowa'; c.textContent = 'wersja cyfrowa'; zn.append(c, ' '); }
    if (w.pozycji) { const p = document.createElement('span'); p.className = 'znacznik'; p.textContent = `${w.pozycji} szt.`; zn.append(p); }
    const btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'przycisk-glowny'; btn.textContent = 'Wpłata zaksięgowana';
    btn.dataset.zaksieguj = w.id;
    btn.onclick = () => zaksieguj(w, li, btn);
    li.append(gora, kto, sesja, zn, btn);
    return li;
  }

  async function wplaty() {
    const d = await zapytaj('wplaty');
    const ul = $('[data-wplaty]');
    ul.replaceChildren(...d.wplaty.map(karta));
    $('[data-wplaty-pusto]').hidden = d.wplaty.length > 0;
    $('[data-wplaty-suma]').textContent = d.wplaty.length ? `Czeka na wpłatę: ${d.wplaty.length} · razem ${zl(d.suma)}` : '';
  }

  async function zaksieguj(w, li, btn) {
    const opis = `${w.klient ? w.klient + ', ' : ''}${w.sesja}.${w.cyfrowa ? ' Wersja cyfrowa pójdzie do klienta od razu.' : ''}`;
    if (!(await arkusz(`Zaksięgować ${zl(w.kwota)} za #${w.numer}?`, opis, 'Tak, wpłata jest na koncie'))) return;
    btn.disabled = true;
    try {
      const d = await zapytaj(`wplaty/${w.id}`, { method: 'POST', body: {} });
      toast(d.komunikat);
      li.classList.add('znika');
      setTimeout(() => { wplaty().catch(pokazBlad); }, 320);
    } catch (e) {
      btn.disabled = false;
      pokazBlad(e);
    }
  }

  /* ---- przychód ---- */
  const ZRODLA = { galerie: 'Galerie (nowy sklep)', sklep: 'Sklep WooCommerce', archiwum: 'Stary sklep (archiwum)' };
  const data = (s) => { const [r, m, d] = s.split('-'); return `${d}.${m}.${r}`; };
  async function przychod() {
    let q = `przychod?okres=${okres}`;
    if (okres === 'zakres') q += `&od=${encodeURIComponent($('[data-od]').value)}&do=${encodeURIComponent($('[data-do]').value)}`;
    $('[data-przychod-blad]').hidden = true;
    try {
      const d = await zapytaj(q);
      $('[data-przychod-okres]').textContent = `${data(d.od)} – ${data(d.do)}`;
      $('[data-przychod-razem]').textContent = zl(d.razem);
      $('[data-przychod-liczba]').textContent = `${d.liczba} opłaconych zamówień`;
      const dl = $('[data-przychod-zrodla]');
      dl.replaceChildren();
      Object.keys(ZRODLA).forEach((k) => {
        const z = d.zrodla[k];
        if (!z) return;
        const dt = document.createElement('dt'); dt.textContent = `${ZRODLA[k]} (${z.liczba})`;
        const dd = document.createElement('dd'); dd.textContent = zl(z.kwota); dd.dataset.zrodlo = k;
        dl.append(dt, dd);
      });
    } catch (e) {
      if (e instanceof BrakPolaczenia) return;
      $('[data-przychod-blad]').textContent = e.message;
      $('[data-przychod-blad]').hidden = false;
    }
  }

  /* ---- telefon ---- */
  async function ja() {
    const d = await zapytaj('ja');
    const dl = $('[data-ja]');
    dl.replaceChildren();
    [['Sklep', d.sklep], ['Konto', d.uzytkownik], ['Ten telefon', d.urzadzenie], ['Połączony od', d.od]].forEach(([k, v]) => {
      const dt = document.createElement('dt'); dt.textContent = k;
      const dd = document.createElement('dd'); dd.textContent = v;
      dl.append(dt, dd);
    });
    return d;
  }

  const ODSWIEZ = { wplaty, przychod, urzadzenie: ja };
  function otworz(nazwa) {
    pokaz(nazwa);
    (ODSWIEZ[nazwa] || (() => Promise.resolve()))().catch(pokazBlad);
  }

  /* ---- zdarzenia ---- */
  $('[data-paruj-form]').addEventListener('submit', async (e) => {
    e.preventDefault();
    const blad = $('[data-paruj-blad]');
    blad.hidden = true;
    $('[data-paruj]').disabled = true;
    try {
      await zapytaj('paruj', { method: 'POST', body: { kod: $('[data-kod]').value, nazwa: $('[data-nazwa]').value } });
      $('[data-kod]').value = '';
      otworz('wplaty');
    } catch (err) {
      blad.textContent = err.message;
      blad.hidden = false;
    } finally {
      $('[data-paruj]').disabled = false;
    }
  });
  document.querySelectorAll('[data-zakladka]').forEach((b) => { b.onclick = () => otworz(b.dataset.zakladka); });
  $('[data-odswiez]').onclick = () => otworz(ekran);
  document.querySelectorAll('[data-okres]').forEach((b) => {
    b.onclick = () => {
      okres = b.dataset.okres;
      document.querySelectorAll('[data-okres]').forEach((x) => x.setAttribute('aria-selected', String(x === b)));
      $('[data-zakres]').hidden = okres !== 'zakres';
      if (okres !== 'zakres') przychod();
    };
  });
  $('[data-zakres]').addEventListener('submit', (e) => { e.preventDefault(); przychod(); });
  $('[data-odlacz]').onclick = async () => {
    if (!(await arkusz('Odłączyć ten telefon?', 'Aplikacja poprosi o nowy kod parowania z panelu.', 'Odłącz'))) return;
    try { await zapytaj('odlacz', { method: 'POST', body: {} }); pokaz('paruj'); } catch (e) { pokazBlad(e); }
  };
  document.addEventListener('visibilitychange', () => { if (!document.hidden && ODSWIEZ[ekran]) otworz(ekran); });

  ja().then(() => otworz('wplaty')).catch((e) => { if (!(e instanceof BrakPolaczenia)) { pokaz('paruj'); toast(e.message, true); } });
})();
