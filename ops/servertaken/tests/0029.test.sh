#!/usr/bin/env bash
# Tests the copy of the WordPress shop at home (ADR 0189) from end to end without containers: 0024 --kopie makes it, a fake `curl`
# stands for Cloudflare and nginx, 0029 keeps it and turns it back into a backup. With real tar and openssl. The same with real
# containers and a restore on an empty server: docs/stand. Run: bash ops/servertaken/tests/0029.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "${WORK:?}"' EXIT
export HUB_ROOT="$WORK/hub" SYSTEMD_DIR="$WORK/units" STATE="$WORK/state" SERVED="$WORK/shop/uitgifte" RETRY_SEC=0 TRIES=3
export CONFIG_DIR="$WORK/etc" PROGRAM_DIR="$WORK/lib" MASTER_KEY_FILE="$WORK/master-home"
SHOP="$WORK/shop" COPIES="$WORK/data/kopie"
mkdir -p "$WORK/bin" "$STATE" "$SYSTEMD_DIR" "$HUB_ROOT/hub-test" "$WORK/server/secrets" "$SHOP"/{secrets,back-ups,site/wp-content/uploads,site/wp-content/duplicator-backups}
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$STATE/calls"\n' >"$WORK/bin/systemctl"
printf '#!/usr/bin/env bash\n:\n' >"$WORK/bin/docker"
# 100 GB in total, what is free comes from the test.
printf '#!/usr/bin/env bash\necho x\necho "/dev/x 104857600 1 $(($(cat "$STATE/free-gb") * 1048576)) 1%% /"\n' >"$WORK/bin/df"
cat >"$WORK/bin/curl" <<'CURL'
#!/usr/bin/env bash
out="" data="" url="" header=""
while [ $# -gt 0 ]; do
  case "$1" in
    -o) out="$2"; shift ;; --data-binary) data="$2"; shift ;; -H) case "$2" in @*) header="$(cat "${2#@}")" ;; esac; shift ;;
    --proto | --connect-timeout | --speed-limit | --speed-time | --max-time | --max-filesize | --retry | -C) shift ;; https://*) url="$1" ;;
  esac; shift
