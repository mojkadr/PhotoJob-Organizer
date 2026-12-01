# DESIGN — aplikacja na telefon FotoZleceń (2.8.0)

## Dla kogo i po co
Fotograf i osoba prowadząca zamówienia (Łukasz, Magda), iPhone, w biegu. Dwa zadania: **zaksięgować wpłatę, którą
widać na koncie** (od tego zależy wydanie wersji cyfrowej klientowi) i **sprawdzić przychód z okresu**. Nic więcej —
reszta (paczki druku, wyciągi, archiwum) zostaje w panelu.

## Kierunek
Spokojna, natywna w dotyku: papier (#f4f2ee), grafit (#1f2a2e), jedna barwa działania — zieleń „zaksięgowane”
(#1e7a46). Krój systemowy (SF na iPhonie), liczby `tabular-nums`. Ciemny motyw z `prefers-color-scheme`.

## Układ
- Nagłówek: nazwa sklepu małymi wersalikami + duży tytuł ekranu; przycisk odświeżania 44 px.
- Dolny pasek trzech zakładek (Wpłaty, Przychód, Telefon) z `safe-area-inset-bottom`, półprzezroczysty.
- Karty 16 px zaokrąglenia, cień tylko w jasnym motywie; przycisk główny na całą szerokość, min. 50 px wysokości.
- Potwierdzenia w arkuszu od dołu (nie `confirm()` — kciuk, czytelna kwota i skutek: „wersja cyfrowa pójdzie od razu”).
- Komunikaty w tostach nad paskiem; błąd na czerwono, dłużej.

## Stany
Ładowanie („Ładuję…”), pusto („✓ Nic nie czeka na wpłatę”), błąd sieci (tost, dane zostają), brak połączenia z kontem
(401 → ekran parowania; na iPhonie w Safari podpowiedź „najpierw dodaj do ekranu początkowego” — ikona ma własne ciasteczka).

## Treść
Polskie, krótkie: „Wpłata zaksięgowana”, „Tak, wpłata jest na koncie”, „Odłącz ten telefon”. Kwoty `pl-PL` w PLN.
Dane z zamówień zawsze przez `textContent`.
