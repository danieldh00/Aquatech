#!/usr/bin/env bash
# Servertaak 0026 — keep a copy of the backups of the VPS at home, on the Docker VM of the restore test (ADR 0184).
# Doel:      the VPS keeps about a day of backups. This task fetches every new one within the hour through the app's pull
#            API (bearer token, outbound HTTPS only) and keeps it here: the nightly dumps for 30 days, the full backups with
#            the WAL files after them for 14 days, and always the newest three dumps and two full backups. The VPS has no
#            way to reach this VM, so whoever takes over the VPS cannot change or remove a copy. A file only counts after its
#            HMAC was checked with the master key, and is never overwritten. The task stops fetching before the disk gets
#            full. It tells the app how it went (Beheer > Systeem > Back-ups; Bewaking warns after a day without a good copy).
# Gebruik:   sudo ops/servertaken/0026-kopie-bewaren-proxmox.sh <option>
#              --installeren  asks for the app key from the vault when 0022 does not have it yet (Enter = later), sets the
#                             hourly timer hub-kopie-bewaren.timer and starts the first round in the background
#              --nu           one round now
#              --diagnose     read only: what is kept, the room, the timer, the last log lines
#            COPY_DIR=<folder> with --installeren: another folder, for example a mounted share (default
#            /var/lib/aquatech-kopie). It is remembered; a share that is not mounted stops the round.
# Vereist:   servertaak 0022 on this VM (address, token and master key in /etc/aquatech-hersteltest); curl, openssl, flock.
# Duur:      seconds; the first round up to half an hour (a week of WAL files, 60 calls a minute).
# Idempotent: yes; a round only fetches what is not here yet.
# Terugdraaien: `systemctl disable --now hub-kopie-bewaren.timer`, remove its units; the copies stay until you remove them.
# Restoring from a copy: docs/noodherstel-nieuwe-stack.md, *Copy at home*.
set -uo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
source "$HERE/lib.sh"

CONFIG_DIR="${CONFIG_DIR:-/etc/aquatech-hersteltest}"
UNITS="${SYSTEMD_DIR:-/etc/systemd/system}"
KEEP_DUMP_DAYS="${KEEP_DUMP_DAYS:-30}"
KEEP_BASE_DAYS="${KEEP_BASE_DAYS:-14}"
KEEP_DUMPS=3
KEEP_BASES=2
# How long a round keeps asking for WAL files missing before a new full backup; the VPS has them for about a day.
GAP_DAYS=2
# Room that always stays free on the disk of the copies: this many GB and this percentage.
MIN_FREE_GB="${MIN_FREE_GB:-5}"
MIN_FREE_PCT="${MIN_FREE_PCT:-10}"
MODE="${1:-}"
[[ "$MODE" =~ ^(--installeren|--nu|--diagnose)$ ]] || die "geef --installeren, --nu of --diagnose"
[ "$(id -u)" = 0 ] || die "draai als root"
[ ! -d /opt/aquatech-hub ] || die "dit lijkt een productieserver; deze taak hoort op de VM van de hersteltest"

DIR_FILE="$CONFIG_DIR/kopie-map"
COPY_DIR="${COPY_DIR:-$(head -n1 "$DIR_FILE" 2>/dev/null || true)}"
COPY_DIR="${COPY_DIR:-/var/lib/aquatech-kopie}"
# At least two levels deep and no `..`: files are removed in here.
[[ "$COPY_DIR" =~ ^(/[A-Za-z0-9_-][A-Za-z0-9._-]*){2,}$ ]] || die "COPY_DIR is geen geldige map"
MARKER="$COPY_DIR/.aquatech-kopie"
BUSY="$COPY_DIR/.bezig"

# back-up-lib.sh for check_mac, json_text and the name patterns; pull-lib.sh keeps its header files in WORK_ROOT.
STACK=hersteltest STACK_DIR="$COPY_DIR" WORK_ROOT="$BUSY" KEY_FILE="$CONFIG_DIR/master-key"
source "$HERE/back-up-lib.sh"
source "$HERE/pull-lib.sh"

list() { find "$COPY_DIR" -maxdepth 1 -type f -name "$1" -printf '%f\n' 2>/dev/null | sort; } # <pattern>
have() { [ -f "$COPY_DIR/$1" ] && [ -f "$COPY_DIR/$1.hmac" ]; } # <name>
used_mb() { du -sm "$COPY_DIR" 2>/dev/null | cut -f1; }
free_kb() { df -Pk "$COPY_DIR" 2>/dev/null | awk 'NR == 2 { print $4 }'; }
# Bytes that may still be written, with the reserve taken off; 0 when there is no room.
room_bytes() {
  df -Pk "$COPY_DIR" 2>/dev/null | awk -v gb="$MIN_FREE_GB" -v pct="$MIN_FREE_PCT" 'NR == 2 {
    keep = gb * 1048576; share = $2 * pct / 100; if (share > keep) keep = share
    room = $4 - keep; printf "%.0f", (room > 0 ? room * 1024 : 0) }'
}
# Empties the folder of the running round; only files, it has no subfolders.
clear_busy() { [ ! -d "${BUSY:?}" ] || find "${BUSY:?}" -maxdepth 1 -type f -delete; }

