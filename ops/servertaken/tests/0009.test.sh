#!/usr/bin/env bash
# Tests servertaak 0009 (backup schedule, full restore, read-only copy for per-record restore) with a fake `docker`
# (also `docker compose`), `id`, `chgrp` and `systemctl` on PATH, real openssl and tar.
# Run: bash ops/servertaken/tests/0009.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old" SYSTEMD_DIR="$WORK/units" READY_POLL_SEC=0
STACK_DIR="$HUB_ROOT/hub-prod"
SOURCE="$OLD_APP_DIR/backups/postgres"
KEY="$OLD_APP_DIR/secrets/master-key"
REQUEST_DIR="$STACK_DIR/update/request"
STATUS_DIR="$STACK_DIR/update/status"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/backups" "$WORK/bin" "$FAKE_STATE" "$SOURCE" "$SYSTEMD_DIR" "$OLD_APP_DIR/secrets"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
cp "$REPO_SRC"/ops/compose*.yaml "$STACK_DIR/repo/ops/"
TASK="$STACK_DIR/repo/ops/servertaken/0009-back-ups-beheren.sh"
printf 'STACK_NAME=hub-prod\nDB_MODE=bestaand\n' >"$STACK_DIR/.env"
: >"$STACK_DIR/images.env"
echo "geheime-hoofdsleutel" >"$KEY"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "chgrp $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/chgrp"
cat >"$WORK/bin/systemctl" <<'SYSTEMCTL'
#!/usr/bin/env bash
echo "systemctl $*" >>"$FAKE_STATE/calls"
case "$*" in *is-active*) exit 1 ;; esac
exit 0
SYSTEMCTL
cat >"$WORK/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
# Fake docker: records calls; answers per sub-command from FAKE_* variables.
tr '\n' ' ' <<<"docker $*" >>"$FAKE_STATE/calls"; echo >>"$FAKE_STATE/calls"
all="$*"
case "$1" in
  compose) case "$all" in *" up "*) [ -z "${FAKE_UP_FAIL:-}" ] || exit 1 ;; *" stop "*) ;; esac ;;
  inspect) case "$all" in *Health*) echo "${FAKE_HEALTH:-healthy}" ;; *Mounts*) echo "${FAKE_VOLUME-hub-prod_db}" ;; *) echo postgres:17 ;; esac ;;
  run) case "$all" in
         *"tar -xf"*) cat >/dev/null; [ -z "${FAKE_UNPACK_FAIL:-}" ] || exit 1 ;;
         *"find /d -mindepth 1 -delete"*"cp -a /p"*) ;;
         *"find /d -mindepth 1 -delete"*) [ -z "${FAKE_EMPTY_FAIL:-}" ] || exit 1 ;;
       esac ;;
  # Enough log after the hit that a reader which stops early gives docker SIGPIPE (Melding: TAK-0527).
  logs) echo "LOG: restored log file \"${FAKE_LAST-000000010000000000000004}\" from archive"; seq -f 'LOG: line %g' 20000 || exit 141 ;;
  cp|network|rm|volume|stop) ;;
  exec)
    case "$all" in
      *pg_basebackup*)
        [ -z "${FAKE_BASEBACKUP_FAIL:-}" ] || { echo "could not connect" >&2; exit 1; }
        tmp="$(mktemp -d)"; echo '{"manifest":1}' >"$tmp/backup_manifest"; echo 17 >"$tmp/PG_VERSION"
        tar -cf - -C "$tmp" backup_manifest PG_VERSION; rm -rf "$tmp" ;;
      *pg_dump*) echo "dump-van-hub" ;;
      *"pg_restore -l"*) cat >/dev/null; printf '%s\n' "1; 2615 2200 SCHEMA - hub app" "2; 1259 16385 TABLE hub users app" ;;
      *pg_restore*) [ -z "${FAKE_RESTORE_ERROR:-}" ] || { echo "pg_restore: error: ${FAKE_RESTORE_ERROR}" >&2; exit 1; } ;;
      *pg_isready*) ;;
      *psql*)
        input="$(cat 2>/dev/null || true)"; echo "SQL $all $input" >>"$FAKE_STATE/sql"
        case "$all" in
          *pg_is_in_recovery*) echo "${FAKE_RECOVERING:-f}" ;;
          *server_version_num*) echo "${FAKE_PG_VERSION:-170002}" ;;
          *"SHOW summarize_wal"*) echo on ;;
          *"voor_herstel_%"*) printf '%s\n' ${FAKE_OLD_SCHEMAS:-} ;;
          *"count(*) FROM pg_namespace"*) echo 1 ;;
          *"DROP SCHEMA IF EXISTS \"hub\" CASCADE; ALTER"*) [ -z "${FAKE_ROLLBACK_FAIL:-}" ] || exit 1 ;;
          *"RENAME TO"*) [ -z "${FAKE_RENAME_FAIL:-}" ] || exit 1 ;;
        esac ;;
    esac ;;