done
path="${url#https://shop.example/health/kopie}"; echo "curl $path" >>"$STATE/calls"
if [ -n "$data" ]; then echo "$data" >"$STATE/report"; exit 0; fi
if [ "$(printf '%s' "${header#Authorization: Bearer }" | sha256sum | cut -d' ' -f1)" != "$(cat "$SERVED/../stand/kopie.sha256")" ]; then echo 'error: 401' >&2; exit 22; fi
[ -f "$SERVED$path" ] || { echo 'error: 404' >&2; exit 22; }
from="$(stat -c %s "$out" 2>/dev/null || echo 0)"
if [ -e "$STATE/cut" ] && [[ "$path" == *vol* ]]; then tail -c "+$((from + 1))" "$SERVED$path" | head -c 1000 >>"$out"; exit 18; fi
tail -c "+$((from + 1))" "$SERVED$path" >>"$out"
CURL
chmod +x "$WORK/bin/"*; export PATH="$WORK/bin:$PATH"
echo 60 >"$STATE/free-gb"
pass() { echo "ok - $*"; }
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" "$STATE/report" >&2 2>/dev/null; ls -lR "$COPIES" "$SERVED" >&2 2>/dev/null; exit 1; }
vps() { SHOP_DIR="$SHOP" bash "$HERE/../0024-wordpress-shop.sh" "$@" >"$WORK/out" 2>&1; }
home() { : >"$STATE/calls"; SHOP_DIR="$WORK/none" bash "$HERE/../0029-wordpress-kopie-bewaren.sh" "$@" >"$WORK/out" 2>&1; }
said() { grep -q "$1" "$WORK/out" || fail "expected: $1"; }
report() { grep -q "$1" "$STATE/report" || fail "report: $1"; }
stamp() { date -u -d "$1" +%Y%m%dT%H%M%SZ; }
backup() { # <stamp>: what --back-up leaves
  mkdir "$SHOP/back-ups/$1"
  printf 'data van %s\n-- Dump completed on x\n' "$1" | gzip >"$SHOP/back-ups/$1/database.sql.gz"; printf 'MODE=live\n' >"$SHOP/back-ups/$1/instellingen"
}

# The key: both sides derive it from the master key of the Hub, whatever white space is around it.
echo 'een-hoofdsleutel-van-minstens-tweeendertig-tekens' >"$WORK/server/secrets/master-key"; printf 'een-hoofdsleutel-van-minstens-tweeendertig-tekens' >"$MASTER_KEY_FILE"
echo "BACKUP_HOME=$WORK/server" >"$HUB_ROOT/hub-test/.env"; printf 'MODE=live\nDB_NAME=x\n' >"$SHOP/.env"
vps --kopie || fail "a shop without a key"; said 'niet ingericht'
(
  # shellcheck disable=SC1090 # the function alone, from the task itself
  set +u; source "$HERE/../lib.sh"; source "$HERE/../wpshop-kopie-lib.sh"
  SHOP_DIR="$SHOP" ENV_FILE="$SHOP/.env" KOPIE_KEY="$SHOP/secrets/kopie_sleutel" COPY_IS_NEW=0; mkdir -p "$SHOP/uitgifte"
  source <(sed -n '/^write_status() {/,/^}/p; /^set_up_copy() {/,/^}/p' "$HERE/../0024-wordpress-shop.sh")
  set_up_copy; [ "$COPY_IS_NEW" = 1 ] || fail "the first copy does not wait for the night"
  before="$(cat "$KOPIE_KEY")"; touch -d '-3 days' "$SHOP/stand/kopie.sha256"; age="$(stat -c %Y "$SHOP/stand/kopie.sha256")"; set_up_copy
  [ "$(cat "$KOPIE_KEY")" = "$before" ] && [ "$(stat -c %Y "$SHOP/stand/kopie.sha256")" = "$age" ] || fail "a second run changes nothing, also not the time the warning counts from"
  [ "$(stat -c %a "$KOPIE_KEY")" = 400 ] || fail "the key is closed"
) || exit 1
grep -rqF "$(cat "$MASTER_KEY_FILE")" "$SHOP" && fail "the master key itself is kept in the shop"
pass "the VPS derives the key of the copy and keeps only the hash of the token where WordPress can read"

head -c 300000 /dev/urandom >"$SHOP/site/wp-content/uploads/foto.jpg"; echo oud >"$SHOP/site/wp-content/uploads/weg.jpg"; echo groot >"$SHOP/site/wp-content/duplicator-backups/x.daf"
one="$(stamp '-20 days')" two="$(stamp '-19 days')" three="$(stamp '-1 hour')"
# The shop counts as 1 GB. A copy only gets room that the next backup (1 + 8 GB) does not need.
backup "$one"; echo 9 >"$STATE/free-gb"; if vps --kopie; then fail "a full copy in the room of the next backup"; fi; said 'nodig 10 GB'; [ -z "$(ls -A "$SERVED")" ] || fail "nothing is made without room"
echo 10 >"$STATE/free-gb"; vps --kopie || fail "full copy"; said '(vol'; echo 60 >"$STATE/free-gb"
if grep -aqE 'data van|foto.jpg|Dump completed' "$SERVED"/shop-*; then fail "readable text in the copy"; fi
if home --installeren http://shop.example; then fail "an address without https"; fi
if MASTER_KEY_FILE="$WORK/none" home --installeren https://shop.example; then fail "without a master key"; fi
said 'geen hoofdsleutel'
for bad in / /data /var/../etc relatief; do if COPY_DIR="$bad" home --diagnose; then fail "folder $bad"; fi; done
COPY_DIR="$COPIES" home --installeren https://shop.example || fail "install at home"
grep -q 'start --no-block wpshop-kopie.service' "$STATE/calls" && grep -qF "$PROGRAM_DIR/0029-wordpress-kopie-bewaren.sh --nu" "$SYSTEMD_DIR/wpshop-kopie.service" && [ -f "$PROGRAM_DIR/wpshop-kopie-lib.sh" ] || fail "timer with its own copy of the script"
if grep -qF -e "$(cat "$CONFIG_DIR/sleutel")" -e "$(cut -d' ' -f3 "$CONFIG_DIR/toegang")" "$WORK/out"; then fail "a secret was shown"; fi
[ "$(stat -c %a "$CONFIG_DIR/sleutel" "$CONFIG_DIR/toegang" "$COPIES" | paste -sd' ')" = '600 600 700' ] || fail "closed files"

# A download that breaks off goes on where it stopped, also in the next round, and counts only when it is whole.
touch "$STATE/cut"; if home --nu; then fail "a download that broke off"; fi
report '"state":"fout","newest":"","message":"shop-.*-vol.enc kon niet volledig'
[ "$(stat -c %s "$COPIES/.bezig/shop-$one-vol.enc")" = 3000 ] && [ ! -e "$COPIES/shop-$one-vol.enc" ] || fail "half a file stays apart"
rm "$STATE/cut"; home --nu || fail "the rest of the download"
report "\"state\":\"ok\",\"newest\":\"$one\",\"message\":\"\""
cmp -s "$COPIES/shop-$one-vol.enc" "$SERVED/shop-$one-vol.enc" || fail "the same file"
home --nu || fail "nothing new"; [ "$(grep -c 'curl /shop' "$STATE/calls")" = 0 ] || fail "nothing is fetched twice"
pass "fetches a night once, goes on after a broken download, and reports"

rm "$SHOP/site/wp-content/uploads/weg.jpg"; echo nieuw >"$SHOP/site/wp-content/uploads/nieuw.jpg"
backup "$two"; vps --kopie || fail "changes"; said '(deel'
[ "$(stat -c %s "$SERVED/shop-$two-deel.enc")" -lt 50000 ] || fail "a photo that did not change is copied again"
vps --kopie || fail "again"; said 'staat al klaar'
home --nu || fail "changes at home"

# Who is in between, or on the VPS without the key, cannot change anything here.
cp -R "$SERVED" "$WORK/good"; chmod -R u+w "$SERVED"
sed -i 's/ shop-.*-deel.enc/&x/' "$SERVED/lijst"; if home --nu; then fail "a changed list"; fi; report 'niet ondertekend'
cp "$WORK/good/lijst" "$SERVED/lijst"
rm -f "${COPIES:?}/lijst-$two" "${COPIES:?}/shop-$two-deel.enc"; printf 'XXXXXXXX' | dd of="$SERVED/shop-$two-deel.enc" bs=1 seek=40 conv=notrunc 2>/dev/null
if home --nu; then fail "a changed file"; fi; report 'deel.enc klopt niet met de lijst'
[ ! -e "$COPIES/shop-$two-deel.enc" ] && [ ! -e "$COPIES/lijst-$two" ] || fail "a changed file is not kept"
cp -f "$WORK/good/shop-$two-deel.enc" "$SERVED/"; home --nu || fail "good again"
later="$(stamp '+1 day')"; mv "$COPIES/lijst-$two" "$COPIES/lijst-$later"; if home --nu; then fail "an older list than the one here"; fi; report 'oudere lijst'
mv "$COPIES/lijst-$later" "$COPIES/lijst-$two"
pass "a changed list or file is refused, and what is here stays"

# Back to a backup as 0024 has them: every night with exactly the files of that night.
for night in "$one:foto.jpg weg.jpg" "$two:foto.jpg nieuw.jpg"; do
  home --uitpakken "${night%%:*}" "$WORK/terug-${night%%:*}" || fail "unpack ${night%%:*}"
  [ "$(tar -tzf "$WORK/terug-${night%%:*}/site.tar.gz" | sed -n 's#^site/wp-content/uploads/\(..*\)#\1#p' | sort | paste -sd' ')" = "${night#*:}" ] || fail "files of ${night%%:*}"
  grep -q "data van ${night%%:*}" < <(gzip -dc "$WORK/terug-${night%%:*}/database.sql.gz") && [ -f "$WORK/terug-${night%%:*}/instellingen" ] || fail "database of ${night%%:*}"
done
tar -xOzf "$WORK/terug-$two/site.tar.gz" site/wp-content/uploads/foto.jpg | cmp -s - "$SHOP/site/wp-content/uploads/foto.jpg" || fail "the photo itself"
if grep -q duplicator-backups < <(tar -tzf "$WORK/terug-$two/site.tar.gz"); then fail "archives of Duplicator are left out"; fi
if home --uitpakken "$two" "$WORK/terug-$two"; then fail "over an existing folder"; fi
chmod u+w "$COPIES/shop-$one-vol.enc"; cp "$COPIES/shop-$one-vol.enc" "$WORK/vol"; printf 'XXXXXXXX' | dd of="$COPIES/shop-$one-vol.enc" bs=1 seek=5000 conv=notrunc 2>/dev/null
if home --uitpakken "$two" "$WORK/kapot"; then fail "unpacked a damaged copy"; fi; said 'ontbreekt of is beschadigd'; [ ! -e "$WORK/kapot" ] || fail "nothing is made of a damaged copy"
cp "$WORK/vol" "$COPIES/shop-$one-vol.enc"
pass "every night comes back with its own files and database, and a damaged copy is refused"

# After 14 days a new full copy. Without room for it the changes go on.
backup "$three"; echo 8 >"$STATE/free-gb"; if vps --kopie; then fail "changes in the room of the next backup"; fi; said 'nodig 9 GB'
echo 9 >"$STATE/free-gb"; vps --kopie || fail "no room for a full copy"; said 'alleen de wijzigingen'
echo 60 >"$STATE/free-gb"; four="$(stamp now)"; backup "$four"; vps --kopie || fail "new full copy"; said '(vol'
[ "$(find "$SERVED" -name 'shop-*' | wc -l)" = 2 ] || fail "the VPS only keeps what belongs to the newest full copy"
echo 8 >"$STATE/free-gb"; if home --nu; then fail "a full disk"; fi; report 'schijf van de VM is te klein'; [ ! -e "$COPIES/lijst-$four" ] || fail "nothing fetched"
echo 60 >"$STATE/free-gb"; home --nu || fail "room again"
[ -f "$COPIES/shop-$one-vol.enc" ] || fail "files stay while a list needs them"
find "$COPIES" -name '*-20*' -exec touch -d '-15 days' {} +; home --nu || fail "clean-up"
[ "$(find "$COPIES" -name 'lijst-*' | wc -l)" = 3 ] && [ -f "$COPIES/shop-$one-vol.enc" ] || fail "always the newest three nights"
for extra in 1 2 3; do sleep 1; night="$(stamp now)"; backup "$night"; vps --kopie || fail "night $extra"; home --nu || fail "home $extra"; done
[ ! -e "$COPIES/shop-$one-vol.enc" ] && [ ! -e "$COPIES/shop-$two-deel.enc" ] && [ -f "$COPIES/shop-$four-vol.enc" ] || fail "files that no list needs go"
[ -f "$COPIES/shop-$one-gegevens.enc" ] || fail "a database dump stays 30 days"
home --uitpakken "$one" "$WORK/alleen-data" || fail "a night of which only the database is left"; said 'alleen de database'
grep -q "data van $one" < <(gzip -dc "$WORK/alleen-data/database.sql.gz") && [ ! -e "$WORK/alleen-data/site.tar.gz" ] || fail "only the database"
find "$COPIES" -name '*-gegevens.enc' -exec touch -d '-31 days' {} +; home --nu || fail "clean-up of dumps"
[ "$(find "$COPIES" -name '*-gegevens.enc' | wc -l)" = 3 ] || fail "always the newest three dumps"
pass "a new full copy every 14 days; files go after 14 days and dumps after 30, never the newest three"

# Another folder in place of the shop (a restore) is a new full copy, and another key starts again.
mv "$SHOP/site" "$SHOP/oud"; cp -R "$SHOP/oud" "$SHOP/site"; sleep 1; night="$(stamp now)"; backup "$night"; vps --kopie || fail "after a restore"; said '(vol'
# A full disk: the backup on the server goes before the copy, which comes back by itself as a full one.
echo 8 >"$STATE/free-gb"; if vps --back-up; then fail "a backup without room"; fi; said 'kopie voor thuis is van deze server verwijderd'; [ -z "$(ls -A "$SERVED")" ] || fail "the copy makes room"
echo 60 >"$STATE/free-gb"; vps --kopie || fail "a copy again"; said '(vol'
for restore in restore_backup restore_archive; do sed -n "/^$restore() {/,/^}/p" "$HERE/../0024-wordpress-shop.sh" | grep -A9 '^  activate ' | grep -qx '  set_up_copy' || fail "$restore on a new server sets up the copy"; done
rm "${COPIES:?}/.wpshop-kopie"; if home --nu; then fail "a share that is not mounted"; fi; said 'gekoppeld'
pass "a restored shop starts with a full copy, and nothing is written when the disk of the copies is missing"
echo "all 0029 tests passed"
