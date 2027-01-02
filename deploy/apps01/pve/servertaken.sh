#!/usr/bin/env bash
# Fixed server tasks for AquaTech on apps01, operated FROM THE PROXMOX HOST (pve), as root.
#
#   bash servertaken.sh                  status (default): read only, with a summary
#   bash servertaken.sh status           same
#   bash servertaken.sh update           update the new stack (hub-prod) now to the newest images (servertaak 0002:
#                                        backup, migration dry run, migrate, restart, health check, rollback)
#   bash servertaken.sh migraties        shows pending database migrations; when there are any: run them via 0002 --force
#                                        (backup and dry run first, rollback on failure)
#   bash servertaken.sh pitr-test        trial point-in-time restore in a throw-away container (production untouched)
#   bash servertaken.sh pitr-herstel ["YYYY-MM-DD HH:MM"]   REAL point-in-time restore of the database (Dutch time; without a
#                                        time: up to the last WAL archive). The current database is kept as pgdata.voor-pitr-<stamp>.
#   bash servertaken.sh ontwikkelomgeving aan|uit|testdata-opnieuw|testdata-weg
#                                        apps01 as development environment (ADR 0167, servertaak 0023): aan = follow branch
#                                        develop + test data; uit = back to master; testdata-opnieuw = fresh test data set
#   bash servertaken.sh openstaand       runs every pending server task and remembers on the server which ones are done
#                                        (with TASKS_REF=<full commit>; the fixed command aquatech-servertaken does that)
#   bash servertaken.sh help             this help
#
# Host tasks (openstaand): every id in HOST_TASK_IDS has a function `hosttask_<id with underscores>` below. A new task =
# one id in HOST_TASK_IDS and one function here. What is done is in update/status/host-tasks.json of APP_DIR.
#
# Options: --yes (or YES=1) = no confirmation question. `update`, `migraties`, `pitr-herstel` and `openstaand` change
# the server and ask first; `status` and `pitr-test` change nothing in production.
#
# The script finds the guest `apps01` on the host (LXC via `pct exec`, VM or plain host via ssh) and runs itself there
# (the file goes along on stdin; nothing is installed on the server). No passwords or secrets cross the connection or
# appear in the output (.env and secrets/ are never shown).
#
# Layout on apps01 (since the old app was removed, Melding: TAK-0201/TAK-0204):
#   APP_DIR (/opt/apps/aquatech)         compose project of the database container (aquatech-postgres) and the tunnel
#                                        (aquatech-cloudflared); nightly dumps (pg-backup.sh), WAL archive, base backups,
#                                        pitr-restore.sh, master key, the host-task ledger
#   HUB_ROOT/hub-prod (/opt/aquatech-hub) the app: Laravel + Vue (services app, queue, scheduler, ssr, web, hub-edge, ...),
#                                        updated by hub-prod-bijwerken.timer (servertaak 0006 -> 0002)
#
# Settings (environment variables, all optional):
#   APPS01_NAME  name of the guest in Proxmox (default apps01)
#   APPS01_CTID  fixed LXC id          APPS01_VMID  fixed VM id          APPS01_SSH  ssh target, e.g. daniel@apps01 (sudo -n)
#   APP_DIR      database/backup directory on the server (default /opt/apps/aquatech)
#   HUB_ROOT     root of the new stacks on the server (default /opt/aquatech-hub)
#   YES=1        no confirmation question
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"

# =====================================================================================================================
# Part 1: runs ON THE SERVER (apps01). The host part below sends this file there with SERVERTAKEN_REMOTE=1.
# =====================================================================================================================
HUB_ROOT="${HUB_ROOT:-/opt/aquatech-hub}"
HUB_STACK="hub-prod"
HUB_DIR="$HUB_ROOT/$HUB_STACK"
PG_CONTAINER="aquatech-postgres"
OK_COUNT=0; WARN_COUNT=0; FAIL_COUNT=0

log() { echo "[$(date '+%F %T')] $*"; }
ok() { OK_COUNT=$((OK_COUNT + 1)); printf '  [ OK ] %s\n' "$*"; }
warn() { WARN_COUNT=$((WARN_COUNT + 1)); printf '  [WARN] %s\n' "$*"; }
fail() { FAIL_COUNT=$((FAIL_COUNT + 1)); printf '  [FOUT] %s\n' "$*"; }
info() { printf '         %s\n' "$*"; }
section() { printf '\n== %s ==\n' "$*"; }
# One fixed field from a small JSON status file (no secrets in those files).
json_field() { grep -oE "\"$2\":\"[^\"]*\"" "$1" 2>/dev/null | head -n1 | cut -d'"' -f4 || true; }
# Id of the running container of a service of the new stack (empty when it does not run).
hub_container() { docker ps -q --filter "label=com.docker.compose.project=$HUB_STACK" --filter "label=com.docker.compose.service=$1" 2>/dev/null | head -n1; }
# Version the app runs, once the chain answers: /api/status inside `web` (nginx -> PHP-FPM -> Laravel), then the
# release from `php artisan health:version` in `app` (the public /api/health is gone, Melding: TAK-0314). Empty
# without an answer.
health_version() {
  local web app
  web="$(hub_container web)"; app="$(hub_container app)"; [[ -n "$web" && -n "$app" ]] || return 0
  docker exec "$web" wget -qO- -T 10 http://127.0.0.1:8080/api/status 2>/dev/null | grep -q '"status":"ok"' || return 0
  docker exec "$app" php artisan health:version --no-ansi 2>/dev/null | grep -oE '^[0-9]+\.[0-9]+\.[0-9]+$' | head -n1 || true
}
# Number of pending migrations (php artisan migrate:status in `app`); empty when it cannot be determined.
pending_migrations() {
  local app out
  app="$(hub_container app)"; [[ -n "$app" ]] || return 0
  out="$(docker exec "$app" php artisan migrate:status --no-ansi 2>/dev/null)" || return 0
  grep -c 'Pending' <<<"$out" || true
}
# The servertaken of the new stack as checked out by 0001 on the server.
hub_task() { printf '%s/repo/ops/servertaken/%s' "$HUB_DIR" "$1"; }
need_hub() { [[ -f "$HUB_DIR/.env" && -f "$(hub_task 0002-stack-bijwerken.sh)" ]] || { echo "FOUT: de stack $HUB_STACK staat niet in $HUB_DIR (draai eerst de servertaken)." >&2; exit 1; }; }
# Age in hours of the newest file matching a pattern in a directory, with its name ("<hours> <name>"); empty when none.
newest_age() { # <dir> <pattern>
  local newest
  newest="$(find "$1" -maxdepth 1 -name "$2" -printf '%T@ %f\n' 2>/dev/null | sort -n | tail -n1 || true)"
  [[ -n "$newest" ]] || return 0
  printf '%d %s' $(( ($(date +%s) - ${newest%%.*}) / 3600 )) "${newest#* }"
}
unit_active() { # <unit> <what>
  if systemctl is-active --quiet "$1" 2>/dev/null; then ok "$2 actief ($1)"; else fail "$1 is niet actief ($2)"; fi
}

