#!/usr/bin/env bash
# Servertaak 0029 — keep a copy of the backups of the WordPress shop at home, on the Docker VM of the restore test (ADR 0189).
# Doel:      0024 on the VPS puts an encrypted copy ready every night: the database dump, and the files as a full copy every 14 days
#            with only the changes in between. This task looks every hour whether there is a new one, fetches it over HTTPS with its own
#            token, checks it and keeps it: database dumps 30 days, files 14 days, always the newest three. The VPS has no way to reach
#            this VM, so whoever takes over the VPS cannot change or remove a copy, and a copy is never overwritten. It stops before
#            the disk is full and tells the shop how it went (https://<shop>/health, check back-up-thuis).
# Gebruik:   sudo ops/servertaken/0029-wordpress-kopie-bewaren.sh <option>
#              --installeren <https://shop>  sets the hourly timer wpshop-kopie.timer with its own copy of this script and starts a round
#              --nu                          one round now
#              --diagnose                    read only: what is kept, the room, the timer, the last log lines
#              --uitpakken <stamp> <folder>  makes a backup of a copy, as 0024 has them on the VPS: put the folder there in
#                                            back-ups/<stamp> and run 0024 --back-up-terugzetten <stamp>
#            COPY_DIR=<folder> with --installeren: another folder, for example a mounted share (default /var/lib/aquatech-wpshop-kopie).
# Vereist:   root, curl, openssl, GNU tar. The master key of the Hub: from the restore test (0022) on this VM, or MASTER_KEY_FILE=<file>.
# Duur:      seconds; a full copy as long as the download takes. A download that breaks off goes on where it stopped.
# Idempotent: yes.
# Terugdraaien: `systemctl disable --now wpshop-kopie.timer`, remove its units; the copies stay until you remove them.
set -uo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
source "$HERE/lib.sh"
source "$HERE/wpshop-kopie-lib.sh"

CONFIG_DIR="${CONFIG_DIR:-/etc/aquatech-wpshop-kopie}"
PROGRAM_DIR="${PROGRAM_DIR:-/usr/local/lib/aquatech-wpshop-kopie}"
UNITS="${SYSTEMD_DIR:-/etc/systemd/system}"
MASTER_KEY_FILE="${MASTER_KEY_FILE:-/etc/aquatech-hersteltest/master-key}"
KOPIE_KEY="$CONFIG_DIR/sleutel"
KEEP_DATA_DAYS=30
KEEP_FILES_DAYS=14
KEEP_ALWAYS=3
# Room that always stays free. More than 0026 (5 GB) keeps, so the shop never takes the room of the copies of the Hub.
MIN_FREE_GB="${MIN_FREE_GB:-8}"
MIN_FREE_PCT=10
TRIES="${TRIES:-10}"
RETRY_SEC="${RETRY_SEC:-10}"

MODE="${1:-}"
case "$MODE $#" in
  '--nu 1' | '--diagnose 1') ;;
  '--installeren 2') [[ "$2" =~ ^https://[A-Za-z0-9.-]+$ ]] || die "geef het adres van de shop: --installeren https://<shop>" ;;
  '--uitpakken 3') [[ "$2" =~ ^${KOPIE_STAMP_RE}$ ]] || die "ongeldige naam (zie --diagnose)" ;;
  *) die "geef --installeren <https://shop>, --nu, --diagnose of --uitpakken <naam> <map>" ;;
esac
[ "$(id -u)" = 0 ] || die "draai als root"
COPY_DIR="${COPY_DIR:-$(head -n1 "$CONFIG_DIR/map" 2>/dev/null || true)}"
COPY_DIR="${COPY_DIR:-/var/lib/aquatech-wpshop-kopie}"
# At least two levels deep and no `..`: files are removed in here.
[[ "$COPY_DIR" =~ ^(/[A-Za-z0-9_-][A-Za-z0-9._-]*){2,}$ ]] || die "COPY_DIR is geen geldige map"
MARKER="$COPY_DIR/.wpshop-kopie"
BUSY="$COPY_DIR/.bezig"

