#!/usr/bin/env bash
# Tests servertaak 0001 with fake `docker`, `git` and `id` on PATH. Run: bash ops/servertaken/tests/0001.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0001-stack-aanmaken.sh"
OPS="$(cd "$HERE/../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" FAKE_OPS="$OPS"
STACK_DIR="$HUB_ROOT/hub-test"
mkdir -p "$WORK/bin" "$FAKE_STATE"
SHA=0123456789abcdef0123456789abcdef01234567

printf '#!/usr/bin/env bash\nexit 0\n' >"$WORK/bin/docker"
# Fake git: `clone <url> <dir>` creates a checkout holding this repo's ops/; checkouts are logged.
cat >"$WORK/bin/git" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/git"
case " $* " in
  *" clone "*) dir="${@: -1}"; mkdir -p "$dir/.git" "$dir/ops"; cp "$FAKE_OPS/stack.env.example" "$dir/ops/" ;;
  *" rev-parse "*) echo 0123456 ;;
esac
exit 0
SH
printf '#!/usr/bin/env bash\ncat "%s/uid" 2>/dev/null || echo 0\n' "$FAKE_STATE" >"$WORK/bin/id"
chmod +x "$WORK/bin/docker" "$WORK/bin/git" "$WORK/bin/id"
export PATH="$WORK/bin:$PATH" DOCKER_DATA_ROOT="$WORK"