# ---------- status ----------
remote_status() {
  section "Containers"
  local service id name state health restarts
  for service in web hub-edge app queue scheduler ssr; do
    id="$(docker ps -aq --filter "label=com.docker.compose.project=$HUB_STACK" --filter "label=com.docker.compose.service=$service" 2>/dev/null | head -n1)"
    [[ -n "$id" ]] || { fail "$HUB_STACK/$service bestaat niet"; continue; }
    state="$(docker inspect -f '{{.State.Status}}' "$id")"
    health="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}-{{end}}' "$id")"
    restarts="$(docker inspect -f '{{.RestartCount}}' "$id")"
    if [[ "$state" != running ]]; then fail "$HUB_STACK/$service draait niet (status: $state)"
    elif [[ "$health" != healthy && "$health" != "-" ]]; then fail "$HUB_STACK/$service is $health"
    elif (( restarts > 0 )); then warn "$HUB_STACK/$service draait, maar is $restarts keer herstart"
    else ok "$HUB_STACK/$service draait${health:+ ($health)}"; fi
  done
  for name in "$PG_CONTAINER" aquatech-cloudflared; do
    if ! docker inspect "$name" >/dev/null 2>&1; then fail "$name bestaat niet"; continue; fi
    state="$(docker inspect -f '{{.State.Status}}' "$name")"
    health="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}-{{end}}' "$name")"
    if [[ "$state" != running ]]; then fail "$name draait niet (status: $state)"
    elif [[ "$health" != healthy && "$health" != "-" ]]; then fail "$name is $health"
    else ok "$name draait${health:+ ($health)}"; fi
  done

  section "App"
  local version status_file="$HUB_DIR/update/status/status.json" current available
  version="$(health_version)"
  if [[ -n "$version" ]]; then ok "app antwoordt (versie $version)"; else fail "app antwoordt niet (/api/status of versie)"; fi
  if [[ -f "$status_file" ]]; then
    current="$(json_field "$status_file" current)"; available="$(json_field "$status_file" available)"
    if [[ -n "$available" && "$available" != "$current" ]]; then
      warn "nieuwere build beschikbaar: $available (draait ${current:-?}); de timer rolt hem uit, of draai: servertaken.sh update"
    else
      ok "geen nieuwere build bekend (laatst gecontroleerd: $(json_field "$status_file" checkedAt))"
    fi
  else
    warn "geen update-status gevonden ($status_file)"
  fi
  [[ -f "$HUB_DIR/images.failed.env" ]] && warn "een eerdere update mislukte (images.failed.env); die build wordt overgeslagen tot een nieuwere komt"
  unit_active "$HUB_STACK-bijwerken.timer" "update-timer"

  section "Database"
  local pending
  if docker exec "$PG_CONTAINER" pg_isready -U postgres >/dev/null 2>&1; then ok "PostgreSQL accepteert verbindingen"; else fail "PostgreSQL accepteert geen verbindingen"; fi
  pending="$(pending_migrations)"
  if ! [[ "$pending" =~ ^[0-9]+$ ]]; then warn "openstaande migraties niet te bepalen (draait $HUB_STACK/app?)"
  elif (( pending == 0 )); then ok "geen openstaande migraties"
  else warn "$pending openstaande migratie(s) (draai: servertaken.sh migraties)"; fi

  section "Server"
  local use_pct mem_available swap_used
  use_pct="$(df --output=pcent "$APP_DIR" 2>/dev/null | tail -n1 | tr -dc '0-9')"
  if [[ -z "$use_pct" ]]; then warn "schijfgebruik niet te bepalen"
  elif (( use_pct >= 95 )); then fail "schijf ${use_pct}% vol"
  elif (( use_pct >= 80 )); then warn "schijf ${use_pct}% vol (updates weigeren onder 20% vrij)"
  else ok "schijf ${use_pct}% vol"; fi
  mem_available="$(free -m | awk '/^Mem:/{print $7}')"
  swap_used="$(free -m | awk '/^Swap:/{print $3}')"
  if (( mem_available < 300 )); then fail "weinig geheugen vrij: ${mem_available} MB beschikbaar"
  elif (( mem_available < 800 )); then warn "geheugen krap: ${mem_available} MB beschikbaar"
  else ok "geheugen: ${mem_available} MB beschikbaar"; fi
  (( ${swap_used:-0} > 512 )) && warn "swap in gebruik: ${swap_used} MB"
  info "belasting: $(cut -d' ' -f1-3 /proc/loadavg), $(nproc) CPU's"

  section "Back-ups en WAL"
  local age pitr_file="$APP_DIR/update/status/pitr-test.json"
  age="$(newest_age "$APP_DIR/backups/postgres" 'hub-*.dump.enc')"
  if [[ -z "$age" ]]; then fail "geen nachtelijke dump van de app gevonden (backups/postgres/hub-*.dump.enc)"
  elif (( ${age%% *} > 30 )); then fail "laatste nachtelijke dump is ${age%% *} uur oud (${age#* })"
  else ok "laatste nachtelijke dump ${age%% *} uur oud (${age#* })"; fi
  unit_active aquatech-pg-backup.timer "nachtelijke dump"
  unit_active hub-back-ups.timer "back-upschema uit de app"
  age="$(newest_age "$APP_DIR/backups/basebackup" 'base-*.tar.gz.enc')"
  if [[ -z "$age" ]]; then fail "geen WAL-basisback-up gevonden"
  elif (( ${age%% *} > 30 )); then fail "laatste WAL-basisback-up is ${age%% *} uur oud (${age#* })"
  else ok "laatste WAL-basisback-up ${age%% *} uur oud (${age#* })"; fi
  unit_active aquatech-wal-base.timer "WAL-basisback-up"
  unit_active aquatech-wal-pitr-test.timer "wekelijkse PITR-proef"
  if [[ -f "$pitr_file" ]]; then
    case "$(json_field "$pitr_file" state)" in
      geslaagd) ok "laatste PITR-proef geslaagd ($(json_field "$pitr_file" finishedAt))" ;;
      *) fail "laatste PITR-proef: $(json_field "$pitr_file" state) - $(json_field "$pitr_file" message)" ;;
    esac
  else
    warn "nog geen PITR-proef gedaan (draai: servertaken.sh pitr-test)"
  fi

  section "Samenvatting"
  printf '  %d in orde, %d waarschuwing(en), %d fout(en)\n' "$OK_COUNT" "$WARN_COUNT" "$FAIL_COUNT"
  if (( FAIL_COUNT > 0 )); then echo "  Stand: AANDACHT NODIG"; return 1
  elif (( WARN_COUNT > 0 )); then echo "  Stand: werkt, met opmerkingen"
  else echo "  Stand: alles in orde"; fi
}

# ---------- update ----------
# Read only apart from the channel check (0002 --controleren writes status.json). Exit 10 = a newer build is available.
remote_update_check() {
  need_hub
  bash "$(hub_task 0002-stack-bijwerken.sh)" "$HUB_STACK" --controleren >/dev/null || { echo "FOUT: controleren van het kanaal mislukt (zie hierboven)." >&2; return 1; }
  local status_file="$HUB_DIR/update/status/status.json" current available
  current="$(json_field "$status_file" current)"; available="$(json_field "$status_file" available)"
  echo "Draait: build ${current:-onbekend} (versie $(health_version || true)); beschikbaar: build ${available:-onbekend}."
  [[ -n "$available" && "$available" != "$current" ]] || { echo "Er is geen nieuwere build: niets te doen."; return 0; }
  return 10
}
# Same path as the timer: 0002 (backup, migration dry run, migrate, restart, health check, rollback). Waits for a running update.
remote_update_run() {
  need_hub
  HUB_UPDATE_WAIT=900 bash "$(hub_task 0002-stack-bijwerken.sh)" "$HUB_STACK" || { echo "FOUT: de update is mislukt; 0002 zette de vorige versie terug als dat nodig was. Zie: servertaken.sh status" >&2; return 1; }
  echo "Klaar: versie $(health_version || echo '?') draait."
}