list() { find "$COPY_DIR" -maxdepth 1 -type f -name "$1" -printf '%f\n' 2>/dev/null | sort; } # <pattern>
older() { find "$COPY_DIR" -maxdepth 1 -type f -name "$1" -mtime "+$(($2 - 1))" -printf '%f\n' 2>/dev/null | sort; } # <pattern> <days>
remove_copy() { rm -f "${COPY_DIR:?}/${1:?}"; } # <name>
newest() { list 'lijst-*' | tail -n 1 | cut -d- -f2; }
gb() { awk -v bytes="$1" 'BEGIN { printf "%.1f", bytes / 1073741824 }'; }
free_bytes() { df -Pk "$COPY_DIR" 2>/dev/null | awk 'NR == 2 { printf "%.0f", $4 * 1024 }'; }
reserve_bytes() { df -Pk "$COPY_DIR" 2>/dev/null | awk -v gb="$MIN_FREE_GB" -v pct="$MIN_FREE_PCT" 'NR == 2 { keep = gb * 1048576; share = $2 * pct / 100; printf "%.0f", (share > keep ? share : keep) * 1024 }'; }

ERROR=""
get() { # <name> <output file> <largest size in bytes>: goes on with a file that is partly there. 22 = refused or not there
  curl -fsS --proto =https --connect-timeout 20 --speed-limit 1000 --speed-time 60 --max-time 14400 --max-filesize "$3" \
    -H "@$CONFIG_DIR/toegang" -C - -o "$2" "$(cat "$CONFIG_DIR/url")/health/kopie/$1" 2>"$CONFIG_DIR/.curl"
}
# A download that broke off stays in .bezig, also until the next round. Only a file that matches the signed list is kept.
fetch() { # <sha256> <size> <name>
  local sha="$1" size="$2" name="${3:?}" part have attempt rc
  part="${BUSY:?}/$name"
  for ((attempt = 1; attempt <= TRIES; attempt++)); do
    have="$(stat -c %s "$part" 2>/dev/null || echo 0)"
    if ((have == size)); then break; fi
    if ((have > size)); then rm -f "${part:?}"; fi
    rc=0; get "$name" "$part" "$size" || rc=$?
    case "$rc" in 0) ;; 22) break ;; 33 | 63) rm -f "${part:?}" ;; *) sleep "$RETRY_SEC" ;; esac
  done
  if [ "$(stat -c %s "$part" 2>/dev/null)" != "$size" ]; then ERROR="$name kon niet volledig worden opgehaald."; return 1; fi
  if [ "$(sha256sum <"$part" | cut -d' ' -f1)" != "$sha" ]; then rm -f "${part:?}"; ERROR="$name klopt niet met de lijst."; return 1; fi
  # Proves that the key at home opens it and that the dump is complete.
  if [[ "$name" == *-gegevens.enc ]] && [[ "$(kopie_decrypt "$part" 2>/dev/null | tar -xOf - database.sql.gz 2>/dev/null | gzip -dc 2>/dev/null | tail -n 1)" != '-- Dump completed'* ]]; then
    rm -f "${part:?}"; ERROR="De databasedump in $name is niet te openen of niet compleet."; return 1
  fi
  chmod 0400 "$part"
  mv -n "$part" "$COPY_DIR/$name" && [ ! -e "$part" ] || { ERROR="$name kon niet worden weggeschreven."; return 1; }
}

