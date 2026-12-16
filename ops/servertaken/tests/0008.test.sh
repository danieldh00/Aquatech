#!/usr/bin/env bash
# Tests servertaak 0008 (schijfgebruik) with a fake `docker`, `id` and `df`. Run: bash ops/servertaken/tests/0008.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" OLD_APP_DIR="$WORK/old" DOCKER_DATA_ROOT="$WORK/docker" FAKE_LOG="$WORK/calls"
STACK_DIR="$HUB_ROOT/hub-prod"
mkdir -p "$STACK_DIR" "$WORK/bin" "$OLD_APP_DIR/backups" "$DOCKER_DATA_ROOT"
printf 'APP_IMAGE_REPO=ghcr.io/x/app\nWEB_IMAGE_REPO=ghcr.io/x/web\n' >"$STACK_DIR/.env"
echo "APP_IMAGE=ghcr.io/x/app@sha256:cur" >"$STACK_DIR/images.env"
echo "APP_IMAGE=ghcr.io/x/app@sha256:old" >"$STACK_DIR/images.prev.env"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\nprintf "F U A Use%% M\\n/d 1 1 1 40%% /\\n"\n' >"$WORK/bin/df"
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_LOG"
case "$1 $2" in
  "image ls") case "$*" in
    *--digests*ghcr.io/x/app) printf 'a1 <none> sha256:cur\na2 <none> sha256:old\na3 <none> sha256:stale\na4 prev-hub-prod sha256:p\n' ;; esac ;;
  "ps -a") ;;
esac
exit 0
SH
chmod +x "$WORK"/bin/*; export PATH="$WORK/bin:$PATH"
TASK="$REPO_SRC/ops/servertaken/0008-schijfgebruik.sh"
fail() { echo "FAIL: $*" >&2; exit 1; }

bash "$TASK" hub-prod >"$WORK/out" || fail "report failed"
grep -q "alleen rapport" "$WORK/out" || fail "report mode message"
! grep -qE '^(rmi|image prune|builder prune)' "$FAKE_LOG" || fail "report must not delete"

: >"$FAKE_LOG"
bash "$TASK" hub-prod --opruimen >"$WORK/out" || fail "cleanup failed"
! grep -qE '^(image|builder) prune' "$FAKE_LOG" || fail "no host-wide prune"
grep -q '^rmi a3' "$FAKE_LOG" || fail "stale image removed"
! grep -qE '^rmi (a1|a2|a4)' "$FAKE_LOG" || fail "current/previous/prev-tag kept"
bash "$TASK" hub-prod --x >/dev/null 2>&1 && fail "unknown option accepted"
echo "ok"