ERROR="" FULL=0
# Fetches a file with its .hmac, checks it and only then puts it with the copies. 0 = it is here (now or already).
keep_file() { # <name> [size in bytes]
  local name="${1:?}" room size="${2:-0}"
  ! have "$name" || return 0
  room="$(room_bytes)"; room="${room:-0}"
  [[ "$size" =~ ^[0-9]+$ ]] || size=0
  if (( room == 0 || size > room )); then ERROR="De schijf van de VM is te vol voor een nieuwe kopie ($(( $(free_kb) / 1048576 )) GB vrij)."; FULL=1; return 2; fi
  CURL_MAX_BYTES="$room"
  if ! fetch_file "$name" "$BUSY"; then ERROR="$name kon niet worden opgehaald."; return 1; fi
  if ! check_mac "$BUSY/$name"; then ERROR="$name klopt niet met zijn controlebestand (.hmac)."; return 1; fi
  # The .hmac last: only the pair counts. A copy that counts is never replaced (have, above).
  chmod 0400 "$BUSY/$name" "$BUSY/$name.hmac"
  if ! mv -f "$BUSY/$name" "$COPY_DIR/$name" || ! mv -f "$BUSY/$name.hmac" "$COPY_DIR/$name.hmac"; then
    ERROR="$name kon niet worden weggeschreven."; return 1
  fi
}
start_segment() { local segment="${1%.tar.enc}"; printf '%s' "${segment##*-}"; } # <base name>

# A rebuilt database starts its WAL row again at the beginning, with the same file names. The old row then moves to a
# folder of its own, so that the two never mix (as docs/noodherstel-nieuwe-stack.md, step 7, does on Google Drive).
# The start segment tells: lower than that of the last copy, or a WAL file here under that name with other content.
new_row() { # <name of the newest base>
  local last name old wal rebuilt=0
  last="$(list 'base-*.tar.enc' | tail -n1)"
  [ -n "$last" ] && [[ "$1" > "$last" ]] || return 0
  wal="wal-$(start_segment "$1").gz.enc"
  if [[ "$(start_segment "$1")" < "$(start_segment "$last")" ]]; then
    rebuilt=1
  elif have "$wal"; then
    api_get "/api/backups/files/$wal.hmac" "$BUSY/$wal.hmac" || return 1
    cmp -s "$BUSY/$wal.hmac" "$COPY_DIR/$wal.hmac" || rebuilt=1
  fi
  (( rebuilt == 1 )) || return 0
  old="$COPY_DIR/oud-$(date +%Y%m%d-%H%M%S)"
  mkdir -m 0700 "$old" || return 1
  while read -r name; do mv -n "$COPY_DIR/$name" "$old/"; done < <(list 'base-*'; list 'wal-*')
  log "nieuwe database op de VPS: de vorige reeks staat in $old"
}

# The app only lists WAL from the newest full backup on. What was archived between the last round and that backup is in no
# list any more, while the full backup before it needs it to be replayed up to there: the names follow from each other. A
# hole makes everything after it useless for that replay, so the first missing file ends the search.
fill_gaps() {
  local previous="" base segment end
  while read -r base; do
    if [ -n "$previous" ] && [ -n "$(find "$COPY_DIR" -maxdepth 1 -name "$base" -mtime "-$GAP_DAYS")" ]; then
      segment="$(start_segment "$previous")"; end="$(start_segment "$base")"
      # Another timeline (a restore in between) has no fixed next name.
      while [ "${segment:0:8}" = "${end:0:8}" ] && [[ "$segment" < "$end" ]]; do
        keep_file "wal-$segment.gz.enc" || return 1
        segment="$(wal_next "$segment")"
      done
    fi
    previous="$base"
  done < <(list 'base-*.tar.enc')
}

fetch_dump() {
  local answer="$BUSY/latest.json" name
  api_get "/api/backups/latest?kind=dump" "$answer" || { ERROR="De app geeft de nieuwste dump niet."; return 1; }
  name="$(json_field "$answer" name)"
  [[ "$name" =~ $DUMP_NAME_RE ]] || { ERROR="De app geeft een onbekende naam voor de dump."; return 1; }
  keep_file "$name" "$(json_field "$answer" size)" || return 1
}