FULL=0
fetch_all() {
  local new="${BUSY:?}/lijst" stamp sha size name need=0 room todo=() have
  rm -f "${new:?}"
  if ! get lijst "$new" 1000000; then
    # The shop has made no copy yet, or does not know the token.
    ERROR="De lijst van de shop is niet op te halen ($(tr -cd '[:print:]' <"$CONFIG_DIR/.curl" | tail -c 60))."; return 1
  fi
  kopie_check_list "$new" || { ERROR="De lijst van de shop is niet ondertekend met onze sleutel."; return 1; }
  stamp="$(kopie_list_stamp "$new")"
  # Leftovers of a copy that the VPS no longer has.
  while read -r name; do
    [ "$name" = lijst ] || grep -q " $name$" "$new" || rm -f "${BUSY:?}/${name:?}"
  done < <(find "$BUSY" -maxdepth 1 -type f -printf '%f\n')
  [ ! -f "$COPY_DIR/lijst-$stamp" ] || return 0
  # An older list than the one here is a replay, or a VPS that was put back; what is here stays.
  [[ -z "$(newest)" || "$stamp" > "$(newest)" ]] || { ERROR="De shop geeft een oudere lijst dan die van $(newest)."; return 1; }
  while read -r sha size name; do
    [[ "$name" =~ $KOPIE_NAME_RE ]] || { ERROR="De lijst noemt een onbekend bestand."; return 1; }
    if [ -f "$COPY_DIR/$name" ]; then
      [ "$(stat -c %s "$COPY_DIR/$name")" = "$size" ] || { ERROR="$name is anders dan de kopie die er al staat; die blijft staan."; return 1; }
      continue
    fi
    have="$(stat -c %s "$BUSY/$name" 2>/dev/null || echo 0)"
    todo+=("$sha $size $name"); need=$((need + size - have))
  done < <(kopie_list_files "$new")
  room=$(($(free_bytes) - $(reserve_bytes)))
  if ((need > room)); then
    FULL=1; ERROR="De schijf van de VM is te klein: nodig $(gb "$need") GB, vrij $(gb "$(free_bytes)") GB, waarvan $(gb "$(reserve_bytes)") GB vrij blijft."; return 1
  fi
  for name in "${todo[@]}"; do
    # shellcheck disable=SC2086 # three words
    fetch $name || return 1
  done
  # The list last: only with it does this night count.
  chmod 0400 "$new"; mv -f "$new" "$COPY_DIR/lijst-$stamp" || { ERROR="De lijst kon niet worden weggeschreven."; return 1; }
  log "kopie van $stamp opgehaald: ${#todo[@]} bestanden, $(gb "$need") GB"
}

# By the day it was fetched. Files of the shop stay as long as a list that is kept needs them.
prune() {
  local name
  while read -r name; do remove_copy "$name"; done < <(comm -23 <(older 'lijst-*' "$KEEP_FILES_DAYS") <(list 'lijst-*' | tail -n "$KEEP_ALWAYS"))
  while read -r name; do remove_copy "$name"; done < <(comm -23 <(older 'shop-*-gegevens.enc' "$KEEP_DATA_DAYS") <(list 'shop-*-gegevens.enc' | tail -n "$KEEP_ALWAYS"))
  [ -n "$(newest)" ] || return 0
  while read -r name; do
    grep -qs " $name$" "$COPY_DIR"/lijst-* || remove_copy "$name"
  done < <(list 'shop-*-vol.enc'; list 'shop-*-deel.enc')
}

run_round() {
  local state=ok
  [ -s "$KOPIE_KEY" ] && [ -s "$CONFIG_DIR/url" ] || die "nog niet ingericht; draai eerst --installeren"
  [ -f "$MARKER" ] || die "$COPY_DIR is niet de map van de kopieën; is de schijf of share gekoppeld? Anders eerst --installeren"
  exec 9>"$CONFIG_DIR/.lock"
  flock -n 9 || { log "er loopt al een ronde"; return 0; }
  install -d -m 0700 "$BUSY"
  fetch_all || state=fout
  # Only a good round cleans up, except when the room is the problem: then what is past its days goes, and once more.
  if [ "$state" = fout ] && ((FULL == 1)); then prune; state=ok ERROR=""; fetch_all || state=fout; fi
  if [ "$state" = ok ]; then prune; else log "FOUT: $ERROR"; fi
  curl -fsS --proto =https --max-time 60 --retry 3 -H "@$CONFIG_DIR/toegang" -H 'Content-Type: application/json' -o /dev/null \
    --data-binary "$(printf '{"state":"%s","newest":"%s","message":"%s"}' "$state" "$(newest)" "$(tr -d '"\\' <<<"$ERROR" | tr -cd '[:print:]')")" \
    "$(cat "$CONFIG_DIR/url")/health/kopie" || log "LET OP: melden aan de shop mislukt"
  [ "$state" = ok ]
}

