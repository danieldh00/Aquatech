# The switch of an update (ADR 0190, Melding: TAK-0624): the new version starts next to the one that serves the visitors and only
# takes over when it works. Sourced by 0002 after lib.sh and use_stack, not executed.
# shellcheck shell=bash
#
# app, ssr and web exist in two sets, a and b (HUB_SLOT in compose.yaml). Which one the visitors get:
#   <stack>/edge/b     present = set b, absent = set a; hub-edge looks at it for every request
#   <stack>/edge/slot  the same as text, written when a switch is complete. Absent = the containers from before this method,
#                      which carry no set name (nl.aquatech.slot)
#   <stack>/slot.env   the set that `docker compose` starts; the visitors' set, except while an update runs

EDGE_DIR="$STACK_DIR/edge"
SWITCH_SERVICES=(web app ssr uitgang hub-edge tunnel)
CONTAINERS_BEFORE=""
PROBE="$STACK-meting"
# true = the update failed on something that passes by itself, so the next round may try the same version again.
TRY_AGAIN=false

# Containers of a service of this stack, oldest first. Without one-off containers of `compose run`.
containers() { # <service> [-a for stopped ones too]
  docker ps -q ${2:+"$2"} --no-trunc --filter "label=com.docker.compose.project=$STACK" --filter "label=com.docker.compose.service=$1" \
    --filter label=com.docker.compose.oneoff=False 2>/dev/null | tac
}
slot_of() { docker inspect --format '{{index .Config.Labels "nl.aquatech.slot"}}' "$1" 2>/dev/null || true; }
# Without the file: the set of the oldest running web, so a stack that was started without a switch keeps its containers.
live_slot() {
  local slot=""
  read -r slot 2>/dev/null <"$EDGE_DIR/slot" || true
  [ -n "$slot" ] || slot="$(slot_of "$(containers web | head -n1)")"
  if [[ "$slot" =~ ^[ab]$ ]]; then printf '%s' "$slot"; fi
}
is_healthy() { [ "$(docker inspect --format '{{.State.Health.Status}}' "$1" 2>/dev/null)" = healthy ]; }
wait_healthy() { # <seconds> <container>
  local end=$((SECONDS + ${HUB_HEALTHY_WAIT:-$1}))
  # No use waiting for a container that Docker gave up on, or that keeps stopping.
  until is_healthy "$2"; do
    [ "$SECONDS" -lt "$end" ] && [[ ! "$(docker inspect --format '{{.State.Health.Status}} {{.RestartCount}}' "$2" 2>/dev/null)" =~ ^unhealthy|\ ([3-9]|[1-9][0-9]+)$ ]] || return 1
    sleep 1
  done
}
# Every container gets the time of its stop_grace_period to finish what it is doing.
stop_and_remove() { local id; for id in "$@"; do docker stop "$id" >/dev/null 2>&1 || true; docker rm -f "$id" >/dev/null 2>&1 || true; done; }

use_slot() { printf 'HUB_SLOT=%s\n' "$1" >"$STACK_DIR/slot.env.new"; mv -f "$STACK_DIR/slot.env.new" "$STACK_DIR/slot.env"; }
point_edge() { if [ "$1" = b ]; then : >"$EDGE_DIR/b"; else rm -f "$EDGE_DIR/b"; fi; }
record_slot() { printf '%s\n' "$1" >"$EDGE_DIR/slot.new"; mv -f "$EDGE_DIR/slot.new" "$EDGE_DIR/slot"; }

# Is there a version that serves visitors now? Without one there is nothing to protect.
site_runs() { [ -n "$(containers web)" ] && [ -n "$(containers app)" ] && [ -n "$(containers hub-edge)" ]; }

# What a run that was cut off left behind: the set without visitors, and a second container of the services that have no set.
remove_leftovers() {
  local service id keep live
  install -d -m 0755 "$EDGE_DIR"
  docker rm -f "$PROBE" >/dev/null 2>&1 || true
  live="$(live_slot)"
  point_edge "${live:-a}"; use_slot "${live:-a}"
  # First these: a second hub-edge may point at the set that disappears below. The newest one that works stays, but before the
  # first complete switch the oldest one, because only that one knows the containers without a set name.
  for service in hub-edge uitgang tunnel; do
    keep="$(containers "$service" -a | head -n1)"
    for id in $(containers "$service"); do if is_healthy "$id"; then keep="$id"; [ -n "$live" ] || break; fi; done
    for id in $(containers "$service" -a); do [ "$id" = "$keep" ] || stop_and_remove "$id"; done
  done
  for service in web app ssr; do
    for id in $(containers "$service" -a); do [ "$(slot_of "$id")" = "$live" ] || stop_and_remove "$id"; done
  done
}

