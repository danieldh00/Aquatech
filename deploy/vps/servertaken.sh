#!/usr/bin/env bash
# Fixed server tasks for AquaTech on a stand-alone server (the VPS, ADR 0164), run as root ON THAT SERVER. The
# counterpart of deploy/apps01/pve/servertaken.sh, which drives apps01 from the Proxmox host (Melding: TAK-0335).
#
#   aquatech-servertaken                      runs every open task in order and records which ones are done
#   aquatech-servertaken status               shows the list; changes nothing
#   aquatech-servertaken controle             is this server ready to go live? One green or red line per point; changes nothing
#   aquatech-servertaken bijwerken            brings the server files (compose files, server tasks) up to date with the app and
#                                             restarts the stack once with them; the app says when this is needed
#   aquatech-servertaken productie            makes the production Hub (hub-prod) next to the test stand (hub-test), or finishes it:
#                                             asks for the address, the tunnel token, the master key and the first account
#   aquatech-servertaken taak <nnnn> [...]    one server task by hand, e.g. `taak 0021 --diagnose` or `taak 0009 --diagnose`
#                                             (in its newest version: the checkout of the stack moves to TASKS_REF first)
#   aquatech-servertaken help                 this help
#
# The command to install it is in the app (Beheer > Systeem > Updates) and in docs/vps-develop.md. Once installed as
# /usr/local/sbin/aquatech-servertaken it first fetches the newest version of itself from master at a fixed commit
# (TASKS_REF) and replaces the installed copy with it, so it never has to be installed again (Melding: TAK-0585).
#
# Tasks: `id|title` per line in backend/resources/servertaken/vps.txt (the app shows the same list) and a function
# vpstask_<id with underscores> here. A new task = one line there and one function here; never change the id of a task
# that was released. What is done is in <stack>/update/status/host-tasks.json, readable by the app.
#
# Options:   --yes (or YES=1)  no confirmation question
# With two stacks on the server openstaand, status, controle and bijwerken do both, one after the other; STACK picks one.
# Settings (environment, all optional): STACK (hub-test or hub-prod; default the stack on this server, else hub-test),
#   APP_URL (https://<host>, for a new stack; asked otherwise), TASKS_REF (full commit), HUB_ROOT,
#   TUNNEL_TOKEN_FILE / MASTER_KEY_FILE (read the secret from a file instead of the terminal).
# Secrets are read from the terminal or such a file, never from an argument, and never shown.
set -euo pipefail

REPO="danieldh00/Aquatech"
HUB_ROOT="${HUB_ROOT:-/opt/aquatech-hub}"
APPS01_DIR="${APPS01_DIR:-/opt/apps/aquatech}"
INSTALLED="${INSTALLED:-/usr/local/sbin/aquatech-servertaken}"
LEDGER="host-tasks.json"
# A second Hub needs about 700 MB when it is quiet; the rest is for its first start and for the updates of both.
PRODUCTION_MIN_MB="${PRODUCTION_MIN_MB:-1500}"
# Server tasks `taak` may start: those that make sense on a stand-alone server.
TAAK_WITH_STACK=" 0002 0006 0008 0009 0010 0017 0020 0021 0025 0027 0030 0031 0032 0033 "
TAAK_WITHOUT_STACK=" 0011 0015 0024 0028 "

log() { printf '[%s] %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }
usage() { sed -n '2,/^set -euo/p' "$0" | sed '$d; s/^# \{0,1\}//'; }

ARGS=()
for argument in "$@"; do
  case "$argument" in --yes) YES=1 ;; *) ARGS+=("$argument") ;; esac
done
ACTION="${ARGS[0]:-openstaand}"
case "$ACTION" in help | --help | -h) usage; exit 0 ;; esac
[ "$(id -u)" = 0 ] || die "draai als root"
if [ -d "$APPS01_DIR/pgdata" ] || [ -f "$APPS01_DIR/compose.yml" ]; then
  die "dit is apps01: daar draai je het vaste commando op de Proxmox-host, niet dit script"
