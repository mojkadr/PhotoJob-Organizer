#!/bin/bash
# Staging `foto.`: PhotoJob Organizer → FotoZlecenia na żywym WordPressie (wgrać z migracja-staging.php i ~/fz.zip
# = releases/fotozlecenia-<wersja>.zip z build-zip.py).
#   bash ~/migracja-e2e.sh  → zasiew w PhotoJobie, kontrola negatywna (sprawdzenie PRZED aktywacją musi paść),
#   aktywacja FotoZleceń, sprawdzenie, strażnik (PhotoJob włączony z powrotem → FotoZlecenia czekają, bez błędu),
#   powtórka migracji bez dublowania, sprzątanie; stary PhotoJob na koniec do ~/foto-kopie (nie kasujemy).
set -u
cd ~/domains/foto.margol.xce.pl/public_html || exit 1
S=~/migracja-staging.php
# Powtórka po pierwszym przebiegu: PhotoJob wraca z ~/foto-kopie, FotoZlecenia i ich dane z poprzedniego przebiegu
# znikają (tabele fotozlecenia_* i opcje), żeby aktywacja znów przenosiła dane, a nie zastawała je gotowe.
if [ ! -d wp-content/plugins/photojob-organizer ]; then
	OSTATNI=$(ls -d ~/foto-kopie/photojob-organizer-po-fotozleceniach-* 2>/dev/null | sort | tail -1)
	[ -n "$OSTATNI" ] && mv "$OSTATNI" wp-content/plugins/photojob-organizer
fi
if wp plugin is-installed fotozlecenia; then
	wp plugin deactivate fotozlecenia --quiet
	mv wp-content/plugins/fotozlecenia ~/foto-kopie/fotozlecenia-przed-testem-$(date +%Y%m%d-%H%M%S)
	for T in order_meta print_batches print_orders reception_log label_sheets; do wp db query "DROP TABLE IF EXISTS $(wp db prefix)fotozlecenia_${T}"; done
	for O in $(wp option list --search='fotozlecenia_*' --field=option_name); do wp option delete "$O" --quiet; done
fi
wp plugin activate photojob-organizer --quiet
wp plugin is-active photojob-organizer || { echo "PhotoJob musi być włączony do zasiewu"; exit 1; }
wp eval-file $S zasiej
echo "== kontrola negatywna: sprawdzenie przed aktywacją FotoZleceń (ma paść)"
wp eval-file $S sprawdz | tail -1
unzip -q -o ~/fz.zip -d wp-content/plugins && rm -f ~/fz.zip
echo "pliki PHP z błędem składni: $(find wp-content/plugins/fotozlecenia -name '*.php' -exec php -l {} \; 2>&1 | grep -vc '^No syntax errors')"
wp plugin activate fotozlecenia
echo "== sprawdzenie po aktywacji"
wp eval-file $S sprawdz
# Wskaźnik startu: klasa ładowana dopiero w load_dependencies() (klasę główną PHP deklaruje przy kompilacji pliku,
# więc class_exists('FotoZlecenia_Plugin') nie odróżnia „wystartowały” od „czekają”).
START='echo ( class_exists( "FotoZlecenia_Duplicates" ) ? "wystartowały" : "czekają" );'
echo "== strażnik: stary PhotoJob włączony z powrotem"
wp plugin activate photojob-organizer
echo "FotoZlecenia: $(wp eval "$START") (oczekiwane: czekają), PhotoJob: $(wp eval 'echo defined( "PHOTOJOB_VERSION" ) ? PHOTOJOB_VERSION : "brak";')"
wp plugin deactivate photojob-organizer
echo "po wyłączeniu PhotoJoba FotoZlecenia: $(wp eval "$START") (oczekiwane: wystartowały)"
echo "== strażnik drugiej kopii: ten sam kod w folderze fotozlecenia-kopia"
cp -r wp-content/plugins/fotozlecenia wp-content/plugins/fotozlecenia-kopia
wp plugin activate fotozlecenia-kopia
echo "obie włączone: $(wp eval "$START") — działa: $(wp eval 'echo FOTOZLECENIA_PLUGIN_BASENAME;') (bez błędu krytycznego = strażnik zadziałał)"
wp plugin deactivate fotozlecenia-kopia
mv wp-content/plugins/fotozlecenia-kopia ~/foto-kopie/fotozlecenia-kopia-test-$(date +%Y%m%d-%H%M%S)
echo "po usunięciu kopii: $(wp eval "$START"), aktywne: $(wp plugin list --status=active --field=name | grep -c fotozlecenia) × fotozlecenia"
echo "== powtórka migracji (nic nie dubluje)"
wp eval 'FotoZlecenia_Migration::run();'
wp eval-file $S sprawdz | tail -1
wp eval-file $S sprzataj
mv wp-content/plugins/photojob-organizer ~/foto-kopie/photojob-organizer-po-fotozleceniach-$(date +%Y%m%d-%H%M%S)
wp plugin list --fields=name,status,version --format=csv | grep -i "foto\|photojob"
wp litespeed-purge all --quiet 2>/dev/null
rm -f "$S" ~/migracja-e2e.sh
