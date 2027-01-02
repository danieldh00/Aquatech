#!/usr/bin/env bash
# Tests servertaak 0031 (take over the website) and 0032 (remove its old containers) with fake commands on PATH.
# Run: bash ops/servertaken/tests/0031-0032.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" SITE_DIR="$WORK/opt/site" SYSTEMD_DIR="$WORK/units" LOCK_WAIT=0
STACK_DIR="$HUB_ROOT/hub-prod"
mkdir -p "$WORK/bin" "$FAKE_STATE" "$WORK/tasks" "$SYSTEMD_DIR" "$STACK_DIR/repo/ops" "$HUB_ROOT/hub-test/repo/ops"
cp "$HERE"/../{lib.sh,website-lib.sh,0031-website-overnemen.sh,0032-oude-website-opruimen.sh} "$WORK/tasks/"
# 0002 fails on request and writes down the names it starts with.
cat >"$WORK/tasks/0002-stack-bijwerken.sh" <<'SH'
#!/usr/bin/env bash
echo "0002 $* locked=${HUB_UPDATE_LOCKED:-} $(grep '^WEBSITE_HOSTS=' "$HUB_ROOT/hub-prod/.env")" >>"$FAKE_STATE/calls"
[ ! -e "$FAKE_STATE/restart-fails" ]
SH
printf '#!/usr/bin/env bash\ncat "$FAKE_STATE/uid" 2>/dev/null || echo 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/systemctl"
# The public address: who answers is in the file `public`.
cat >"$WORK/bin/curl" <<'SH'
#!/usr/bin/env bash
case "$*" in
  *redirect_url*) case "$(cat "$FAKE_STATE/public")" in
    hub) printf '302 https://hub.example.test/app' ;; timeout) printf '000 '; exit 28 ;; broken) printf '502 ' ;; *) printf '302 https://aquatechservice.nl/inloggen' ;;
  esac ;;
  *) printf 200 ;;
esac
SH
# The pages come from the files `old` and `new`; an import writes down how many lines it got.
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
all="$*"; echo "docker $all" | head -n1 | cut -c1-900 >>"$FAKE_STATE/calls"
case "$all" in
  "ps "*service=app*) [ -e "$FAKE_STATE/stopped" ] || echo siteapp ;;
  "ps "*service=web*) [ -e "$FAKE_STATE/stopped" ] || echo siteweb ;;
  "ps "*) [ -e "$FAKE_STATE/stopped" ] || echo siteapp ;;
  *" ps -q hub-edge") echo edge ;;
  *"list --raw"*) [ -e "$FAKE_STATE/old-version" ] || printf '%s  x\n' website:exporteren website:aanvragen-exporteren website:inlezen website:aanvragen-inlezen ;;
  "exec siteweb "*) cat "$FAKE_STATE/old" ;;
  "exec edge "*) cat "$FAKE_STATE/new" ;;
  *exporteren*) printf 'kop\ngeheime rij\nstaart\n'; [ ! -e "$FAKE_STATE/export-fails" ] || exit 1 ;;
  *inlezen*) lines="$(cat)"; wc -l <<<"$lines" >"$FAKE_STATE/received"; [ ! -e "$FAKE_STATE/import-fails" ] || exit 1 ;;
  "compose -p aquatechservice-site down"*) touch "$FAKE_STATE/stopped"; [ ! -e "$FAKE_STATE/down-fails" ] || exit 1 ;;
  "volume ls"*) echo site_db ;; "network ls"*) echo site_edge ;; "image ls"*) echo "${@: -1}:1" ;;
