#!/usr/bin/env bash
# Tests servertaak 0010 (free disk space with a fixed retention) with a fake `docker`, `id`, `df` and `systemctl`.
# Run: bash ops/servertaken/tests/0010.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" OLD_APP_DIR="$WORK/old" DOCKER_DATA_ROOT="$WORK/docker" FAKE_LOG="$WORK/calls"
STACK_DIR="$HUB_ROOT/hub-prod"
DUMPS="$OLD_APP_DIR/backups/postgres"; BASES="$OLD_APP_DIR/backups/basebackup"; WAL="$OLD_APP_DIR/wal-archive"
mkdir -p "$STACK_DIR/backups" "$WORK/bin" "$DUMPS" "$BASES" "$WAL" "$OLD_APP_DIR/secrets" "$OLD_APP_DIR/pgdata" "$DOCKER_DATA_ROOT"
printf 'APP_IMAGE_REPO=ghcr.io/x/app\nWEB_IMAGE_REPO=ghcr.io/x/web\n' >"$STACK_DIR/.env"
echo "APP_IMAGE=ghcr.io/x/app@sha256:cur" >"$STACK_DIR/images.env"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\nexit 0\n' >"$WORK/bin/chown"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$FAKE_LOG"\n' >"$WORK/bin/systemctl"
printf '#!/usr/bin/env bash\necho "F U A Use M"\necho "/d 1000000 750000 250000 75%% /"\n' >"$WORK/bin/df"
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "docker $*" >>"$FAKE_LOG"
case "$1 $2" in
  "image ls") case "$*" in *ghcr.io/x/app) printf 'a1 <none> sha256:cur\na3 <none> sha256:stale\n' ;; esac ;;