# Starts one more container of every given service with the settings of now, and waits until they all work. The running ones
# stay as they are.
add_beside() { # <seconds> <service>...
  local seconds="$1" service before="" id scale=()
  shift
  for service in "$@"; do
    id="$(containers "$service" -a)"; before+="$id"$'\n'
    scale+=(--scale "$service=$(($(grep -c . <<<"$id" || true) + 1))")
  done
  compose up -d --no-deps --no-recreate "${scale[@]}" "$@" || return 1
  for service in "$@"; do
    id="$(containers "$service" | grep -vxF -e "$before" | head -n1)"
    [ -n "$id" ] && wait_healthy "$seconds" "$id" || { log "de nieuwe $service werkt niet"; return 1; }
  done
}
# Whether the container of a service differs from what compose would make now.
is_outdated() { # <service>
  local id want have
  id="$(containers "$1" | tail -n1)"; [ -n "$id" ] || return 0
  want="$(compose config --hash "$1" 2>/dev/null | awk '{ print $2 }')"
  have="$(docker inspect --format '{{index .Config.Labels "com.docker.compose.config-hash"}}' "$id" 2>/dev/null)"
  [ "$want" = "$have" ] || return 0
  [ "$1" = hub-edge ] || return 1
  # Its config comes from the checkout: a new file there is not in the hash and not in the running container.
  want="$(cat "$OPS_DIR/docker/edge/switch.conf" "$OPS_DIR/docker/edge/onderhoud.html" | sha256sum)"
  have="$(docker exec "$id" cat /etc/edge/nginx.conf /etc/edge/onderhoud.html 2>/dev/null | sha256sum)"
  [ "$want" != "$have" ]
}

# The migrations, while the running version keeps serving visitors. Only a change that could not get its table in time is
# tried again; each migration is one transaction, so nothing is half done.
run_migrations() {
  local attempt id rc output
  for attempt in 1 2 3 4 5 6; do
    compose up -d --no-deps --force-recreate migrate || return 1
    id="$(containers migrate -a | tail -n1)"; [ -n "$id" ] || return 1
    rc="$(timeout 1500 docker wait "$id" 2>/dev/null)" || rc=1
    [ "$rc" != 0 ] || return 0
    output="$(docker logs --tail 60 "$id" 2>&1 || true)"
    grep -qiE '55P03|lock timeout' <<<"$output" || { log "migraties mislukt"; return 1; }
    [ "$attempt" -lt 6 ] || { TRY_AGAIN=true; log "migraties mislukt: een tabel bleef bezet; de volgende ronde probeert het opnieuw"; return 1; }
    log "een tabel was bezet; migraties opnieuw (poging $((attempt + 1)) van 6)"
    sleep "${HUB_LOCK_RETRY_DELAY:-10}"
  done
}