# run <env assignments...> -- <args...>: runs the task with exactly these settings.
run() {
  local vars=()
  while [ "$1" != -- ]; do vars+=("$1"); shift; done; shift
  env -u APP_URL -u APP_DOMAIN -u DB_MODE -u DB_HOST -u DB_NETWORK -u OLD_APP_NETWORK \
    "${vars[@]}" bash "$TASK" "$@" >"$WORK/out" 2>&1
}
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
refused() { [ ! -e "$STACK_DIR" ] || fail "$1: nothing may be created before the settings are checked"; }
GOOD=(APP_URL=https://hub.example.test APP_DOMAIN=hub.example.test DB_MODE=eigen)

if run "${GOOD[@]}" -- hub-test abc; then fail "short sha"; fi; grep -q 'volledige commit-SHA' "$WORK/out" || fail "sha error"
if run "${GOOD[@]}" -- aquatech "$SHA"; then fail "old app's name as stack"; fi; refused "stack name"
pass "short SHA and a stack name outside hub-test/hub-prod are refused"

if run -- hub-test "$SHA"; then fail "no env"; fi; grep -q 'APP_URL ontbreekt' "$WORK/out" || fail "APP_URL error"; refused "no env"
if run APP_URL=https://hub.example.test -- hub-test "$SHA"; then fail "no domain"; fi; grep -q 'APP_DOMAIN ontbreekt' "$WORK/out" || fail "domain error"
if run APP_URL=http://hub.example.test APP_DOMAIN=hub.example.test DB_MODE=eigen -- hub-test "$SHA"; then fail "http url"; fi
if run APP_URL=https://a.example.test APP_DOMAIN=b.example.test DB_MODE=eigen -- hub-test "$SHA"; then fail "url/domain mismatch"; fi
if run APP_URL=https://hub.example.test APP_DOMAIN=hub.example.test -- hub-test "$SHA"; then fail "no DB_MODE"; fi
grep -q 'DB_MODE moet' "$WORK/out" || fail "DB_MODE error"
if run "${GOOD[@]}" DB_MODE=bestaand -- hub-test "$SHA"; then fail "bestaand without DB_HOST"; fi
grep -q 'DB_HOST ontbreekt' "$WORK/out" || fail "DB_HOST error"
if run "${GOOD[@]}" DB_MODE=bestaand DB_HOST=postgres DB_NETWORK=net -- hub-test "$SHA"; then fail "bestaand without OLD_APP_NETWORK"; fi
refused "invalid settings"
pass "missing or invalid required environment is refused before anything is created"

echo 1000 >"$FAKE_STATE/uid"; if run "${GOOD[@]}" -- hub-test "$SHA"; then fail "non-root"; fi
grep -q 'draai als root' "$WORK/out" || fail "root error"; rm "$FAKE_STATE/uid"; refused "non-root"; pass "non-root is refused"

run "${GOOD[@]}" -- hub-test "$SHA" || fail "first run"
[ "$(stat -c %a "$STACK_DIR/secrets")" = 700 ] || fail "secrets dir mode"
[ "$(stat -c %a "$STACK_DIR/.env")" = 600 ] || fail ".env mode"
for name in app_key db_migrate_password db_app_password db_superuser_password; do
  [ -s "$STACK_DIR/secrets/$name" ] || fail "secret $name"; [ "$(stat -c %a "$STACK_DIR/secrets/$name")" = 444 ] || fail "mode of $name"
done
grep -q '^base64:' "$STACK_DIR/secrets/app_key" || fail "app_key format"
[ -f "$STACK_DIR/secrets/graph_client_secret" ] && [ ! -s "$STACK_DIR/secrets/graph_client_secret" ] || fail "graph placeholder"
for line in STACK_NAME=hub-test IMAGE_CHANNEL=master APP_URL=https://hub.example.test APP_DOMAIN=hub.example.test \
  "SECRETS_DIR=$STACK_DIR/secrets" DB_MODE=eigen DB_SCHEMA=hub \
  APP_IMAGE_REPO=ghcr.io/danieldh00/aquatech-app WEB_IMAGE_REPO=ghcr.io/danieldh00/aquatech-web; do
  grep -qx "$line" "$STACK_DIR/.env" || fail ".env line $line"
done
if grep -q '<hostnaam>' "$STACK_DIR/.env"; then fail "placeholder left in .env"; fi
[ -f "$STACK_DIR/images.env" ] || fail "images.env"
grep -q "checkout --quiet $SHA" "$FAKE_STATE/git" || fail "checkout on the given sha"
pass "first run creates directories, secrets, .env and the checkout on the given commit"

before="$(cat "$STACK_DIR/secrets/"* "$STACK_DIR/.env" | sha256sum)"
SHA2=fedcba9876543210fedcba9876543210fedcba98
run -- hub-test "$SHA2" || fail "second run without env"
[ "$(cat "$STACK_DIR/secrets/"* "$STACK_DIR/.env" | sha256sum)" = "$before" ] || fail "second run changed secrets or .env"
run APP_URL=https://other.example.test APP_DOMAIN=other.example.test DB_MODE=eigen -- hub-test "$SHA2" || fail "second run with other env"
[ "$(cat "$STACK_DIR/secrets/"* "$STACK_DIR/.env" | sha256sum)" = "$before" ] || fail "existing .env overwritten"
grep -q "checkout --quiet $SHA2" "$FAKE_STATE/git" || fail "second run moves the checkout"
[ "$(grep -c ' clone \|^clone ' "$FAKE_STATE/git")" = 1 ] || fail "repo cloned twice"
pass "second run is idempotent: only the checkout moves, secrets and .env stay"

run APP_URL=https://hub.example.test APP_DOMAIN=hub.example.test DB_MODE=bestaand DB_HOST=postgres \
  DB_NETWORK=oud_default OLD_APP_NETWORK=oud_default -- hub-prod "$SHA" || fail "bestaand run"
PROD="$HUB_ROOT/hub-prod"
for line in STACK_NAME=hub-prod IMAGE_CHANNEL=master DB_MODE=bestaand DB_HOST=postgres DB_NETWORK=oud_default \
  OLD_APP_NETWORK=oud_default; do
  grep -qx "$line" "$PROD/.env" || fail "prod .env line $line"
done
[ ! -e "$PROD/secrets/db_superuser_password" ] || fail "no superuser password for an existing server"
pass "DB_MODE=bestaand writes the network settings and creates no superuser secret"
# INGRESS (ADR 0164): the VPS stack runs its own tunnel; only with an own database, and it gets a placeholder token secret.
rm -rf "$HUB_ROOT/hub-test"
if run "${GOOD[@]}" INGRESS=cloudflared DB_MODE=bestaand DB_HOST=p DB_NETWORK=n OLD_APP_NETWORK=n -- hub-test "$SHA"; then fail "tunnel with bestaand"; fi
grep -q 'losse stack' "$WORK/out" || fail "INGRESS/DB_MODE error"
if run "${GOOD[@]}" INGRESS=ngrok -- hub-test "$SHA"; then fail "unknown ingress"; fi
grep -q 'INGRESS moet' "$WORK/out" || fail "INGRESS error"
refused "bad INGRESS"
run "${GOOD[@]}" INGRESS=cloudflared -- hub-test "$SHA" || fail "cloudflared run"
grep -qx 'INGRESS=cloudflared' "$STACK_DIR/.env" || fail "INGRESS in .env"
[ -f "$STACK_DIR/secrets/tunnel_token" ] && [ ! -s "$STACK_DIR/secrets/tunnel_token" ] || fail "tunnel_token placeholder"
pass "INGRESS=cloudflared needs DB_MODE=eigen, is written to .env and creates an empty tunnel_token"
echo "all 0001 tests passed"