esac
SH
chmod +x "$WORK/bin/"*; export PATH="$WORK/bin:$PATH"
reset() {
  rm -rf "${FAKE_STATE:?}"/* "$SITE_DIR"; mkdir -p "$SITE_DIR/repo/vps/scripts"
  for stack in hub-prod hub-test; do
    printf 'STACK_NAME=%s\nDB_MODE=eigen\nAPP_URL=https://hub.example.test\nWEBSITE_HOSTS=\n' "$stack" >"$HUB_ROOT/$stack/.env"; chmod 0600 "$HUB_ROOT/$stack/.env"; : >"$HUB_ROOT/$stack/images.env"
  done
  echo 'APP_URL=https://aquatechservice.nl' >"$SITE_DIR/.env"
  printf '/ aaa\n/contact bbb\n' >"$FAKE_STATE/old"; cp "$FAKE_STATE/old" "$FAKE_STATE/new"; echo old >"$FAKE_STATE/public"
  printf 'echo "0008 $*" >>"$FAKE_STATE/calls"\n[ ! -e "$FAKE_STATE/back-up-fails" ]\n' >"$SITE_DIR/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh"
}
run() { : >"$FAKE_STATE/calls"; setsid -w bash "$WORK/tasks/$1" "${@:2}" </dev/null >"$WORK/out" 2>&1; }
take() { run 0031-website-overnemen.sh "$@"; }
clean() { run 0032-oude-website-opruimen.sh hub-prod "$@"; }
hosts() { grep '^WEBSITE_HOSTS=' "$STACK_DIR/.env"; }
called() { grep -q -- "$1" "$FAKE_STATE/calls"; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out" "$FAKE_STATE/calls"; exit 1; }

reset
take hub-prod || fail "take over"
[ "$(cat "$FAKE_STATE/received")" = 3 ] || fail "every line arrives"
[ "$(hosts)" = 'WEBSITE_HOSTS="aquatechservice.nl www.aquatechservice.nl"' ] && [ "$(stat -c %a "$STACK_DIR/.env")" = 600 ] || fail "names of the website"
called '0002 hub-prod --force locked=1 WEBSITE_HOSTS="aquatechservice.nl www' || fail "restarts once with the names"
grep -q '2 pagina.s vergeleken' "$WORK/out" || fail "compares"
grep -q 'geheime rij' "$WORK/out" && fail "nothing is shown"
[ -z "$(grep -rl 'geheime rij' "$HUB_ROOT" "$SITE_DIR" || true)" ] || fail "nothing is on disk"
take hub-prod || fail "again"; called 0002 && fail "a second time does not restart"
pass "takes everything over, shows the website and compares it; again without a restart"

for side in export import; do
  reset; touch "$FAKE_STATE/$side-fails"
  if take hub-prod; then fail "$side fails"; fi
  called 0002 && fail "$side: nothing changes"; [ "$(hosts)" = WEBSITE_HOSTS= ] || fail "$side: no names"
done
reset; touch "$FAKE_STATE/restart-fails"; if take hub-prod; then fail "restart fails"; fi
[ "$(hosts)" = 'WEBSITE_HOSTS=""' ] || fail "puts the setting back"
reset; touch "$FAKE_STATE/old-version"; if take hub-prod; then fail "an older version"; fi; grep -q 'nieuwste versie' "$WORK/out" || fail "says which side"
[ ! -e "$FAKE_STATE/received" ] || fail "nothing went over"
reset; exec 5>"$SITE_DIR/.lock"; flock 5; if take hub-prod; then fail "during an update"; fi; exec 5>&-
pass "a failure on either side leaves the Hub as it was"

reset; echo '/ aaa' >"$FAKE_STATE/new"; if take hub-prod; then fail "a missing page"; fi; grep -q '^  /contact' "$WORK/out" || fail "names the page"
printf '/ aaa\n/contact xxx\n' >"$FAKE_STATE/new"; if take hub-prod --vergelijken; then fail "another page"; fi
: >"$FAKE_STATE/old"; if take hub-prod --vergelijken; then fail "nothing to compare"; fi
called inlezen && fail "comparing changes nothing"
pass "a page that differs or is missing stops the switch"

reset; echo hub >"$FAKE_STATE/public"; if take hub-prod; then fail "take over after the switch"; fi
[ ! -e "$FAKE_STATE/received" ] || fail "after the switch the figures of the Hub stay"
grep -q 'komt al uit bij deze Hub' "$WORK/out" || fail "says why"
take hub-prod --aanvragen && take hub-prod --vergelijken || fail "requests and comparing still work after the switch"
grep -q 'oude containers' "$WORK/out" && fail "comparing says nothing about where visitors are"
for answer in timeout broken; do
  reset; echo "$answer" >"$FAKE_STATE/public"; if take hub-prod; then fail "take over while the address gives: $answer"; fi
  [ ! -e "$FAKE_STATE/received" ] && grep -q 'geen bruikbaar antwoord' "$WORK/out" || fail "$answer: nothing goes over, with the reason"
  if clean --stoppen; then fail "0032 while the address gives: $answer"; fi
done
pass "once visitors come to the Hub, nothing overwrites what it counted"

# The real comparison of one page, with a `docker exec` that runs here and a `wget` that reads the file `page`.
mkdir "$WORK/page"
printf '#!/usr/bin/env bash\nexec "${@:3}"\n' >"$WORK/page/docker"
printf '#!/usr/bin/env bash\ncase "${@: -1}" in */sitemap.xml) echo "<loc>https://x.nl/a</loc><loc>https://x.nl/login</loc>" ;; *) cat "$FAKE_STATE/page" ;; esac\n' >"$WORK/page/wget"
chmod +x "$WORK/page/"*
sums() { printf '<title data-x>T</title><h2 class="y">K</h2>%s<p>z</p>' "$1" >"$FAKE_STATE/page"; (PATH="$WORK/page:$PATH"; log() { :; }; source "$HERE/../website-lib.sh"; page_sums web x.nl); }
base="$(sums '<img style="font-family: '"'Segoe UI'"', sans-serif;" src="/old/folder/foto.webp" alt="Een pomp" width="3">')"
[[ "$base" =~ ^/a\ [0-9a-f]{16}$ ]] || fail "one line per page, without /login: $base"
[ "$(sums '<img src="/new/foto.webp" alt="Een pomp" width="3" style="x">')" = "$base" ] || fail "the order of attributes and the folder do not count"
for other in '<img src="/new/andere.webp" alt="Een pomp">' '<img src="/new/foto.webp" alt="Iets anders">' '<img src="/new/foto.webp">' ''; do
  [ "$(sums "$other")" != "$base" ] || fail "not seen: $other"
