#!/usr/bin/env bash
# Tests servertaken 0016 (copy of production) and 0017 (put it on develop): guards and the safety switches, with fakes.
# Run: bash ops/servertaken/tests/0016-0017.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
T16="$HERE/../0016-productiekopie-maken.sh"; T17="$HERE/../0017-productiekopie-terugzetten.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" FAKE_LOG="$WORK/calls" DOCKER_DATA_ROOT="$WORK"
mkdir -p "$WORK/bin" "$HUB_ROOT/hub-test" "$HUB_ROOT/hub-prod"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "$*" >>"$FAKE_LOG"\nexit 0\n' >"$WORK/bin/docker"
chmod +x "$WORK"/bin/*; export PATH="$WORK/bin:$PATH"
printf 'STACK_NAME=hub-test\nDB_MODE=eigen\nDB_DATABASE=aquatech\nDB_SCHEMA=hub\n' >"$HUB_ROOT/hub-test/.env"
printf 'STACK_NAME=hub-prod\nDB_MODE=bestaand\nDB_DATABASE=aquatech\nDB_SCHEMA=hub\n' >"$HUB_ROOT/hub-prod/.env"
echo data >"$WORK/k.dump.enc"; echo key >"$WORK/k.sleutel"
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2 2>/dev/null || true; exit 1; }
refuses() { # <message> <cmd...>
  local msg="$1"; shift
  if "$@" >"$WORK/out" 2>&1; then fail "should refuse: $msg"; fi
  grep -q "$msg" "$WORK/out" || fail "wrong error for: $msg"
}

refuses 'alleen voor hub-prod' bash "$T16" hub-test
refuses 'onbekende optie' bash "$T16" hub-prod --rm
refuses 'geef --verzenden' bash "$T16" hub-prod --verzenden 'x;rm -rf /'
refuses 'alleen voor hub-test' bash "$T17" hub-prod "$WORK/k.dump.enc" "$WORK/k.sleutel"
refuses 'geef <kopie.dump.enc>' bash "$T17" hub-test "$WORK/missing" "$WORK/k.sleutel"
sed -i 's/DB_MODE=eigen/DB_MODE=bestaand/' "$HUB_ROOT/hub-test/.env"
refuses 'eigen database' bash "$T17" hub-test "$WORK/k.dump.enc" "$WORK/k.sleutel"
sed -i 's/DB_MODE=bestaand/DB_MODE=eigen/' "$HUB_ROOT/hub-test/.env"
[ ! -s "$FAKE_LOG" ] || fail "a refused run must not touch docker"
echo "ok - 0016/0017 refuse wrong stacks, bad options and missing files before touching anything"

# 0017 closes the way out before it does anything else, even when the later steps fail (database not running).
if bash "$T17" hub-test "$WORK/k.dump.enc" "$WORK/k.sleutel" >"$WORK/out" 2>&1; then fail "no db must stop the run"; fi
grep -qx 'EGRESS=dicht' "$HUB_ROOT/hub-test/.env" || fail "EGRESS=dicht set first"
grep -qx 'MAIL_MAILER=log' "$HUB_ROOT/hub-test/.env" || fail "mail on the log"
grep -qx 'MAIL_SETTINGS_WIN=false' "$HUB_ROOT/hub-test/.env" || fail "copied mail settings switched off"
echo "ok - 0017 sets EGRESS=dicht, MAIL_MAILER=log and MAIL_SETTINGS_WIN=false before touching data"

# Melding: TAK-0330. The copied Graph settings can never send real mail: compose passes MAIL_SETTINGS_WIN (default on)
# and the closed-egress file switches it off for every container that can send.
OPS0="$(cd "$HERE/../.." && pwd)"
grep -q 'MAIL_SETTINGS_WIN: \${MAIL_SETTINGS_WIN:-true}' "$OPS0/compose.yaml" || fail "compose.yaml passes MAIL_SETTINGS_WIN"
[ "$(grep -c "MAIL_SETTINGS_WIN: 'false'" "$OPS0/compose.uitgang-dicht.yaml")" = 3 ] || fail "closed egress switches mail settings off for app, queue and scheduler"
# Tokens of production never work on the copy, with or without --geheimen-houden (the DELETE stands outside the \if).
wipe="$(sed -n '/^\\endif/,/^SQL/p' "$T17")"
grep -q "key IN ('healthApi', 'backupPullApi', 'inquiriesShopApi', 'inquiriesServiceApi')" <<<"$wipe" || fail "API tokens wiped also when secrets are kept"
for t in sessions personal_access_tokens password_reset_tokens invitation_tokens oauth_grants shop_sessions push_subscriptions; do
  grep -q "'$t'" <<<"$wipe" || fail "table $t is emptied"
done
grep -q 'rm -f "\$DUMP"' "$T17" || fail "0017 removes the copy after a good run"
grep -q 'rm -f "\$ARCH" "\$KEYFILE"' "$HERE/../0020-productiebestanden-terugzetten.sh" || fail "0020 removes archive and key"
grep -q 'rm -f /v/app/private/\*-token.sha256' "$HERE/../0020-productiebestanden-terugzetten.sh" || fail "0020 drops copied token hashes"
echo "ok - copy cannot mail through Graph, production tokens and grants are wiped, source files are removed"

# Melding: TAK-0349. The new schema gets the default privileges of 10-roles.sh again, before the migrations run.
for grant in 'SELECT, INSERT, UPDATE, DELETE ON TABLES' 'USAGE, SELECT, UPDATE ON SEQUENCES' 'EXECUTE ON FUNCTIONS'; do
  grep -q "^ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA :\"schema\" GRANT $grant TO app;" "$T17" \
    || fail "0017 restores the default privileges: $grant"
done
grep -q '^REVOKE UPDATE, DELETE, TRUNCATE ON :"schema".audit_log FROM app;' "$T17" || fail "0017 keeps the audit log append-only"
echo "ok - 0017 gives the app its rights on tables of later migrations"

# lib.sh adds the closed-egress file only for EGRESS=dicht and refuses other values.
OPS="$(cd "$HERE/../.." && pwd)"
grep -q 'compose.uitgang-dicht.yaml' "$OPS/servertaken/lib.sh" || fail "lib.sh adds the closed-egress file"
hosts="$(sed -n '/map \$ssl_preread_server_name/,/}/p' "$OPS/docker/web/egress.dicht.conf" | awk '$2 ~ /:443;$/ {print $1}')"
[ -z "$hosts" ] || fail "egress.dicht.conf must allow no host: $hosts"
echo "ok - the closed egress config allows no host"
echo "all 0016/0017 tests passed"

# 0019 / 0020: wrong stacks and missing input are refused before anything is touched
T19="$HERE/../0019-productiebestanden-maken.sh"; T20="$HERE/../0020-productiebestanden-terugzetten.sh"
refuses 'alleen voor hub-prod' bash "$T19" hub-test
refuses 'alleen voor hub-test' bash "$T20" hub-prod "$WORK/k.dump.enc" "$WORK/k.sleutel"
refuses 'geef <' bash "$T20" hub-test "$WORK/missing" "$WORK/k.sleutel"
sed -i '/^EGRESS=/d' "$HUB_ROOT/hub-test/.env"
refuses 'EGRESS is niet dicht' bash "$T20" hub-test "$WORK/k.dump.enc" "$WORK/k.sleutel"
echo "ok - 0019/0020 guards"
refuses 'onbekende optie' bash "$T17" hub-test "$WORK/k.dump.enc" "$WORK/k.sleutel" --alles
echo "ok - 0017 refuses an unknown option"
