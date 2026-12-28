#!/usr/bin/env bash
# Servertaak 0009 — backups managed from the new app (Beheer > Systeem > Back-ups, TAK-0182, ADR 0156).
# Doel:      the backup schedule, "Nu back-up maken", full restore and per-record restore of the new app, with the same
#            file link as updates (servertaak 0006):
#              <stack>/update/request/  (the app writes: back-up-schema.json = schedule, back-up-aanvraag.json = one
#                                        request, herstelbestanden/<uuid>.dump.enc = an uploaded or Drive backup)
#              <stack>/update/status/   (this task writes: back-ups.json, herstel.json, herstelbron.json; app reads only)
#            Physical backups are PostgreSQL 17 incremental backups (summarize_wal = on, pg_basebackup --incremental,
#            pg_combinebackup): one full backup per week starts a chain, every day an incremental one on top. They are
#            encrypted with the master key (like the nightly dumps of pg-backup.sh, which stay) and kept in
#            <stack>/fysiek (root only). The weekly restore test itself is servertaak 0007; this task starts it on the
#            schedule from the app or on "Nu testen".
#            Full restore touches schema hub only (never the old app's schema): safety dump, stop app/queue/scheduler,
#            rename hub to hub_voor_herstel_<stamp>, restore, rights of role app copied, cache and job queue emptied,
#            migrate + start (compose up --wait). Any failure puts the previous schema back. The previous schema is kept
#            7 days. Per-record restore: the chosen backup is restored as the read-only schema hub_herstelbron (4 hours).
# Gebruik:   sudo ops/servertaken/0009-back-ups-beheren.sh <hub-prod|stack with its own database> [--installeren|--aanvraag|--timer|--diagnose]
#            With BACKUP_CHAIN=off (the VPS, ADR 0165, set by servertaak 0021) there is no incremental chain: only the
#            weekly full backup, which is the base backup for WAL replay; only the newest stays local and servertaak 0021
#            hands it to the Drive copy. The restore test then runs on the home Proxmox (servertaak 0022), not here.
#              --installeren  directories, summarize_wal on, units hub-back-up-aanvraag.path (on a request) and
#                             hub-back-ups.timer (every 15 minutes), 0007's own timer off (this task schedules it), one run.
#              --aanvraag     called by the path unit: handles back-up-aanvraag.json (removed first)
#              --timer        called by the timer: schedule (full/incremental/restore test), clean-up, status
#              --diagnose     read only: units, last log lines, chains, status files
#              --noodherstel <file>  disaster recovery on a rebuilt server (docs/noodherstel-nieuwe-stack.md, TAK-0187):
#                             the full restore from an encrypted dump file (with its .hmac next to it when there is
#                             one), the same steps as "terugzetten" in the app
#              --noodherstel-wal <map>  disaster recovery to the last archived WAL file (ADR 0165, TAK-0329), only for a
#                             stack with its own database (DB_MODE=eigen: the VPS or a rebuilt server). <map> holds
#                             the files downloaded from Google Drive: the newest base-*.tar.enc and every wal-*.gz.enc
#                             after it, each with its .hmac. Checks all of them with the master key, makes a safety
#                             dump when the database runs, stops the stack, keeps the current data in a second Docker
#                             volume (<stack>_db_voor_herstel_<stamp>), puts the base backup in the database volume,
#                             replays the WAL to the end in a container without network, sets the role passwords of
#                             this stack and starts the stack (migrations included). A failure puts the kept data back.
# Vereist:   root; docker, openssl, flock, tar; PostgreSQL 17 in the production container; servertaken 0001, 0004, 0005
#            and 0006 done; the master key in OLD_APP_DIR/secrets/master-key.
# Duur:      a full backup takes minutes (size of the cluster); a restore minutes plus the app start.
# Idempotent: yes. Nothing in the request directory is trusted: no symlinks, small files, names checked against the
#            files this task lists itself, ids in uuid form, an upload at most MAX_UPLOAD_BYTES.
# Terugdraaien: `systemctl disable --now hub-back-up-aanvraag.path hub-back-ups.timer`, the units in /etc/systemd/system
#            removed, 0007 --installeren again (puts its own Sunday timer back). <stack>/fysiek can be removed;
#            `ALTER SYSTEM RESET summarize_wal` turns the WAL summaries off.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
require_backup_stack
MODE="${2:-}"
[[ "$MODE" =~ ^(--installeren|--aanvraag|--timer|--diagnose|--noodherstel|--noodherstel-wal)$ ]] || die "geef --installeren, --aanvraag, --timer, --diagnose, --noodherstel <bestand> of --noodherstel-wal <map>"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl flock tar sha256sum
# A stack with its own PostgreSQL (DB_MODE=eigen: the VPS or a rebuilt server) uses <stack>-db-1 (back-up-lib.sh).
source "$(dirname "$0")/back-up-lib.sh"

TASK_DIR="$(cd "$(dirname "$0")" && pwd)"
POLICY="$REQUEST_DIR/back-up-schema.json"
REQUEST="$REQUEST_DIR/back-up-aanvraag.json"
TRIGGER_FILE="$STACK_DIR/.hersteltest-aanleiding"
SCRATCH_SCHEMA="${SCHEMA}_herstelbron"
SCRATCH_HOURS="${SCRATCH_HOURS:-4}"
KEEP_PREVIOUS_DAYS="${KEEP_PREVIOUS_DAYS:-7}"
HEALTHY_WAIT_SEC="${HEALTHY_WAIT_SEC:-600}"
UNITS="${SYSTEMD_DIR:-/etc/systemd/system}"

# Defaults of the schedule (the same as BackupSchedule::DEFAULTS in the app).
DEFAULT_FULL_DAY=0; DEFAULT_FULL_TIME=02:00; DEFAULT_INCREMENTAL_TIME=02:00; DEFAULT_KEEP_CHAINS=4
DEFAULT_TEST_DAY=0; DEFAULT_TEST_TIME=04:30

ensure_dirs() {
  install -d -m 0755 "$UPDATE_DIR" "$STATUS_DIR"
  install -d -m 2770 "$REQUEST_DIR" "$FILES_DIR"
  chgrp "$APP_GID" "$REQUEST_DIR" "$FILES_DIR" || log "LET OP: groep van update/request niet gezet; de app kan dan geen aanvragen schrijven"
  install -d -m 0700 "$PHYS_DIR"
}