unpack() { # <stamp> <folder>
  local wanted="$COPY_DIR/lijst-$1" out="${2:?}" sha size name work
  [ -s "$KOPIE_KEY" ] || die "geen sleutel; draai eerst --installeren"
  # After 14 days only the database is left. The files then come from another night.
  if [ ! -f "$wanted" ] && [ -f "$COPY_DIR/shop-$1-gegevens.enc" ]; then
    [ ! -e "$out" ] || die "$out bestaat al"
    install -d -m 0700 "$out" || die "$out is niet te maken"
    { kopie_decrypt "$COPY_DIR/shop-$1-gegevens.enc" | tar -xf - -C "$out" database.sql.gz instellingen && gzip -t "$out/database.sql.gz"; } || die "de databasedump is niet uit te pakken"
    log "LET OP: van $1 is alleen de database er nog. Pak ook de oudste nacht met bestanden uit en zet site.tar.gz daarvan in $out"
    return 0
  fi
  [ -f "$wanted" ] || die "van $1 is geen kopie (zie --diagnose)"
  kopie_check_list "$wanted" || die "de lijst van $1 klopt niet"
  [ ! -e "$out" ] || die "$out bestaat al"
  # Everything is checked before anything is made.
  while read -r sha size name; do
    [[ "$name" != *-gegevens.enc || "$name" == "shop-$1-gegevens.enc" ]] || continue
    log "controleren: $name"
    [ "$(sha256sum <"$COPY_DIR/$name" | cut -d' ' -f1)" = "$sha" ] || die "$name ontbreekt of is beschadigd"
  done < <(kopie_list_files "$wanted")
  work="$out/.bezig"; install -d -m 0700 "$out" "$work" || die "$out is niet te maken"
  kopie_decrypt "$COPY_DIR/shop-$1-gegevens.enc" | tar -xf - -C "$out" database.sql.gz instellingen || die "de databasedump is niet uit te pakken"
  # In order: the full copy, then every part. Each part also removes what was removed in the shop.
  while read -r name; do
    log "uitpakken: $name"
    kopie_decrypt "$COPY_DIR/$name" | tar --listed-incremental=/dev/null --numeric-owner -xpzf - -C "$work" || die "$name is niet uit te pakken"
  done < <(kopie_list_files "$wanted" | cut -d' ' -f3 | grep -v gegevens | sort)
  tar --numeric-owner -czf "$out/site.tar.gz" -C "$work" site || die "het inpakken van de bestanden is mislukt"
  rm -rf "${out:?}/.bezig"
  log "klaar: $out is weer een gewone back-up. Zet hem op de VPS als back-ups/$1 in de map van de shop en draai: aquatech-servertaken taak 0024 --back-up-terugzetten $1"
}

