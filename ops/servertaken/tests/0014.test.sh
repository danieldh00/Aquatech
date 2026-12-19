#!/usr/bin/env bash
# Tests servertaak 0014 (drop the old schema aquatech after a verified final dump) with fake `docker` and `id` on PATH.
# Run: bash ops/servertaken/tests/0014.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old"
STACK_DIR="$HUB_ROOT/hub-prod"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/repo/deploy/apps01/localdb" "$WORK/bin" "$FAKE_STATE" "$OLD_APP_DIR/secrets"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
cp "$REPO_SRC/deploy/apps01/localdb/pg-backup.sh" "$STACK_DIR/repo/deploy/apps01/localdb/"
TASK="$STACK_DIR/repo/ops/servertaken/0014-oud-schema-verwijderen.sh"
printf 'k%.0s' $(seq 1 64) >"$OLD_APP_DIR/secrets/master-key"
cat >"$STACK_DIR/.env" <<'ENV'
DB_MODE=bestaand
DB_DATABASE=aquatech
DB_SCHEMA=hub
ENV

# Fake docker. State files: schema (exists), tables (live table count), dumptables (tables in the dump's table of contents),
# dependents (lines), sessions (count). Every SQL text (argument or stdin) goes to sql.log.
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/docker"
case "$1" in
  inspect) echo true; exit 0 ;;
  exec)
    all="$*"
    if [[ "$all" == *pg_dump* ]]; then echo "dump-bytes"; exit 0; fi
    if [[ "$all" == *"pg_restore -l"* ]]; then
      cat >/dev/null
      for i in $(seq 1 "$(cat "$FAKE_STATE/dumptables")"); do echo "$((200 + i)); 1259 $((16400 + i)) TABLE aquatech t$i aquatech"; done
      echo "300; 0 0 SCHEMA - aquatech aquatech"
      exit 0
    fi
    sql="$all"
    [[ "$all" == *" -c "* ]] || sql="$(cat)"
    printf '%s\n--\n' "$sql" >>"$FAKE_STATE/sql.log"
    case "$sql" in
      *"FROM pg_namespace WHERE nspname"*) cat "$FAKE_STATE/schema" ;;
      *pg_identify_object*) cat "$FAKE_STATE/dependents" 2>/dev/null || true ;;
      *pg_stat_activity*) cat "$FAKE_STATE/sessions" ;;
      *"FROM pg_tables"*) cat "$FAKE_STATE/tables" ;;
      *"DROP SCHEMA"*) [ ! -e "$FAKE_STATE/dropfail" ] || exit 1; echo 0 >"$FAKE_STATE/schema" ;;
      *"ALTER ROLE"*) [ ! -e "$FAKE_STATE/rolesfail" ] || { echo "ERROR: permission denied" >&2; exit 1; } ;;
    esac
    exit 0 ;;
  *) exit 0 ;;
esac
SH
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
chmod +x "$WORK/bin/docker" "$WORK/bin/id"
export PATH="$WORK/bin:$PATH" DOCKER_DATA_ROOT="$WORK"