fetch_row() {
  local answer="$BUSY/latest.json" name rc=0 misses=0 wal_error=""
  api_get "/api/backups/latest?kind=base" "$answer" || { ERROR="De app geeft de nieuwste volledige back-up niet."; return 1; }
  name="$(json_field "$answer" name)"
  [[ "$name" =~ $BASE_OUT_RE ]] || { ERROR="De app geeft een onbekende naam voor de volledige back-up."; return 1; }
  have "$name" || new_row "$name" || { ERROR="Niet te bepalen of de VPS een nieuwe database heeft, of de vorige reeks kon niet apart worden gezet."; return 1; }
  keep_file "$name" "$(json_field "$answer" size)" || return 1

  # One missing WAL file does not hold up the ones after it; a server that stopped answering does.
  while read -r name; do
    [[ "$name" =~ $WAL_OUT_RE ]] || continue
    rc=0; keep_file "$name" || rc=$?
    if (( rc == 0 )); then misses=0; continue; fi
    wal_error="${wal_error:-$ERROR}"; misses=$((misses + 1))
    (( rc != 2 && misses < 3 )) || break
  done < <(grep -o '"wal":\[[^]]*\]' "$answer" | grep -o '"wal-[^"]*"' | tr -d '"')
  (( FULL == 1 )) || fill_gaps || wal_error="${wal_error:-$ERROR}"
  [ -z "$wal_error" ] || { ERROR="$wal_error"; return 1; }
}

# Two parts that do not wait for each other: a bad dump stays the newest until the next night, and WAL must go on coming in.
# The first error is the one that is reported.
fetch_all() {
  local first=""
  fetch_dump || first="$ERROR"
  fetch_row || first="${first:-$ERROR}"
  ERROR="$first"
  [ -z "$first" ]
}

# Removes what is old enough, counted from the day it was fetched: a date in a name comes from the VPS.
remove_copy() { # <name>
  local name="${1:?}"
  find "${COPY_DIR:?}" -maxdepth 1 -type f \( -name "$name" -o -name "$name.hmac" \) -delete
}
older() { find "$COPY_DIR" -maxdepth 1 -type f -name "$1" -mtime "+$(( $2 - 1 ))" -printf '%f\n' 2>/dev/null | sort; } # <pattern> <days>
prune() {
  local name first
  while read -r name; do remove_copy "$name"; done < <(comm -23 <(older 'hub-*.dump.enc' "$KEEP_DUMP_DAYS") <(list 'hub-*.dump.enc' | tail -n "$KEEP_DUMPS"))
  while read -r name; do remove_copy "$name"; done < <(comm -23 <(older 'base-*.tar.enc' "$KEEP_BASE_DAYS") <(list 'base-*.tar.enc' | tail -n "$KEEP_BASES"))
  # WAL from before the oldest full backup that is left has no use; a history file is tiny and stays.
  first="$(list 'base-*.tar.enc' | head -n1)"
  if [ -n "$first" ]; then
    first="$(start_segment "$first")"
    while read -r name; do
      if [[ "$name" =~ ^wal-([0-9A-F]{24}) ]] && [[ "${BASH_REMATCH[1]}" < "$first" ]]; then remove_copy "$name"; fi
    done < <(older 'wal-*.gz.enc' "$KEEP_BASE_DAYS")
  fi
  # The row of an earlier database (new_row): its files by their own age, then the empty folder.
  find "${COPY_DIR:?}" -mindepth 2 -maxdepth 2 -type f -path '*/oud-*/*' -mtime "+$(( KEEP_DUMP_DAYS - 1 ))" -delete
  find "${COPY_DIR:?}" -mindepth 1 -maxdepth 1 -type d -name 'oud-*' -empty -delete
}

run_round() {
  local state=ok
  require_cmd curl openssl flock find comm cmp
  [ -f "$MARKER" ] || die "$COPY_DIR is niet de map van de kopieën; is de schijf of share gekoppeld? Anders eerst --installeren"
  exec 9>"$CONFIG_DIR/.kopie-lock"
  flock -n 9 || { log "er loopt al een ronde"; return 0; }
  install -d -m 0700 "$BUSY"; clear_busy
  trap clear_busy EXIT
  load_config
  # Only a good round cleans up: while something is wrong every copy stays. A full disk is the exception, or it would never
  # get out of that by itself: what is past its days goes, and the round tries once more.
  fetch_all || state=fout
  if [ "$state" = fout ] && (( FULL == 1 )); then
    log "schijf vol: verlopen kopieën opruimen en opnieuw proberen"
    prune; ERROR="" FULL=0 state=ok; clear_busy; load_config
    fetch_all || state=fout
  fi
  if [ "$state" = ok ]; then prune; else log "FOUT: $ERROR"; fi
  log "kopie $state: $(list 'hub-*.dump.enc' | wc -l) dumps, $(list 'base-*.tar.enc' | wc -l) volledige back-ups, $(list 'wal-*.gz.enc' | wc -l) WAL-bestanden, $(used_mb) MB"
  api_report /api/backups/copy-result "$(printf '{"state":"%s","message":"%s","newest_dump":"%s","newest_base":"%s","dumps":%d,"bases":%d,"wal":%d,"used_mb":%d,"free_mb":%d,"master_key":"%s","app_key":"%s"}' \
    "$state" "$(json_text "$ERROR")" "$(list 'hub-*.dump.enc' | tail -n1)" "$(list 'base-*.tar.enc' | tail -n1)" "$(list 'hub-*.dump.enc' | wc -l)" \
    "$(list 'base-*.tar.enc' | wc -l)" "$(list 'wal-*.gz.enc' | wc -l)" "$(used_mb)" "$(( $(free_kb) / 1024 ))" "$(key_fingerprint)" "$(app_key_fingerprint "$CONFIG_DIR/app-key")")" \
    || log "LET OP: melden aan de app mislukt"
  [ "$state" = ok ]
}

