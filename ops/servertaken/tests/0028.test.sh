#!/usr/bin/env bash
# Tests servertaak 0028 (plugins of the WordPress shop) with a fake docker: the refusals, the swap and the way back. The update itself was
# tested with a real shop in real containers (docs/vps-wordpress-shop.md). Run: bash ops/servertaken/tests/0028.test.sh
# shellcheck disable=SC2016 # the fake programs expand their own arguments
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export SHOP_DIR="$WORK/shop" DRAIN_SECONDS=0 MIN_MEM_MB=1 REQUIRE_DISK_MIN_GB=0 FAKE="$WORK/fake"
PLUGIN="$SHOP_DIR/site/wp-content/plugins/woocommerce"; ROUND="$SHOP_DIR/plugin-ronde"
mkdir -p "$WORK/bin" "$FAKE" "$WORK/ops/servertaken" "$WORK/ops/wpshop"
cp "$HERE/../0028-wordpress-plugins-bijwerken.sh" "$HERE/../lib.sh" "$WORK/ops/servertaken/"; cp -R "$HERE/../../wpshop/update" "$WORK/ops/wpshop/"
TASK="$WORK/ops/servertaken/0028-wordpress-plugins-bijwerken.sh"
printf '#!/usr/bin/env bash\necho "0024 $*" >>"$FAKE/calls"\n' >"$WORK/ops/servertaken/0024-wordpress-shop.sh"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\nif [[ -n "${FAKE_CUT:-}" ]]; then kill -TERM "$PPID"; fi\n' >"$WORK/bin/sleep"
printf '#!/usr/bin/env bash\nif [[ -n "${FAKE_MV:-}" && "$*" == *"$FAKE_MV"* ]]; then exit 1; fi\nexec /bin/mv "$@"\n' >"$WORK/bin/mv"
printf '#!/usr/bin/env bash\nwhile [[ "$1" == --* ]]; do shift; done\nexec "$@"\n' >"$WORK/bin/setpriv"
printf '#!/usr/bin/env bash\nprintf "head\\nx 1 1 999999999\\n"\n' >"$WORK/bin/df"
# CI is not root, so without the owner.
printf '#!/usr/bin/env bash\nargs=()\nwhile [ $# -gt 0 ]; do case "$1" in -o | -g) shift 2 ;; *) args+=("$1"); shift ;; esac; done\nexec /usr/bin/install "${args[@]}"\n' >"$WORK/bin/install"
printf '#!/usr/bin/env bash\nwhile [ $# -gt 1 ]; do [ "$1" = -o ] && echo zip >"$2"; shift; done\n' >"$WORK/bin/curl"
printf '#!/usr/bin/env bash\ncat >/dev/null\nexit "${FAKE_SHA:-0}"\n' >"$WORK/bin/sha256sum"
# The version in the plugin folder decides what the shop answers, as in WordPress itself.
cat >"$WORK/bin/docker" <<'D'
#!/usr/bin/env bash
version="$(cat "$SHOP_DIR/site/wp-content/plugins/woocommerce/version" 2>/dev/null)"
case "$*" in
  ps*) echo "id" ;;
  *"plugin list"*) if [ "${FAKE_LIST:-}" = "$version" ]; then exit 1; fi; printf 'name,status,version\nwoocommerce,active,%s\nwp-file-manager,%s,8.0.2\n' "$version" "$(cat "$FAKE/manager")" ;;
  *"plugin deactivate wp-file-manager"*) echo inactive >"$FAKE/manager" ;;
  *ZipArchive*) mkdir -p "$SHOP_DIR/plugin-ronde/nieuw/woocommerce"; echo 10.3.9 >"$SHOP_DIR/plugin-ronde/nieuw/woocommerce/version" ;;
  *"wc update"*) echo "Success: ok"; exit "${FAKE_UPDATE:-0}" ;;
  *needs_db_update*) echo "OPEN=nee" ;;
  *OUD=*) echo "OUD=0" ;;
  *clear_cache*) echo "styles $version" >>"$FAKE/calls" ;;
  *active_plugins*) echo "main files $version" >>"$FAKE/calls" ;;
  *eval-file*) if [ "${FAKE_LIST:-}" = "$version" ]; then exit 1; fi; printf 'STAND prijzen 1\nEINDE stand ok\n' ;;
  *"-e WINKEL_CODE"*)
    [ -f "$SHOP_DIR/site/.maintenance" ] || echo "FOUT open"
    [ -z "${FAKE_VARY:-}" ] || echo "ZICHT pagina-7 $(date +%N)"
    printf 'GOED home\nZICHT bedragen %s\nEINDE bezoek ok\n' "$([ "$version" = 10.3.9 ] && echo "${FAKE_TOTAL:-10}" || echo 10)" ;;
  *mariadb-dump*) printf 'CREATE TABLE `wp_posts` (\n-- Dump completed\n' ;;
  *information_schema*) printf 'wp_posts\nwp_new\n' ;;
  *"DROP DATABASE"*) echo "empty" >>"$FAKE/calls" ;;
  *"DROP TABLE"*) echo "drop ${@: -1}" >>"$FAKE/calls" ;;
  *"exec mariadb "*) cat >/dev/null; echo "import" >>"$FAKE/calls"; [ -z "${FAKE_IMPORT:-}" ] || exit 1; echo active >"$FAKE/manager" ;;
  *"curl -sS"*) printf 200 ;;