# ---------- ontwikkelomgeving (ADR 0167) ----------
# Read only. Exit 10 = something to change; 0 = already in that state.
remote_ontwikkel_check() { # <aan|uit|testdata-opnieuw|testdata-weg>
  need_hub
  [[ -f "$(hub_task 0023-ontwikkelomgeving.sh)" ]] || { echo "FOUT: servertaak 0023 staat nog niet op de server; draai eerst: servertaken.sh openstaand" >&2; return 1; }
  local channel testdata
  # A stack that never set them has no IMAGE_CHANNEL/TESTDATA line: grep then exits 1, which under pipefail + set -e
  # ended the script without a word. Missing means the defaults (master, uit).
  channel="$(grep -E '^IMAGE_CHANNEL=' "$HUB_DIR/.env" | tail -n1 | cut -d= -f2 || true)"
  testdata="$(grep -E '^TESTDATA=' "$HUB_DIR/.env" | tail -n1 | cut -d= -f2 || true)"
  echo "Nu: kanaal ${channel:-master}, testdata ${testdata:-uit}."
  case "${1:-}" in
    aan) [[ "$channel" == develop && "$testdata" == aan ]] && { echo "Staat al aan: niets te doen."; return 0; } ;;
    uit) [[ "$channel" != develop && "$testdata" != aan ]] && { echo "Staat al uit: niets te doen."; return 0; } ;;
    testdata-opnieuw | testdata-weg) [[ "$testdata" == aan ]] || { echo "FOUT: testdata staat uit; eerst: servertaken.sh ontwikkelomgeving aan" >&2; return 1; } ;;
    *) echo "FOUT: geef aan, uit, testdata-opnieuw of testdata-weg." >&2; return 1 ;;
  esac
  return 10
}
remote_ontwikkel_run() { # <aan|uit|testdata-opnieuw|testdata-weg>
  need_hub
  local option
  case "${1:-}" in
    aan) option=--aanzetten ;;
    uit) option=--uitzetten ;;
    testdata-opnieuw | testdata-weg) option="--$1" ;;
    *) echo "FOUT: geef aan, uit, testdata-opnieuw of testdata-weg." >&2; return 1 ;;
  esac
  bash "$(hub_task 0023-ontwikkelomgeving.sh)" "$HUB_STACK" "$option" || { echo "FOUT: servertaak 0023 $option mislukt (zie hierboven)." >&2; return 1; }
}

# ---------- migraties ----------
# Read only. Exit 10 = migrations pending; 0 = nothing to do.
remote_migrate_check() {
  need_hub
  local pending
  pending="$(pending_migrations)"
  [[ "$pending" =~ ^[0-9]+$ ]] || { echo "FOUT: openstaande migraties niet te bepalen (draait $HUB_STACK/app?)." >&2; return 1; }
  if (( pending == 0 )); then echo "De database is bij: er zijn geen migraties te draaien."; return 0; fi
  echo "Er staan $pending migratie(s) open. Die draaien via servertaak 0002 --force: back-up, proefdraai op een wegwerpkopie, migreren, herstarten, terugval bij een fout."
  return 10
}
remote_migrate_run() {
  need_hub
  HUB_UPDATE_WAIT=900 bash "$(hub_task 0002-stack-bijwerken.sh)" "$HUB_STACK" --force || { echo "FOUT: migreren is mislukt; zie de uitvoer hierboven." >&2; return 1; }
  local pending
  pending="$(pending_migrations)"
  [[ "$pending" == 0 ]] || { echo "FOUT: er staan nog ${pending:-?} migratie(s) open." >&2; return 1; }
  echo "Klaar: de database is bij."
}

