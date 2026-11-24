#!/bin/bash
# TYLKO ODCZYT: ile czasu startu WordPressa (tryb kokpitu) zabiera każda aktywna wtyczka — pomijam po jednej
# (--skip-plugins=<slug>) i mierzę medianę z 3 startów. Blokada zapisu od startu (--require). bash ~/perf-wtyczki.sh <domena>
set -u
cd "/home/host820499/domains/${1:?podaj domenę}/public_html" || exit 1
R=~/perf-tylko-odczyt.php
start() { wp --require=$R "$@" eval 'printf("%.0f", (microtime(true)-$GLOBALS["pjo_ro_start"])*1000);' 2>/dev/null; }
mediana() { printf '%s\n' "$@" | sort -n | sed -n 2p; }
PELNY=$(mediana "$(start)" "$(start)" "$(start)")
echo "wszystkie wtyczki: ${PELNY} ms"
for P in $(wp --require=$R plugin list --status=active --field=name 2>/dev/null); do
	T=$(mediana "$(start --skip-plugins=$P)" "$(start --skip-plugins=$P)" "$(start --skip-plugins=$P)")
	echo "$((PELNY - T)) ms  $P"
done | sort -rn
rm -f "$R"