# A schedule value from the app's policy file, checked; the default when missing or wrong.
policy_value() { # <key> <default> <pattern>
  local value=""
  if [ -f "$POLICY" ] && [ ! -L "$POLICY" ] && [ "$(stat -c %s "$POLICY")" -le 4096 ]; then value="$(json_value "$POLICY" "$1")"; fi
  [[ "$value" =~ $3 ]] && printf '%s' "$value" || printf '%s' "$2"
}

# Epoch of a local (Europe/Amsterdam) stamp YYYYMMDD-HHMMSS.
stamp_epoch() { TZ=Europe/Amsterdam date -d "${1:0:4}-${1:4:2}-${1:6:2} ${1:9:2}:${1:11:2}:${1:13:2}" +%s 2>/dev/null || echo 0; }

# The most recent moment (epoch) at <clock> on weekday <day> (0 = Sunday; 7 = every day) that is not in the future.
last_moment() { # <day 0-7> <HH:MM>
  local offset day candidate now
  now="$(date +%s)"
  for offset in 0 1 2 3 4 5 6 7; do
    day="$(TZ=Europe/Amsterdam date -d "-$offset day" +%Y-%m-%d)"
    if [ "$1" != 7 ] && [ "$(TZ=Europe/Amsterdam date -d "$day" +%w)" != "$1" ]; then continue; fi
    candidate="$(TZ=Europe/Amsterdam date -d "$day $2" +%s)"
    (( candidate <= now )) && { printf '%s' "$candidate"; return 0; }
  done
  printf '0'
}

# back-ups.json: the chains with their backups, the last run and whether WAL summaries are on.
write_backups_status() { # [state] [message] [kind] [seconds]
  local chains="" chain rel backups name size summarize
  while read -r chain; do
    [ -n "$chain" ] || continue
    backups=""
    while read -r rel; do
      [ "${rel%%/*}" = "$chain" ] || continue
      name="${rel#*/}"; size="$(stat -c %s "$PHYS_DIR/$rel/data.tar.enc" 2>/dev/null || echo 0)"
      backups+="${backups:+,}{\"id\":\"$rel\",\"kind\":\"${name##*-}\",\"made_at\":\"$(date -u -d "@$(stamp_epoch "${name:0:15}")" +%Y-%m-%dT%H:%M:%SZ)\",\"size\":$size}"
    done < <(list_physical)
    chains+="${chains:+,}{\"id\":\"$chain\",\"backups\":[$backups]}"
  done < <(list_physical | cut -d/ -f1 | sort -ru)
  summarize="$(prod_psql -c "SHOW summarize_wal" 2>/dev/null | head -n1)"
  local last=""
  if [ -n "${1:-}" ]; then
    last="{\"state\":\"$1\",\"message\":\"$(json_text "${2:-}")\",\"kind\":\"${3:-}\",\"seconds\":${4:-0},\"at\":\"$(now_utc)\"}"
  elif [ -f "$STATUS_DIR/back-ups.json" ]; then
    last="$(grep -o '"last":{[^}]*}' "$STATUS_DIR/back-ups.json" | head -n1 | sed 's/^"last"://')"
  fi
  # Free space and the expected size of the next backups, for the disk warning in Bewaking (Melding: TAK-0186).
  local free total space
  free="$(disk_kb "$PHYS_DIR" avail)"; total="$(disk_kb "$PHYS_DIR" total)"
  [[ "$free" =~ ^[0-9]+$ ]] || free=0
  [[ "$total" =~ ^[0-9]+$ ]] || total=0
  space="{\"free_mb\":$(( free / 1024 )),\"total_mb\":$(( total / 1024 )),\"next_full_mb\":$(( $(estimate_backup_kb volledig) / 1024 )),\"next_incremental_mb\":$(( $(estimate_backup_kb incrementeel) / 1024 ))}"
  write_status back-ups.json "{\"chains\":[$chains],\"last\":${last:-null},\"space\":$space,\"summarize_wal\":$([ "$summarize" = on ] && echo true || echo false),\"checked_at\":\"$(now_utc)\"}"
}

# Makes one physical backup with a lock, records the outcome and prunes old chains.
run_backup() { # <volledig|incrementeel>
  local started rc=0
  exec 8>"$STACK_DIR/.back-up.lock"
  flock -n 8 || { log "er loopt al een back-up"; return 0; }
  prod_healthy || { write_backups_status mislukt "De database draait niet (healthy); geen back-up gemaakt." "$1" 0; return 1; }
  started="$(date +%s)"
  # Never fill the disk: a full disk stops PostgreSQL for both apps (Melding: TAK-0186).
  SPACE_ERROR=""
  if ! enough_space_for "$(estimate_backup_kb "$1")" "$PHYS_DIR" "een $1 back-up"; then
    log "back-up overgeslagen: $SPACE_ERROR"
    write_backups_status overgeslagen "Back-up overgeslagen: $SPACE_ERROR. Maak ruimte (servertaak 0010)." "$1" 0
    flock -u 8
    return 1
  fi
  BACKUP_ERROR=""; BACKUP_MADE=""
  take_physical_backup "$1" || rc=1
  if [ "$rc" = 0 ]; then
    log "back-up gemaakt: $BACKUP_MADE"
    if [ "$BACKUP_CHAIN" = off ]; then
      prune_chains 1
      publish_base || log "LET OP: basisback-up niet klaargezet voor de Drive-kopie"
    else
      prune_chains "$(policy_value keepChains "$DEFAULT_KEEP_CHAINS" '^([1-9]|1[0-2])$')"
    fi
    write_backups_status geslaagd "Back-up $BACKUP_MADE gemaakt." "${BACKUP_MADE##*-}" $(( $(date +%s) - started ))
  else
    log "back-up mislukt: $BACKUP_ERROR"
    write_backups_status mislukt "Back-up mislukt: $BACKUP_ERROR" "$1" $(( $(date +%s) - started ))
  fi
  flock -u 8
  return "$rc"
}

# Bewaking in the app reads <stack>/update/status only. The WAL archive, base backup and weekly point-in-time trial of a
# shared database server (apps01, deploy/apps01/wal) report in the directory of that server: hand their two status files
# on (Melding: TAK-0386). Without them (a stack with its own database) there is nothing to hand on.
hand_on_server_status() {
  local name file from="$OLD_APP_DIR/update/status"
  [ -d "$from" ] && [ -d "$STATUS_DIR" ] && ! [ "$from" -ef "$STATUS_DIR" ] || return 0
  for name in wal-archive.json pitr-test.json; do
    file="$from/$name"
    if [ -f "$file" ] && [ ! -L "$file" ] && [ "$(stat -c %s "$file")" -le 8192 ]; then write_status "$name" "$(cat "$file")"
    else rm -f "$STATUS_DIR/$name"; fi
  done
}

