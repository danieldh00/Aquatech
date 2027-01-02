#!/usr/bin/env bash
# Tests ops/docker/web/website-kept.envsh: which folder the web container uses for big answers and earlier builds of the website.
# Run: bash ops/servertaken/tests/website-kept.test.sh
set -euo pipefail
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
sed -e "s#/srv/kept#$WORK/kept#g; s#/tmp/kept#$WORK/memory#g; s#/proc/mounts#$WORK/mounts#" "$(dirname "$0")/../../docker/web/website-kept.envsh" >"$WORK/kept.envsh"
# The entrypoint of the image sources the file the same way.
start() { sh -ec ". '$WORK/kept.envsh'; echo \"\$WEBSITE_KEPT\"" 2>"$WORK/err"; }

echo "proc /proc proc rw 0 0" >"$WORK/mounts"
[ "$(start)" = "$WORK/memory" ] && [ -d "$WORK/memory/upload" ] && grep -q 'no volume' "$WORK/err" || { echo "not ok - without the volume"; exit 1; }
echo "ok - a server without the volume starts with a folder in memory"

echo "/dev/sda1 $WORK/kept ext4 rw 0 0" >>"$WORK/mounts"; mkdir "$WORK/kept"
[ "$(start)" = "$WORK/kept" ] && [ -d "$WORK/kept/build" ] && [ -d "$WORK/kept/answer" ] || { echo "not ok - with the volume"; exit 1; }
echo "ok - uses the volume"

# Folders of an earlier start that cannot be written any more. A link to nowhere refuses the write for root as well.
ln -s "$WORK/missing/file" "$WORK/kept/upload/.writable"
if start; then echo "not ok - existing folders that cannot be written start quietly"; exit 1; fi
grep -q 'cannot write' "$WORK/err" || { echo "not ok - no message for existing folders"; exit 1; }
echo "ok - existing folders that cannot be written stop the start too"

# A file in the way of the folder: root cannot write there either.
rm -rf "$WORK/kept"; : >"$WORK/kept"
if start; then echo "not ok - a broken volume starts quietly"; exit 1; fi
grep -q 'cannot write' "$WORK/err" || { echo "not ok - no message"; exit 1; }
echo "ok - a volume that cannot be written stops the start with a message"