# ---------- pitr ----------
need_pitr() { [[ -f "$APP_DIR/pitr-restore.sh" ]] || { echo "FOUT: $APP_DIR/pitr-restore.sh ontbreekt; draai eerst de servertaken (taak 024/035)." >&2; exit 1; }; }
remote_pitr_test() { need_pitr; HUB_STACK="$HUB_STACK" bash "$APP_DIR/pitr-restore.sh" test; }
# Read only: what a real restore would use. Exit 10 = ready to restore.
remote_pitr_herstel_check() { # [time]
  need_pitr
  local newest oldest
  newest="$(newest_age "$APP_DIR/backups/basebackup" 'base-*.tar.gz.enc')"
  oldest="$(find "$APP_DIR/backups/basebackup" -maxdepth 1 -name 'base-*.tar.gz.enc' -printf '%T@\n' 2>/dev/null | sort -n | head -n1)"
  [[ -n "$newest" ]] || { echo "FOUT: er is geen basisback-up; herstel tot op een moment is niet mogelijk." >&2; return 1; }
  echo "Herstel tot: ${1:-het laatste WAL-archief} (Nederlandse tijd). Nieuwste basisback-up: ${newest#* } (${newest%% *} uur oud)."
  echo "Oudste moment dat zo te herstellen is: $(TZ=Europe/Amsterdam date -d "@${oldest%%.*}" '+%Y-%m-%d %H:%M'). Voor een eerder moment: zet een back-up terug in de app (Beheer > Systeem > Back-ups)."
  echo "Laatste proef: $(json_field "$APP_DIR/update/status/pitr-test.json" state) $(json_field "$APP_DIR/update/status/pitr-test.json" finishedAt)"
  return 10
}
remote_pitr_herstel_run() { # [time]
  need_pitr
  if [[ -n "${1:-}" ]]; then HUB_STACK="$HUB_STACK" bash "$APP_DIR/pitr-restore.sh" apply --target "$1" --yes
  else HUB_STACK="$HUB_STACK" bash "$APP_DIR/pitr-restore.sh" apply --yes; fi
}
# ---------- servertaken (openstaand) ----------
# All tasks in run order (013 before 012: staging needed a lot of free disk). An id never changes and never goes: the
# ledger on the server remembers ids. A task that no longer applies becomes a no-op ("Taak vervallen").
HOST_TASK_IDS=(
  001-app-update-opnieuw-inrichten
  002-hersteltest-back-up-inrichten
  003-hersteltest-script-bijwerken
  004-pg-back-up-script-herstellen
  005-hersteltest-app-controle
  006-database-grootte-en-indexgebruik
  007-hersteltest-drive-app-controle
  008-vertrouwde-proxy-instellen
  009-update-script-stopt-bij-mislukte-back-up
  010-back-up-integriteitscontrole
  011-image-handtekening-controleren
  013-schijf-apps01-vergroten
  012-staging-op-apps01-inrichten
  014-staging-alias-botsing-herstellen
  015-staging-opnieuw-proberen
  016-staging-verwijderen
  017-dump-voor-update-en-leeftijd-bewaken
  018-update-wacht-op-migratie
  019-geheimen-en-handtekening-afschermen
  020-hersteltest-tweestaps
  021-aparte-databaserol
  022-update-back-up-zonder-draaiende-app
  023-uitrolvenster-en-migratie-proefrun
  024-wal-archivering-inrichten
  025-proefomgeving-nieuwe-stack
  026-proefomgeving-oude-app-bijwerken
  027-overstap-nieuwe-app
  028-nieuwe-app-updaten-vanuit-de-app
  029-nieuwe-app-updaten-herstellen
  030-schijfruimte-terugwinnen
  031-webshop-testpagina-vue
  032-back-ups-herstel-en-hersteltest
  033-schijfruimte-en-veilig-updaten
  034-oude-app-verwijderen
  035-oud-schema-verwijderen
  036-queue-meer-geheugen
  037-schijfgrens-8gb
  038-hersteltest-zonder-oude-app
  039-servertaken-audit-herstel
  040-servertaken-ontwikkelomgeving
  041-servertaken-zelfde-commit
  042-kaartdienst-toestaan
  043-back-ups-en-bewaking-herstellen
  044-updates-zonder-wachttijd
  045-servertaken-livegang
  046-updates-zonder-onderbreking
  047-website-overnemen
  048-pakketvolging-toestaan
  049-wachtwoordcontrole-toestaan
  050-dhl-volgen-toestaan
  051-pushmeldingen-toestaan
)
HOST_TASKS_LEDGER="host-tasks.json"
# Function name of a task (dashes become underscores).
hosttask_function() { printf 'hosttask_%s' "${1//-/_}"; }
# Ids already done (from update/status/host-tasks.json; only ids in the fixed format).
ledger_done_ids() {
  grep -oE '"[0-9]{3}-[a-z0-9-]{1,80}":"[^"]*"' "$APP_DIR/update/status/$HOST_TASKS_LEDGER" 2>/dev/null | cut -d'"' -f2 || true
}
# Rewrites the ledger with the done ids (+ optionally one new one) in one go (temporary file + mv).
ledger_write() { # [new id]
  local status_dir="$APP_DIR/update/status" now_text entries="" id tmp
  mkdir -p "$status_dir"
  now_text="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  for id in $(ledger_done_ids); do
    if [[ "$id" != "${1:-}" ]]; then entries+="${entries:+,}\"$id\":\"$(ledger_time "$id")\""; fi
  done
  if [[ -n "${1:-}" ]]; then entries+="${entries:+,}\"$1\":\"$now_text\""; fi
  tmp="$(mktemp "$status_dir/.tmp.XXXXXX")"
  printf '{"done":{%s},"checkedAt":"%s"}\n' "$entries" "$now_text" > "$tmp"
  chmod 644 "$tmp"
  mv -f "$tmp" "$status_dir/$HOST_TASKS_LEDGER"
}
# Moment an id was recorded as done (empty moment -> now).
ledger_time() {
  local at
  at="$(grep -oE "\"$1\":\"[^\"]*\"" "$APP_DIR/update/status/$HOST_TASKS_LEDGER" 2>/dev/null | head -n1 | cut -d'"' -f4 || true)"
  printf '%s' "${at:-$(date -u +%Y-%m-%dT%H:%M:%SZ)}"
}
# Tasks not done yet, one id per line.
pending_host_tasks() {
  local done_ids id
  done_ids="$(ledger_done_ids)"
  for id in "${HOST_TASK_IDS[@]}"; do
    grep -qx -- "$id" <<<"$done_ids" || echo "$id"
  done
}
# The commit the tasks run from (TASKS_REF, 40 characters): a root script on the server never follows a branch.
need_tasks_ref() {
  [[ "${TASKS_REF:-}" =~ ^[0-9a-f]{40}$ ]] || { echo "FOUT: geef TASKS_REF=<volledige commit van 40 tekens> mee (het vaste commando uit de app doet dat zelf)." >&2; exit 2; }
}
# Fetches a file from the repo at TASKS_REF and checks its syntax (path in $2, target in $1).
fetch_task_file() { # <target> <path in the repo>
  local base="${TASKS_BASE:-https://raw.githubusercontent.com/danieldh00/Aquatech}"
  curl -fsSL -m 60 "$base/$TASKS_REF/$2" -o "$1" || { echo "FOUT: ophalen van $2 mislukt." >&2; return 1; }
  bash -n "$1" || { echo "FOUT: $2 is geen geldig script." >&2; return 1; }
}


# Tasks 001-010, 017-023 and 027 set up, refreshed or reconfigured the old app (update.sh, its restore tests, its database
# role, its proxy setting, statistics of its schema, the cutover from it). The old app and its scripts are gone
# (Melding: TAK-0201, TAK-0204); the new stack has its own server tasks (0002, 0006, 0007, 0009). They do nothing any more.
obsolete_old_app_task() { echo "Taak vervallen: dit hoorde bij de oude app, die is verwijderd (TAK-0201, TAK-0204)."; }
hosttask_001_app_update_opnieuw_inrichten() { obsolete_old_app_task; }
hosttask_002_hersteltest_back_up_inrichten() { obsolete_old_app_task; }
hosttask_003_hersteltest_script_bijwerken() { obsolete_old_app_task; }
hosttask_004_pg_back_up_script_herstellen() { obsolete_old_app_task; }
hosttask_005_hersteltest_app_controle() { obsolete_old_app_task; }
hosttask_006_database_grootte_en_indexgebruik() { obsolete_old_app_task; }
hosttask_007_hersteltest_drive_app_controle() { obsolete_old_app_task; }
hosttask_008_vertrouwde_proxy_instellen() { obsolete_old_app_task; }
hosttask_009_update_script_stopt_bij_mislukte_back_up() { obsolete_old_app_task; }
hosttask_010_back_up_integriteitscontrole() { obsolete_old_app_task; }
hosttask_017_dump_voor_update_en_leeftijd_bewaken() { obsolete_old_app_task; }
hosttask_018_update_wacht_op_migratie() { obsolete_old_app_task; }
hosttask_019_geheimen_en_handtekening_afschermen() { obsolete_old_app_task; }
hosttask_020_hersteltest_tweestaps() { obsolete_old_app_task; }
hosttask_021_aparte_databaserol() { obsolete_old_app_task; }
hosttask_022_update_back_up_zonder_draaiende_app() { obsolete_old_app_task; }
hosttask_023_uitrolvenster_en_migratie_proefrun() { obsolete_old_app_task; }
hosttask_027_overstap_nieuwe_app() { obsolete_old_app_task; }

# Task 013: grow the disk of apps01 after the virtual disk was enlarged in Proxmox (deploy/apps01/grow-disk.sh at the fixed
# commit): rescan, growpart, pvresize/lvextend with LVM and the file system. Safe to repeat; asks nothing.
hosttask_013_schijf_apps01_vergroten() {
  local dir rc=0
  dir="$(mktemp -d)"
  fetch_task_file "$dir/grow-disk.sh" deploy/apps01/grow-disk.sh || { rm -rf "$dir"; return 1; }
  bash "$dir/grow-disk.sh" || rc=$?
  rm -rf "$dir"
  return "$rc"
}

# Tasks 012, 014 and 015 set up or repaired the staging environment. Staging was removed (task 016), so they do nothing.
hosttask_012_staging_op_apps01_inrichten() { echo "Taak vervallen: de stagingomgeving bestaat niet meer (zie taak 016)."; }
hosttask_014_staging_alias_botsing_herstellen() { hosttask_012_staging_op_apps01_inrichten; }
hosttask_015_staging_opnieuw_proberen() { hosttask_012_staging_op_apps01_inrichten; }

# Task 016: remove the staging environment completely (deploy/apps01/remove-staging.sh at the fixed commit). Safe to repeat.
hosttask_016_staging_verwijderen() {
  local dir rc=0
  dir="$(mktemp -d)"
  fetch_task_file "$dir/remove-staging.sh" deploy/apps01/remove-staging.sh || { rm -rf "$dir"; return 1; }
  bash "$dir/remove-staging.sh" || rc=$?
  rm -rf "$dir"
  return "$rc"
}