fi
command -v curl >/dev/null 2>&1 || die "'curl' ontbreekt"

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
fetch() { # <path in the repository> <file>
  curl -fsSL -m 60 "https://raw.githubusercontent.com/$REPO/$TASKS_REF/$1" -o "$2" \
    || die "ophalen van $1 mislukt (is de repository afgeschermd, richt dan eerst servertaak 0011 in; zie docs/vps-develop.md)"
}

# ---------- the newest version of this script, at a fixed commit ----------
if [ -z "${TASKS_REF:-}" ]; then
  TASKS_REF="$(curl -fsSL -m 30 -H 'Accept: application/vnd.github.sha' "https://api.github.com/repos/$REPO/commits/master")" \
    || die "de nieuwste commit van master is niet op te halen (netwerk, of de repository is afgeschermd: servertaak 0011)"
fi
[[ "$TASKS_REF" =~ ^[0-9a-f]{40}$ ]] || die "TASKS_REF moet een volledige commit van 40 tekens zijn"
export TASKS_REF
if [ "${SERVERTAKEN_FETCHED:-}" != "$TASKS_REF" ]; then
  fetch deploy/vps/servertaken.sh "$WORK/servertaken.sh"
  bash -n "$WORK/servertaken.sh" || die "het opgehaalde script is beschadigd; niets uitgevoerd"
  status=0
  SERVERTAKEN_FETCHED="$TASKS_REF" YES="${YES:-}" bash "$WORK/servertaken.sh" ${ARGS[@]+"${ARGS[@]}"} || status=$?
  exit "$status"
fi

# Only here, in the newest version: an older installed copy does not know every action.
case "$ACTION" in
  openstaand | status | controle | bijwerken | productie | taak) ;;
  *) die "onbekende actie: $ACTION (openstaand, status, controle, bijwerken, productie, taak of help)" ;;
esac

# The fetched version takes the place of the installed copy, so an old one is renewed too. A commit that was given may be a
# little older than the copy: harmless, because this version always fetches before it judges the action. mv, because bash is
# still reading the old file.
if [ "$ACTION" != status ] && [ "$ACTION" != controle ] && [ -f "$INSTALLED" ] && [ ! -L "$INSTALLED" ] && ! cmp -s "$0" "$INSTALLED"; then
  { install -m 755 "$0" "$INSTALLED.nieuw" && mv -f "$INSTALLED.nieuw" "$INSTALLED"; } \
    || log "LET OP: $INSTALLED is niet bijgewerkt; dit commando werkt wel gewoon verder"
fi

# ---------- which stack ----------
if [ "$ACTION" = productie ]; then
  [ "${STACK:-hub-prod}" = hub-prod ] || die "productie is altijd hub-prod; laat STACK weg"
  STACK=hub-prod
fi
if [ -z "${STACK:-}" ]; then
  if [ -d "$HUB_ROOT/hub-test" ] && [ -d "$HUB_ROOT/hub-prod" ]; then
    if [ "$ACTION" = taak ]; then
      # A task that belongs to no stack runs from the checkout of the test stand, as it always did.
      [[ "$TAAK_WITHOUT_STACK" == *" ${ARGS[1]:-} "* ]] || die "er staan twee stacks op deze server; geef STACK=hub-test of STACK=hub-prod mee"
      STACK=hub-test
    else
      # The test stand first: a problem shows there before production changes.
      for each in hub-test hub-prod; do
        STACK="$each" bash "$0" ${ARGS[@]+"${ARGS[@]}"} || { status=$?; [ "$ACTION" = controle ] || exit "$status"; worst="$status"; }
      done
      exit "${worst:-0}"
    fi
  elif [ -d "$HUB_ROOT/hub-prod" ]; then STACK=hub-prod
  else STACK=hub-test; fi
