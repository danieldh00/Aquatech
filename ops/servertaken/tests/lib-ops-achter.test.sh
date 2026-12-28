#!/usr/bin/env bash
# Tests ops_behind (lib.sh, Melding: TAK-0539) with a real git repository and a fake `docker` that names the commit of the
# running image. Run: bash ops/servertaken/tests/lib-ops-achter.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" HOME="$WORK" GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@example.test GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@example.test
mkdir -p "$WORK/bin" "$WORK/github/ops/servertaken"
printf '#!/usr/bin/env bash\ncat "%s/commit" 2>/dev/null\n' "$WORK" >"$WORK/bin/docker"
chmod +x "$WORK/bin/docker"; export PATH="$WORK/bin:$PATH"
# shellcheck source=../lib.sh
source "$HERE/../lib.sh"
fail() { echo "FAIL: $*" >&2; exit 1; }
use_stack hub-prod
mkdir -p "$STACK_DIR"
is() { [ "$(ops_behind "${3:-master}")" = "$1" ] || fail "$2: $(ops_behind "${3:-master}") instead of $1"; }

moment=1800000000
commit() { # <file>: a new commit on "GitHub", one minute later
  moment=$((moment + 60)); mkdir -p "$WORK/github/$(dirname "$1")"; echo "$moment" >"$WORK/github/$1"
  git -C "$WORK/github" add . && GIT_AUTHOR_DATE="@$moment +0000" GIT_COMMITTER_DATE="@$moment +0000" git -C "$WORK/github" commit --quiet -m "$1"
  git -C "$WORK/github" rev-parse HEAD
}
git init --quiet "$WORK/github"; git -C "$WORK/github" config uploadpack.allowAnySHA1InWant true
first="$(commit ops/compose.yaml)"
is null "no images yet"
echo 'APP_IMAGE=ghcr.io/x/app@sha256:1' >"$STACK_DIR/images.env"
is null "an image without a commit"
echo "$first" >"$WORK/commit"
is null "no checkout"
git clone --quiet "$WORK/github" "$REPO_DIR"
is false "the same commit"
commit backend/app.php >"$WORK/commit"
is false "a newer app without a change in the server files (fetches the unknown commit)"
commit ops/servertaken/0002-stack-bijwerken.sh >"$WORK/commit"
is true "a newer app with a newer server task"
is null "a stack that follows develop" develop
[ "$(git -C "$REPO_DIR" rev-parse HEAD)" = "$first" ] || fail "the checkout never moves"
git -C "$REPO_DIR" checkout --quiet "$(cat "$WORK/commit")"
is false "after moving the checkout"
echo "$first" >"$WORK/commit"
is false "an older app with newer server files (after a rollback)"
echo 0123456789012345678901234567890123456789 >"$WORK/commit"
is null "a commit that cannot be fetched"
for path in "${OPS_RUN_PATHS[@]}"; do [ -e "$HERE/../../../$path" ] || fail "$path in OPS_RUN_PATHS does not exist"; done
echo "ok lib-ops-achter"