# Starts the restore test of servertaak 0007 in the background (its own unit, its own lock).
start_restore_test() { # <gepland|handmatig>
  printf '%s\n' "$1" >"$TRIGGER_FILE"
  systemctl start --no-block hub-hersteltest.service || log "hersteltest starten mislukt (servertaak 0007 geïnstalleerd?)"
}

# Drops schemas left by earlier restores when they are old enough, and removes stale uploaded files.
clean_up() {
  local name stamp epoch now
  now="$(date +%s)"
  while read -r name; do
    [[ "$name" =~ ^${SCHEMA}_voor_herstel_([0-9]{8}_[0-9]{6})$ ]] || continue
    stamp="${BASH_REMATCH[1]/_/-}"; epoch="$(stamp_epoch "$stamp")"
    (( now - epoch > KEEP_PREVIOUS_DAYS * 86400 )) || continue
    prod_psql -c "DROP SCHEMA \"$name\" CASCADE" >/dev/null 2>&1 && log "vorig schema $name opgeruimd"
  done < <(prod_psql -c "SELECT nspname FROM pg_namespace WHERE nspname LIKE '${SCHEMA}_voor_herstel_%'" 2>/dev/null)
  if [ -f "$STATUS_DIR/herstelbron.json" ] && [ "$(json_value "$STATUS_DIR/herstelbron.json" state)" = open ]; then
    epoch="$(date -d "$(json_value "$STATUS_DIR/herstelbron.json" expires_at)" +%s 2>/dev/null || echo 0)"
    (( epoch > now )) || close_scratch "De kopie is na $SCRATCH_HOURS uur automatisch gesloten."
  fi
  [ -d "$FILES_DIR" ] && find "$FILES_DIR" -maxdepth 1 -type f -mmin +1440 -delete 2>/dev/null || true
}

close_scratch() { # <message>
  prod_psql -c "DROP SCHEMA IF EXISTS \"$SCRATCH_SCHEMA\" CASCADE" >/dev/null 2>&1 || true
  write_status herstelbron.json "{\"state\":\"dicht\",\"message\":\"$(json_text "$1")\",\"at\":\"$(now_utc)\"}"
}

# ---------- full restore ----------
RESTORE_STEPS=""
restore_status() { # <state> <step> <message>
  write_status herstel.json "{\"state\":\"$1\",\"step\":\"$2\",\"request_id\":\"$REQUEST_ID\",\"source\":\"$SOURCE_KIND\",\"backup\":\"$(json_text "$SOURCE_LABEL")\",\"started_at\":\"$STARTED_AT\",\"finished_at\":\"$([ "$1" = bezig ] || now_utc)\",\"message\":\"$(json_text "$3")\",\"safety_backup\":\"${SAFETY_NAME:-}\",\"previous_schema\":\"${PREVIOUS_SCHEMA:-}\",\"steps\":[${RESTORE_STEPS}]}"
}
STEP_STARTED=0
step_begin() { STEP_STARTED="$(date +%s)"; restore_status bezig "$1" "$2"; }
step_done() { RESTORE_STEPS+="${RESTORE_STEPS:+,}{\"name\":\"$1\",\"seconds\":$(( $(date +%s) - STEP_STARTED )),\"ok\":$2}"; }

# Puts the previous schema back after a failed restore and starts the app again. The message says what really happened:
# with a schema that could not go back the app stays stopped and the name of the kept schema stays in the status.
rollback_restore() { # <message>
  log "terugdraaien: $1"
  local outcome="De vorige stand draait weer; er is niets veranderd."
  compose stop app queue scheduler >/dev/null 2>&1 || true
  # One statement string = one transaction: the restored schema only goes when the previous one takes its place.
  if [ -n "${PREVIOUS_SCHEMA:-}" ] \
    && ! prod_psql -c "DROP SCHEMA IF EXISTS \"$SCHEMA\" CASCADE; ALTER SCHEMA \"$PREVIOUS_SCHEMA\" RENAME TO \"$SCHEMA\";" >/dev/null 2>&1; then
    log "LET OP: vorig schema $PREVIOUS_SCHEMA kon niet terug; staat er nog"
    restore_status mislukt klaar "$1 De vorige stand kon NIET worden teruggezet; die staat nog in schema $PREVIOUS_SCHEMA. De app is gestopt."
    exit 1
  fi
  PREVIOUS_SCHEMA=""
  compose up -d --wait --wait-timeout "$HEALTHY_WAIT_SEC" >/dev/null 2>&1 \
    || { log "LET OP: app start niet na terugdraaien"; outcome="De vorige gegevens staan terug, maar de app startte niet."; }
  restore_status mislukt klaar "$1 $outcome"
  exit 1
}