done
[ "$(sums '<img src="/a/foto.webp">')" = "$(sums '<img src="/a/foto.webp" alt="">')" ] || fail "no alt text is the same as an empty one"
pass "compares the file name and the alt text of an image, whatever the order of its attributes"

reset
if take hub-test --aanvragen; then fail "real requests on a test stand"; fi
if take hub-prod --alles; then fail "unknown option"; fi
echo 1000 >"$FAKE_STATE/uid"; if take hub-prod; then fail "non-root"; fi; rm "$FAKE_STATE/uid"
echo 'APP_URL=https://x y;rm' >"$SITE_DIR/.env"; if take hub-prod; then fail "a strange address"; fi
called exporteren && fail "nothing ran"
reset; take hub-prod --aanvragen || fail "requests"; called 'aanvragen-exporteren' && called 'aanvragen-inlezen' || fail "requests go over"; called 0002 && fail "no restart"
pass "the requests go in a step of their own and only to production"

reset; take hub-prod || fail "take over"
if YES=1 clean --stoppen; then fail "visitors are still at the old site"; fi
grep -q 'Cloudflare' "$WORK/out" && ! called 'down' || fail "says what is missing"
echo hub >"$FAKE_STATE/public"
if clean --stoppen; then fail "no approval"; fi; called down && fail "nothing without approval"
touch "$FAKE_STATE/back-up-fails"; if YES=1 clean --stoppen; then fail "no back-up"; fi; called 'systemctl disable' && fail "nothing stops without a back-up"; rm "$FAKE_STATE/back-up-fails"
touch "$FAKE_STATE/import-fails"; if YES=1 clean --stoppen; then fail "requests fail"; fi; called 0008 && fail "stops at the requests"; rm "$FAKE_STATE/import-fails"
YES=1 clean --stoppen || fail "stop"
[ "$(grep -oE 'aanvragen-inlezen|0008 --backup|systemctl disable|site down' "$FAKE_STATE/calls" | tr '\n' ,)" = 'aanvragen-inlezen,0008 --backup,systemctl disable,site down,' ] || fail "order"
grep 'site down' "$FAKE_STATE/calls" | grep -qE -- '-v|--volumes' && fail "the data stays"
[ -d "$SITE_DIR" ] || fail "the folder stays"
YES=1 clean --stoppen || fail "again"; called 0008 && fail "a second time does nothing"
# Broken off after the containers went: the next run only finishes the stopping. Started again: everything from the start.
rm "$FAKE_STATE/stopped"; echo 2026-01-01 >"$SITE_DIR/.gestopt"; touch "$FAKE_STATE/down-fails"; if YES=1 clean --stoppen; then fail "down fails"; fi
called 0008 || fail "a website that runs again gives its last requests again"; [ ! -e "$SITE_DIR/.gestopt" ] || fail "the 30 days start again"
rm "$FAKE_STATE/down-fails"; YES=1 clean --stoppen || fail "finishes what broke off"; called 0008 && fail "the back-up was made already"
called 'site down' && [ "$(cat "$SITE_DIR/.gestopt")" = "$(date -u +%F)" ] && [ ! -e "$SITE_DIR/.stoppen-bezig" ] || fail "stopped after all"
pass "stops the old containers only after the switch, the last requests and a back-up"

if YES=1 clean --verwijderen; then fail "too early"; fi; grep -q 'kan vanaf' "$WORK/out" || fail "says when"
date -u -d '-31 days' +%F >"$SITE_DIR/.gestopt"
if clean --verwijderen; then fail "no approval"; fi; [ -d "$SITE_DIR" ] || fail "nothing without approval"
rm "$FAKE_STATE/stopped"; if YES=1 clean --verwijderen; then fail "it runs again"; fi; touch "$FAKE_STATE/stopped"
touch "$SYSTEMD_DIR/aquatechservice-site.timer" "$SYSTEMD_DIR/other.timer"
YES=1 clean --verwijderen || fail "remove"
[ ! -e "$SITE_DIR" ] && [ "$(ls "$SYSTEMD_DIR")" = other.timer ] && called 'volume rm site_db' && called 'network rm site_edge' || fail "all of it, and nothing else"
YES=1 clean --verwijderen || fail "again"; called 'volume' && fail "nothing left to do"
pass "removes the data after 30 days, once, and only with approval"
echo "all 0031 and 0032 tests passed"
