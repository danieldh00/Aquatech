#!/usr/bin/env bash
# Servertaak 0006 — updaten vanuit de nieuwe app (Beheer > Systeem > Updates, ADR 0147).
# Doel:      de knoppen "Nu controleren" en "Nu updaten", het schakelaartje "automatisch bijwerken" en het uitrolvenster
#            van de app laten werken, met dezelfde bestandskoppeling als de oude app (deploy/apps01/update.sh):
#              <stack>/update/request/  (de app schrijft: request.json = controleren of installeren, policy.json)
#              <stack>/update/status/   (dit script en 0002 schrijven: status.json, run.json; de app leest alleen)
#            De app rolt zelf niets uit (geen Docker-socket, geen root). De kwartiertimer draait een run die policy.json
#            respecteert.
# Gebruik:   sudo ops/servertaken/0006-updaten-vanuit-de-app.sh hub-prod|hub-test [--installeren|--aanvraag|--timer|--diagnose]
#              --installeren  mappen + units zetten (hub-<stack>-aanvraag.path, hub-<stack>-bijwerken.timer en .service;
#                             bestaande units met die naam worden overschreven), 0002 --force draait één keer zodat
#                             de app de nieuwe mounts krijgt, en meteen een controle.
#              --aanvraag     aangeroepen door de path-unit: handelt request.json af (eerst weggehaald)
#              --diagnose     alleen lezen: toont of de units actief zijn, de laatste regels van hun log, de rechten van
#                             update/request en welke mappen de app-container echt gemount heeft (waarom doet een knop niets?)
#              --timer        aangeroepen door de timer: controleert; installeert alleen als automatisch aan staat en
#                             het uitrolvenster open is
# Vereist:   root; 0001 uitgevoerd (de stackmap met repo, .env en geheimen).
#            hub-test (VPS, ADR 0164): overwrites the plain quarter-hour units of 0015 with these policy-aware ones (same names).
# Idempotent: ja. De aanvraagmap is door de app beschrijfbaar: niets daarin wordt vertrouwd (geen symlinks, kleine
#            bestanden, de versie moet gelijk zijn aan wat het kanaal nu oplevert).
# Terugdraaien: `systemctl disable --now hub-<stack>-aanvraag.path hub-<stack>-bijwerken.timer` en de units weghalen.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || [ "$STACK" = hub-test ] || die "deze taak is voor hub-prod of hub-test"
MODE="${2:-}"
[[ "$MODE" =~ ^(--installeren|--aanvraag|--timer|--diagnose)$ ]] || die "geef --installeren, --aanvraag, --timer of --diagnose"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"

UPDATE_DIR="$STACK_DIR/update"
STATUS_DIR="$UPDATE_DIR/status"
REQUEST_DIR="$UPDATE_DIR/request"
TASK_DIR="$(cd "$(dirname "$0")" && pwd)"
UPDATE_TASK="$TASK_DIR/0002-stack-bijwerken.sh"
MAX_REQUEST_BYTES=4096
BUILD_RE='^[0-9a-f]{7,40}$'

# Creates the shared directories (also done by 0002 for every start; repeated here for a first install).
ensure_dirs() {
  install -d -m 0755 "$UPDATE_DIR" "$STATUS_DIR"
  install -d -m 2770 "$REQUEST_DIR"
  chgrp "${APP_GID:-82}" "$REQUEST_DIR" || log "LET OP: groep van update/request niet gezet; de app kan dan geen aanvragen schrijven"
}

# One plain value from a small JSON file without executing or fully parsing it: first "key":"value" or "key":true/false.
json_value() { # <file> <key>
  local line
  line="$(grep -o "\"$2\" *: *\(\"[^\"]*\"\|true\|false\)" "$1" 2>/dev/null | head -n1)" || true
  line="${line#*:}"; line="${line# }"; line="${line#\"}"; line="${line%\"}"
  printf '%s' "$line"
}

# Writes run.json: the state of the last roll-out, for the app (fixed fields only).
write_run() { # <state> <step> <version> <message> <automatic true|false> [finished]
  local tmp finished=""
  [ -n "${6:-}" ] && finished="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  tmp="$(mktemp "$STATUS_DIR/.run.XXXXXX")"
  printf '{"state":"%s","step":"%s","version":"%s","requestId":"%s","startedAt":"%s","finishedAt":"%s","message":"%s","automatic":%s}\n' \
    "$1" "$2" "$3" "${REQUEST_ID:-}" "${STARTED_AT:-$(date -u +%Y-%m-%dT%H:%M:%SZ)}" "$finished" \
    "$(printf '%s' "$4" | tr -d '"\\\000-\037' | cut -c1-280)" "$5" >"$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$STATUS_DIR/run.json"
}