# Task 011: install cosign (fixed version, SHA-256 known in advance); servertaak 0002 checks the image signature with it.
# COSIGN_URL, COSIGN_SHA256 and COSIGN_BIN only for the test.
COSIGN_VERSION="v3.1.4"
hosttask_011_image_handtekening_controleren() {
  local arch url sha dir bin
  case "$(uname -m)" in
    x86_64|amd64) arch=amd64; sha=424e2c97d0b45fd7a6b608a87f090f35633f4c23ece5f092d48bba11aaf4bbfa ;;
    aarch64|arm64) arch=arm64; sha=ade83b7aac62e131cacfe96d958948b2150cc9efec46a570a2649b8e27dedad2 ;;
    *) echo "FOUT: onbekende processorarchitectuur $(uname -m)." >&2; return 1 ;;
  esac
  url="${COSIGN_URL:-https://github.com/sigstore/cosign/releases/download/$COSIGN_VERSION/cosign-linux-$arch}"
  sha="${COSIGN_SHA256:-$sha}"
  bin="${COSIGN_BIN:-/usr/local/bin/cosign}"
  dir="$(mktemp -d)"
  curl -fsSL -m 300 "$url" -o "$dir/cosign" || { echo "FOUT: ophalen van cosign mislukt." >&2; rm -rf "$dir"; return 1; }
  if [[ "$(sha256sum "$dir/cosign" | cut -d' ' -f1)" != "$sha" ]]; then
    echo "FOUT: de SHA-256 van cosign klopt niet; niet geïnstalleerd." >&2; rm -rf "$dir"; return 1
  fi
  install -m 755 "$dir/cosign" "$bin"
  rm -rf "$dir"
  "$bin" version >/dev/null 2>&1 || { echo "FOUT: cosign start niet na de installatie." >&2; return 1; }
  echo "cosign $COSIGN_VERSION geïnstalleerd; servertaak 0002 controleert daarmee de handtekening van een nieuw image."
}

# Task 024 (structural gaps H-04): WAL archiving, daily base backups and the weekly point-in-time trial restore
# (deploy/apps01/wal/ + compose.wal.yml at the fixed commit). Puts everything back on a failed check. Also refreshes the
# scripts and units when archiving is on already (task 035 uses that).
hosttask_024_wal_archivering_inrichten() {
  local dir file rc=0 base="${TASKS_BASE:-https://raw.githubusercontent.com/danieldh00/Aquatech}/$TASKS_REF/deploy/apps01"
  dir="$(mktemp -d)"
  for file in wal-setup.sh wal-backup.sh pitr-restore.sh; do
    fetch_task_file "$dir/$file" "deploy/apps01/wal/$file" || { rm -rf "$dir"; return 1; }
  done
  for file in aquatech-wal-base.service aquatech-wal-base.timer aquatech-wal-status.service aquatech-wal-status.timer aquatech-wal-pitr-test.service aquatech-wal-pitr-test.timer; do
    curl -fsSL -m 60 "$base/wal/$file" -o "$dir/$file" || { echo "FOUT: ophalen van $file mislukt." >&2; rm -rf "$dir"; return 1; }
  done
  curl -fsSL -m 60 "$base/compose.wal.yml" -o "$dir/compose.wal.yml" || { echo "FOUT: ophalen van compose.wal.yml mislukt." >&2; rm -rf "$dir"; return 1; }
  SOURCE_DIR="$dir" APP_DIR="$APP_DIR" bash "$dir/wal-setup.sh" || rc=$?
  rm -rf "$dir"
  return "$rc"
}
# Tasks 025 and 026 (test environment hub-proef): obsolete. The test environment and servertaak 0003 were removed (TAK-0203).
hosttask_025_proefomgeving_nieuwe_stack() { echo "Taak vervallen: de proefomgeving bestaat niet meer (TAK-0203)."; }
hosttask_026_proefomgeving_oude_app_bijwerken() { hosttask_025_proefomgeving_nieuwe_stack; }
# Task 028: updating from the new app (Beheer > Systeem > Updates): puts the server tasks of every existing stack on the fixed
# commit (0001 only sets the repo checkout; .env and secrets stay) and sets up 0006 (directories, path unit, a timer that
# respects the switch and the rollout window, one run right away). hub-prod only when it exists.
hosttask_028_nieuwe_app_updaten_vanuit_de_app() {
  install_updaten_vanuit_de_app
}
# Installs 0006 for every existing stack, then prints the state (--diagnose). A stack that fails does not stop the others.
install_updaten_vanuit_de_app() {
  local dir rc=0 stack found=0 root="${HUB_ROOT:-/opt/aquatech-hub}"
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  # Only hub-prod: the test environment hub-proef is gone (TAK-0203), even if its folder is still on the server.
  for stack in hub-prod; do
    [[ -f "$root/$stack/.env" ]] || continue
    found=1
    bash "$dir/0001-stack-aanmaken.sh" "$stack" "$TASKS_REF" || { rc=$?; continue; }
    bash "$root/$stack/repo/ops/servertaken/0006-updaten-vanuit-de-app.sh" "$stack" --installeren || { rc=$?; continue; }
    bash "$root/$stack/repo/ops/servertaken/0006-updaten-vanuit-de-app.sh" "$stack" --diagnose || true
  done
  rm -rf "$dir"
  [[ "$found" -eq 1 ]] || { echo "FOUT: geen stack hub-prod gevonden." >&2; return 1; }
  return "$rc"
}
# Task 029: task 028 again, for the stack that did not exist (or did not work) at 028. The cutover (0004) only installs a
# timer that calls 0002 directly, without the path unit for the buttons. 0006 overwrites that timer and adds the path
# unit; the diagnosis is in the output.
hosttask_029_nieuwe_app_updaten_herstellen() {
  install_updaten_vanuit_de_app
}
# Task 030: win disk space back and keep it free. Puts the server tasks of hub-prod on the fixed commit (0001), lets 0005 fill
# the backup mirror with hard links (no second copy of the dumps), switches on 0008 (daily disk measurement for Beheer >
# Systeem > Back-ups) and removes the unused hub images right away (0008 --opruimen). Later updates clean up themselves (0002).
hosttask_030_schijfruimte_terugwinnen() {
  local dir rc=0 root="${HUB_ROOT:-/opt/aquatech-hub}" stack_dir
  stack_dir="$root/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden; draai eerst taak 027." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0005-back-ups-zichtbaar.sh" hub-prod --installeren || return 1
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0008-schijfgebruik.sh" hub-prod --installeren || return 1
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0008-schijfgebruik.sh" hub-prod --opruimen
}
# Task 031 (ADR 0154): the shop test page in Vue needs the new compose file of hub-prod (service `ssr`, internal :8082 of `web`).
# Puts the servertaken of hub-prod on the fixed commit (0001) and restarts the stack with it (0002 --force: same images, new
# compose). Waits for a running timer update instead of skipping it.
hosttask_031_webshop_testpagina_vue() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden; draai eerst taak 027." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  HUB_UPDATE_WAIT=900 bash "$stack_dir/repo/ops/servertaken/0002-stack-bijwerken.sh" hub-prod --force
}
# Task 032 (TAK-0182, ADR 0156): backups managed from the new app. Puts the servertaken of hub-prod on the fixed commit
# (0001), installs the restore test of the whole system (0007, started by 0009) and 0009 (WAL summaries on, path unit and
# timer for the schedule of Beheer > Systeem > Back-ups, first full physical backup), then prints the state.
hosttask_032_back_ups_herstel_en_hersteltest() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden; draai eerst taak 027." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0007-hersteltest-back-up.sh" hub-prod --installeren || true
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0009-back-ups-beheren.sh" hub-prod --installeren || return 1
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0009-back-ups-beheren.sh" hub-prod --diagnose || true
}
# Task 033 (TAK-0186, TAK-0187): puts the servertaken of hub-prod on the fixed commit (0001: the new 0002 with backup and
# migration dry run before an update, the disk checks in 0007/0009), shows what 0010 would remove, then installs its daily
# timer, which frees the space right away and prints free space before and after.
hosttask_033_schijfruimte_en_veilig_updaten() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden; draai eerst taak 027." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0010-schijfruimte-vrijmaken.sh" hub-prod || true
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0010-schijfruimte-vrijmaken.sh" hub-prod --installeren || return 1
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0009-back-ups-beheren.sh" hub-prod --diagnose || true
}
# Task 034 (Melding: TAK-0201): the old app (hub/) is gone from the repository. Puts hub-prod on the fixed commit (0001,
# then 0002 so the running stack drops the old master key and the take-over imports), then 0013 makes a final database
# backup and removes the old app container, its update/restore-test units and images. Database, backups, WAL, tunnel and
# the old data folder stay.
hosttask_034_oude_app_verwijderen() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden; draai eerst taak 027." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  bash "$stack_dir/repo/ops/servertaken/0002-stack-bijwerken.sh" hub-prod --force || return 1
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0013-oude-app-verwijderen.sh" hub-prod
}
# Task 035 (Melding: TAK-0204, TAK-0205): the old app's schema goes, WAL/PITR keep working on the new stack. Puts hub-prod
# on the fixed commit (0001), refreshes the WAL scripts (task 024: pitr-restore.sh now checks schema hub and stops the app
# services of hub-prod instead of the old app; a fresh base backup), runs 0014 (verified final dump of schema aquatech
# outside every clean-up, then DROP SCHEMA aquatech), and proves point-in-time recovery with a trial restore.
hosttask_035_oud_schema_verwijderen() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  hosttask_024_wal_archivering_inrichten || return 1
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0014-oud-schema-verwijderen.sh" hub-prod || return 1
  echo "Proef: herstel tot op een moment op de nieuwe stack"
  HUB_STACK=hub-prod bash "$APP_DIR/pitr-restore.sh" test
}
# Task 036 (Melding: TAK-0305): the queue container gets 512m instead of 256m for its two workers. Puts the servertaken of
# hub-prod on the fixed commit (0001: the new compose file) and restarts the stack with it (0002 --force: same images, new
# compose). Waits for a running timer update instead of skipping it.
hosttask_036_queue_meer_geheugen() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  HUB_UPDATE_WAIT=900 bash "$stack_dir/repo/ops/servertaken/0002-stack-bijwerken.sh" hub-prod --force
}