esac
D
chmod +x "$WORK"/bin/*
export PATH="$WORK/bin:$PATH"
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2 2>/dev/null || true; exit 1; }
run() { : >"$FAKE/calls"; bash "$TASK" "$@" >"$WORK/out" 2>&1 </dev/null; }
said() { grep -q "$1" "$WORK/out" || fail "expected: $1"; }
shop() { # <version>: a live shop with this WooCommerce
  rm -rf "$SHOP_DIR"; mkdir -p "$PLUGIN" "$SHOP_DIR/cache/paginas"
  echo "$1" >"$PLUGIN/version"; echo active >"$FAKE/manager"; echo page >"$SHOP_DIR/cache/paginas/a"
  printf 'MODE=live\nWP_IMAGE=x\nDB_NAME=wpshop\nSITE_URL=https://shop.example.test\n' >"$SHOP_DIR/.env"
}
is_open() { [ ! -e "$SHOP_DIR/site/.maintenance" ] || fail "the shop stays closed"; }
is_old() { [ "$(cat "$PLUGIN/version")" = 10.3.5 ] || fail "the old version is not back"; [ ! -e "$SHOP_DIR/plugin-ronde.bezig" ] || fail "the mark stays"; is_open; }

shop 10.3.5
for options in '' '--alles' '--klein --terug'; do
  # shellcheck disable=SC2086 # split on purpose
  if run $options; then fail "accepted: $options"; fi
done
sed -i 's/live/test/' "$SHOP_DIR/.env"
if run --klein; then fail "a test copy"; fi; said 'maar een testkopie'
shop 9.0.0
if run --klein; then fail "a version nobody tried"; fi; said 'deze taak kent alleen'
shop 10.3.5
if FAKE_SHA=1 run --klein; then fail "another file"; fi; said 'niet het bestand dat is getest'
if MIN_MEM_MB=99999999 run --klein; then fail "too little memory"; fi; said 'geheugen vrij'
if run --terug; then fail "nothing to go back to"; fi; said 'geen ronde'
[ "$(cat "$PLUGIN/version")" = 10.3.5 ] && [ ! -s "$FAKE/calls" ] || fail "a refusal changes nothing"
is_open
echo "ok - unknown options, a test copy, an unknown version, another file and too little memory change nothing"

run --klein || fail "update"
[ "$(cat "$PLUGIN/version")" = 10.3.9 ] && [ "$(cat "$FAKE/manager")" = inactive ] || fail "new version on, file manager off"
[ "$(cat "$FAKE/calls")" = $'0024 --back-up\nmain files 10.3.9' ] || fail "a backup first, and the database stays"
[ ! -e "$SHOP_DIR/plugin-ronde.sql.gz" ] && [ ! -e "$SHOP_DIR/cache/paginas/a" ] || fail "leftovers"
is_open
run --klein || fail "second run"; said 'niets te doen'; [ ! -s "$FAKE/calls" ] || fail "the second run does nothing"
echo active >"$FAKE/manager"
run --klein || fail "only the file manager"; [ "$(cat "$FAKE/manager")" = inactive ] && [ ! -s "$FAKE/calls" ] || fail "only the switch"
run --terug || fail "way back after that"; is_old
[ -d "$PLUGIN" ] || fail "the plugins are gone"
if run --terug; then fail "twice back"; fi
run --klein || fail "again"
FAKE_LIST=10.3.9 run --terug || fail "way back while the new version breaks WordPress"; said 'het terugzetten gaat door'; is_old
[ "$(cat "$FAKE/calls")" = $'main files 10.3.5\nstyles 10.3.5' ] || fail "the way back leaves the database alone and renews the styles"
if FAKE_LIST=10.3.5 run --klein; then fail "without a list"; fi; said 'niet te lezen'
[ ! -s "$FAKE/calls" ] || fail "nothing without a list"
echo "ok - updates once, and the way back keeps the database"

for fault in FAKE_TOTAL=11 FAKE_UPDATE=1; do
  shop 10.3.5
  if (export "${fault?}"; run --klein); then fail "accepted: $fault"; fi
  said 'geen bestelling verloren'; is_old
  [ "$(cat "$FAKE/calls")" = $'0024 --back-up\nmain files 10.3.9\nimport\ndrop SET foreign_key_checks = 0; DROP TABLE `wp_new`;\nstyles 10.3.5' ] || fail "database back, then the styles of the old version"
done
shop 10.3.5
FAKE_VARY=1 run --klein || fail "a page that always changes stops the update"; said 'telt niet mee.*pagina-7'
FAKE_VARY=1 run --terug || fail "a page that always changes stops the way back"; is_old
if FAKE_VARY=1 FAKE_TOTAL=11 run --klein; then fail "another total next to a page that changes"; fi; is_old
echo "ok - a page that changes by itself does not count, the amounts always do"
echo "ok - another total or a failed database step puts plugins and database back"

for stop in 'plugin-ronde/oud/woocommerce /' ' /nowhere'; do
  shop 10.3.5; run --klein || fail "before the way back"
  if [ "$stop" = ' /nowhere' ]; then # cut off just after the swap, by hand
    mkdir -p "$ROUND/weg"; /bin/mv "$PLUGIN" "$ROUND/weg/"; /bin/mv "$ROUND/oud/woocommerce" "$PLUGIN"; echo wpshop >"$SHOP_DIR/plugin-ronde.terug"
  else
    if FAKE_MV="$SHOP_DIR/$stop" run --terug; then fail "the way back stops halfway"; fi
    said 'blijft dicht'; grep -q 'time()' "$SHOP_DIR/site/.maintenance" || fail "the shop may not open with half of the plugins"
  fi
  if run --klein; then fail "another round on half a way back"; fi; said 'eerst af met --terug'
  if FAKE_LIST="$(cat "$PLUGIN/version" 2>/dev/null)" run --status; then fail "a list that cannot be read"; fi; said 'terugzetten is afgebroken'
  if FAKE_CUT=1 run --terug; then fail "the second way back is cut off while visits finish"; fi
  grep -q 'time()' "$SHOP_DIR/site/.maintenance" && [ -e "$SHOP_DIR/plugin-ronde.terug" ] || fail "the shop opens by itself with mixed plugins"
  run --terug || fail "the second time finishes it"; is_old
  [ ! -e "$SHOP_DIR/plugin-ronde.terug" ] && [ -d "$ROUND/weg/woocommerce" ] || fail "the way back is not finished"
done
run --klein || fail "again after a restore"; echo wpshop_older >"$SHOP_DIR/plugin-ronde.terug"
run --klein || fail "a way back of a database that was replaced is history"
echo "ok - a way back that stopped halfway keeps the shop closed, and the next --terug finishes it"

cut_off() { # <age of the maintenance page>: as after a power cut in the middle of a round
  shop 10.3.9; mkdir -p "$ROUND/oud/woocommerce" "$ROUND/nieuw"; echo 10.3.5 >"$ROUND/oud/woocommerce/version"
  printf 'CREATE TABLE `wp_posts` (\n' | gzip >"$SHOP_DIR/plugin-ronde.sql.gz"; echo wpshop >"$SHOP_DIR/plugin-ronde.bezig"
  touch -d "$1" "$SHOP_DIR/site/.maintenance"
}
cut_off '-2 minutes'
if run --terug; then fail "nothing to go back to"; fi
is_old; [ "$(cat "$FAKE/calls")" = $'import\ndrop SET foreign_key_checks = 0; DROP TABLE `wp_new`;\nstyles 10.3.5' ] || fail "nobody could order: the database goes back too"
cut_off '-20 minutes'
if run --terug; then fail "nothing to go back to"; fi
is_old; said 'er kan besteld zijn'; [ "$(cat "$FAKE/calls")" = $'main files 10.3.5\nstyles 10.3.5' ] || fail "the shop was open: orders would be lost"
echo "ok - the next run undoes a round that was cut off, without the database when the shop was open since"

cut_off '-2 minutes'
if FAKE_IMPORT=1 run --klein; then fail "a failed restore"; fi
said 'blijft dicht'; grep -q 'time()' "$SHOP_DIR/site/.maintenance" || fail "the page may not end by itself on half a database"
touch -d '-60 minutes' "$SHOP_DIR/site/.maintenance"
if run --terug; then fail "nothing to go back to"; fi
is_old; grep -qx import "$FAKE/calls" && [ ! -e "$SHOP_DIR/plugin-ronde.database" ] || fail "a restore that began is always finished"
cut_off '-2 minutes'; echo wpshop_older >"$SHOP_DIR/plugin-ronde.bezig"
run --klein || fail "after a restore with 0024"; [ ! -s "$FAKE/calls" ] || fail "a round of a database that was replaced is history"
echo "ok - a restore of the database that failed is finished by the next run, and the shop stays closed until then"

shop 10.3.9
if run --groot; then fail "without a trial"; fi; said 'eerst de proef'
said 'elementor staat niet aan en wordt overgeslagen'
echo "another 1" >"$SHOP_DIR/proef-goed"
if run --groot; then fail "a trial of other plugins"; fi; said 'veranderd na de proef'
if MIN_MEM_MB=99999999 run --proef; then fail "a trial without memory"; fi; said 'De shop en de Hub gaan voor'
[ "$(cat "$PLUGIN/version")" = 10.3.9 ] && [ ! -s "$FAKE/calls" ] || fail "a refusal changes nothing"
echo "ok - the large round needs a trial of exactly these plugins, and the trial needs enough memory"