# Adds or clears `checkError` in status.json (a check that failed, e.g. no valid signature): the app shows it.
write_check_error() { # <message or empty>
  local file="$STATUS_DIR/status.json" tmp base
  [ -f "$file" ] && [ ! -L "$file" ] || return 0
  base="$(sed -E 's/,"checkError":"[^"]*"//; s/\}$//' "$file")"
  tmp="$(mktemp "$STATUS_DIR/.status.XXXXXX")"
  if [ -n "$1" ]; then
    printf '%s,"checkError":"%s"}\n' "$base" "$(printf '%s' "$1" | tr -d '"\\\000-\037' | cut -c1-280)" >"$tmp"
  else
    printf '%s}\n' "$base" >"$tmp"
  fi
  chmod 644 "$tmp"; mv -f "$tmp" "$file"
}

status_value() { json_value "$STATUS_DIR/status.json" "$1"; }

# Runs 0002 and returns its last line of output (the reason) in REASON; its exit code is the function's.
run_update() { # <option or empty>
  local rc=0 output
  output="$(HUB_UPDATE_WAIT=900 bash "$UPDATE_TASK" "$STACK" ${1:+"$1"} 2>&1)" || rc=$?
  printf '%s\n' "$output"
  # The backup and migration dry run before the update (TAK-0187), for the message in Beheer > Systeem > Updates.
  PREPARATION="$(printf '%s\n' "$output" | grep -oE 'Voorbereiding: .*' | sed 's/^Voorbereiding: //' | paste -sd ';' - | sed 's/;/; /g' | head -c 300)"
  REASON="$(printf '%s\n' "$output" | grep -E 'FOUT|mislukt|niet bevestigd|vorige versie' | tail -n1 | sed -E 's/^\[[^]]*\] *//')"
  [ -n "$REASON" ] || REASON="$(printf '%s\n' "$output" | tail -n1 | sed -E 's/^\[[^]]*\] *//')"
  return "$rc"
}

# Looks only (0002 --controleren) and records a failure for the app.
check_only() {
  local rc=0
  run_update --controleren || rc=$?
  if [ "$rc" -ne 0 ]; then write_check_error "Controle mislukt: ${REASON:-onbekende fout}"; else write_check_error ""; fi
  return "$rc"
}

# Installs what the channel gives now; run.json follows the roll-out. Returns 0 when it ran well.
install_now() { # <automatic true|false>
  local before after rc=0 automatic="$1"
  STARTED_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  before="$(status_value current)"
  write_run bezig ophalen "$(status_value available)" "Nieuwe versie ophalen…" "$automatic"
  run_update "" || rc=$?
  after="$(status_value current)"
  if [ "$rc" -ne 0 ]; then
    if grep -q 'vorige versie draait weer' <<<"$REASON"; then
      write_run mislukt terugzetten "$(status_value available)" "De nieuwe versie startte niet goed; de vorige versie draait weer. $REASON" "$automatic" done
    else
      write_run mislukt klaar "$(status_value available)" "$REASON" "$automatic" done
    fi
    return "$rc"
  fi
  if [ "$after" != "$before" ]; then
    write_run geslaagd klaar "$after" "Bijgewerkt naar $after.${PREPARATION:+ $PREPARATION.}" "$automatic" done
  else
    rm -f "$STATUS_DIR/run.json"
  fi
}

# Whether the roll-out window (Europe/Amsterdam) is open: start == end or window off = always, across midnight works.
window_open() {
  local policy="$REQUEST_DIR/policy.json" start end now
  [ -f "$policy" ] && [ ! -L "$policy" ] || return 0
  [ "$(json_value "$policy" windowEnabled)" = true ] || return 0
  start="$(json_value "$policy" windowStart)"; end="$(json_value "$policy" windowEnd)"
  [[ "$start" =~ ^([01][0-9]|2[0-3]):[0-5][0-9]$ && "$end" =~ ^([01][0-9]|2[0-3]):[0-5][0-9]$ ]] || return 0
  now="$(TZ=Europe/Amsterdam date +%H:%M)"
  [ "$start" != "$end" ] || return 0
  if [[ "$start" < "$end" ]]; then [[ ! "$now" < "$start" && "$now" < "$end" ]]; else [[ ! "$now" < "$start" || "$now" < "$end" ]]; fi
}

auto_enabled() {
  local policy="$REQUEST_DIR/policy.json"
  [ -f "$policy" ] && [ ! -L "$policy" ] || return 0
  [ "$(json_value "$policy" auto)" != false ]
}

case "$MODE" in
  --diagnose)
    # Read-only: what a person at the server would look at first. Never fails the task.
    log "diagnose $STACK"
    for unit in "$STACK-aanvraag.path" "$STACK-aanvraag.service" "$STACK-bijwerken.timer" "$STACK-bijwerken.service"; do
      echo "  $unit: actief=$(systemctl is-active "$unit" 2>&1 || true) aan=$(systemctl is-enabled "$unit" 2>&1 || true)"
    done
    systemctl list-timers "$STACK-bijwerken.timer" --no-pager 2>&1 | sed 's/^/  /' || true
    for unit in "$STACK-aanvraag.service" "$STACK-bijwerken.service"; do
      echo "  laatste log van $unit:"
      journalctl -u "$unit" -n 8 --no-pager 2>&1 | sed 's/^/    /' || true
    done
    echo "  mappen:"; ls -lnd "$UPDATE_DIR" "$STATUS_DIR" "$REQUEST_DIR" 2>&1 | sed 's/^/    /' || true
    ls -ln "$REQUEST_DIR" "$STATUS_DIR" 2>&1 | sed 's/^/    /' || true
    app="$(compose ps -q app 2>/dev/null | head -n1 || true)"
    if [ -n "$app" ]; then
      echo "  mounts van de app-container (update):"
      docker inspect -f '{{range .Mounts}}{{.Source}} -> {{.Destination}} ({{if .RW}}rw{{else}}ro{{end}}){{println}}{{end}}' "$app" 2>&1 | grep -i update | sed 's/^/    /' || echo "    GEEN update-mounts: de app is gemaakt zonder 0006; draai --installeren"
    else
      echo "  app-container draait niet"
    fi
    ;;
  --installeren)
    ensure_dirs
    units="${SYSTEMD_DIR:-/etc/systemd/system}"
    task="$TASK_DIR/0006-updaten-vanuit-de-app.sh"
    # Two stacks on one server do not update at the same moment (TAK-0625).
    minute=7; [ "$(unit_prefix)" = hub ] || minute=12
    cat >"$units/$STACK-aanvraag.service" <<UNIT