fi
[[ "$STACK" =~ ^hub-(test|prod)$ ]] || die "STACK moet hub-test of hub-prod zijn"
STACK_DIR="$HUB_ROOT/$STACK"
ENV_FILE="$STACK_DIR/.env"
STATUS_DIR="$STACK_DIR/update/status"
env_value() { sed -n "s/^$1=//p" "$ENV_FILE" 2>/dev/null | tail -n1 | tr -d '"'; }
if [ -f "$ENV_FILE" ] && [ "$(env_value DB_MODE)" != eigen ]; then
  die "$STACK heeft geen eigen database (DB_MODE=eigen); dit script is alleen voor een losse server"
fi

# A server task from the stack's checkout.
task() { # <script> [arguments]
  local script="$STACK_DIR/repo/ops/servertaken/$1"
  [ -f "$script" ] || die "$1 staat niet in de checkout van $STACK; draai eerst de openstaande taken"
  bash "$script" "${@:2}"
}
# Before there is a checkout (and to move it): lib.sh and one server task at TASKS_REF in the work directory.
fetched_task() { # <script> [arguments]
  mkdir -p "$WORK/ops"
  [ -f "$WORK/ops/lib.sh" ] || fetch ops/servertaken/lib.sh "$WORK/ops/lib.sh"
  [ -f "$WORK/ops/$1" ] || fetch "ops/servertaken/$1" "$WORK/ops/$1"
  bash "$WORK/ops/$1" "${@:2}"
}

# ---------- tasks ----------
vpstask_001_vps_voorbereiden() { fetched_task 0015-vps-voorbereiden.sh; }

# New stack: asks for the hostname. Existing stack: only moves the checkout to TASKS_REF (0001 never changes .env).
vpstask_002_stack_aanmaken() {
  local url="${APP_URL:-}"
  if [ ! -f "$ENV_FILE" ] && [ -z "$url" ]; then
    printf 'Adres van de app (https://<hostnaam>): ' >&2
    { read -r url </dev/tty; } 2>/dev/null || die "geen terminal om het adres te typen; geef APP_URL=https://<hostnaam> mee"
  fi
  APP_URL="$url" APP_DOMAIN="${url#https://}" DB_MODE=eigen INGRESS=cloudflared \
    fetched_task 0001-stack-aanmaken.sh "$STACK" "$TASKS_REF"
}

