#!/usr/bin/env bash
# Tests server task 0007 (GitHub read access) with fake `curl`, `docker`, `git` and `id` on PATH.
# Run: bash ops/servertaken/tests/0007.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0007-github-toegang.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin" "$WORK/state"
export AQ_ETC="$WORK/etc" CURLRC="$WORK/curlrc" FAKE_STATE="$WORK/state"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
cat >"$WORK/bin/curl" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/curl"
out=""; while [ $# -gt 0 ]; do [ "$1" = -o ] && out="$2"; shift; done
[ -n "$out" ] && echo '{"private": true}' >"$out"
printf '%s' "${FAKE_HTTP:-200}"
SH
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/docker"; cat >"$FAKE_STATE/docker-stdin"; [ ! -e "$FAKE_STATE/loginfail" ]
SH
printf '#!/usr/bin/env bash\necho "$*" >>"%s/git"\n' "$WORK/state" >"$WORK/bin/git"
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"
fail() { echo "FAIL: $*" >&2; exit 1; }

printf 'github_pat_abcdefghijklmnopqrstuvwxyz0123\n' >"$WORK/gh"
printf 'ghp_abcdefghijklmnopqrstuvwxyz0123456789\n' >"$WORK/ghcr"
export GITHUB_TOKEN_FILE="$WORK/gh" GHCR_TOKEN_FILE="$WORK/ghcr"

# first install
bash "$TASK" >/dev/null
[ "$(stat -c %a "$AQ_ETC/github-token")" = 600 ] || fail "token not 0600"
[ "$(stat -c %a "$AQ_ETC/github.netrc")" = 600 ] || fail "netrc not 0600"
grep -q 'machine raw.githubusercontent.com login x-access-token password github_pat_' "$AQ_ETC/github.netrc" || fail "netrc content"
grep -qx 'netrc-file = ".*/github.netrc"' "$CURLRC" || fail "curlrc line"
grep -q 'credential.https://github.com.helper' "$FAKE_STATE/git" || fail "git helper"
grep -q 'login ghcr.io' "$FAKE_STATE/docker" || fail "docker login"
grep -q '^ghp_' "$FAKE_STATE/docker-stdin" || fail "docker token via stdin"

# idempotent: second run keeps one managed block and keeps the other lines of curlrc
printf -- '--silent\n' >"$WORK/curlrc.keep"; cat "$CURLRC" >>"$WORK/curlrc.keep"; cp "$WORK/curlrc.keep" "$CURLRC"
bash "$TASK" >/dev/null
[ "$(grep -c 'BEGIN aquatech github' "$CURLRC")" = 1 ] || fail "block duplicated"
grep -qx -- '--silent' "$CURLRC" || fail "foreign curlrc line lost"

# status ok, then a rejected token fails
bash "$TASK" --status >/dev/null
FAKE_HTTP=404 bash "$TASK" --status >/dev/null 2>&1 && fail "404 must fail"

# docker login failure stops the task
touch "$FAKE_STATE/loginfail"
bash "$TASK" >/dev/null 2>&1 && fail "login failure must fail"
rm "$FAKE_STATE/loginfail"

# a bad token is refused and nothing is written
rm -rf "$AQ_ETC"; echo 'kort' >"$WORK/gh"
bash "$TASK" >/dev/null 2>&1 && fail "short token must fail"
[ ! -e "$AQ_ETC/github-token" ] || fail "bad token was written"
echo "0007: ok"