[Unit]
Description=AquaTech $STACK: aanvraag uit de app afhandelen (servertaak 0006)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task $STACK --aanvraag
TimeoutStartSec=3600
UNIT
    cat >"$units/$STACK-aanvraag.path" <<UNIT
[Unit]
Description=Knoppen Nu controleren en Nu updaten in de nieuwe app ($STACK)
[Path]
PathExists=$REQUEST_DIR/request.json
Unit=$STACK-aanvraag.service
[Install]
WantedBy=multi-user.target
UNIT
    cat >"$units/$STACK-bijwerken.service" <<UNIT
[Unit]
Description=AquaTech $STACK: nieuwste images controleren en eventueel installeren (servertaak 0006)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task $STACK --timer
TimeoutStartSec=1800
UNIT
    cat >"$units/$STACK-bijwerken.timer" <<UNIT
[Unit]
Description=AquaTech $STACK elk kwartier bijwerken
[Timer]
OnCalendar=*:$minute/15
Persistent=true
[Install]
WantedBy=timers.target
UNIT
    systemctl daemon-reload
    systemctl enable --now "$STACK-aanvraag.path" "$STACK-bijwerken.timer"
    log "units $STACK-aanvraag.path en $STACK-bijwerken.timer staan aan"
    # One run now: the app gets the new mounts (--force recreates it) and the screen gets its first status.
    HUB_UPDATE_WAIT=900 bash "$UPDATE_TASK" "$STACK" --force
    ;;
  --aanvraag)
    ensure_dirs
    request="$REQUEST_DIR/request.json"
    if [ -L "$request" ] || [ ! -f "$request" ]; then rm -f "$request"; log "geen aanvraag"; exit 0; fi
    if [ "$(stat -c %s "$request")" -gt "$MAX_REQUEST_BYTES" ]; then rm -f "$request"; log "aanvraag te groot; genegeerd"; exit 0; fi
    REQUEST_ID="$(json_value "$request" id)"; [[ "$REQUEST_ID" =~ ^[0-9a-f-]{36}$ ]] || REQUEST_ID=""
    wants_check="$(json_value "$request" check)"; version="$(json_value "$request" version)"
    rm -f "$request"
    if [ "$wants_check" = true ]; then
      check_only || exit 1
      exit 0
    fi
    STARTED_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    [[ "$version" =~ $BUILD_RE ]] || { write_run geweigerd klaar "" "Ongeldige aanvraag." false done; exit 0; }
    # The app asks for a build; only what the channel gives now is installed.
    check_only || { write_run mislukt klaar "$version" "Controle mislukt: ${REASON:-onbekende fout}" false done; exit 1; }
    available="$(status_value available)"
    if [ "$available" != "$version" ]; then
      write_run geweigerd klaar "$version" "Er staat intussen een andere versie klaar ($available). Vernieuw de pagina." false done
      exit 0
    fi
    install_now false || exit 1
    ;;
  --timer)
    ensure_dirs
    check_only || exit 1
    # An update that was cut off (reboot, time limit) leaves this marker of 0002: the stack may be down, so repair it now,
    # also without a new version, with automatic updates off or outside the window.
    if [ -e "$STACK_DIR/.update-bezig" ]; then
      log "LET OP: de vorige update is afgebroken; 0002 brengt de stack nu in orde"
      install_now true || exit 1
      exit 0
    fi
    [ "$(status_value available)" != "$(status_value current)" ] || { log "geen nieuwe versie"; exit 0; }
    auto_enabled || { log "automatisch bijwerken staat uit; versie $(status_value available) wacht op Nu updaten"; exit 0; }
    window_open || { log "uitrolvenster is dicht; versie $(status_value available) wacht"; exit 0; }
    install_now true || exit 1
    ;;
esac