# One page as a visitor gets it, asked inside a web container: the status, and `ssr` when the Vue server drew it.
page() { # <web container> <path>
  # shellcheck disable=SC2016 # runs in the container
  docker exec "$1" sh -c 'curl -s -m 30 -A aquatech-update -H "Host: $1" -H "X-Forwarded-Proto: https" -o /tmp/update-page -w "%{http_code}" "http://127.0.0.1:8080$2"
    if grep -q "data-server-rendered=\"true\"" /tmp/update-page 2>/dev/null; then printf " ssr"; fi; rm -f /tmp/update-page' sh "$APP_DOMAIN" "$2" 2>/dev/null || true
}
# The new version must answer, and every page that works in the running version must work in the new one. The first product
# and category of the sitemap are asked too; it also fills the code cache before the first visitor comes. Only the shop may close:
# with the module Webshop off / goes to the app and its pages are gone (ADR 0192), which an older version did not do yet.
pages_work() { # <new web container> <running web container>
  local path now new closed=false paths=(/ /winkelwagen/ /inloggen/ /app/beregening/)
  for path in /up /api/status /app/; do
    new="$(page "$1" "$path")"
    [ "${new%% *}" = 200 ] || { log "nieuwe versie: $path geeft ${new:-geen antwoord}"; return 1; }
  done
  while read -r path; do paths+=("$path"); done < <(docker exec "$2" curl -s -m 30 -A aquatech-update -H "Host: $APP_DOMAIN" -H 'X-Forwarded-Proto: https' http://127.0.0.1:8080/sitemap.xml 2>/dev/null \
    | grep -oE '<loc>https?://[^/<]+/(product|categorie|groep)/[A-Za-z0-9/_.%-]+' | sed -E 's#<loc>https?://[^/]+##' | awk -F/ '!seen[$2]++')
  [ "$(page "$1" /)" = 302 ] && [ "$(page "$1" /winkelwagen/)" = 404 ] && closed=true
  for path in "${paths[@]}"; do
    now="$(page "$2" "$path")"
    case "${now%% *}" in 200 | 302) ;; *) continue ;; esac
    new="$(page "$1" "$path")"
    if [ "$closed" = true ]; then
      case "$path $new" in "/ 302" | "/winkelwagen/ 404" | /product/*" 404" | /categorie/*" 404" | /groep/*" 404") continue ;; esac
    fi
    [ "$new" = "$now" ] || { log "nieuwe versie: $path geeft '${new:-geen antwoord}', nu is dat '$now'"; return 1; }
  done
}

# Asks for a page through the edge twice a second while the update runs, as a visitor would, and says how long that failed.
# Beheer > Systeem > Updates shows it. Never a reason to stop an update.
start_probe() {
  local network="${STACK}_oud" image
  [ "$DB_MODE" != bestaand ] || network="$OLD_APP_NETWORK"
  image="$(env_get WEB_IMAGE "$STACK_DIR/images.env")"
  # shellcheck disable=SC2016 # runs in the container
  docker run -d --name "$PROBE" --network "$network" --read-only --cap-drop ALL --security-opt no-new-privileges:true --memory 32m \
    --log-opt max-size=2m --log-opt max-file=2 --entrypoint sh "$image" -c 'trap "exit 0" TERM; end=$(($(date +%s) + 3000))
      while [ "$(date +%s)" -lt "$end" ]; do
        if curl -sf -m 5 -o /dev/null http://hub-web:8080/up; then echo "$(date +%s) ok"; else echo "$(date +%s) fout"; fi
        sleep 0.5
      done' >/dev/null 2>&1 || log "LET OP: het meten van de bereikbaarheid start niet"
}
write_downtime() {
  local lines seconds tmp dir="$STACK_DIR/update/status"
  docker stop -t 5 "$PROBE" >/dev/null 2>&1 || true
  lines="$(docker logs "$PROBE" 2>/dev/null || true)"
  docker rm -f "$PROBE" >/dev/null 2>&1 || true
  seconds="$(awk '$2 == "fout" && !from { from = $1 }
    $2 == "ok" { if (from) total += ($1 > from ? $1 - from : 1); from = 0; seen = 1 }
    { last = $1 }
    END { if (from) total += last - from + 1; if (seen) print total + 0 }' <<<"$lines")"
  [[ "$seconds" =~ ^[0-9]+$ ]] || return 0
  log "de site was tijdens de update $seconds seconden niet bereikbaar"
  [ -d "$dir" ] && [ ! -L "$dir" ] || return 0
  tmp="$(mktemp "$dir/.stilstand.XXXXXX")"
  printf '{"seconds":%s,"at":"%s"}\n' "$seconds" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" >"$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$dir/stilstand.json"
}

# Two versions run at the same time for a minute or two: 140 MB more when quiet (measured), 1152 MB at most (mem_limit).
require_memory() {
  local free min="${UPDATE_MIN_MEMORY_MB:-500}"
  free="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}" 2>/dev/null)"
  [[ "$free" =~ ^[0-9]+$ ]] || return 0
  [ "$free" -ge "$min" ] || die "uitgesteld: $free MB geheugen vrij, nodig is $min MB om de nieuwe versie naast de huidige te starten; de volgende ronde kijkt opnieuw"
}

# Back to the version that has the visitors: the containers that were added go, the settings follow what runs, and the
# background work starts again with it. app, ssr and web are never touched.
keep_running_version() {
  local service id live web app
  live="$(live_slot)"
  point_edge "${live:-a}"
  if [ -n "$CONTAINERS_BEFORE" ]; then
    # hub-edge goes first: after a failed first switch the new one points at the set that disappears.
    for service in hub-edge "${SWITCH_SERVICES[@]}"; do
      for id in $(containers "$service" -a); do grep -qxF -- "$id" <<<"$CONTAINERS_BEFORE" || stop_and_remove "$id"; done
    done
  else
    remove_leftovers
  fi
  use_slot "${live:-a}"
  app="$(docker inspect --format '{{.Config.Image}}' "$(containers app | head -n1)" 2>/dev/null || true)"
  web="$(docker inspect --format '{{.Config.Image}}' "$(containers web | head -n1)" 2>/dev/null || true)"
  [ -n "$app" ] && [ -n "$web" ] || return 1
  printf 'APP_IMAGE=%s\nWEB_IMAGE=%s\n' "$app" "$web" >"$STACK_DIR/images.env"
  compose up -d --no-deps --wait --wait-timeout 240 queue scheduler
}

# The update itself. Returns 1 when the new version does not work; until point_edge no visitor has seen it.
switch_version() {
  local service id live next old_web new_web old_edge new_edge others
  remove_leftovers
  live="$(live_slot)"; next=a; [ "$live" != a ] || next=b
  CONTAINERS_BEFORE="$(for service in "${SWITCH_SERVICES[@]}"; do containers "$service"; done)"
  old_web="$(containers web | head -n1)"; old_edge="$(containers hub-edge | head -n1)"
  use_slot "$next"
  start_probe
  # The background work stops first: a job of the old version never meets the new database, and it frees memory.
  # A running job may take two minutes to finish (Melding: TAK-0539).
  compose stop queue scheduler >/dev/null 2>&1 || log "LET OP: wachtrij en planner stopten niet vooraf"
  if [ "$DB_MODE" = eigen ]; then compose up -d --no-deps --wait --wait-timeout 120 db || return 1; fi
  run_migrations || return 1
  others=(ssr app web)
  if is_outdated uitgang; then others+=(uitgang); fi
  add_beside 180 "${others[@]}" || return 1
  new_web="$(containers web | tail -n1)"
  pages_work "$new_web" "$old_web" || return 1
  compose up -d --no-deps --wait --wait-timeout 240 queue scheduler || return 1

  # The switch. The edge itself is only replaced when its own config changed; then two of them answer for a moment.
  point_edge "$next"
  if is_outdated hub-edge; then add_beside 60 hub-edge || return 1; fi
  new_edge="$(containers hub-edge | tail -n1)"
  for _ in 1 2 3; do
    if docker exec "$new_edge" wget -qO /dev/null -T 10 http://127.0.0.1:8080/up 2>/dev/null; then service=ok; break; fi
    service=fout; sleep 1
  done
  [ "$service" = ok ] || { log "de nieuwe versie is niet te bereiken via hub-edge"; return 1; }
  # Recorded before the old edge goes: a run that is cut off here must keep the new set, the old edge no longer exists.
  record_slot "$next"
  [ "$new_edge" = "$old_edge" ] || stop_and_remove "$old_edge"
  log "bezoekers krijgen de nieuwe versie (set $next)"

  # From here on nothing can fail the update. The old version finishes its requests, web first so that nothing new comes in.
  for service in web app ssr uitgang; do
    [ "$(containers "$service" | wc -l)" -gt 1 ] || continue
    for id in $(containers "$service"); do if grep -qxF -- "$id" <<<"$CONTAINERS_BEFORE"; then stop_and_remove "$id"; fi; done
  done
  if [[ " $(compose config --services 2>/dev/null | tr '\n' ' ') " == *" tunnel "* ]] && is_outdated tunnel; then
    id="$(containers tunnel | head -n1)"
    if add_beside 90 tunnel; then [ -z "$id" ] || stop_and_remove "$id"
    else log "LET OP: de nieuwe tunnel werkt niet; de vorige blijft"; for service in $(containers tunnel -a); do [ "$service" = "$id" ] || stop_and_remove "$service"; done; fi
  fi
  # What is new in the compose files, and what is no longer in them. Never touches a running container.
  mapfile -t others < <(compose config --services 2>/dev/null | grep -vxF migrate)
  compose up -d --no-deps --no-recreate --remove-orphans ${others[@]+"${others[@]}"} >/dev/null 2>&1 || log "LET OP: niet alle onderdelen zijn gestart"
}