esac
exit 0
SH
chmod +x "$WORK"/bin/*; export PATH="$WORK/bin:$PATH"
TASK="$REPO_SRC/ops/servertaken/0010-schijfruimte-vrijmaken.sh"
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
pass() { echo "ok - $*"; }

for day in 10 11 12 13 14 15 16 17 18; do
  head -c 2048 /dev/zero >"$DUMPS/hub-202612${day}-031500.dump.enc"; echo mac >"$DUMPS/hub-202612${day}-031500.dump.enc.hmac"
  ln "$DUMPS/hub-202612${day}-031500.dump.enc" "$STACK_DIR/backups/hub-202612${day}-031500.dump.enc"
  head -c 2048 /dev/zero >"$DUMPS/aquatech-202612${day}-031500.dump.enc"
done
for day in 15 16 17; do
  head -c 4096 /dev/zero >"$BASES/base-202612${day}-031500.tar.gz.enc"
  printf '0000000100000000000000%s\n' "$day" >"$BASES/base-202612${day}-031500.tar.gz.enc.startwal"
done
for segment in 14 15 16 17 18; do echo wal >"$WAL/0000000100000000000000${segment}.gz"; done
for day in 15 16 17 18; do echo app >"$OLD_APP_DIR/backups/aquatech-202612${day}-030000.db.enc"; done
echo sleutel >"$OLD_APP_DIR/secrets/master-key"; echo data >"$OLD_APP_DIR/pgdata/PG_VERSION"
echo hub-20261218-031500.dump.enc >"$DUMPS/laatste-geslaagd"
mkdir -p "$STACK_DIR/fysiek/20261214-000000/20261214-000000-volledig"

bash "$TASK" hub-test >"$WORK/out" 2>&1 && fail "other stack accepted"
KEEP_OLD_DUMPS=0 bash "$TASK" hub-prod >"$WORK/out" 2>&1 && fail "keeping nothing accepted"
pass "only hub-prod, and at least one copy of everything stays"

bash "$TASK" hub-prod >"$WORK/out" 2>&1 || fail "dry run"
grep -q 'proefdraai: niets verwijderd' "$WORK/out" || fail "dry run message"
[ "$(ls "$DUMPS"/hub-*.dump.enc | wc -l)" = 9 ] || fail "dry run removed a dump"
grep -q 'hub-20261210-031500.dump.enc' "$WORK/out" || fail "dry run lists the oldest dump"
grep -q 'daarna ongeveer' "$WORK/out" || fail "expected free percentage"
grep -q '^docker rmi' "$FAKE_LOG" 2>/dev/null && fail "dry run removed an image"
pass "the dry run lists what would go and removes nothing"

bash "$TASK" hub-prod --uitvoeren >"$WORK/out" 2>&1 || fail "cleanup"
[ "$(ls "$DUMPS"/hub-*.dump.enc | wc -l)" = 7 ] || fail "newest 7 new-stack dumps kept"
[ -f "$DUMPS/hub-20261218-031500.dump.enc" ] && [ ! -e "$DUMPS/hub-20261210-031500.dump.enc" ] || fail "oldest dump went, newest stays"
[ ! -e "$DUMPS/hub-20261210-031500.dump.enc.hmac" ] || fail "hmac went with the dump"
[ ! -e "$STACK_DIR/backups/hub-20261210-031500.dump.enc" ] || fail "mirror link removed too"
[ -f "$STACK_DIR/backups/hub-20261218-031500.dump.enc" ] || fail "mirror of a kept dump stays"
[ "$(ls "$DUMPS"/aquatech-*.dump.enc | wc -l)" = 3 ] || fail "newest 3 old-app dumps kept"
[ "$(ls "$OLD_APP_DIR"/backups/aquatech-*.db.enc | wc -l)" = 3 ] || fail "newest 3 old-app backups kept"
[ "$(ls "$BASES"/base-*.tar.gz.enc | wc -l)" = 1 ] && [ -f "$BASES/base-20261217-031500.tar.gz.enc" ] || fail "newest base backup kept"
[ ! -e "$BASES/base-20261215-031500.tar.gz.enc.startwal" ] || fail "startwal went with its base"
[ ! -e "$WAL/000000010000000000000016.gz" ] && [ -f "$WAL/000000010000000000000017.gz" ] && [ -f "$WAL/000000010000000000000018.gz" ] || fail "WAL only from the start of the kept base"
[ -f "$OLD_APP_DIR/secrets/master-key" ] && [ -f "$OLD_APP_DIR/pgdata/PG_VERSION" ] && [ -f "$DUMPS/laatste-geslaagd" ] || fail "key, pgdata and marker untouched"
[ -d "$STACK_DIR/fysiek/20261214-000000/20261214-000000-volledig" ] || fail "physical chains untouched"
grep -q '^docker rmi a3' "$FAKE_LOG" || fail "unused hub image removed"
grep -q '^docker rmi a1' "$FAKE_LOG" && fail "current image kept"
grep -qE '^docker (image|builder|system) prune' "$FAKE_LOG" && fail "no host-wide prune"
grep -q 'vrij (was' "$WORK/out" || fail "free space before and after"
grep -q 'LET OP: nog onder 30% vrij' "$WORK/out" || fail "warns when still below the target"
[ -f "$STACK_DIR/backups/schijf.json" ] || fail "schijf.json refreshed"
pass "--uitvoeren keeps the newest copies, removes the rest with their mirror links, never the key, pgdata or chains"

before="$(find "$OLD_APP_DIR" "$STACK_DIR" -type f | wc -l)"
bash "$TASK" hub-prod --uitvoeren >"$WORK/out" 2>&1 || fail "second run"
[ "$(find "$OLD_APP_DIR" "$STACK_DIR" -type f | wc -l)" = "$before" ] || fail "second run removed more"
grep -q 'te verwijderen: 0 bestanden' "$WORK/out" || fail "nothing left to remove"
pass "a second run is a no-op"

# KEEP_HUB_DUMPS=1 (the VPS): a dump only on this server is never the one that goes, unless there are three newer ones.
ACK="$STACK_DIR/update/request/drive-gekopieerd.json"
mkdir -p "$(dirname "$ACK")"
dumps() { (cd "$DUMPS" && ls hub-*.dump.enc) | tr '\n' ' '; }
KEEP_HUB_DUMPS=1 bash "$TASK" hub-prod --uitvoeren >"$WORK/out" 2>&1 || fail "keep 1 without Drive"
[ "$(dumps)" = "hub-20261216-031500.dump.enc hub-20261217-031500.dump.enc hub-20261218-031500.dump.enc " ] || fail "without Drive the newest 3 stay: $(dumps)"
grep -q 'LET OP: 2 dump(s).*niet op Google Drive' "$WORK/out" || fail "says why they stay"
echo '{"names":["hub-20261216-031500.dump.enc","hub-../../x.dump.enc"],"at":"2026-12-18T05:00:00Z"}' >"$ACK"
KEEP_HUB_DUMPS=1 bash "$TASK" hub-prod --uitvoeren >"$WORK/out" 2>&1 || fail "keep 1, one on Drive"
[ "$(dumps)" = "hub-20261217-031500.dump.enc hub-20261218-031500.dump.enc " ] || fail "only the acknowledged dump goes: $(dumps)"
[ ! -e "$STACK_DIR/backups/hub-20261216-031500.dump.enc" ] || fail "its mirror link goes too"
echo '{"names":["hub-20261217-031500.dump.enc","hub-20261218-031500.dump.enc"]}' >"$ACK"
KEEP_HUB_DUMPS=1 bash "$TASK" hub-prod --uitvoeren >"$WORK/out" 2>&1 || fail "keep 1, all on Drive"
[ "$(dumps)" = "hub-20261218-031500.dump.enc " ] || fail "the newest always stays, also when it is on Drive: $(dumps)"
grep -q 'niet op Google Drive' "$WORK/out" && fail "no warning when everything is on Drive"
pass "KEEP_HUB_DUMPS=1 removes only dumps that are on Google Drive, and keeps at most three without it"

export SYSTEMD_DIR="$WORK/units"; mkdir -p "$SYSTEMD_DIR"
bash "$TASK" hub-prod --installeren >"$WORK/out" 2>&1 || fail "install"
[ -f "$SYSTEMD_DIR/hub-schijfruimte.timer" ] || fail "timer unit"
grep -q -- '--uitvoeren' "$SYSTEMD_DIR/hub-schijfruimte.service" || fail "service runs --uitvoeren"
grep -q 'enable --now hub-schijfruimte.timer' "$FAKE_LOG" || fail "timer enabled"
bash "$TASK" hub-prod --x >"$WORK/out" 2>&1 && fail "unknown option accepted"
pass "--installeren puts the daily timer in place"
echo "all 0010 tests passed"