esac
exit 0
DOCKER
REAL_DF="$(command -v df)"
cat >"$WORK/bin/df" <<DF
#!/usr/bin/env bash
# Fake df: a nearly full disk when FAKE_DF_AVAIL_KB is set, otherwise the real df.
if [ -n "\${FAKE_DF_AVAIL_KB:-}" ]; then
  echo "Filesystem 1024-blocks Used Available Capacity Mounted on"
  echo "/dev/fake \${FAKE_DF_TOTAL_KB:-1000000} 0 \$FAKE_DF_AVAIL_KB 99% /"
  exit 0
fi
exec "$REAL_DF" "\$@"
DF
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"

run() { : >"$FAKE_STATE/calls"; : >"$FAKE_STATE/sql"; bash "$TASK" "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; for file in "$STATUS_DIR"/*.json; do [ -f "$file" ] && cat "$file"; done; exit 1; }
request() { # <json>
  mkdir -p "$REQUEST_DIR"; printf '%s\n' "$1" >"$REQUEST_DIR/back-up-aanvraag.json"
}
ID=0b6f2a3c-1d2e-4f50-9a1b-2c3d4e5f6a7b
make_dump() { # <name>
  printf 'dump-inhoud' | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY" >"$SOURCE/$1"
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$SOURCE/$1" | cut -d' ' -f1 >"$SOURCE/$1.hmac"
}
chains() { find "$STACK_DIR/fysiek" -mindepth 2 -maxdepth 2 -type d ! -name '.*' 2>/dev/null | sort; }

if run hub-test --timer; then fail "other stack"; fi; grep -q 'alleen voor hub-prod' "$WORK/out" || fail "stack error"
if run hub-prod; then fail "no option"; fi
pass "only hub-prod with a known option"

FAKE_PG_VERSION=160004 run hub-prod --installeren && fail "PostgreSQL 16 must be refused"
grep -q 'PostgreSQL 17' "$WORK/out" || fail "version message"
pass "refuses a PostgreSQL older than 17 (no incremental backups)"

run hub-prod --installeren || fail "install"
grep -q "ALTER SYSTEM SET summarize_wal = on" "$FAKE_STATE/sql" || fail "summarize_wal on"
grep -q "pg_reload_conf" "$FAKE_STATE/sql" || fail "config reloaded"
for unit in hub-back-up-aanvraag.path hub-back-up-aanvraag.service hub-back-ups.timer hub-back-ups.service; do
  [ -f "$SYSTEMD_DIR/$unit" ] || fail "unit $unit"
done
grep -q "PathExists=$REQUEST_DIR/back-up-aanvraag.json" "$SYSTEMD_DIR/hub-back-up-aanvraag.path" || fail "path unit on the request"
grep -q 'enable --now hub-back-up-aanvraag.path hub-back-ups.timer' "$FAKE_STATE/calls" || fail "units enabled"
grep -q 'disable --now hub-hersteltest.timer' "$FAKE_STATE/calls" || fail "fixed restore-test timer off"
[ "$(chains | wc -l)" = 1 ] || fail "first full backup made"
first="$(chains | head -n1)"
[[ "$first" == *-volledig ]] || fail "first backup is full"
for file in data.tar.enc data.tar.enc.hmac backup_manifest; do [ -s "$first/$file" ] || fail "$file"; done
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY" <"$first/data.tar.enc" | tar -tf - | grep -c backup_manifest >/dev/null || fail "encrypted tar"
[ "$(stat -c %a "$STACK_DIR/fysiek")" = 700 ] || fail "physical backups root only"
[ "$(stat -c %a "$REQUEST_DIR/herstelbestanden")" = 2770 ] || fail "upload folder writable for the app group"
grep -q '"summarize_wal":true' "$STATUS_DIR/back-ups.json" || fail "status summarize_wal"
grep -q '"kind":"volledig"' "$STATUS_DIR/back-ups.json" || fail "status lists the backup"
grep -qE '"master_key":"[0-9a-f]{12}"' "$STATUS_DIR/back-ups.json" || fail "fingerprint of the master key"
pass "--installeren turns on WAL summaries, installs the units and makes the first full backup"

run hub-prod --timer || fail "timer"
[ "$(chains | wc -l)" = 1 ] || fail "nothing due right after a backup"
pass "the timer does nothing when nothing is due"

today="$(TZ=Europe/Amsterdam date +%w)"
mkdir -p "$REQUEST_DIR"
printf '{"fullDay":%d,"fullTime":"00:00","incrementalTime":"00:00","keepChains":1,"testEnabled":false}\n' "$(( (today + 3) % 7 ))" >"$REQUEST_DIR/back-up-schema.json"
old_chain="$(basename "$(dirname "$first")")"
older="$(TZ=Europe/Amsterdam date -d '-2 day' +%Y%m%d-%H%M%S)"
mv "$STACK_DIR/fysiek/$old_chain" "$STACK_DIR/fysiek/$older"; mv "$STACK_DIR/fysiek/$older/"*-volledig "$STACK_DIR/fysiek/$older/$older-volledig"
run hub-prod --timer || fail "incremental run"
[ "$(chains | wc -l)" = 2 ] || fail "incremental added"
chains | tail -n1 | grep -q -- '-incrementeel$' || fail "kind incremental"
grep -q 'docker cp .*backup_manifest .*:/tmp/hub-vorig-manifest' "$FAKE_STATE/calls" || fail "previous manifest handed over"
grep -q 'pg_basebackup -U postgres -D - -Ft -X fetch --checkpoint=fast --incremental=/tmp/hub-vorig-manifest' "$FAKE_STATE/calls" || fail "incremental backup"
pass "a daily incremental backup builds on the newest backup of the chain"

printf '{"fullDay":%d,"fullTime":"00:00","incrementalTime":"00:00","keepChains":1,"testEnabled":false}\n' "$today" >"$REQUEST_DIR/back-up-schema.json"
run hub-prod --timer || fail "full run"
[ "$(chains | wc -l)" = 1 ] || fail "old chain pruned (keep 1)"
chains | grep -q -- '-volledig$' || fail "new full"
grep -q "keten $older opgeruimd" "$WORK/out" || fail "prune logged"
pass "the weekly full backup starts a new chain; chains beyond the setting are removed"

FAKE_BASEBACKUP_FAIL=1 bash "$TASK" hub-prod --aanvraag >/dev/null 2>&1 || true
request "{\"id\":\"$ID\",\"action\":\"back-up-nu\",\"kind\":\"volledig\"}"
FAKE_BASEBACKUP_FAIL=1 run hub-prod --aanvraag && fail "failed backup"
grep -q '"state":"mislukt"' "$STATUS_DIR/back-ups.json" || fail "failed backup in the status"
[ -z "$(find "$STACK_DIR/fysiek" -name '.bezig-*')" ] || fail "half backup removed"
pass "a failed backup is reported and leaves nothing half-written"

before="$(chains | wc -l)"
request "{\"id\":\"$ID\",\"action\":\"back-up-nu\",\"kind\":\"volledig\"}"
FAKE_DF_AVAIL_KB=50000 FAKE_DF_TOTAL_KB=1000000 run hub-prod --aanvraag && fail "backup on a full disk"
grep -q '"state":"overgeslagen"' "$STATUS_DIR/back-ups.json" || fail "skipped backup in the status"
grep -q 'te weinig vrije schijfruimte' "$STATUS_DIR/back-ups.json" || fail "space message"
grep -q '"space":{"free_mb":48' "$STATUS_DIR/back-ups.json" || fail "free space in the status"
grep -q pg_basebackup "$FAKE_STATE/calls" && fail "no backup started on a full disk"
[ "$(chains | wc -l)" = "$before" ] || fail "no chain added"
pass "a backup is skipped (overgeslagen, with free space) when the disk would get too full"

printf '{"fullDay":%d,"fullTime":"00:00","incrementalTime":"23:59","keepChains":4,"testEnabled":true,"testDay":%d,"testTime":"00:00"}\n' "$(( (today + 3) % 7 ))" "$today" >"$REQUEST_DIR/back-up-schema.json"
run hub-prod --timer || fail "test due"
grep -q 'systemctl start --no-block hub-hersteltest.service' "$FAKE_STATE/calls" || fail "restore test started on schedule"
grep -q gepland "$STACK_DIR/.hersteltest-aanleiding" || fail "scheduled trigger"
printf '{"run":{"state":"geslaagd","started_at":"%s"}}\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" >"$STACK_DIR/backups/hersteltest.json"
run hub-prod --timer || fail "test done"
grep -q 'hub-hersteltest.service' "$FAKE_STATE/calls" && fail "no second test after a run"
request "{\"id\":\"$ID\",\"action\":\"hersteltest-nu\"}"
run hub-prod --aanvraag || fail "test now"
grep -q 'systemctl start --no-block hub-hersteltest.service' "$FAKE_STATE/calls" || fail "test now started"
grep -q handmatig "$STACK_DIR/.hersteltest-aanleiding" || fail "manual trigger"
pass "the restore test follows the schedule of the app and Nu testen"

request '{"id":"geen-uuid","action":"back-up-nu"}'
run hub-prod --aanvraag || fail "bad id"
grep -q 'zonder geldig id' "$WORK/out" || fail "bad id ignored"
ln -s /etc/passwd "$REQUEST_DIR/back-up-aanvraag.json"
run hub-prod --aanvraag || fail "symlink"
[ ! -e "$REQUEST_DIR/back-up-aanvraag.json" ] || fail "symlink removed"
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"../../etc/passwd\"}"
run hub-prod --aanvraag || fail "traversal"
grep -q '"state":"geweigerd"' "$STATUS_DIR/herstel.json" || fail "traversal refused"
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"hub-20990101-010101.dump.enc\"}"
run hub-prod --aanvraag && fail "unknown dump"
grep -q '"state":"mislukt"' "$STATUS_DIR/herstel.json" || fail "unknown dump fails"
grep -q 'RENAME' "$FAKE_STATE/sql" && fail "nothing touched for an unknown dump"
pass "requests with a bad id, a symlink, a path or an unknown file are refused without touching anything"

make_dump hub-20261216-031500.dump.enc
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"hub-20261216-031500.dump.enc\",\"label\":\"Nachtelijke back-up 16-12\"}"
run hub-prod --aanvraag || fail "full restore: $(cat "$STATUS_DIR/herstel.json")"
grep -q '"state":"geslaagd"' "$STATUS_DIR/herstel.json" || fail "restore geslaagd"
ls "$SOURCE" | grep -q '^hub-[0-9-]*\.dump\.enc$' || fail "safety dump next to the nightly dumps"
[ "$(ls "$SOURCE"/hub-*.dump.enc | wc -l)" = 2 ] || fail "one safety dump"
grep -q '"safety_backup":"hub-' "$STATUS_DIR/herstel.json" || fail "safety dump named"
grep -q 'compose .* stop app queue scheduler' "$FAKE_STATE/calls" || fail "app stopped"
grep -q 'ALTER SCHEMA "hub" RENAME TO "hub_voor_herstel_' "$FAKE_STATE/sql" || fail "current schema kept aside"
grep -q 'CREATE SCHEMA "hub" AUTHORIZATION app_migrate' "$FAKE_STATE/sql" || fail "schema owned by app_migrate"
grep -q 'pg_restore -U postgres -d aquatech --role=app_migrate --no-owner --no-acl --exit-on-error --single-transaction' "$FAKE_STATE/calls" || fail "restore as app_migrate"
grep -q "role_table_grants" "$FAKE_STATE/sql" || fail "rights copied from the previous schema"
grep -q "'cache', 'cache_locks', 'jobs'" "$FAKE_STATE/sql" || fail "cache and jobs emptied"
grep -q 'compose .* up -d --wait' "$FAKE_STATE/calls" || fail "migrate + start"
for step in controleren veiligheidsback-up onderhoud terugzetten opstarten; do grep -q "\"name\":\"$step\"" "$STATUS_DIR/herstel.json" || fail "step $step"; done
pass "full restore: check, safety dump, stop, keep old schema, restore as app_migrate, rights, cache/jobs, migrate + start"

request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"hub-20261216-031500.dump.enc\"}"
FAKE_RESTORE_ERROR="relation exists" run hub-prod --aanvraag && fail "failed restore"
grep -q '"state":"mislukt"' "$STATUS_DIR/herstel.json" || fail "failed restore = mislukt"
grep -q 'vorige stand draait weer' "$STATUS_DIR/herstel.json" || fail "rollback message"
grep -q 'DROP SCHEMA IF EXISTS "hub" CASCADE; ALTER SCHEMA "hub_voor_herstel_[0-9_]*" RENAME TO "hub"' "$FAKE_STATE/sql" || fail "previous schema put back"
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"hub-20261216-031500.dump.enc\"}"
FAKE_UP_FAIL=1 run hub-prod --aanvraag && fail "app does not start"
grep -q 'startte niet gezond' "$STATUS_DIR/herstel.json" || fail "unhealthy message"
grep -q 'RENAME TO "hub";' "$FAKE_STATE/sql" || fail "rollback after unhealthy start"
pass "a failed restore or unhealthy start puts the previous schema back"

# What the status says after a failed restore is what really happened (Melding: TAK-0386).
grep -q 'de app startte niet' "$STATUS_DIR/herstel.json" || fail "a stopped app is not reported as running"
grep -q 'draait weer' "$STATUS_DIR/herstel.json" && fail "no claim that the app runs"
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"hub-20261216-031500.dump.enc\"}"
FAKE_RESTORE_ERROR="relation exists" FAKE_ROLLBACK_FAIL=1 run hub-prod --aanvraag && fail "failed rollback"
grep -q 'kon NIET worden teruggezet; die staat nog in schema hub_voor_herstel_' "$STATUS_DIR/herstel.json" || fail "failed rollback named"
grep -q '"previous_schema":"hub_voor_herstel_' "$STATUS_DIR/herstel.json" || fail "kept schema stays in the status"
grep -q ' up -d' "$FAKE_STATE/calls" && fail "the app does not start on a half-restored schema"
pass "a failed restore reports honestly whether the previous state is back and the app runs"

for action in terugzetten bron-openen; do
  request "{\"id\":\"$ID\",\"action\":\"$action\",\"source\":\"server\",\"name\":\"hub-20261216-031500.dump.enc\"}"
  FAKE_DF_AVAIL_KB=50000 FAKE_DF_TOTAL_KB=1000000 run hub-prod --aanvraag && fail "$action on a full disk"
  grep -qs 'te weinig vrije schijfruimte' "$STATUS_DIR/herstel.json" "$STATUS_DIR/herstelbron.json" || fail "$action: space message"
  grep -q 'pg_restore\|stop app' "$FAKE_STATE/calls" && fail "$action: nothing touched on a full disk"
  rm -f "$STATUS_DIR/herstel.json" "$STATUS_DIR/herstelbron.json"
done
pass "a restore and a per-record copy are refused before they start when the disk would get too full"

# The nightly dump holds the lock of pg-backup.sh: the safety dump waits for it and gives up in the end.
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"hub-20261216-031500.dump.enc\"}"
flock "$SOURCE/.lock" sleep 3 & holder=$!; sleep 0.3
DUMP_LOCK_WAIT_SEC=0 run hub-prod --aanvraag && fail "safety dump while the nightly dump runs"
grep -q 'veiligheidsback-up mislukte; er is niets teruggezet' "$STATUS_DIR/herstel.json" || fail "busy dump reported"
grep -q RENAME "$FAKE_STATE/sql" && fail "nothing restored without a safety dump"
wait "$holder"
pass "the safety dump never runs next to the nightly dump"

mkdir -p "$OLD_APP_DIR/update/status"
printf '{"updatedAt":"2026-12-21T20:50:00Z","archiving":"ok"}\n' >"$OLD_APP_DIR/update/status/wal-archive.json"
ln -s /etc/hostname "$OLD_APP_DIR/update/status/pitr-test.json"
run hub-prod --timer || fail "timer with server status"
grep -q '"archiving":"ok"' "$STATUS_DIR/wal-archive.json" || fail "WAL status handed to the app"
[ ! -e "$STATUS_DIR/pitr-test.json" ] || fail "a symlink is not handed on"
rm -f "$OLD_APP_DIR/update/status/wal-archive.json"
run hub-prod --timer || fail "timer without server status"
[ ! -e "$STATUS_DIR/wal-archive.json" ] || fail "no stale WAL status"
pass "the WAL status of the shared database server reaches Bewaking"

# A server dump without its .hmac is refused (TAK-0192, S-08): pg-backup.sh always writes one.
make_dump hub-20261218-031500.dump.enc; rm -f "$SOURCE/hub-20261218-031500.dump.enc.hmac"
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"server\",\"name\":\"hub-20261218-031500.dump.enc\"}"
run hub-prod --aanvraag && fail "server dump without hmac"
grep -q 'ontbreekt het .hmac' "$STATUS_DIR/herstel.json" || fail "missing hmac explained"
grep -q 'RENAME' "$FAKE_STATE/sql" && fail "nothing touched without hmac"
pass "a server dump without .hmac is refused before anything changes"

uuid_file=3c1b8e1e-0d6e-4a55-8f3a-9e1b2c3d4e5f.dump.enc
mkdir -p "$REQUEST_DIR/herstelbestanden"
printf 'geen back-up' >"$REQUEST_DIR/herstelbestanden/$uuid_file"
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"bestand\",\"name\":\"$uuid_file\"}"
run hub-prod --aanvraag && fail "garbage upload"
grep -q 'niet te ontsleutelen' "$STATUS_DIR/herstel.json" || fail "garbage upload refused"
grep -q 'RENAME' "$FAKE_STATE/sql" && fail "nothing touched for a garbage upload"
cp "$SOURCE/hub-20261216-031500.dump.enc" "$REQUEST_DIR/herstelbestanden/$uuid_file"
cp "$SOURCE/hub-20261216-031500.dump.enc.hmac" "$REQUEST_DIR/herstelbestanden/$uuid_file.hmac"
request "{\"id\":\"$ID\",\"action\":\"terugzetten\",\"source\":\"bestand\",\"name\":\"$uuid_file\",\"label\":\"Google Drive: hub-20261216-031500.dump.enc\"}"
run hub-prod --aanvraag || fail "restore from upload"
grep -q '"state":"geslaagd"' "$STATUS_DIR/herstel.json" || fail "upload restore"
grep -q '"source":"bestand"' "$STATUS_DIR/herstel.json" || fail "source recorded"
[ -z "$(find "$STACK_DIR" -maxdepth 1 -name '.herstel-*')" ] || fail "decrypted backup removed after a successful restore"
pass "an uploaded or Drive file is checked (decrypt, HMAC, content) before anything changes"

# Disaster recovery on a rebuilt server (TAK-0187): a fetched dump file, own PostgreSQL (DB_MODE=eigen).
make_dump hub-20261217-031500.dump.enc
mkdir -p "$WORK/drive"; mv "$SOURCE/hub-20261217-031500.dump.enc" "$SOURCE/hub-20261217-031500.dump.enc.hmac" "$WORK/drive/"
printf 'STACK_NAME=hub-prod\nDB_MODE=eigen\n' >"$STACK_DIR/.env"
run hub-prod --noodherstel && fail "file required"
grep -q 'derde argument' "$WORK/out" || fail "missing file explained"
run hub-prod --noodherstel "$WORK/drive/hub-20261217-031500.dump.enc" || fail "disaster restore: $(cat "$STATUS_DIR/herstel.json")"
grep -q '"state":"geslaagd"' "$STATUS_DIR/herstel.json" || fail "disaster restore geslaagd"
grep -q 'Noodherstel: hub-20261217-031500.dump.enc' "$STATUS_DIR/herstel.json" || fail "label names the file"
grep -q 'exec -i hub-prod-db-1 psql' "$FAKE_STATE/calls" || fail "own PostgreSQL of the rebuilt stack used"
grep -q 'exec -i aquatech-postgres' "$FAKE_STATE/calls" && fail "never the old app's database on a rebuilt server"
grep -q 'compose -f .*compose.db.yaml' "$FAKE_STATE/calls" || fail "compose with the own database"
[ -z "$(ls "$REQUEST_DIR/herstelbestanden" | grep -v '^3c1b8e1e')" ] || fail "copied file cleaned up"
pass "--noodherstel restores a fetched file into the own PostgreSQL of a rebuilt server"

# Disaster recovery to the last WAL file (ADR 0165, TAK-0329): base backup + WAL from Drive into the stack's own volume.
seal() { # <plain file> <encrypted file>: encrypted with the master key, with .hmac
  openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY" <"$1" >"$2"
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$2" | cut -d' ' -f1 >"$2.hmac"
}
WALDIR="$WORK/drive-wal"; mkdir -p "$WALDIR" "$WORK/basedir" "$STACK_DIR/secrets"
for name in db_migrate_password db_app_password db_superuser_password; do echo geheim >"$STACK_DIR/secrets/$name"; done
echo 17 >"$WORK/basedir/PG_VERSION"; tar -cf "$WORK/base.tar" -C "$WORK/basedir" PG_VERSION
seal "$WORK/base.tar" "$WALDIR/base-20261220-020000-000000010000000000000003.tar.enc"
for segment in 000000010000000000000002 000000010000000000000003 000000010000000000000004; do
  head -c 512 /dev/urandom | gzip -c >"$WORK/$segment.gz"; seal "$WORK/$segment.gz" "$WALDIR/wal-$segment.gz.enc"
done
run hub-prod --noodherstel-wal && fail "directory required"
run hub-prod --noodherstel-wal "$WALDIR" || fail "WAL restore: $(cat "$STATUS_DIR/herstel.json")"
grep -q '"state":"geslaagd"' "$STATUS_DIR/herstel.json" || fail "WAL restore geslaagd"
grep -q 'met 2 WAL-bestanden (tot en met 000000010000000000000004)' "$STATUS_DIR/herstel.json" || fail "only WAL from the base backup's first segment counts"
grep -q 'stop app queue scheduler db' "$FAKE_STATE/calls" || fail "stack stopped, database included"
grep -q 'docker volume create hub-prod_db_voor_herstel_' "$FAKE_STATE/calls" || fail "current data kept in a second volume"
grep -q 'docker run --rm -i --network none .*-v hub-prod_db:/d .*tar -xf' "$FAKE_STATE/calls" || fail "base backup unpacked into the database volume without network"
grep -q 'docker run -d --name hub-walherstel-.* --network none .*-v hub-prod_db:/var/lib/postgresql/data' "$FAKE_STATE/calls" || fail "replay in a container without network"
grep -q "ALTER ROLE app PASSWORD :'app_pw'" "$FAKE_STATE/sql" || fail "role passwords of this stack set"
if grep -q 'geheim' "$FAKE_STATE/calls"; then fail "no password on a command line"; fi
grep -q 'recovery.signal' "$FAKE_STATE/calls" || fail "recovery settings written and removed"
[ -z "$(find "$STACK_DIR" -maxdepth 1 -name '.herstel-*')" ] || fail "decrypted WAL removed"
pass "--noodherstel-wal puts base backup + WAL into the own database volume, keeps the old data and sets this stack's passwords"

FAKE_UP_FAIL=1 run hub-prod --noodherstel-wal "$WALDIR" && fail "a stack that does not start must fail"
grep -q '"state":"mislukt"' "$STATUS_DIR/herstel.json" || fail "failed WAL restore reported"
grep -q "find /d -mindepth 1 -delete && cp -a /p/. /d/" "$FAKE_STATE/calls" || fail "kept data put back after a failure"
# The failed start left `db` running on the restored volume: the rollback stops it before it swaps the files back.
last_up="$(grep -n ' up -d ' "$FAKE_STATE/calls" | head -n1 | cut -d: -f1)"
stop_after="$(grep -n 'stop app queue scheduler db' "$FAKE_STATE/calls" | tail -n1 | cut -d: -f1)"
swap="$(grep -n 'find /d -mindepth 1 -delete' "$FAKE_STATE/calls" | tail -n1 | cut -d: -f1)"
[ "$last_up" -lt "$stop_after" ] && [ "$stop_after" -lt "$swap" ] || fail "database stopped before the kept data goes back"
grep -q 'startte niet (bewaard' "$STATUS_DIR/herstel.json" || fail "status does not claim a running stack when the start failed"
# Emptying the volume fails halfway: the kept copy is put back and never removed.
FAKE_EMPTY_FAIL=1 run hub-prod --noodherstel-wal "$WALDIR" && fail "a volume that cannot be emptied must fail"
grep -q "cp -a /p/. /d/" "$FAKE_STATE/calls" || fail "kept copy put back after a failed delete"
if grep -q 'docker volume rm' "$FAKE_STATE/calls"; then fail "the kept copy is never removed once the volume may have changed"; fi
# The last segment was not replayed: no success.
FAKE_LAST=000000010000000000000003 run hub-prod --noodherstel-wal "$WALDIR" && fail "a replay that stops early must fail"
grep -q 'speelde het laatste WAL-bestand' "$STATUS_DIR/herstel.json" || fail "early stop reported"
# A hole in the row of segments is refused before anything changes; WAL_GAP=toestaan restores up to the hole.
head -c 512 /dev/urandom | gzip -c >"$WORK/gap.gz"; seal "$WORK/gap.gz" "$WALDIR/wal-000000010000000000000006.gz.enc"
run hub-prod --noodherstel-wal "$WALDIR" && fail "a gap in the WAL must be refused"
grep -q 'wal-000000010000000000000005.gz.enc ontbreekt' "$STATUS_DIR/herstel.json" || fail "missing segment named"
if grep -q 'stop app queue scheduler db' "$FAKE_STATE/calls"; then fail "a gap is refused before the stack stops"; fi
WAL_GAP=toestaan run hub-prod --noodherstel-wal "$WALDIR" || fail "WAL_GAP=toestaan restores up to the gap: $(cat "$STATUS_DIR/herstel.json")"
rm "$WALDIR"/wal-000000010000000000000006.gz.enc*
FAKE_RECOVERING=t WAL_RESTORE_WAIT_SEC=0 run hub-prod --noodherstel-wal "$WALDIR" && fail "unfinished recovery must fail"
grep -q 'rondde het terugspelen niet af' "$STATUS_DIR/herstel.json" || fail "unfinished recovery reported"
printf 'x' >>"$WALDIR/wal-000000010000000000000004.gz.enc"
run hub-prod --noodherstel-wal "$WALDIR" && fail "tampered WAL must be refused"
grep -q 'klopt niet met zijn .hmac' "$STATUS_DIR/herstel.json" || fail "tampered WAL reported"
grep -q 'volume create' "$FAKE_STATE/calls" && fail "nothing touched for a tampered WAL"
rm "$WALDIR"/wal-000000010000000000000003.gz.enc*
seal "$WORK/000000010000000000000004.gz" "$WALDIR/wal-000000010000000000000004.gz.enc"
run hub-prod --noodherstel-wal "$WALDIR" && fail "missing first segment must be refused"
grep -q 'eerste WAL-bestand na de basisback-up' "$STATUS_DIR/herstel.json" || fail "missing first segment explained"
printf 'STACK_NAME=hub-prod\nDB_MODE=bestaand\n' >"$STACK_DIR/.env"
run hub-prod --noodherstel-wal "$WALDIR" && fail "only for a stack with its own database"
grep -q 'alleen voor een stack met een eigen database' "$WORK/out" || fail "bestaand refused with the reason"
pass "--noodherstel-wal rolls back on failure and refuses a tampered or incomplete WAL set and a shared database"

request "{\"id\":\"$ID\",\"action\":\"bron-openen\",\"source\":\"server\",\"name\":\"hub-20261216-031500.dump.enc\"}"
run hub-prod --aanvraag || fail "open copy"
grep -q '"state":"open"' "$STATUS_DIR/herstelbron.json" || fail "copy open"
grep -q '"schema":"hub_herstelbron"' "$STATUS_DIR/herstelbron.json" || fail "schema name"
grep -q 'ALTER SCHEMA "hub" RENAME TO "hub_herstelbron"' "$FAKE_STATE/sql" || fail "renamed in a throw-away database"
grep -q 'GRANT SELECT ON ALL TABLES IN SCHEMA "hub_herstelbron" TO app' "$FAKE_STATE/sql" || fail "read-only for app"
grep -q 'INSERT\|UPDATE ON' <<<"$(grep hub_herstelbron "$FAKE_STATE/sql" | grep GRANT)" && fail "no write rights on the copy"
grep -q 'RENAME TO "hub_voor_herstel' "$FAKE_STATE/sql" && fail "production schema untouched"
request "{\"id\":\"$ID\",\"action\":\"bron-sluiten\"}"
run hub-prod --aanvraag || fail "close copy"
grep -q '"state":"dicht"' "$STATUS_DIR/herstelbron.json" || fail "copy closed"
grep -q 'DROP SCHEMA IF EXISTS "hub_herstelbron" CASCADE' "$FAKE_STATE/sql" || fail "copy dropped"
pass "per-record restore: read-only copy opened and closed, production untouched"

FAKE_OLD_SCHEMAS="hub_voor_herstel_20200101_010101 hub_voor_herstel_$(TZ=Europe/Amsterdam date +%Y%m%d_%H%M%S)" run hub-prod --timer || fail "clean up"
grep -q 'DROP SCHEMA "hub_voor_herstel_20200101_010101" CASCADE' "$FAKE_STATE/sql" || fail "old previous schema dropped"
grep -c 'DROP SCHEMA "hub_voor_herstel_' "$FAKE_STATE/sql" | grep -qx 1 || fail "recent previous schema kept"
pass "previous schemas are kept 7 days, then removed"

echo "all 0009 tests passed"