full_restore() {
  local work stamp
  STARTED_AT="$(now_utc)"; SAFETY_NAME=""; PREVIOUS_SCHEMA=""
  work="$(mktemp -d "$STACK_DIR/.herstel-XXXXXX")"; chmod 700 "$work"
  # The path is filled in now: the trap runs when the (sub)shell ends, after this local is gone; with the name in
  # the trap the decrypted backup stayed behind after a successful run (Melding: TAK-0329).
  # shellcheck disable=SC2064
  trap "rm -rf '$work'" EXIT
  # No update or restore test at the same time.
  exec 9>"$STACK_DIR/.update.lock"
  flock -w 900 9 || { restore_status mislukt klaar "Er loopt een update; probeer het later opnieuw."; exit 1; }

  step_begin controleren "Back-up controleren…"
  prod_healthy || { step_done controleren false; restore_status mislukt klaar "De database draait niet (healthy)."; exit 1; }
  SPACE_ERROR=""
  enough_space_for "$(estimate_source_kb "$SOURCE_KIND" "$SOURCE_NAME")" "$STACK_DIR" "het terugzetten" \
    || { step_done controleren false; restore_status mislukt klaar "Er is niets teruggezet: $SPACE_ERROR."; exit 1; }
  materialize_dump "$SOURCE_KIND" "$SOURCE_NAME" "$work" || { step_done controleren false; restore_status mislukt klaar "$SOURCE_ERROR"; exit 1; }
  step_done controleren true

  step_begin veiligheidsback-up "Veiligheidsback-up van de huidige stand…"
  SAFETY_NAME="$(safety_dump)" || { step_done veiligheidsback-up false; restore_status mislukt klaar "De veiligheidsback-up mislukte; er is niets teruggezet."; exit 1; }
  step_done veiligheidsback-up true

  step_begin onderhoud "App stoppen (onderhoud)…"
  compose stop app queue scheduler >/dev/null 2>&1 || { step_done onderhoud false; compose up -d >/dev/null 2>&1; restore_status mislukt klaar "De app kon niet worden gestopt; er is niets teruggezet."; exit 1; }
  step_done onderhoud true

  step_begin terugzetten "Database terugzetten…"
  stamp="$(TZ=Europe/Amsterdam date +%Y%m%d_%H%M%S)"
  PREVIOUS_SCHEMA="${SCHEMA}_voor_herstel_$stamp"
  prod_psql -c "ALTER SCHEMA \"$SCHEMA\" RENAME TO \"$PREVIOUS_SCHEMA\"" >/dev/null 2>&1 || { PREVIOUS_SCHEMA=""; step_done terugzetten false; rollback_restore "Het huidige schema kon niet opzij worden gezet."; }
  RESTORE_ERROR=""
  restore_into_schema "$work" "$SCHEMA" "$PREVIOUS_SCHEMA" false || { step_done terugzetten false; rollback_restore "Terugzetten mislukte: $RESTORE_ERROR."; }
  # Continue where the backup left off: stale cache entries and jobs that already ran after the backup are dropped.
  # Sessions stay, so nobody is logged out by the restore itself.
  prod_psql -c "DO \$\$ DECLARE name text; BEGIN FOREACH name IN ARRAY ARRAY['cache', 'cache_locks', 'jobs'] LOOP
      IF to_regclass(format('%I.%I', '$SCHEMA', name)) IS NOT NULL THEN EXECUTE format('TRUNCATE %I.%I', '$SCHEMA', name); END IF; END LOOP; END \$\$;" >/dev/null 2>&1 \
    || log "LET OP: cache/jobs leegmaken mislukt"
  step_done terugzetten true

  step_begin opstarten "Migraties en app starten…"
  # `up` runs the one-off `migrate` first: a backup of an older version is brought up to date.
  compose up -d --wait --wait-timeout "$HEALTHY_WAIT_SEC" >/dev/null 2>"$work/up.err" || { step_done opstarten false; rollback_restore "De app startte niet gezond op de teruggezette database."; }
  step_done opstarten true
  restore_status geslaagd klaar "Teruggezet uit $SOURCE_LABEL. Veiligheidsback-up: $SAFETY_NAME. De vorige stand blijft $KEEP_PREVIOUS_DAYS dagen bewaard als $PREVIOUS_SCHEMA."
  log "volledig teruggezet uit $SOURCE_LABEL"
}

# ---------- disaster recovery from base backup + WAL (ADR 0165, Melding: TAK-0329) ----------
# The nightly dump loses up to a day; the base backup plus the archived WAL on Google Drive goes to the last WAL file
# (at most ARCHIVE_TIMEOUT of servertaak 0021 old). Same steps as the weekly replay test on the Proxmox (0022), but
# into the database volume of this stack. Only DB_MODE=eigen: next to the old app the server's own PITR applies.
WAL_RESTORE_WAIT_SEC="${WAL_RESTORE_WAIT_SEC:-3600}"
RECOVERY_MARK='# --- noodherstel-wal (servertaak 0009): tijdelijke herstelinstellingen ---'

# Runs a short shell command as root in a container of the database image with the given volumes, without network.
volume_shell() { # <command> <docker -v args...>
  local command="$1"; shift
  docker run --rm -i --network none "$@" "$(pg_image)" sh -c "$command"
}

