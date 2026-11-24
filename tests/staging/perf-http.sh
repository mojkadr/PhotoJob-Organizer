#!/bin/bash
# Staging `foto.` — czas pełnego żądania strony „Zamówienia” FotoZleceń przez publiczny adres (to, co widzi fotograf):
# mediana z 5 żądań, czas do pierwszego bajtu i całość. Ciasteczka z tmp-admin.sh (FotoPanel: tests/staging/tmp-admin.sh).
#   bash ~/perf-http.sh
set -u
cd ~/domains/foto.margol.xce.pl/public_html || exit 1
COOKIE=$(php -r '$c = json_decode( file_get_contents( getenv( "HOME" ) . "/fp-cookies.json" ), true ); echo implode( "; ", array_map( fn( $x ) => $x["name"] . "=" . $x["value"], $c ) );')
BASE="https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-orders"
OD=$(date -d '730 days ago' +%Y-%m-%d)
DO=$(date +%Y-%m-%d)
mierz() {
	local nazwa="$1" url="$2" wyniki=()
	for i in 1 2 3 4 5; do
		wyniki+=("$(curl -s -o /dev/null -H "Cookie: $COOKIE" -w '%{http_code} %{time_starttransfer} %{time_total} %{size_download}' "$url&nc=$(date +%s%N)")")
	done
	printf '%s\n' "${wyniki[@]}" | sort -k3 -n | awk -v n="$nazwa" 'NR==3 { printf "%-44s HTTP %s  TTFB %.2f s  całość %.2f s  %d B\n", n, $1, $2, $3, $4 }'
}
mierz "Zamówienia: bieżący miesiąc" "$BASE"
mierz "Zamówienia: 2 lata, 30/stronę" "$BASE&date_from=$OD&date_to=$DO"
mierz "Zamówienia: 2 lata, 200/stronę" "$BASE&date_from=$OD&date_to=$DO&per_page=200"
mierz "Ustawienia: sezony" "https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-settings&tab=seasons"
mierz "Przegląd FotoZleceń" "https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia"
mierz "Kokpit WordPressa (odniesienie)" "https://foto.margol.xce.pl/wp-admin/index.php?x=1"