run() { bash "$TASK" "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
reset() {
  rm -rf "$FAKE_STATE"/{docker,sql.log,dependents,dropfail,rolesfail} "$OLD_APP_DIR/backups" "$OLD_APP_DIR/pg-backup.sh" "$OLD_APP_DIR/.oud-schema-verwijderd"
  echo 1 >"$FAKE_STATE/schema"; echo 3 >"$FAKE_STATE/tables"; echo 3 >"$FAKE_STATE/dumptables"; echo 0 >"$FAKE_STATE/sessions"
  date -u >"$OLD_APP_DIR/.oude-app-verwijderd"
}
not_dropped() {
  if grep -q 'DROP SCHEMA' "$FAKE_STATE/sql.log" 2>/dev/null; then fail "$1: schema dropped"; fi
  [ ! -e "$OLD_APP_DIR/.oud-schema-verwijderd" ] || fail "$1: marker written"
}

reset
if run hub-test; then fail "other stack"; fi; grep -q 'alleen voor hub-prod' "$WORK/out" || fail "stack error"
pass "only the stack hub-prod is accepted"

reset; rm -f "$OLD_APP_DIR/.oude-app-verwijderd"
if run hub-prod; then fail "old app still there must stop"; fi
grep -q 'servertaak 034' "$WORK/out" || fail "0013 message"; not_dropped "old app present"
pass "without 0013 (old app removed) nothing happens"

reset; printf 'view hub.oude_artikelen\n' >"$FAKE_STATE/dependents"
if run hub-prod; then fail "dependent object must stop"; fi
grep -q 'hub.oude_artikelen' "$WORK/out" || fail "dependent object listed"; grep -q 'wordt nog gebruikt' "$WORK/out" || fail "message"
[ ! -d "$OLD_APP_DIR/backups/oud-schema" ] || [ -z "$(ls "$OLD_APP_DIR/backups/oud-schema")" ] || fail "no dump needed yet"
not_dropped "dependent object"
pass "an object outside the schema that depends on it stops before anything changes"

reset; echo 2 >"$FAKE_STATE/sessions"
if run hub-prod; then fail "open sessions must stop"; fi
grep -q '2 verbinding' "$WORK/out" || fail "sessions message"; not_dropped "sessions"
pass "open sessions of the old roles stop the task"

reset; echo 2 >"$FAKE_STATE/dumptables"
if run hub-prod; then fail "incomplete dump must stop"; fi
grep -q 'bevat 2 van de 3 tabellen' "$WORK/out" || fail "table count message"; not_dropped "incomplete dump"
ls "$OLD_APP_DIR"/backups/oud-schema/aquatech-laatste-*.dump.enc >/dev/null || fail "dump kept for inspection"
pass "a dump that misses a table is refused and nothing is dropped"

reset
run hub-prod || fail "drop"
[ -x "$OLD_APP_DIR/pg-backup.sh" ] || fail "fixed pg-backup.sh installed"
cmp -s "$OLD_APP_DIR/pg-backup.sh" "$REPO_SRC/deploy/apps01/localdb/pg-backup.sh" || fail "pg-backup.sh is the repo version"
final="$(ls "$OLD_APP_DIR"/backups/oud-schema/aquatech-laatste-*.dump.enc)"
[ -s "$final" ] && [ -s "$final.hmac" ] || fail "final dump + hmac"
[ "$(stat -c %a "$OLD_APP_DIR/backups/oud-schema")" = 700 ] || fail "dump directory root only"
[ "$(stat -c %a "$final")" = 600 ] || fail "dump root only"
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$OLD_APP_DIR/secrets/master-key" -in "$final" | grep -q 'dump-bytes' \
  || fail "dump encrypted with the master key"
grep -q 'pg_dump -U postgres -d aquatech -n aquatech -Fc' "$FAKE_STATE/docker" || fail "dump of the old schema only"
# Order: dump before drop; drop in a transaction; roles closed after.
dump_line="$(grep -n 'pg_dump' "$FAKE_STATE/docker" | head -n1 | cut -d: -f1)"
drop_line="$(grep -n 'psql' "$FAKE_STATE/docker" | tail -n2 | head -n1 | cut -d: -f1)"
[ "$dump_line" -lt "$drop_line" ] || fail "dump before drop"
grep -Pzo 'BEGIN;\nDROP SCHEMA aquatech CASCADE;\nCOMMIT;' "$FAKE_STATE/sql.log" >/dev/null || fail "drop in one transaction"
grep -q "ALTER ROLE %I NOLOGIN" "$FAKE_STATE/sql.log" || fail "old login roles closed"
if grep -qE 'DROP SCHEMA (hub|public)|DROP ROLE (app|app_migrate|aquatech)[^_]' "$FAKE_STATE/sql.log"; then fail "only the old schema and old roles"; fi
if grep -qE '(^| )(stop|rm|restart) ' "$FAKE_STATE/docker"; then fail "no container touched"; fi
[ -s "$OLD_APP_DIR/.oud-schema-verwijderd" ] || fail "marker written"
pass "verified final dump outside the clean-up, then the schema is dropped and the old roles closed"

rm -f "$FAKE_STATE/sql.log" "$FAKE_STATE/docker"
run hub-prod || fail "second run"
grep -q 'bestaat niet (meer)' "$WORK/out" || fail "nothing to do message"
if grep -q 'pg_dump' "$FAKE_STATE/docker"; then fail "no second dump"; fi
not_dropped_again() { if grep -q 'DROP SCHEMA' "$FAKE_STATE/sql.log"; then fail "dropped twice"; fi; }; not_dropped_again
[ "$(ls "$OLD_APP_DIR"/backups/oud-schema/*.dump.enc | wc -l)" = 1 ] || fail "final dump kept"
pass "a second run finds nothing to do and keeps the final dump"

reset; touch "$FAKE_STATE/dropfail"
if run hub-prod; then fail "failed drop must fail"; fi
grep -q 'transactie teruggedraaid' "$WORK/out" || fail "drop failure message"
[ ! -e "$OLD_APP_DIR/.oud-schema-verwijderd" ] || fail "no marker after a failed drop"
pass "a failed drop is reported and leaves no marker"

reset; : >"$FAKE_STATE/rolesfail"
if run hub-prod; then fail "failed role clean-up must fail"; fi
grep -q 'oude rollen afsluiten mislukte' "$WORK/out" || fail "roles failure message"
[ ! -e "$OLD_APP_DIR/.oud-schema-verwijderd" ] || fail "no marker after failed role clean-up"
rm -f "$FAKE_STATE/rolesfail"; : >"$FAKE_STATE/sql.log"
run hub-prod || fail "rerun after failed role clean-up"
grep -q 'ALTER ROLE' "$FAKE_STATE/sql.log" || fail "rerun retries the roles"
[ -e "$OLD_APP_DIR/.oud-schema-verwijderd" ] || fail "marker after the retry"
pass "a failed role clean-up leaves no marker and is retried on the next run"