wal_next() { # <segment name>: the name of the segment after it on the same timeline (16 MB segments: 256 per log file)
  [[ "${1:-}" =~ ^[0-9A-F]{24}$ ]] || return 0
  local log=$((16#${1:8:8})) seg=$((16#${1:16:8} + 1))
  [ "$seg" -le 255 ] || { seg=0; log=$((log + 1)); }
  printf '%s%08X%08X' "${1:0:8}" "$log" "$seg"
}

wal_restore() { # <directory>
  local source_dir="$1" work base="" segment name plain expected count=0 last="" volume previous stamp temp="hub-walherstel-$$" need recovering=t deadline
  STARTED_AT="$(now_utc)"; SAFETY_NAME=""; PREVIOUS_SCHEMA=""
  work="$(mktemp -d "$STACK_DIR/.herstel-XXXXXX")"; chmod 700 "$work"
  # Values filled in now: the trap runs when the subshell ends, after these locals are gone.
  # shellcheck disable=SC2064
  trap "docker rm -f '$temp' >/dev/null 2>&1; rm -rf '$work'" EXIT
  exec 9>"$STACK_DIR/.update.lock"
  flock -w 900 9 || { restore_status mislukt klaar "Er loopt een update; probeer het later opnieuw."; exit 1; }

  step_begin controleren "Basisback-up en WAL controleren…"
  base="$(find "$source_dir" -maxdepth 1 -type f -name 'base-*.tar.enc' -printf '%f\n' 2>/dev/null | sort | tail -n1)"
  if ! [[ "$base" =~ $BASE_OUT_RE ]]; then
    step_done controleren false; restore_status mislukt klaar "Geen basisback-up (base-….tar.enc) in de map."; exit 1
  fi
  SOURCE_LABEL="$(json_text "Noodherstel met WAL: $base")"
  segment="${base%.tar.enc}"; segment="${segment##*-}"
  check_mac "$source_dir/$base" || { step_done controleren false; restore_status mislukt klaar "De basisback-up klopt niet met zijn .hmac (of het .hmac ontbreekt)."; exit 1; }
  install -d -m 0700 "$work/wal"
  while read -r name; do
    [[ "$name" =~ $WAL_OUT_RE ]] || continue
    plain="${name#wal-}"; plain="${plain%.gz.enc}"
    # Segments from the first one the base backup needs, and every timeline history file.
    [[ "$plain" == *.history || ! "${plain:0:24}" < "$segment" ]] || continue
    if ! check_mac "$source_dir/$name" || ! decrypt_file "$source_dir/$name" 2>/dev/null | gzip -dc >"$work/wal/$plain" 2>/dev/null; then
      step_done controleren false; restore_status mislukt klaar "WAL-bestand $name klopt niet met zijn .hmac of is niet te ontsleutelen."; exit 1
    fi
    [[ "$plain" =~ ^[0-9A-F]{24}$ ]] || continue
    # A hole in the row of segments ends the replay there: everything after it would be lost without a word. Refuse,
    # unless WAL_GAP=toestaan says to restore up to the hole (a new timeline starts a new row).
    expected="$(wal_next "$last")"
    if [ -n "$last" ] && [ "${plain:0:8}" = "${last:0:8}" ] && [ "$plain" != "$expected" ]; then
      rm -f "$work/wal/$plain"
      if [ "${WAL_GAP:-}" = toestaan ]; then
        log "LET OP: WAL-bestand $expected ontbreekt; teruggezet wordt tot en met $last"; break
      fi
      step_done controleren false
      restore_status mislukt klaar "WAL-bestand wal-$expected.gz.enc ontbreekt in de map (na $last); haal het van Google Drive. Bestaat het niet meer, dan zet WAL_GAP=toestaan terug tot en met $last."; exit 1
    fi
    count=$((count + 1)); last="$plain"
  done < <(find "$source_dir" -maxdepth 1 -type f -name 'wal-*.gz.enc' -printf '%f\n' 2>/dev/null | sort)
  if [ ! -f "$work/wal/$segment" ]; then
    step_done controleren false; restore_status mislukt klaar "Het eerste WAL-bestand na de basisback-up (wal-$segment.gz.enc) ontbreekt in de map; zonder is de back-up niet terug te spelen."; exit 1
  fi
  volume="$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/lib/postgresql/data"}}{{.Name}}{{end}}{{end}}' "$PROD_DB_CONTAINER" 2>/dev/null | head -n1)"
  if ! [[ "$volume" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]+$ ]]; then
    step_done controleren false; restore_status mislukt klaar "Het databasevolume van $PROD_DB_CONTAINER is onbekend; start de stack eerst één keer (0002 --force)."; exit 1
  fi
  # Room for the unpacked base backup (compressed inside the tar it is not: about its own size) and the kept copy.
  need=$(( $(file_kb "$source_dir/$base") * 3 )); SPACE_ERROR=""
  enough_space_for "$need" "${DOCKER_DATA_ROOT:-/var/lib/docker}" "het terugzetten" || { step_done controleren false; restore_status mislukt klaar "$SPACE_ERROR"; exit 1; }
  step_done controleren true

  step_begin veiligheidsback-up "Veiligheidsback-up van de huidige stand…"
  if prod_healthy; then
    install -d -m 0700 "$DUMP_DIR"
    SAFETY_NAME="$(safety_dump)" || { step_done veiligheidsback-up false; restore_status mislukt klaar "De veiligheidsback-up mislukte; er is niets teruggezet."; exit 1; }
  else
    log "de database draait niet; geen veiligheidsdump, de huidige gegevens blijven wel bewaard in een tweede volume"
  fi
  step_done veiligheidsback-up true

  step_begin onderhoud "Stack stoppen (onderhoud)…"
  compose stop app queue scheduler db >/dev/null 2>&1 || { step_done onderhoud false; compose up -d >/dev/null 2>&1; restore_status mislukt klaar "De stack kon niet worden gestopt; er is niets teruggezet."; exit 1; }
  stamp="$(TZ=Europe/Amsterdam date +%Y%m%d_%H%M%S)"; previous="${volume}_voor_herstel_$stamp"
  # First only a copy: the live volume stays untouched until the copy is complete.
  if ! docker volume create "$previous" >/dev/null 2>&1 \
    || ! volume_shell 'cp -a /d/. /p/' -v "$volume:/d" -v "$previous:/p" >/dev/null 2>&1; then
    step_done onderhoud false; docker volume rm "$previous" >/dev/null 2>&1
    compose up -d --wait --wait-timeout "$HEALTHY_WAIT_SEC" >/dev/null 2>&1 || log "LET OP: stack start niet"
    restore_status mislukt klaar "De huidige gegevens konden niet opzij worden gezet; er is niets teruggezet."; exit 1
  fi

  # From here the database volume is changed: any failure puts the kept data back and starts the stack.
  wal_rollback() { # <message>
    log "terugdraaien: $1"
    local outcome="De vorige stand draait weer (bewaard in volume $previous)."
    docker rm -f "$temp" >/dev/null 2>&1
    # A failure in the start step leaves `db` running on the restored volume: never swap files under a live PostgreSQL.
    if ! compose stop app queue scheduler db >/dev/null 2>&1; then
      log "LET OP: de stack stopte niet; de bewaarde gegevens staan nog in volume $previous"
      restore_status mislukt klaar "$1 De stack stopte niet, dus de vorige stand is NIET teruggezet; die staat in volume $previous."
      exit 1
    fi
    if ! volume_shell 'find /d -mindepth 1 -delete && cp -a /p/. /d/' -v "$volume:/d" -v "$previous:/p" >/dev/null 2>&1; then
      log "LET OP: de bewaarde gegevens konden niet terug; ze staan nog in volume $previous"
      restore_status mislukt klaar "$1 De vorige stand kon NIET worden teruggezet; die staat in volume $previous. De stack is gestopt."
      exit 1
    fi
    compose up -d --wait --wait-timeout "$HEALTHY_WAIT_SEC" >/dev/null 2>&1 \
      || { log "LET OP: stack start niet na terugdraaien"; outcome="De vorige gegevens staan terug, maar de stack startte niet (bewaard in volume $previous)."; }
    restore_status mislukt klaar "$1 $outcome"
    exit 1
  }

  # Emptying the volume is the first change: when it fails halfway the kept copy goes back (it is never removed here).
  volume_shell 'find /d -mindepth 1 -delete' -v "$volume:/d" >/dev/null 2>&1 \
    || { step_done onderhoud false; wal_rollback "Het databasevolume kon niet worden leeggemaakt."; }
  step_done onderhoud true

  step_begin terugzetten "Basisback-up terugzetten en WAL terugspelen…"
  decrypt_file "$source_dir/$base" 2>/dev/null \
    | volume_shell "tar -xf - -C /d && : >/d/recovery.signal && printf '%s\n' \"\$MARK\" \"restore_command = 'cp /wal/%f %p'\" \"recovery_target_action = 'promote'\" 'archive_mode = off' >>/d/postgresql.auto.conf && chown -R postgres:postgres /d && chmod 700 /d" \
      -e MARK="$RECOVERY_MARK" -v "$volume:/d" >/dev/null 2>&1 \
    || { step_done terugzetten false; wal_rollback "De basisback-up liet zich niet uitpakken in het databasevolume."; }
  chmod -R a+rX "$work/wal"
  docker run -d --name "$temp" --network none --memory "${TEST_MEMORY:-768m}" -v "$volume:/var/lib/postgresql/data" \
    -v "$work/wal:/wal:ro" -v "$STACK_DIR/secrets:/herstel-secrets:ro" "$(pg_image)" postgres -c shared_buffers=64MB >/dev/null 2>&1 \
    || { step_done terugzetten false; wal_rollback "De database voor het terugspelen startte niet."; }
  deadline=$(( $(date +%s) + WAL_RESTORE_WAIT_SEC ))
  while (( $(date +%s) <= deadline )); do
    recovering="$(docker exec "$temp" psql -U postgres -X -A -t -c 'SELECT pg_is_in_recovery()' 2>/dev/null | head -n1)"
    [ "$recovering" = f ] && break
    docker inspect -f '{{.State.Running}}' "$temp" 2>/dev/null | grep -q true || break
    sleep "${READY_POLL_SEC:-2}"
  done
  if [ "$recovering" != f ]; then
    step_done terugzetten false
    wal_rollback "PostgreSQL rondde het terugspelen niet af: $(docker logs "$temp" 2>&1 | grep -E 'FATAL|PANIC|ERROR' | tail -n1 | tr -cd '[:print:]' | head -c 200)."
  fi
  # The row was checked before the volume changed; a last segment that was still not replayed is a failure, not a success.
  # `grep -c` reads the log to the end; `grep -q` stops at the first hit, docker then gets SIGPIPE and pipefail turns a
  # good restore into a failure.
  docker logs "$temp" 2>&1 | grep -c "restored log file \"$last\"" >/dev/null \
    || { step_done terugzetten false; wal_rollback "PostgreSQL speelde het laatste WAL-bestand $last niet terug."; }
  # The base backup carries the role passwords of the old server; this stack's secrets are the ones the app uses.
  docker exec -i "$temp" psql -U postgres -X -q -v ON_ERROR_STOP=1 >/dev/null 2>&1 <<'SQL' \
    || { step_done terugzetten false; wal_rollback "De wachtwoorden van de databaserollen konden niet worden gezet."; }