# Task 037 (Melding: TAK-0311): updates need 8 GB free instead of 20% of the disk (require_disk in lib.sh). Only puts the
# servertaken of hub-prod on the fixed commit (0001 on an existing stack changes only the repo checkout); the update timer
# uses the new lib.sh from its next run. Restarts nothing.
hosttask_037_schijfgrens_8gb() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  return "$rc"
}

# Task 038 (Melding: TAK-0315): the restore test failed on every run since the old app was removed, because it still
# passed compose.smoke.yaml (gone with TAK-0201). The update timer only swaps images, never the repo checkout, so this
# task puts the servertaken of hub-prod on the fixed commit (0001) and runs the restore test once right away (0007
# --installeren: the unit again, then one test); its outcome shows in Beheer > Systeem > Back-ups and in Bewaking.
hosttask_038_hersteltest_zonder_oude_app() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  [[ "$rc" -eq 0 ]] || return "$rc"
  echo handmatig >"$stack_dir/.hersteltest-aanleiding"
  OLD_APP_DIR="$APP_DIR" bash "$stack_dir/repo/ops/servertaken/0007-hersteltest-back-up.sh" hub-prod --installeren || true
}

# Task 039 (Melding: TAK-0329, TAK-0330): the servertaken got safer (a decrypted back-up no longer stays behind after a
# restore from the app, shared cosign check, WAL emergency restore, safer production copy). Only puts the servertaken of
# hub-prod on the fixed commit (0001 on an existing stack changes only the repo checkout). Restarts nothing.
hosttask_039_servertaken_audit_herstel() {
  local dir rc=0 stack_dir="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod"
  [[ -f "$stack_dir/.env" ]] || { echo "FOUT: geen nieuwe productiestack gevonden." >&2; return 1; }
  dir="$(mktemp -d)"
  fetch_task_file "$dir/lib.sh" ops/servertaken/lib.sh && fetch_task_file "$dir/0001-stack-aanmaken.sh" ops/servertaken/0001-stack-aanmaken.sh \
    || { rm -rf "$dir"; return 1; }
  bash "$dir/0001-stack-aanmaken.sh" hub-prod "$TASKS_REF" || rc=$?
  rm -rf "$dir"
  return "$rc"
}

# Task 040 (ADR 0167): the servertaken learn the `develop` channel (signature per channel) and the test data step, and
# 0023 arrives on the server. Only puts the servertaken of hub-prod on the fixed commit; switching apps01 to develop is a
# separate, conscious step (`servertaken.sh ontwikkelomgeving aan`). Restarts nothing.
hosttask_040_servertaken_ontwikkelomgeving() {
  hosttask_039_servertaken_audit_herstel
}

# Task 041 (Melding: TAK-0336): servertaak 0002 only starts an app and a web image of the same commit. Only puts the
# servertaken of hub-prod on the fixed commit. Restarts nothing.
hosttask_041_servertaken_zelfde_commit() {
  hosttask_039_servertaken_audit_herstel
}

# Task 042 (Melding: TAK-0364): the route service for travel time (api.heigit.org) is a new allowed host. The alias is in
# compose.yaml, so the stack needs the new checkout and one restart with it: the same steps as task 036.
hosttask_042_kaartdienst_toestaan() {
  hosttask_036_queue_meer_geheugen
}

# Task 043 (Melding: TAK-0386): the scheduler sees the host status (Bewaking checks disk, WAL and backups again), the queue
# may finish its job at an update, and the scripts for the nightly dump, the WAL status and point-in-time recovery are
# renewed. Puts hub-prod on the fixed commit and restarts the stack once with it (the steps of task 036), then installs the
# scripts from that checkout and hands the WAL status to Bewaking right away (0009 --timer).
hosttask_043_back_ups_en_bewaking_herstellen() {
  local file repo="${HUB_ROOT:-/opt/aquatech-hub}/hub-prod/repo"
  hosttask_036_queue_meer_geheugen || return 1
  for file in localdb/pg-backup.sh wal/wal-backup.sh wal/pitr-restore.sh; do
    bash -n "$repo/deploy/apps01/$file" && install -m 0755 "$repo/deploy/apps01/$file" "$APP_DIR/${file##*/}" || return 1
  done
  APP_DIR="$APP_DIR" bash "$APP_DIR/wal-backup.sh" status || return 1
  OLD_APP_DIR="$APP_DIR" bash "$repo/ops/servertaken/0009-back-ups-beheren.sh" hub-prod --timer
}