# The tunnel token in a pasted text (the token alone, or the whole install command of Cloudflare around it), or nothing. A
# token is base64 of JSON with the account (a), the tunnel (t) and the secret (s); only that form tells a wrong paste apart
# from a right one before the tunnel runs (Melding: TAK-0662). Never in a message: the caller only says whether it was one.
tunnel_token_in() { # <text>
  local words word json
  read -r -d '' -a words <<<"${1//[\"\'=]/ }" || true
  for word in ${words[@]+"${words[@]}"}; do
    [[ "$word" =~ ^[A-Za-z0-9+/]{50,}$ ]] || continue
    while (( ${#word} % 4 )); do word+="="; done
    json="$(base64 -d <<<"$word" 2>/dev/null | tr -d '\0[:space:]')" || continue
    if [[ "$json" =~ ^\{.*\}$ && "$json" =~ [{,]\"a\":\"[^\"]+\" && "$json" =~ [{,]\"t\":\"[0-9a-fA-F-]{36}\" && "$json" =~ [{,]\"s\":\"[^\"]+\" ]]; then
      printf '%s' "$word"; return 0
    fi
  done
}

vpstask_003_tunnel_token() {
  local file="$STACK_DIR/secrets/tunnel_token" token="" kept="" pasted="" tries
  if [ "$(env_value INGRESS)" != cloudflared ]; then log "geen eigen tunnel (INGRESS): niets te doen"; return 0; fi
  [ ! -s "$file" ] || kept="$(tunnel_token_in "$(cat "$file")")"
  # A tunnel that already brought visitors in has the right token. Before the first start it can still be that of another tunnel.
  if [ -n "$kept" ] && { [ -n "$(done_at 004-stack-starten)" ] || [ "${YES:-}" = 1 ]; }; then log "tunnel-token staat er al"; return 0; fi
  if [ -n "${TUNNEL_TOKEN_FILE:-}" ]; then
    token="$(tunnel_token_in "$(cat "$TUNNEL_TOKEN_FILE")")"
  else
    [ ! -s "$file" ] || [ -n "$kept" ] || log "het opgeslagen tunnel-token klopt niet; plak het opnieuw"
    for tries in 1 2 3 4 5; do
      printf 'Token van de Cloudflare-tunnel (Networking > Tunnels; het hele installatiecommando mag ook, je ziet niets tijdens het plakken)%s: ' \
        "${kept:+. Er staat al een token, alleen Enter houdt dat}" >&2
      { read -rs pasted </dev/tty; } 2>/dev/null || die "geen terminal om het token te plakken; geef TUNNEL_TOKEN_FILE=<bestand> mee"
      echo >&2
      if [ -z "$pasted" ] && [ -n "$kept" ]; then log "tunnel-token blijft zoals het was"; return 0; fi
      token="$(tunnel_token_in "$pasted")"
      [ -z "$token" ] || break
      log "dat is geen tunnel-token; kopieer in Cloudflare het installatiecommando van de tunnel en plak dat (poging $tries van 5)"
    done
  fi
  [ -n "$token" ] || die "dat is geen geldig tunnel-token; niets opgeslagen"
  # Written in place, never replaced: a tunnel container that already runs has this exact file mounted.
  [ ! -e "$file" ] || chmod u+w "$file"
  printf '%s' "$token" >"$file"
  chmod 0444 "$file"
  log "tunnel-token opgeslagen"
}

vpstask_004_stack_starten() { HUB_UPDATE_WAIT=900 task 0002-stack-bijwerken.sh "$STACK" --force; }

vpstask_005_updaten_vanuit_de_app() {
  if systemctl is-active --quiet "$STACK-aanvraag.path"; then log "updaten vanuit de app is al ingericht"; return 0; fi
  task 0006-updaten-vanuit-de-app.sh "$STACK" --installeren
}

vpstask_006_back_ups() {
  local home
  home="$(env_value BACKUP_HOME)"
  if [ ! -s "${home:-$STACK_DIR/server}/secrets/master-key" ]; then
    if [ -n "${MASTER_KEY_FILE:-}" ]; then
      task 0021-wal-archief-vps.sh "$STACK" --sleutel-zetten <"$MASTER_KEY_FILE"
    else
      { : </dev/tty; } 2>/dev/null || die "geen terminal om de hoofdsleutel te plakken; geef MASTER_KEY_FILE=<bestand> mee"
      task 0021-wal-archief-vps.sh "$STACK" --sleutel-zetten </dev/tty
    fi
  fi
  task 0021-wal-archief-vps.sh "$STACK" --installeren
}

# Newer server tasks on a stack that already runs. The run itself moved the checkout to TASKS_REF just before (0001); this
# only checks that it arrived. A next change to a server task gets such a line in vps.txt too.
vpstask_007_servertaken_zelfde_commit() { # Melding: TAK-0336: 0002 only starts an app and a web image of the same commit
  grep -q 'image_commit' "$STACK_DIR/repo/ops/servertaken/lib.sh" || die "de servertaken van $STACK zijn niet bijgewerkt"
}

# Melding: TAK-0364: api.heigit.org is a new allowed host (alias in compose.yaml), so the stack restarts once with the new
# checkout. The same step as 004.
vpstask_008_kaartdienst_toestaan() { vpstask_004_stack_starten; }

# Melding: TAK-0386: the scheduler gets the host status (compose.db.yaml) and the queue more time to stop, so the stack
# restarts once with the new checkout. The nightly dump and the restore already run from that checkout.
vpstask_009_back_ups_en_bewaking_herstellen() { vpstask_004_stack_starten; }

# Melding: TAK-0527: an update no longer waits two minutes for containers that do not stop, and an update that was cut off
# keeps a working previous version. The compose file changed, so the stack restarts once with the new checkout.
vpstask_010_updates_zonder_wachttijd() { vpstask_004_stack_starten; }

# The WordPress shop in its own containers (ADR 0181). The Hub does not restart. Only prepares, so a problem with
# the shop never holds up a later task of the Hub; the restore is `taak 0024 --terugzetten`.
vpstask_011_wordpress_shop() {
  # One shop per server: next to a test stand it is there already.
  if [ "$STACK" = hub-prod ] && [ -d "$HUB_ROOT/hub-test" ]; then log "de WordPress-shop hoort bij de server en staat er al"; return 0; fi
  task 0024-wordpress-shop.sh --installeren
}

# Melding: TAK-0539: 0002 stops the queue first and measures the downtime, status.json says when the server files are older
# than the app, 0009 reports the fingerprint of the master key and 0025 arrives. The run itself moved the checkout; the
# status of the backups is written once, so the fingerprint shows at once. Restarts nothing.
vpstask_012_controle_voor_livegang() {
  grep -q 'ops_behind' "$STACK_DIR/repo/ops/servertaken/lib.sh" || die "de servertaken van $STACK zijn niet bijgewerkt"
  task 0009-back-ups-beheren.sh "$STACK" --timer
}

# Melding: TAK-0624 (ADR 0190): an update starts the new version next to the running one, so visitors do not notice it. The run
# itself moved the checkout; this makes that switch once.
vpstask_013_updates_zonder_onderbreking() {
  grep -q 'switch-lib.sh' "$STACK_DIR/repo/ops/servertaken/lib.sh" || die "de servertaken van $STACK zijn niet bijgewerkt"
  vpstask_004_stack_starten
}

# Melding: TAK-0649: the service for track & trace is a new allowed host, with its alias in compose.yaml.
vpstask_014_pakketvolging_toestaan() { vpstask_004_stack_starten; }

# Melding: TAK-0652: the check on leaked passwords (api.pwnedpasswords.com) is a new allowed host, with its alias in compose.yaml.
vpstask_015_wachtwoordcontrole_toestaan() { vpstask_004_stack_starten; }

# Melding: TAK-0649: parcels are followed at DHL itself (api-gw.dhlparcel.nl, api-eu.dhl.com): new allowed hosts, with their
# aliases in compose.yaml. The service of task 014 is gone. The same step as 004.
vpstask_016_dhl_volgen_toestaan() { vpstask_004_stack_starten; }

# Melding: TAK-0666: the push services of Apple, Google and Mozilla are new allowed hosts, with their aliases in compose.yaml.
# Without them no push notification reaches a phone. The same step as 004.
vpstask_017_pushmeldingen_toestaan() { vpstask_004_stack_starten; }

# Melding: TAK-0685: what visitors asked on the old website goes to Aanvragen of the production Hub, each request once. Only adds, so
# the figures and the content stay. A stopped container counts as "still there": 0031 then fails, instead of this being recorded as done.
vpstask_018_oude_aanvragen_ophalen() {
  if [ "$STACK" != hub-prod ]; then log "echte aanvragen gaan alleen naar hub-prod; hier niets te doen"; return 0; fi
  local containers
  containers="$(docker ps -aq --filter label=com.docker.compose.project=aquatechservice-site)"
  if [ -z "$containers" ]; then log "de oude website staat niet op deze server; niets op te halen"; return 0; fi
  task 0031-website-overnemen.sh "$STACK" --aanvragen
}

# Melding: TAK-0687, ADR 0200: what would go from the test stand to production when the articles, prices and stock
# are moved. A trial: it changes nothing. The move itself is `taak 0033 --overnemen`, on purpose not in this list: it waits for the owner.
vpstask_019_artikelen_proefronde() {
  if [ "$STACK" != hub-prod ]; then log "de artikelen gaan alleen naar hub-prod; hier niets te doen"; return 0; fi
  task 0033-artikelen-overnemen.sh "$STACK" --proef
}

# ---------- list and ledger ----------
fetch backend/resources/servertaken/vps.txt "$WORK/vps.txt"
mapfile -t TASK_LINES < <(grep -E '^[0-9]{3}-[a-z0-9-]+\|.+$' "$WORK/vps.txt")
(( ${#TASK_LINES[@]} > 0 )) || die "de takenlijst is leeg"

done_at() { # <id>
  grep -oE "\"$1\":\"[0-9TZ:-]+\"" "$STATUS_DIR/$LEDGER" 2>/dev/null | head -n1 | cut -d'"' -f4 || true
}
# Open: never done, or the tunnel token of a stack that never started: a wrong one shows only at that start (Melding: TAK-0662).
is_open() { # <id>
  [ -z "$(done_at "$1")" ] || { [ "$1" = 003-tunnel-token ] && [ -z "$(done_at 004-stack-starten)" ]; }
}
# Records <id> as done in one go (temporary file + mv). Only ids of the list are kept.
record_done() { # <id>
  local entries="" line id at now tmp
  now="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  for line in "${TASK_LINES[@]}"; do
    id="${line%%|*}"; at="$(done_at "$id")"
    [ "$id" != "$1" ] || at="$now"
    [ -z "$at" ] || entries+="${entries:+,}\"$id\":\"$at\""
  done
  [ -d "$STACK_DIR" ] || install -d -m 0750 "$STACK_DIR"
  [ -d "$STATUS_DIR" ] || install -d -m 0755 "$STACK_DIR/update" "$STATUS_DIR"
  tmp="$(mktemp "$STATUS_DIR/.tmp.XXXXXX")"
  printf '{"done":{%s},"checkedAt":"%s"}\n' "$entries" "$now" >"$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$STATUS_DIR/$LEDGER"
}

# Asks before something that restarts the app (not with --yes).
confirm() { # <question>
  [ "${YES:-}" != 1 ] || return 0
  printf '%s Typ ja: ' "$1" >&2
  local answer=""
  { read -r answer </dev/tty; } 2>/dev/null || die "geen terminal voor de bevestiging; geef --yes mee"
  [ "$answer" = ja ] || { echo "Niets uitgevoerd."; exit 0; }
}

OPEN=()
show_list() {
  local line at
  printf 'Servertaken voor %s (commit %s)\n' "$STACK" "${TASKS_REF:0:7}"
  for line in "${TASK_LINES[@]}"; do
    at="$(done_at "${line%%|*}")"
    if ! is_open "${line%%|*}"; then printf '  [x] %s (%s)\n' "${line#*|}" "$at"; else printf '  [ ] %s\n' "${line#*|}"; OPEN+=("$line"); fi
  done
}

# Tasks that only restart the stack with newer server files. A stack that was just started has them (Melding: TAK-0625).
RESTART_ONLY=" 008-kaartdienst-toestaan 009-back-ups-en-bewaking-herstellen 010-updates-zonder-wachttijd 013-updates-zonder-onderbreking 014-pakketvolging-toestaan 015-wachtwoordcontrole-toestaan 016-dhl-volgen-toestaan 017-pushmeldingen-toestaan "

case "$ACTION" in
  status) show_list ;;
  openstaand | productie)
    if [ "$ACTION" = productie ]; then
      [ -f "$HUB_ROOT/hub-test/.env" ] || die "er is geen teststand (hub-test) om de productie-Hub mee te vullen"
      if [ -z "$(done_at 004-stack-starten)" ]; then
        free="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}" 2>/dev/null || true)"
        [[ "$free" =~ ^[0-9]+$ ]] && [ "$free" -ge "$PRODUCTION_MIN_MB" ] || die "te weinig vrij geheugen voor een tweede Hub (${free:-?} MB, nodig $PRODUCTION_MIN_MB MB); er is niets veranderd"
      fi
    fi
    show_list
    if (( ${#OPEN[@]} == 0 )) && [ "$ACTION" != productie ]; then echo "Niets open."; exit 0; fi
    if [ "$ACTION" = productie ]; then confirm "De productie-Hub nu maken en vullen? De teststand, de shop en de website blijven werken."
    else confirm "De open taken nu uitvoeren? De app kan daarbij even herstarten."; fi
    for line in ${OPEN[@]+"${OPEN[@]}"}; do
      declare -F "vpstask_$(tr - _ <<<"${line%%|*}")" >/dev/null || die "taak ${line%%|*} kent dit script niet; niets uitgevoerd"
    done
    # Open tasks run from the newest server tasks, also on a stack that was made earlier.
    if [ -f "$ENV_FILE" ]; then fetched_task 0001-stack-aanmaken.sh "$STACK" "$TASKS_REF"; fi
    for line in ${OPEN[@]+"${OPEN[@]}"}; do
      id="${line%%|*}"
      is_open "$id" || continue
      # The fill (0030) refuses a Hub that already has requests, and right after it there is no difference to try; both come with a normal run.
      if [ "$ACTION" = productie ] && [[ "$id" = 018-* || "$id" = 019-* ]]; then continue; fi
      log "== ${line#*|} =="
      # A subshell with its own `set -e` stops at the first error of the task; `if` or `||` would switch that off.
      set +e; ( set -e; "vpstask_${id//-/_}" ); status=$?; set -e
      (( status == 0 )) || die "'${line#*|}' is mislukt; eerdere taken zijn vastgelegd. Los de fout hierboven op en draai hetzelfde commando opnieuw"
      record_done "$id"
      if [ "$ACTION" = productie ] && [ "$id" = 004-stack-starten ]; then
        for restart in $RESTART_ONLY; do record_done "$restart"; done
      fi
    done
    if [ "$ACTION" = productie ]; then
      log "== Vullen en het eerste account =="
      task 0030-productie-vullen.sh "$STACK"
    fi
    # The first run of 0015 skips the quarter-hour timer (no stack yet); 0006 installs it.
    log "klaar: alle servertaken zijn gedaan"
    ;;
  bijwerken)
    [ -f "$ENV_FILE" ] || die "er is nog geen stack $STACK; draai eerst de openstaande taken"
    confirm "De serverbestanden van $STACK gaan naar commit ${TASKS_REF:0:7} en de app herstart één keer. Doorgaan?"
    fetched_task 0001-stack-aanmaken.sh "$STACK" "$TASKS_REF"
    vpstask_004_stack_starten
    log "klaar: de serverbestanden horen weer bij de app"
    ;;
  controle)
    [ -f "$ENV_FILE" ] || die "er is nog geen stack $STACK; draai eerst de openstaande taken"
    # From the work directory, so looking never moves the checkout.
    mkdir -p "$WORK/ops"
    for lib in back-up-lib.sh switch-lib.sh; do [ -f "$WORK/ops/$lib" ] || fetch "ops/servertaken/$lib" "$WORK/ops/$lib"; done
    fetched_task 0025-livegang-controle.sh "$STACK"
    ;;
  taak)
    number="${ARGS[1]:-}"
    [[ "$number" =~ ^[0-9]{4}$ ]] || die "geef een nummer van vier cijfers, bijvoorbeeld: taak 0021 --diagnose"
    [[ "$TAAK_WITH_STACK$TAAK_WITHOUT_STACK" == *" $number "* ]] || die "servertaak $number hoort niet op een losse server"
    [ -f "$ENV_FILE" ] || die "er is nog geen stack $STACK; draai eerst de openstaande taken"
    # The newest version of the task, also when the checkout is older and nothing is open.
    # No free-space limit here: moving a checkout needs next to nothing, and `taak 0010` must work on a full disk.
    REQUIRE_DISK_MIN_GB=0 fetched_task 0001-stack-aanmaken.sh "$STACK" "$TASKS_REF"
    script="$(find "$STACK_DIR/repo/ops/servertaken" -maxdepth 1 -name "$number-*.sh" -printf '%f\n' 2>/dev/null | head -n1)"
    [ -n "$script" ] || die "servertaak $number bestaat niet in commit ${TASKS_REF:0:7}"
    if [[ "$TAAK_WITH_STACK" == *" $number "* ]]; then
      task "$script" "$STACK" "${ARGS[@]:2}"
    else
      task "$script" "${ARGS[@]:2}"
    fi
    ;;
esac