\set migrate_pw `cat /herstel-secrets/db_migrate_password`
\set app_pw `cat /herstel-secrets/db_app_password`
\set super_pw `cat /herstel-secrets/db_superuser_password`
ALTER ROLE app_migrate PASSWORD :'migrate_pw';
ALTER ROLE app PASSWORD :'app_pw';
ALTER ROLE postgres PASSWORD :'super_pw';
SQL
  docker stop -t 300 "$temp" >/dev/null 2>&1 && docker rm "$temp" >/dev/null 2>&1 \
    || { step_done terugzetten false; wal_rollback "De database voor het terugspelen stopte niet netjes."; }
  # The temporary recovery settings go; the settings of the backup itself (WAL archiving of 0021) stay.
  volume_shell 'sed -i "/^$MARK\$/,\$d" /d/postgresql.auto.conf && rm -f /d/recovery.signal' -e MARK="$RECOVERY_MARK" -v "$volume:/d" >/dev/null 2>&1 \
    || { step_done terugzetten false; wal_rollback "De tijdelijke herstelinstellingen konden niet worden verwijderd."; }
  step_done terugzetten true

  step_begin opstarten "Migraties en app starten…"
  compose up -d --wait --wait-timeout "$HEALTHY_WAIT_SEC" db >/dev/null 2>&1 || { step_done opstarten false; wal_rollback "De database startte niet op de teruggezette gegevens."; }
  # Continue where the backup left off: stale cache entries and jobs that already ran are dropped (as full_restore).
  prod_psql -c "DO \$\$ DECLARE name text; BEGIN FOREACH name IN ARRAY ARRAY['cache', 'cache_locks', 'jobs'] LOOP
      IF to_regclass(format('%I.%I', '$SCHEMA', name)) IS NOT NULL THEN EXECUTE format('TRUNCATE %I.%I', '$SCHEMA', name); END IF; END LOOP; END \$\$;" >/dev/null 2>&1 \
    || log "LET OP: cache/jobs leegmaken mislukt"
  compose up -d --wait --wait-timeout "$HEALTHY_WAIT_SEC" >/dev/null 2>&1 || { step_done opstarten false; wal_rollback "De app startte niet gezond op de teruggezette database."; }
  step_done opstarten true
  restore_status geslaagd klaar "Teruggezet uit $base met $count WAL-bestanden (tot en met $last).${SAFETY_NAME:+ Veiligheidsback-up: $SAFETY_NAME.} De vorige gegevens staan in Docker-volume $previous; verwijder dat na controle."
  log "teruggezet uit $base met $count WAL-bestanden; vorige gegevens in volume $previous"
}