# Task 044 (Melding: TAK-0527): compose.yaml stops the page renderer and the queue at once at an update instead of after two
# minutes, 0002/0006 keep a working previous version after an update that was cut off, and 0009 reads long container logs
# right. Puts hub-prod on the fixed commit and restarts the stack once with it: the same steps as task 036.
hosttask_044_updates_zonder_wachttijd() {
  hosttask_036_queue_meer_geheugen
}

# Task 045 (Melding: TAK-0539): 0002 stops the queue before the site and measures the downtime, and 0009 reports the
# fingerprint of the master key. Puts the servertaken of hub-prod on the fixed commit and writes the backup status once.
# Restarts nothing.
hosttask_045_servertaken_livegang() {
  hosttask_039_servertaken_audit_herstel || return 1
  OLD_APP_DIR="$APP_DIR" bash "${HUB_ROOT:-/opt/aquatech-hub}/hub-prod/repo/ops/servertaken/0009-back-ups-beheren.sh" hub-prod --timer
}

# Task 046 (Melding: TAK-0624, ADR 0190): an update starts the new version next to the running one, so visitors do not notice
# it. Puts hub-prod on the fixed commit and makes that switch once: the same steps as task 036.
hosttask_046_updates_zonder_onderbreking() {
  hosttask_036_queue_meer_geheugen
}

# Task 047 (Melding: TAK-0635, ADR 0196): takes over the website from its own containers on apps01 (the test site) and shows it from the Hub too.
# Puts hub-prod on the fixed commit first. Visitors stay at the old containers until the address is switched in Cloudflare.
hosttask_047_website_overnemen() {
  if [[ ! -d "${SITE_DIR:-/opt/aquatechservice-site}" ]]; then echo "De website staat niet op deze server; niets te doen."; return 0; fi
  hosttask_039_servertaken_audit_herstel || return 1
  bash "${HUB_ROOT:-/opt/aquatech-hub}/hub-prod/repo/ops/servertaken/0031-website-overnemen.sh" hub-prod --overnemen
}

# Task 048 (Melding: TAK-0649): the service for track & trace is a new allowed host. The alias is in
# compose.yaml, so the stack needs the new checkout and one switch with it: the same steps as task 036.
hosttask_048_pakketvolging_toestaan() {
  hosttask_036_queue_meer_geheugen
}

# Task 049 (Melding: TAK-0652): the check on leaked passwords (api.pwnedpasswords.com) is a new allowed host, with its alias
# in compose.yaml: the same steps as task 036.
hosttask_049_wachtwoordcontrole_toestaan() {
  hosttask_036_queue_meer_geheugen
}

# Task 050 (Melding: TAK-0649): parcels are followed at DHL itself. api-gw.dhlparcel.nl and api-eu.dhl.com are new allowed
# hosts, the service of task 048 is gone; the aliases are in compose.yaml: the same steps as task 036.
hosttask_050_dhl_volgen_toestaan() {
  hosttask_036_queue_meer_geheugen
}

# Task 051 (Melding: TAK-0666): the push services of Apple, Google and Mozilla are new allowed hosts; the aliases are in
# compose.yaml: the same steps as task 036. Without them no push notification reaches a phone.
hosttask_051_pushmeldingen_toestaan() {
  hosttask_036_queue_meer_geheugen
}

# Shows who made the commit, when, its title and whether GitHub verifies the signature, so the confirmation after it is
# a conscious choice (everything on master runs here as root). Best effort: without an answer from GitHub only a note.
show_ref_commit() {
  local json author date title verified
  json="$(curl -fsSL -m 20 "https://api.github.com/repos/danieldh00/Aquatech/commits/$TASKS_REF" 2>/dev/null || true)"
  if [[ -z "$json" ]]; then echo "  (commitgegevens niet op te halen van GitHub; controleer de commit zelf: https://github.com/danieldh00/Aquatech/commit/$TASKS_REF)"; return 0; fi
  author="$(grep -m1 -oE '"name": *"[^"]*"' <<<"$json" | cut -d'"' -f4)"
  date="$(grep -m1 -oE '"date": *"[^"]*"' <<<"$json" | cut -d'"' -f4)"
  title="$(grep -m1 -oE '"message": *"[^"\\]*' <<<"$json" | cut -d'"' -f4)"
  verified="nee"; grep -qE '"verified": *true' <<<"$json" && verified="ja"
  echo "  commit: $title"
  echo "  door $author op $date; handtekening geverifieerd door GitHub: $verified"
  echo "  https://github.com/danieldh00/Aquatech/commit/$TASKS_REF"
}
# Shows what is pending. Exit 10 = something to do (two_step then asks for confirmation).
remote_openstaand_check() {
  local pending
  need_tasks_ref
  pending="$(pending_host_tasks)"
  if [[ -z "$pending" ]]; then
    ledger_write
    echo "Alle servertaken zijn gedaan. Niets te doen."
    return 0
  fi
  echo "Openstaande servertaken (uit commit ${TASKS_REF:0:10}):"
  show_ref_commit
  for id in $pending; do echo "  - $id"; done
  return 10
}
# Runs the pending tasks one by one and records every task that succeeds. Stops at a failure (the rest stays pending).
remote_openstaand_run() {
  local id
  need_tasks_ref
  for id in $(pending_host_tasks); do
    echo; echo "== Taak $id =="
    if "$(hosttask_function "$id")"; then
      ledger_write "$id"
      echo "Taak $id gedaan en vastgelegd."
    else
      echo "FOUT: taak $id is mislukt; de overige taken zijn niet uitgevoerd. Draai het commando opnieuw als het probleem opgelost is." >&2
      return 1
    fi
  done
  echo; echo "Alle servertaken zijn gedaan."
}


remote_main() {
  exec </dev/null
  cd "$APP_DIR" 2>/dev/null || { echo "FOUT: $APP_DIR bestaat niet op de server (zet APP_DIR)." >&2; exit 1; }
  command -v docker >/dev/null || { echo "FOUT: docker niet gevonden op de server." >&2; exit 1; }
  local action="${1:-status}"; shift || true
  case "$action" in
    status) remote_status ;;
    migraties-check) remote_migrate_check ;;
    migraties-run) remote_migrate_run ;;
    update-check) remote_update_check ;;
    update-run) remote_update_run ;;
    pitr-test) remote_pitr_test ;;
    pitr-herstel-check) remote_pitr_herstel_check "$@" ;;
    pitr-herstel-run) remote_pitr_herstel_run "$@" ;;
    ontwikkelomgeving-check) remote_ontwikkel_check "$@" ;;
    ontwikkelomgeving-run) remote_ontwikkel_run "$@" ;;
    openstaand-check) remote_openstaand_check ;;
    openstaand-run) remote_openstaand_run ;;
    *) echo "Onbekende opdracht: $action" >&2; exit 2 ;;
  esac
}

if [[ "${SERVERTAKEN_REMOTE:-}" == "1" ]]; then
  remote_main "$@"
  exit $?
fi

# =====================================================================================================================
# Part 2: runs ON THE PROXMOX HOST. Finds apps01 and runs this file there.
# =====================================================================================================================
NAME="${APPS01_NAME:-apps01}"
die() { echo "FOUT: $*" >&2; exit 1; }
usage() { sed -n '2,17p' "$0" | sed 's/^# \{0,1\}//'; exit 2; }

ARGS=()
for argument in "$@"; do
  case "$argument" in
    -y | --yes) YES=1 ;;
    -h | --help) usage ;;
    *) ARGS+=("$argument") ;;
  esac
