#!/usr/bin/env bash
# Versleutelde back-up van de eigen PostgreSQL-database van Aquatech (schema aquatech).
# Draait op de app-server (apps01), dagelijks via aquatech-pg-backup.timer; handmatig:
#   sudo systemctl start aquatech-pg-backup.service     (of: bash /opt/apps/aquatech/pg-backup.sh)
#
# - pg_dump (custom-formaat, gecomprimeerd) -> openssl AES-256-CBC (PBKDF2) met de hoofdsleutel van de app als
#   wachtwoord (met een HMAC-SHA256-bestand .hmac ernaast), naar backups/postgres/aquatech-<datum>-<tijd>.dump.enc (map en bestanden alleen voor root).
# - Elke back-up wordt direct gecontroleerd (ontsleutelen + inhoudsopgave lezen) voordat hij blijft staan.
# - Bewaartermijn: dagelijkse back-ups KEEP_DAILY_DAYS (14) dagen, die van zondag KEEP_WEEKLY_DAYS (56) dagen,
#   de nieuwste 3 altijd.
# - Terugzetten: db-local.sh restore <bestand> (vanaf de Proxmox-host), zie deploy/apps01/README.md.
# - Kopieer backups/postgres ook naar een andere plek (bijv. de Proxmox-host): back-ups op dezelfde schijf
#   beschermen niet tegen een kapotte schijf. Het bestand secrets/master-key is nodig om ze te openen.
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

# Eén back-up tegelijk.
exec 8>"$BACKUP_DIR/.lock"
flock -n 8 || { log "Er loopt al een back-up; overslaan."; exit 0; }

STAMP="$(date +%Y%m%d-%H%M%S)"
TMP=""
trap 'rm -f "$BACKUP_DIR"/.bezig-* "$BACKUP_DIR"/*.hmac.bezig' EXIT

encrypt() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY_FILE"; }
decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY_FILE"; }

# Integriteit: AES-CBC authenticeert niet, dus naast elk bestand staat een HMAC-SHA256 (.hmac) met een sleutel die
# uit de hoofdsleutel is afgeleid. Terugzetten en de hersteltest controleren hem vóór het ontsleutelen.
mac_of() {
  local mac_key
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY_FILE"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$1" | cut -d' ' -f1
}

# Eén schema naar <schema>-<tijd>.dump.enc: dump, versleutelen, controleren, HMAC.
backup_schema() { # <schema>
  local schema="$1" final contents
  final="$BACKUP_DIR/$schema-$STAMP.dump.enc"
  TMP="$BACKUP_DIR/.bezig-$schema-$STAMP"
  log "Back-up maken: $final"
  docker exec "$CONTAINER" pg_dump -U postgres -d aquatech -n "$schema" -Fc --no-owner --no-acl | encrypt > "$TMP"
  [[ -s "$TMP" ]] || die "Back-up is leeg."

  # Controle: helemaal ontsleutelen (hele bestand, dus ook een afgekapte of beschadigde back-up valt op) en de
  # inhoudsopgave van de dump lezen; er moeten tabellen in staan. pg_restore -l stopt zodra hij de inhoudsopgave
  # heeft; openssl krijgt dan een gesloten pijp ("error writing output file"). Dat telt hier niet als fout (en
  # pipefail zou dat wel doen), daarom wordt de uitvoer eerst in een variabele opgevangen.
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

backup_schema aquatech
# Na de overstap (ops/servertaken/0004-overstap.sh) staat de nieuwe app in schema hub van dezelfde database: die krijgt
# een eigen bestand (hub-<tijd>.dump.enc), zodat terugzetten en de hersteltest van schema aquatech gelijk blijven.
if [[ "$(docker exec "$CONTAINER" psql -U postgres -d aquatech -Atc "SELECT count(*) FROM pg_namespace WHERE nspname = 'hub'" 2>/dev/null || true)" == 1 ]]; then
  backup_schema hub
fi
date -u '+%Y-%m-%dT%H:%M:%SZ' > "$BACKUP_DIR/laatste-geslaagd"

# Opruimen: dagelijkse back-ups na KEEP_DAILY_DAYS, zondagen na KEEP_WEEKLY_DAYS; de nieuwste KEEP_NEWEST blijven.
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