# ---------- per-record restore: read-only copy ----------
open_scratch() {
  local work
  work="$(mktemp -d "$STACK_DIR/.herstelbron-XXXXXX")"; chmod 700 "$work"
  # The path is filled in now: the trap runs when the (sub)shell ends, after this local is gone; with the name in
  # the trap the decrypted backup stayed behind after a successful run (Melding: TAK-0329).
  # shellcheck disable=SC2064
  trap "rm -rf '$work'" EXIT
  write_status herstelbron.json "{\"state\":\"bezig\",\"backup\":\"$(json_text "$SOURCE_LABEL")\",\"request_id\":\"$REQUEST_ID\",\"at\":\"$(now_utc)\"}"
  fail_scratch() { write_status herstelbron.json "{\"state\":\"mislukt\",\"backup\":\"$(json_text "$SOURCE_LABEL")\",\"request_id\":\"$REQUEST_ID\",\"message\":\"$(json_text "$1")\",\"at\":\"$(now_utc)\"}"; exit 1; }
  prod_healthy || fail_scratch "De database draait niet (healthy)."
  SPACE_ERROR=""
  enough_space_for "$(estimate_source_kb "$SOURCE_KIND" "$SOURCE_NAME")" "$STACK_DIR" "het openen van de back-up" || fail_scratch "Niet geopend: $SPACE_ERROR."
  materialize_dump "$SOURCE_KIND" "$SOURCE_NAME" "$work" || fail_scratch "$SOURCE_ERROR"
  rename_dump_schema "$work" "$SCRATCH_SCHEMA" || fail_scratch "$SOURCE_ERROR"
  prod_psql -c "DROP SCHEMA IF EXISTS \"$SCRATCH_SCHEMA\" CASCADE" >/dev/null 2>&1 || fail_scratch "De vorige kopie kon niet weg."
  RESTORE_ERROR=""
  restore_into_schema "$work" "$SCRATCH_SCHEMA" "$SCHEMA" true || { prod_psql -c "DROP SCHEMA IF EXISTS \"$SCRATCH_SCHEMA\" CASCADE" >/dev/null 2>&1; fail_scratch "Klaarzetten mislukte: $RESTORE_ERROR"; }
  write_status herstelbron.json "{\"state\":\"open\",\"backup\":\"$(json_text "$SOURCE_LABEL")\",\"request_id\":\"$REQUEST_ID\",\"schema\":\"$SCRATCH_SCHEMA\",\"opened_at\":\"$(now_utc)\",\"expires_at\":\"$(date -u -d "+$SCRATCH_HOURS hour" +%Y-%m-%dT%H:%M:%SZ)\",\"note\":\"$(json_text "${SOURCE_NOTE:-}")\"}"
  log "kopie $SCRATCH_SCHEMA klaar uit $SOURCE_LABEL"
}

# Reads and checks the source of a request: sets SOURCE_KIND, SOURCE_NAME, SOURCE_LABEL.
read_source() { # <request file>
  SOURCE_KIND="$(json_value "$1" source)"; SOURCE_NAME="$(json_value "$1" name)"; SOURCE_LABEL="$(json_value "$1" label)"
  case "$SOURCE_KIND" in
    server) [[ "$SOURCE_NAME" =~ $DUMP_NAME_RE ]] ;;
    bestand) [[ "$SOURCE_NAME" =~ $FILE_NAME_RE ]] ;;
    keten) [[ "$SOURCE_NAME" =~ $PHYS_NAME_RE ]] ;;
    *) false ;;
  esac || return 1
  SOURCE_LABEL="$(json_text "${SOURCE_LABEL:-$SOURCE_NAME}" | head -c 120)"
}

case "$MODE" in
  --diagnose)
    for unit in hub-back-up-aanvraag.path hub-back-ups.timer hub-hersteltest.service; do
      printf '  %-30s %s\n' "$unit" "$(systemctl is-active "$unit" 2>/dev/null || true)"
    done
    journalctl -u hub-back-ups.service -u hub-back-up-aanvraag.service -n 15 --no-pager 2>/dev/null | sed 's/^/    /' || true
    echo "  ketens:"; list_physical | sed 's/^/    /'
    echo "  summarize_wal: $(prod_psql -c 'SHOW summarize_wal' 2>/dev/null | head -n1)"
    for file in back-ups.json herstel.json herstelbron.json; do
      [ -f "$STATUS_DIR/$file" ] && echo "  $file: $(head -c 300 "$STATUS_DIR/$file")"
    done
    ;;
  --installeren)
    ensure_dirs
    version="$(prod_psql -c 'SHOW server_version_num' 2>/dev/null | head -n1 | tr -cd '0-9')"
    [[ "$version" =~ ^[0-9]+$ ]] && (( version >= 170000 )) || die "PostgreSQL 17 of nieuwer nodig voor incrementele back-ups (nu: ${version:-onbekend})"
    if [ "$BACKUP_CHAIN" = on ]; then
      prod_psql -c "ALTER SYSTEM SET summarize_wal = on" >/dev/null && prod_psql -c "SELECT pg_reload_conf()" >/dev/null || die "summarize_wal aanzetten mislukt"
      log "summarize_wal staat aan"
    fi
    task="$TASK_DIR/0009-back-ups-beheren.sh"
    cat >"$UNITS/hub-back-up-aanvraag.service" <<UNIT
[Unit]
Description=AquaTech back-upaanvraag uit de app afhandelen (servertaak 0009)
[Service]
Type=oneshot
Environment=OLD_APP_DIR=$OLD_APP_DIR
ExecStart=/usr/bin/env bash $task $STACK --aanvraag
TimeoutStartSec=7200
UNIT
    cat >"$UNITS/hub-back-up-aanvraag.path" <<UNIT
[Unit]
Description=Knoppen voor back-up, terugzetten en hersteltest in de nieuwe app
[Path]
PathExists=$REQUEST
Unit=hub-back-up-aanvraag.service
[Install]
WantedBy=multi-user.target
UNIT
    cat >"$UNITS/hub-back-ups.service" <<UNIT
[Unit]
Description=AquaTech back-upschema uitvoeren (servertaak 0009)
[Service]
Type=oneshot
Environment=OLD_APP_DIR=$OLD_APP_DIR
ExecStart=/usr/bin/env bash $task $STACK --timer
TimeoutStartSec=7200
UNIT
    cat >"$UNITS/hub-back-ups.timer" <<UNIT