case "$MODE" in
  --nu) run_round ;;
  --diagnose)
    echo "  map: $COPY_DIR $([ -f "$MARKER" ] || echo '(NIET INGERICHT of niet gekoppeld)')"
    echo "  dumps: $(list 'hub-*.dump.enc' | wc -l), nieuwste $(list 'hub-*.dump.enc' | tail -n1 | grep . || echo geen)"
    echo "  volledige back-ups: $(list 'base-*.tar.enc' | wc -l), nieuwste $(list 'base-*.tar.enc' | tail -n1 | grep . || echo geen)"
    echo "  WAL-bestanden: $(list 'wal-*.gz.enc' | wc -l), nieuwste $(list 'wal-*.gz.enc' | tail -n1 | grep . || echo geen)"
    [ ! -d "$COPY_DIR" ] || echo "  ruimte: $(used_mb) MB in gebruik, $(( $(free_kb) / 1048576 )) GB vrij"
    echo "  timer: $(systemctl is-active hub-kopie-bewaren.timer 2>/dev/null || true)"
    journalctl -u hub-kopie-bewaren.service -n 15 --no-pager 2>/dev/null | sed 's/^/    /' || true
    ;;
  --installeren)
    require_cmd curl openssl flock find comm cmp systemctl
    for name in url token master-key; do
      [ -s "$CONFIG_DIR/$name" ] || die "de hersteltest (servertaak 0022) is op deze VM nog niet ingesteld: $CONFIG_DIR/$name ontbreekt"
    done
    if [ ! -f "$MARKER" ]; then
      [ -z "$(ls -A "$COPY_DIR" 2>/dev/null)" ] || die "$COPY_DIR is niet leeg; kies een eigen map met COPY_DIR"
      { install -d -m 0700 "$COPY_DIR" && : >"$MARKER"; } || die "$COPY_DIR is niet te beschrijven"
    fi
    printf '%s\n' "$COPY_DIR" >"$DIR_FILE"
    if [ ! -s "$CONFIG_DIR/app-key" ]; then
      log "de hersteltest heeft de app-sleutel nog niet; heb je hem niet bij de hand: Enter en Ctrl-D, dan kan het later"
      bash "$HERE/0022-hersteltest-proxmox.sh" --app-sleutel-zetten || log "app-sleutel overgeslagen; later: 0022 --app-sleutel-zetten"
    fi
    cat >"$UNITS/hub-kopie-bewaren.service" <<UNIT
[Unit]
Description=AquaTech kopie van de back-ups van de VPS bewaren (servertaak 0026)
Wants=network-online.target
After=network-online.target
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $HERE/0026-kopie-bewaren-proxmox.sh --nu
TimeoutStartSec=21600
UNIT
    cat >"$UNITS/hub-kopie-bewaren.timer" <<UNIT
[Unit]
Description=AquaTech kopie van de back-ups, elk uur
[Timer]
OnCalendar=*-*-* *:20:00
Persistent=true
[Install]
WantedBy=timers.target
UNIT
    systemctl daemon-reload
    systemctl enable --now hub-kopie-bewaren.timer || die "de timer hub-kopie-bewaren.timer startte niet"
    systemctl start --no-block hub-kopie-bewaren.service || die "de eerste ronde startte niet"
    log "klaar: elk uur een kopie in $COPY_DIR; de eerste loopt nu op de achtergrond (tot een half uur)"
    echo "  hoofdsleutel: $(key_fingerprint)"
    echo "  app-sleutel:  $(app_key_fingerprint "$CONFIG_DIR/app-key" | grep . || echo 'nog niet ingevoerd')"
    echo "  Vergelijk beide met Beheer > Systeem > Back-ups, kaart \"Sleutels voor herstel\". Daar staat straks ook deze kopie."
    ;;
esac