case "$MODE" in
  --nu) require_cmd curl openssl flock find comm tar gzip; run_round ;;
  --uitpakken) require_cmd openssl tar gzip; unpack "$2" "$3" ;;
  --diagnose)
    echo "  map: $COPY_DIR $([ -f "$MARKER" ] || echo '(NIET INGERICHT of niet gekoppeld)')"
    echo "  volledig terug te zetten: $(list 'lijst-*' | cut -d- -f2 | paste -sd' ' | grep . || echo geen)"
    echo "  databasedumps: $(list 'shop-*-gegevens.enc' | wc -l), bestanden: $(list 'shop-*-vol.enc' | wc -l) volledig en $(list 'shop-*-deel.enc' | wc -l) met wijzigingen"
    [ ! -d "$COPY_DIR" ] || echo "  ruimte: $(du -sh "$COPY_DIR" | cut -f1) in gebruik, $(gb "$(free_bytes)") GB vrij, waarvan $(gb "$(reserve_bytes)") GB vrij blijft"
    echo "  timer: $(systemctl is-active wpshop-kopie.timer 2>/dev/null || true)"
    journalctl -u wpshop-kopie.service -n 15 --no-pager 2>/dev/null | sed 's/^/    /' || true
    ;;
  --installeren)
    require_cmd curl openssl flock find comm tar gzip systemctl
    [ ! -d "${SHOP_DIR:-/opt/aquatech-wpshop}" ] || die "hier draait de shop zelf; deze taak hoort op de VM van de hersteltest"
    [ -s "$MASTER_KEY_FILE" ] || die "geen hoofdsleutel op deze VM ($MASTER_KEY_FILE); richt eerst de hersteltest in (servertaak 0022)"
    if [ ! -f "$MARKER" ]; then
      [ -z "$(ls -A "$COPY_DIR" 2>/dev/null)" ] || die "$COPY_DIR is niet leeg; kies een eigen map met COPY_DIR"
      { install -d -m 0700 "$COPY_DIR" && : >"$MARKER"; } || die "$COPY_DIR is niet te beschrijven"
    fi
    umask 077
    { install -d -m 0700 "$CONFIG_DIR" && printf '%s\n' "$2" >"$CONFIG_DIR/url" && printf '%s\n' "$COPY_DIR" >"$CONFIG_DIR/map" \
      && kopie_derive kopie "$MASTER_KEY_FILE" >"$KOPIE_KEY" && printf 'Authorization: Bearer %s\n' "$(kopie_token)" >"$CONFIG_DIR/toegang"; } || die "$CONFIG_DIR is niet te beschrijven"
    # Its own copy, so moving the checkout of the restore test never changes this.
    if [ "$HERE" != "$PROGRAM_DIR" ]; then
      { install -d -m 0755 "$PROGRAM_DIR" && install -m 0755 "$HERE/$(basename "$0")" "$PROGRAM_DIR/0029-wordpress-kopie-bewaren.sh" \
        && install -m 0644 "$HERE/lib.sh" "$HERE/wpshop-kopie-lib.sh" "$PROGRAM_DIR/"; } || die "$PROGRAM_DIR is niet te beschrijven"
    fi
    cat >"$UNITS/wpshop-kopie.service" <<UNIT
[Unit]
Description=WordPress-shop: kopie van de back-ups bewaren (servertaak 0029)
Wants=network-online.target
After=network-online.target
[Service]
Type=oneshot
Nice=10
ExecStart=/usr/bin/env bash $PROGRAM_DIR/0029-wordpress-kopie-bewaren.sh --nu
UNIT
    cat >"$UNITS/wpshop-kopie.timer" <<'UNIT'
[Unit]
Description=WordPress-shop: elk uur kijken of er een nieuwe back-up is
[Timer]
OnCalendar=*-*-* *:40:00
Persistent=true
[Install]
WantedBy=timers.target
UNIT
    chmod 0644 "$UNITS/wpshop-kopie.service" "$UNITS/wpshop-kopie.timer"
    systemctl daemon-reload
    systemctl enable --now wpshop-kopie.timer || die "de timer wpshop-kopie.timer startte niet"
    systemctl start --no-block wpshop-kopie.service || die "de eerste ronde startte niet"
    log "klaar: elk uur een kopie in $COPY_DIR; de eerste ronde loopt nu op de achtergrond"
    log "vrij: $(gb "$(free_bytes)") GB, waarvan $(gb "$(reserve_bytes)") GB vrij blijft"
    ;;
esac