[Unit]
Description=AquaTech back-upschema elk kwartier controleren
[Timer]
OnCalendar=*:2/15
Persistent=true
[Install]
WantedBy=timers.target
UNIT
    systemctl daemon-reload
    # The restore test follows the schedule of the app now; its own fixed Sunday timer goes off.
    systemctl disable --now hub-hersteltest.timer >/dev/null 2>&1 || true
    [ "$BACKUP_CHAIN" = on ] || log "BACKUP_CHAIN=off: alleen de wekelijkse volledige back-up; de hersteltest draait op de Proxmox (servertaak 0022)"
    systemctl enable --now hub-back-up-aanvraag.path hub-back-ups.timer
    log "units hub-back-up-aanvraag.path en hub-back-ups.timer staan aan"
    [ -n "$(newest_physical)" ] || run_backup volledig || true
    clean_up
    write_backups_status
    ;;
  --timer)
    ensure_dirs
    hand_on_server_status
    full_day="$(policy_value fullDay "$DEFAULT_FULL_DAY" '^[0-6]$')"
    full_time="$(policy_value fullTime "$DEFAULT_FULL_TIME" "$CLOCK_RE")"
    incremental_time="$(policy_value incrementalTime "$DEFAULT_INCREMENTAL_TIME" "$CLOCK_RE")"
    newest="$(newest_physical)"
    newest_epoch=0; chain_epoch=0
    if [ -n "$newest" ]; then
      chain_epoch="$(stamp_epoch "${newest%%/*}")"; name="${newest#*/}"; newest_epoch="$(stamp_epoch "${name:0:15}")"
    fi
    if (( chain_epoch < $(last_moment "$full_day" "$full_time") )); then
      run_backup volledig || true
    elif [ "$BACKUP_CHAIN" = on ] && (( newest_epoch < $(last_moment 7 "$incremental_time") )); then
      run_backup incrementeel || true
    fi
    # BACKUP_CHAIN=off: the restore test runs on the home Proxmox and reports through the app (servertaak 0022).
    if [ "$BACKUP_CHAIN" = on ] && [ "$(policy_value testEnabled true '^(true|false)$')" = true ]; then
      test_moment="$(last_moment "$(policy_value testDay "$DEFAULT_TEST_DAY" '^[0-6]$')" "$(policy_value testTime "$DEFAULT_TEST_TIME" "$CLOCK_RE")")"
      last_test="$(json_value "$MIRROR_DIR/hersteltest.json" started_at)"
      last_test_epoch="$(date -d "${last_test:-1970-01-01T00:00:00Z}" +%s 2>/dev/null || echo 0)"
      if (( last_test_epoch < test_moment )) && ! systemctl is-active --quiet hub-hersteltest.service; then
        log "hersteltest is aan de beurt"; start_restore_test gepland
      fi
    fi
    clean_up
    write_backups_status
    ;;
  --noodherstel)
    # Disaster recovery (TAK-0187): the same full restore as the app's "terugzetten", from a file the admin fetched
    # (Google Drive or a copy elsewhere). The file is copied in under a uuid name, so all checks of an upload apply.
    source_file="${3:-}"
    [ -f "$source_file" ] && [ ! -L "$source_file" ] || die "geef het versleutelde back-upbestand (.dump.enc) als derde argument"
    [ -s "$KEY_FILE" ] || die "geen hoofdsleutel in $KEY_FILE; zet hem eerst terug uit de wachtwoordkluis"
    ensure_dirs
    install -d -m 0700 "$DUMP_DIR"
    REQUEST_ID="$(cat /proc/sys/kernel/random/uuid)"
    SOURCE_KIND=bestand; SOURCE_NAME="$REQUEST_ID.dump.enc"
    SOURCE_LABEL="$(json_text "Noodherstel: ${source_file##*/}" | head -c 120)"
    install -m 0600 "$source_file" "$FILES_DIR/$SOURCE_NAME"
    [ ! -f "$source_file.hmac" ] || install -m 0600 "$source_file.hmac" "$FILES_DIR/$SOURCE_NAME.hmac"
    full_restore_rc=0
    ( full_restore ) || full_restore_rc=$?
    rm -f "$FILES_DIR/$SOURCE_NAME" "$FILES_DIR/$SOURCE_NAME.hmac"
    cat "$STATUS_DIR/herstel.json" 2>/dev/null; echo
    exit "$full_restore_rc"
    ;;
  --noodherstel-wal)
    source_dir="${3:-}"
    [ -d "$source_dir" ] && [ ! -L "$source_dir" ] || die "geef de map met base-….tar.enc en wal-….gz.enc (elk met .hmac) als derde argument"
    [ "$(env_get DB_MODE "$STACK_DIR/.env" 2>/dev/null || true)" = eigen ] || die "--noodherstel-wal is alleen voor een stack met een eigen database (DB_MODE=eigen)"
    [ -s "$KEY_FILE" ] || die "geen hoofdsleutel in $KEY_FILE; zet hem eerst terug uit de wachtwoordkluis"
    for name in db_migrate_password db_app_password db_superuser_password; do
      [ -s "$STACK_DIR/secrets/$name" ] || die "secrets/$name ontbreekt; draai eerst 0001"
    done
    require_cmd gzip find
    ensure_dirs
    REQUEST_ID="$(cat /proc/sys/kernel/random/uuid)"
    SOURCE_KIND=bestand; SOURCE_LABEL="Noodherstel met WAL"
    wal_restore_rc=0
    ( wal_restore "$(cd "$source_dir" && pwd)" ) || wal_restore_rc=$?
    cat "$STATUS_DIR/herstel.json" 2>/dev/null; echo
    exit "$wal_restore_rc"
    ;;
  --aanvraag)
    ensure_dirs
    safe_request_file "$REQUEST" || { log "geen aanvraag"; exit 0; }
    cp "$REQUEST" "$STACK_DIR/.aanvraag.json"; rm -f "$REQUEST"
    REQUEST_ID="$(json_value "$STACK_DIR/.aanvraag.json" id)"; [[ "$REQUEST_ID" =~ $UUID_RE ]] || REQUEST_ID=""
    action="$(json_value "$STACK_DIR/.aanvraag.json" action)"
    [ -n "$REQUEST_ID" ] || { log "aanvraag zonder geldig id; genegeerd"; exit 0; }
    case "$action" in
      back-up-nu)
        kind="$(json_value "$STACK_DIR/.aanvraag.json" kind)"; [[ "$kind" =~ ^(volledig|incrementeel)$ ]] || kind=incrementeel
        [ "$BACKUP_CHAIN" = on ] || kind=volledig
        run_backup "$kind" || exit 1 ;;
      hersteltest-nu)
        if [ "$BACKUP_CHAIN" = on ]; then start_restore_test handmatig; else log "hersteltest draait op de Proxmox (servertaak 0022); aanvraag genegeerd"; fi ;;
      terugzetten)
        read_source "$STACK_DIR/.aanvraag.json" || { SOURCE_KIND=""; SOURCE_LABEL=""; STARTED_AT="$(now_utc)"; restore_status geweigerd klaar "Ongeldige aanvraag."; exit 0; }
        full_restore ;;
      bron-openen)
        read_source "$STACK_DIR/.aanvraag.json" || { write_status herstelbron.json "{\"state\":\"mislukt\",\"request_id\":\"$REQUEST_ID\",\"message\":\"Ongeldige aanvraag.\",\"at\":\"$(now_utc)\"}"; exit 0; }
        open_scratch ;;
      bron-sluiten) close_scratch "Gesloten." ;;
      *) log "onbekende actie; genegeerd" ;;
    esac
    rm -f "$STACK_DIR/.aanvraag.json"
    ;;
esac
