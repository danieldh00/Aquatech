#!/usr/bin/env bash
# Encrypted logical backup of the AquaTech PostgreSQL database: schema hub (the app) and, while it still exists, the
# old app's schema aquatech (removed by servertaak 0014, Melding: TAK-0205).
# Runs on apps01, daily via aquatech-pg-backup.timer; by hand:
#   sudo systemctl start aquatech-pg-backup.service     (or: bash /opt/apps/aquatech/pg-backup.sh)
#
# - pg_dump (custom format, compressed) -> openssl AES-256-CBC (PBKDF2) with the master key as password, an
#   HMAC-SHA256 file .hmac next to it, to backups/postgres/<schema>-<date>-<time>.dump.enc (root only).
# - Every backup is checked right away (decrypt + read the table of contents) before it is kept.
# - Retention: daily backups KEEP_DAILY_DAYS (14) days, Sunday ones KEEP_WEEKLY_DAYS (56) days, the newest 3 always.
# - Restore: Beheer > Systeem > Back-ups in the app (servertaak 0009); see docs/noodherstel-nieuwe-stack.md.
# - Keep a copy elsewhere (Google Drive from the app): backups on the same disk do not survive a broken disk. The file
#   secrets/master-key is needed to open them.
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
CONTAINER="${PG_CONTAINER:-aquatech-postgres}"
KEEP_DAILY_DAYS="${KEEP_DAILY_DAYS:-14}"
KEEP_WEEKLY_DAYS="${KEEP_WEEKLY_DAYS:-56}"
KEEP_NEWEST=3
BACKUP_DIR="$APP_DIR/backups/postgres"
KEY_FILE="$APP_DIR/secrets/master-key"

log() { echo "[$(date '+%F %T')] $*"; }
die() { echo "FOUT: $*" >&2; exit 1; }

umask 077
[[ -s "$KEY_FILE" ]] || die "Geen hoofdsleutel ($KEY_FILE): back-up niet mogelijk."
mkdir -p "$BACKUP_DIR"
chmod 700 "$APP_DIR/backups" "$BACKUP_DIR" 2>/dev/null || true
[[ "$(docker inspect -f '{{.State.Health.Status}}' "$CONTAINER" 2>/dev/null || true)" == "healthy" ]] \
  || die "Container $CONTAINER draait niet (healthy)."

# One backup at a time.
exec 8>"$BACKUP_DIR/.lock"
flock -n 8 || { log "Er loopt al een back-up; overslaan."; exit 0; }

STAMP="$(date +%Y%m%d-%H%M%S)"
TMP=""
# Only this run's own half files: the safety dump of a restore (servertaak 0009) writes in the same directory. Files left
# by a run that was killed go after six hours.
half_files() { find "$BACKUP_DIR" -maxdepth 1 -type f \( -name '.bezig-*' -o -name '*.hmac.bezig' \) "$@" -delete 2>/dev/null || true; }
trap 'half_files -name "*-$STAMP*"' EXIT
half_files -mmin +360

encrypt() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY_FILE"; }
decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY_FILE"; }

# Integrity: AES-CBC does not authenticate, so every file gets an HMAC-SHA256 (.hmac) with a key derived from the
# master key. Restore and the restore test check it before decrypting.
mac_of() {
  local mac_key
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY_FILE"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$1" | cut -d' ' -f1
}

# One schema to <schema>-<stamp>.dump.enc: dump, encrypt, verify, HMAC.
backup_schema() { # <schema>
  local schema="$1" final contents
  final="$BACKUP_DIR/$schema-$STAMP.dump.enc"
  TMP="$BACKUP_DIR/.bezig-$schema-$STAMP"
  log "Back-up maken: $final"
  docker exec "$CONTAINER" pg_dump -U postgres -d aquatech -n "$schema" -Fc --no-owner --no-acl | encrypt > "$TMP"
  [[ -s "$TMP" ]] || die "Back-up is leeg."

  # Check: decrypt the whole file (a truncated or damaged backup shows up) and read the table of contents; it must
  # hold tables. pg_restore -l stops once it has the table of contents and openssl then hits a closed pipe ("error
  # writing output file"). That is no failure here (pipefail would count it), so the output is captured first.
  decrypt < "$TMP" >/dev/null 2>&1 || die "Back-up gecontroleerd en afgekeurd (niet te ontsleutelen); niet bewaard."
  contents="$( { decrypt < "$TMP" 2>/dev/null || true; } | docker exec -i "$CONTAINER" pg_restore -l 2>/dev/null || true )"
  if ! grep -q ' TABLE ' <<<"$contents"; then
    die "Back-up gecontroleerd en afgekeurd (geen tabellen in de dump); niet bewaard."
  fi
  mac_of "$TMP" > "$final.hmac.bezig" || die "HMAC maken mislukt; niet bewaard."
  mv -f "$final.hmac.bezig" "$final.hmac"
  mv -f "$TMP" "$final"
  log "Back-up klaar ($(stat -c %s "$final") bytes)"
}

# 1 when the schema exists, 0 when not, empty when the database cannot be asked (then the backup fails below).
schema_exists() { docker exec "$CONTAINER" psql -U postgres -d aquatech -X -Atc "SELECT count(*) FROM pg_namespace WHERE nspname = '$1'" 2>/dev/null || true; }

# Every schema that exists gets its own file; a missing old schema is skipped (dropped by servertaak 0014), a missing
# schema hub is an error: that is the app.
backed_up=0
for schema in aquatech hub; do
  case "$(schema_exists "$schema")" in
    1) backup_schema "$schema"; backed_up=$((backed_up + 1)) ;;
    0) [[ "$schema" == hub ]] && die "Schema hub bestaat niet: geen back-up van de app mogelijk." ;;
    *) die "De database antwoordt niet; back-up niet mogelijk." ;;
  esac
done
(( backed_up > 0 )) || die "Geen schema om te back-uppen."
date -u '+%Y-%m-%dT%H:%M:%SZ' > "$BACKUP_DIR/laatste-geslaagd"

# Clean-up per prefix: daily backups after KEEP_DAILY_DAYS, Sundays after KEEP_WEEKLY_DAYS; the newest KEEP_NEWEST stay.
now_epoch="$(date +%s)"
for prefix in aquatech hub; do
  index=0
  while IFS= read -r file; do
    index=$((index + 1))
    (( index > KEEP_NEWEST )) || continue
    name="$(basename "$file")"
    stamp="${name#"$prefix"-}"; stamp="${stamp%%.dump.enc}"
    [[ "$stamp" =~ ^([0-9]{4})([0-9]{2})([0-9]{2})-([0-9]{2})([0-9]{2})([0-9]{2})$ ]] || continue
    day="${BASH_REMATCH[1]}-${BASH_REMATCH[2]}-${BASH_REMATCH[3]}"
    made="$(date -d "$day ${BASH_REMATCH[4]}:${BASH_REMATCH[5]}:${BASH_REMATCH[6]}" +%s 2>/dev/null || echo "$now_epoch")"
    age_days=$(( (now_epoch - made) / 86400 ))
    limit="$KEEP_DAILY_DAYS"
    [[ "$(date -d "$day" +%u)" == "7" ]] && limit="$KEEP_WEEKLY_DAYS"
    if (( age_days > limit )); then
      rm -f -- "$file" "$file.hmac"
      log "Oude back-up verwijderd: $name"
    fi
  done < <(ls -1t "$BACKUP_DIR"/"$prefix"-*.dump.enc 2>/dev/null)
done
log "Klaar"