done
ACTION="${ARGS[0]:-status}"
case "$ACTION" in
  status | migraties | update | pitr-test | pitr-herstel | openstaand | ontwikkelomgeving) ;;
  help) usage ;;
  *) usage ;;
esac
[[ $(id -u) -eq 0 ]] || die "Draai dit als root op de Proxmox-host."

# ---------- Find the guest: LXC (pct exec) or VM/host (ssh) ----------
MODE=""; GUEST_ID=""; SSH_TARGET="${APPS01_SSH:-}"
find_guest() {
  if [[ -n "$SSH_TARGET" ]]; then MODE="ssh"; return; fi
  if [[ -n "${APPS01_CTID:-}" ]]; then MODE="pct"; GUEST_ID="$APPS01_CTID"; return; fi
  if [[ -n "${APPS01_VMID:-}" ]]; then MODE="vm"; GUEST_ID="$APPS01_VMID"; return; fi
  local id
  if command -v pct >/dev/null && id="$(pct list 2>/dev/null | awk -v n="$NAME" 'NR>1 && $NF==n {print $1; exit}')" && [[ -n "$id" ]]; then
    MODE="pct"; GUEST_ID="$id"; return
  fi
  if command -v qm >/dev/null && id="$(qm list 2>/dev/null | awk -v n="$NAME" 'NR>1 && $2==n {print $1; exit}')" && [[ -n "$id" ]]; then
    MODE="vm"; GUEST_ID="$id"; return
  fi
  MODE="ssh"; SSH_TARGET="root@$NAME"   # not found in Proxmox: a plain host via ssh
}
find_guest

if [[ "$MODE" == "vm" ]]; then
  if [[ -z "$SSH_TARGET" ]]; then
    if getent hosts "$NAME" >/dev/null 2>&1; then
      SSH_TARGET="root@$NAME"
    else
      ip="$(qm guest cmd "$GUEST_ID" network-get-interfaces 2>/dev/null | python3 -c '
import json, sys
for nic in json.load(sys.stdin):
    for addr in nic.get("ip-addresses", []):
        ip = addr.get("ip-address", "")
        if addr.get("ip-address-type") == "ipv4" and not ip.startswith(("127.", "169.254.")):
            print(ip); sys.exit(0)
' || true)"
      [[ -n "$ip" ]] || die "VM $GUEST_ID ($NAME) is niet te bereiken: geen DNS-naam en geen IP via de guest agent. Zet APPS01_SSH=root@<ip>."
      SSH_TARGET="root@$ip"
    fi
  fi
  MODE="ssh"
fi

SSH_OPTS=(-o ServerAliveInterval=30 -o ServerAliveCountMax=20 -o ConnectTimeout=15)
# When the ssh user is not root (e.g. APPS01_SSH=daniel@apps01), every command runs via sudo without password.
SUDO=()
if [[ "$MODE" == "ssh" && "$SSH_TARGET" == *@* && "${SSH_TARGET%%@*}" != "root" ]]; then SUDO=(sudo -n); fi
# Runs this file on the server with a command (the file goes along on stdin).
remote() { # <command> [arguments...]
  local environment=(SERVERTAKEN_REMOTE=1 "APP_DIR=$APP_DIR")
  [[ -n "${HUB_ROOT:-}" ]] && environment+=("HUB_ROOT=$HUB_ROOT")
  [[ -n "${TASKS_REF:-}" ]] && environment+=("TASKS_REF=$TASKS_REF")
  [[ -n "${WAL_GAP:-}" ]] && environment+=("WAL_GAP=$WAL_GAP")
  if [[ "$MODE" == "pct" ]]; then
    pct exec "$GUEST_ID" -- env "${environment[@]}" bash -s -- "$@" <"$0"
  else
    local command_line
    printf -v command_line '%q ' "${SUDO[@]}" env "${environment[@]}" bash -s -- "$@"
    # shellcheck disable=SC2029  # on purpose: the command is built here and runs on the server
    ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "$command_line" <"$0"
  fi
}

# Asks for confirmation (not with --yes/YES=1). Without a terminal and without --yes: stop.
confirm() { # <text>
  [[ "${YES:-}" == "1" ]] && return 0
  echo
  echo -e "$1"
  local answer
  printf "Typ 'ja' om door te gaan: " >&2
  { read -r answer </dev/tty; } 2>/dev/null || die "Geen terminal om te bevestigen; gebruik --yes."
  [[ "$answer" == "ja" ]] || { echo "Afgebroken; niets veranderd."; exit 0; }
}

if [[ "$MODE" == "pct" ]]; then echo "Server: LXC $GUEST_ID ($NAME), via pct exec"; else echo "Server: $SSH_TARGET, via ssh"; fi

# Runs the check and (after confirmation) the run. Check exit 10 = something to do.
two_step() { # <name> <confirmation text> [arguments...]
  local name="$1" question="$2" code=0
  shift 2
  remote "$name-check" "$@" || code=$?
  case "$code" in
    0) exit 0 ;;
    10) ;;
    *) exit "$code" ;;
  esac
  confirm "$question"
  remote "$name-run" "$@"
}

case "$ACTION" in
  status) remote status ;;
  migraties) two_step migraties "Na een back-up en een proefdraai op een wegwerpkopie draaien de migraties en herstart de app (servertaak 0002 --force); lukt het niet, dan gaat de vorige versie terug." ;;
  openstaand) two_step openstaand "De openstaande servertaken worden nu uitgevoerd (ze staan hierboven; de app kan daarbij even herstarten). Elke gelukte taak wordt vastgelegd." ;;
  update) two_step update "De app wordt na een back-up en een proefdraai van de migraties bijgewerkt naar de nieuwste build (servertaak 0002). Lukt het niet, dan gaat de vorige versie terug." ;;
  pitr-test) remote pitr-test ;;
  ontwikkelomgeving)
    case "${ARGS[1]:-}" in
      aan) question="apps01 gaat branch develop volgen (nieuwste ontwikkelwerk, nog niet getest) en krijgt testdata (TEST-nummers, @example.test). De app herstart even. Echte data en accounts blijven staan." ;;
      uit) question="apps01 gaat weer master volgen en vult geen testdata meer aan. De app herstart even. Bestaande testdata blijft staan (weg: ontwikkelomgeving testdata-weg)." ;;
      testdata-opnieuw) question="De testdata (TEST-nummers) en alles wat tijdens het testen erop is gemaakt (retouren, creditfacturen, zendingen) wordt weggehaald en vers opgebouwd. Echte data en accounts blijven staan." ;;
      testdata-weg) question="De testdata (TEST-nummers) en alles wat tijdens het testen erop is gemaakt, wordt weggehaald. Echte data en accounts blijven staan." ;;
      *) die "Geef: ontwikkelomgeving aan|uit|testdata-opnieuw|testdata-weg" ;;
    esac
    two_step ontwikkelomgeving "$question" "${ARGS[1]}" ;;
  pitr-herstel)
    [[ "${#ARGS[@]}" -le 2 ]] || die "Geef de tijd als één argument tussen aanhalingstekens, bijv. pitr-herstel \"2026-12-19 08:30\"."
    two_step pitr-herstel "LET OP: dit vervangt de HELE database door de stand van ${ARGS[1]:-het laatste WAL-archief}. Alles wat daarna is ingevoerd, is uit de app weg. De app is tijdens het herstel niet bereikbaar. De huidige database blijft bewaard als pgdata.voor-pitr-<tijd>." "${ARGS[@]:1}" ;;
esac
