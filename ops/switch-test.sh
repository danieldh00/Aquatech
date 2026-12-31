#!/usr/bin/env bash
# Test of an update without interruption (ADR 0190, Melding: TAK-0624), with real containers: installs a stack with servertaak 0002
# in a throwaway folder, then updates it while visitors keep asking for pages. Called by smoke-test.sh (CI), or locally.
# Checks:
#   - no visitor gets an error during an update, a request that takes long is finished by the old version, and the measured downtime is 0
#   - a page of one version never talks to the PHP of the other one
#   - a version that does not start, that has a broken page or a failing migration never gets a visitor
#   - an update that was cut off is finished by the next run, and an unchanged version changes nothing
# Usage: ops/switch-test.sh <app-image> <web-image> [ops folder of an older checkout: test the first switch from there too]
#        PARTS="update broken busy cut" (default: all) runs only some of them
set -euo pipefail

[ $# -ge 2 ] || { echo "gebruik: ops/switch-test.sh <app-image> <web-image> [oude ops-map]" >&2; exit 2; }
PARTS=" ${PARTS:-update broken busy cut} "
BASE_APP="$1" BASE_WEB="$2" OLD_OPS="${3:-}"
OPS="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"
export HUB_ROOT="$WORK/hub" DOCKER_DATA_ROOT="$WORK" REQUIRE_DISK_MIN_GB=1 HUB_LOCK_RETRY_DELAY=1
STACK=hub-test STACK_DIR="$HUB_ROOT/hub-test" REGISTRY="switch-registry-$$" VISITORS="switch-visitors-$$"
[ -z "$(docker ps -aq --filter "label=com.docker.compose.project=$STACK")" ] || { echo "er draait hier al een stack $STACK; test niet gestart" >&2; exit 2; }

cleanup() {
  status=$?
  if [ $status -ne 0 ]; then tail -n 80 "$WORK/out" 2>/dev/null || true; fi
  docker rm -f "$VISITORS" "$REGISTRY" "$STACK-meting" >/dev/null 2>&1 || true
  docker ps -aq --filter "label=com.docker.compose.project=$STACK" | xargs -r docker rm -f >/dev/null 2>&1 || true
  docker network ls -q --filter "label=com.docker.compose.project=$STACK" | xargs -r docker network rm >/dev/null 2>&1 || true
  docker volume ls -q --filter "label=com.docker.compose.project=$STACK" | xargs -r docker volume rm >/dev/null 2>&1 || true
  rm -rf "$WORK" 2>/dev/null || true
  exit $status
}
trap cleanup EXIT
fail() { echo "SWITCH FAIL: $*" >&2; exit 1; }
ok() { echo "ok - $*"; }

# 0002 asks for root (it runs as root on a server); in CI everything here belongs to the runner.
mkdir -p "$WORK/bin"; printf '#!/bin/sh\n[ "$1" = -u ] && echo 0 || exec /usr/bin/id "$@"\n' >"$WORK/bin/id"; chmod +x "$WORK/bin/id"
export PATH="$WORK/bin:$PATH"

# A registry of its own, because 0002 only starts images by digest.
docker run -d --name "$REGISTRY" -p 127.0.0.1::5000 mirror.gcr.io/library/registry:2 >/dev/null
PORT="$(docker port "$REGISTRY" 5000/tcp | head -n1 | sed 's/.*://')"
APP="localhost:$PORT/app" WEB="localhost:$PORT/web"

# publish <version> [extra Dockerfile lines for app] [for web]: both images, which say their version on /api/status. The app also gets
# an answer that takes 12 seconds, for the test of a running request.
publish() {
  docker build -q -t "$APP:master" - >/dev/null <<DOCKER
FROM $BASE_APP
USER root
RUN sed -i '1a header("X-App: $1"); if (isset(\$_SERVER["HTTP_X_TEST_SLOW"])) { sleep(12); echo "klaar"; exit; }' public/index.php
${2:-}
USER www-data
DOCKER
  docker build -q -t "$WEB:master" - >/dev/null <<DOCKER
FROM $BASE_WEB
USER root
RUN echo 'add_header X-Web "$1" always;' >>/etc/nginx/laravel.conf
${3:-}
USER nginx
DOCKER
  docker push -q "$APP:master" >/dev/null; docker push -q "$WEB:master" >/dev/null
}
update() { bash "$STACK_DIR/repo/ops/servertaken/0002-stack-bijwerken.sh" "$STACK" "$@" >"$WORK/out" 2>&1; }
running() { docker ps -q --filter "label=com.docker.compose.project=$STACK" --filter "label=com.docker.compose.service=$1"; }
# Everything that serves visitors or works in the background runs exactly once.
once() { local s; for s in db app ssr web queue scheduler uitgang hub-edge; do [ "$(running "$s" | wc -l)" = 1 ] || fail "$1: $s runs $(running "$s" | wc -l) times"; done; }
version() { docker exec "$(running hub-edge | head -n1)" curl -s -o /dev/null -D - http://hub-web:8080/api/status | tr -d '\r' | awk 'tolower($1) == "x-app:" { print $2 }'; }

# Visitors: five that keep asking for pages through the name the tunnel uses, and one that sends a slow request every second.
# Every line is <visitor> <status> <version of web> <version of app>.
visitors_start() {
  docker rm -f "$VISITORS" >/dev/null 2>&1 || true
  # shellcheck disable=SC2016 # runs in the container
  docker run -d --name "$VISITORS" --network "${STACK}_oud" --entrypoint sh "$BASE_WEB" -c '
    trap "touch /tmp/stop" TERM
    ask() { curl -s -m 40 -o /dev/null -w "$1 %{http_code} %header{x-web} %header{x-app}\n" -H "Host: hub.example.test" -H "Cf-Connecting-Ip: 10.9.$1.$(($(date +%s) % 250 + 1))" -H "X-Forwarded-Proto: https" $3 "http://hub-web:8080$2"; }
    keep() { while [ ! -e /tmp/stop ]; do ask "$1" "$2" "${3:-}"; sleep 0.1; done; }
    keep 1 /api/status & keep 2 / & keep 3 /app/ & keep 4 /assets/winkel.css & keep 5 /winkelwagen/ "-d action=x" &
    while [ ! -e /tmp/stop ]; do ask 6 /api/status "-H X-Test-Slow:1" & sleep 4; done; wait' >/dev/null
  sleep 2
}
visitors_stop() { # -> $WORK/visits
  docker stop -t 45 "$VISITORS" >/dev/null; docker logs "$VISITORS" >"$WORK/visits" 2>&1
}
no_errors() { # <what>
  local bad
  bad="$(awk '$2 !~ /^(2|3|4)[0-9][0-9]$/ || $2 == 429' "$WORK/visits" | sort | uniq -c | head)"
  [ -z "$bad" ] || fail "$1: a visitor got an error: $bad"
  bad="$(awk '$1 == 1 && $3 != $4' "$WORK/visits" | sort | uniq -c)"
  [ -z "$bad" ] || fail "$1: web of one version with the PHP of the other: $bad"
  [ "$(awk '$1 == 6 && $2 == 200' "$WORK/visits" | wc -l)" -ge 2 ] || fail "$1: no slow requests seen"
  echo "   $(wc -l <"$WORK/visits") requests, statuses: $(awk '{ print $1 "=" $2 }' "$WORK/visits" | sort | uniq -c | awk '{ printf "%s (%sx) ", $2, $1 }')"
}
downtime() { sed -n 's/.*"seconds":\([0-9]*\).*/\1/p' "$STACK_DIR/update/status/stilstand.json"; }

mkdir -p "$STACK_DIR/repo" "$STACK_DIR/secrets" "$STACK_DIR/backups" "$STACK_DIR/wal-spool"
cp -r "${OLD_OPS:-$OPS}" "$STACK_DIR/repo/ops"
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" >"$STACK_DIR/secrets/app_key"
for s in db_superuser_password db_migrate_password db_app_password; do head -c 24 /dev/urandom | base64 | tr -d '/+=' >"$STACK_DIR/secrets/$s"; done
chmod 444 "$STACK_DIR"/secrets/*
cat >"$STACK_DIR/.env" <<ENV
STACK_NAME=$STACK
IMAGE_CHANNEL=master
IMAGE_SIGNATURE=off
APP_IMAGE_REPO=$APP
WEB_IMAGE_REPO=$WEB
APP_URL=https://hub.example.test
APP_DOMAIN=hub.example.test
SECRETS_DIR=$STACK_DIR/secrets
DB_MODE=eigen
ENV
touch "$STACK_DIR/images.env"

publish v1
update || fail "first install"
once "first install"; [ "$(version)" = v1 ] || fail "version after the first install"
ok "a first install starts the stack"

if [ -n "$OLD_OPS" ]; then
  rm -rf "$STACK_DIR/repo/ops"; cp -r "$OPS" "$STACK_DIR/repo/ops"
  docker restart "$(running hub-edge)" >/dev/null; sleep 3
  [ "$(version)" = v1 ] || fail "the old edge must keep working after a restart with the new files"
  visitors_start; update --force || fail "first switch from the old method"; visitors_stop
  no_errors "first switch from the old method"; once "first switch"
  ok "the step from the old way of updating to this one is not noticed either"
fi

edge="$(running hub-edge)"
if [[ "$PARTS" == *" update "* ]]; then
publish v2
visitors_start; update || fail "update"; visitors_stop
no_errors "update"; once "update"
[ "$(version)" = v2 ] || fail "the new version has the visitors"
grep -q '^1 200 v1 v1$' "$WORK/visits" && grep -q '^1 200 v2 v2$' "$WORK/visits" || fail "visitors of both versions seen"
[ "$(downtime)" = 0 ] || fail "measured downtime is $(downtime)"
[ "$(running hub-edge)" = "$edge" ] || fail "an update must not replace the edge"
ok "update: no visitor gets an error, slow requests are finished, the versions never mix, measured downtime 0"

before="$(docker ps -q --no-trunc --filter "label=com.docker.compose.project=$STACK" | sort)"
update || fail "same version"
[ "$(docker ps -q --no-trunc --filter "label=com.docker.compose.project=$STACK" | sort)" = "$before" ] || fail "the same version must change nothing"
ok "the same version changes nothing"
fi

# broken <what> <line in the output>: the update fails, no visitor sees it, the running version stays.
broken() {
  local site_before site_after stays
  stays="$(version)"
  site_before="$(for s in web app ssr hub-edge; do running "$s"; done)"
  visitors_start
  if HUB_HEALTHY_WAIT=30 update; then fail "$1 must fail"; fi
  visitors_stop; no_errors "$1"; once "$1"
  grep -qE "$2" "$WORK/out" || fail "$1: cause not in the output"
  site_after="$(for s in web app ssr hub-edge; do running "$s"; done)"
  [ "$site_before" = "$site_after" ] || fail "$1: the running containers were touched"
  if grep '^1 200 ' "$WORK/visits" | grep -qv "^1 200 $stays $stays"; then fail "$1: a visitor saw the broken version"; fi
  [ "$(version)" = "$stays" ] || fail "$1: $stays must stay"
}
if [[ "$PARTS" == *" broken "* ]]; then
publish v3 '' 'RUN sed -i "s#location = /up {#location = /up { return 500;#" /etc/nginx/nginx.conf'
broken "a web server that never gets healthy" 'de nieuwe web werkt niet'
publish v4 'RUN sed -i "2a if ((\$_SERVER[\"REQUEST_URI\"] ?? \"\") === \"/\") { http_response_code(500); exit; }" public/index.php'
broken "a version with one broken page" "/ geeft '500'"
publish v5 'RUN printf "%s" "<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { throw new RuntimeException(\"kapot\"); } };" >database/migrations/9999_kapot.php'
broken "a failing migration" 'migraties mislukt'
ok "a version that does not start, has a broken page or a failing migration never gets a visitor"
fi

if [[ "$PARTS" == *" busy "* ]]; then
# A table that is in use: the migration does not let the visitors wait behind it and tries again.
publish v6 'RUN printf "%s" "<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { Illuminate\Support\Facades\DB::statement(\"alter table users add column proef int\"); } };" >database/migrations/9998_proef.php'
docker exec "$(running db)" psql -qU postgres -d aquatech -c 'begin; select count(*) from hub.users; select pg_sleep(25);' >/dev/null &
visitors_start; update || fail "update with a busy table"; visitors_stop; wait
no_errors "update with a busy table"; grep -q 'een tabel was bezet' "$WORK/out" || fail "the busy table was not retried"
[ "$(version)" = v6 ] || fail "v6 runs after the retry"
ok "a busy table: the migration steps aside and succeeds later"
fi

if [[ "$PARTS" == *" cut "* ]]; then
# Power loss in the middle: the containers of both versions exist, the marker is there and the next run finishes the job.
stays="$(version)"; publish v7
update & pid=$!
for _ in $(seq 1 120); do [ "$(running app | wc -l)" -lt 2 ] || break; sleep 0.5; done
[ "$(running app | wc -l)" = 2 ] || fail "no second app seen"
pkill -KILL -P "$pid" 2>/dev/null || true; kill -KILL "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true
[ -e "$STACK_DIR/.update-bezig" ] || fail "marker of the cut-off update"
[ "$(version)" = "$stays" ] || fail "after a cut-off update the visitors stay on the old version"
# Too little memory for two versions: the update waits, but the background work runs again and the second set is gone.
visitors_start
if UPDATE_MIN_MEMORY_MB=99999999 update; then fail "without memory the update must wait"; fi
once "a cut-off update without memory"; [ "$(version)" = "$stays" ] || fail "$stays must stay without memory"
update || fail "finish a cut-off update"; visitors_stop
no_errors "finish a cut-off update"; once "finish a cut-off update"; [ "$(version)" = v7 ] || fail "v7 after the next run"
ok "a cut-off update is finished by the next run, without an error for visitors"
fi
echo "SWITCH TEST OK"
