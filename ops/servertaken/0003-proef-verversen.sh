#!/usr/bin/env bash
# Servertaak 0003 — proefomgeving (stack hub-proef) inrichten of verversen.
# Doel:      de nieuwe stack naast de live oude app draaien op een KOPIE van productie, zodat de overname-keten
#            (entrypoint.sh, Takeover::STEPS) en de schermen getest kunnen worden zonder dat iets naar buiten gaat.
#            Elke run: proefstack stoppen, eigen database en volumes wissen, verse kopie van schema `aquatech`
#            (pg_dump uit de productiecontainer: alleen lezen), sleutels van externe diensten uit de kopie wissen,
#            nieuwste images starten (migraties + overname), shopsleutel voor de oude webshop, inloglinks tonen.
# Gebruik:   sudo ops/servertaken/0003-proef-verversen.sh hub-proef [--installeren|--aanvraag]
#              --installeren  zet ook de systemd-units neer: hub-proef-verversen.path (knop "Proefomgeving
#                             verversen" in de oude app) en hub-proef-bijwerken.timer (elk kwartier nieuwe images)
#              --aanvraag     aangeroepen door de path-unit: alleen als de aanvraag er ligt (wordt eerst weggehaald)
#            De uitkomst staat in <oude app>/update/status/proef.json (de oude app toont hem).
#            Eerste keer via servertaak 025 van de oude app (die roept 0001 met DB_MODE=proef aan en daarna deze).
# Vereist:   0001 met DB_MODE=proef; root; de productiedatabase draait als container PROD_DB_CONTAINER
#            (standaard aquatech-postgres); de hoofdsleutel van de oude app op LEGACY_MASTER_KEY_SOURCE;
#            minstens PROEF_MIN_FREE_MB (standaard 1800) beschikbaar geheugen.
# Idempotent: ja; elke run begint met een lege proefdatabase. Productie wordt alleen gelezen (pg_dump), nooit
#            gestopt of beschreven. Alles wat in de proefomgeving was ingevoerd is daarna weg.
# Terugdraaien: `docker compose -p hub-proef down -v`, de units hub-proef-* uitzetten en de stackmap verwijderen.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-proef ] || die "deze taak is alleen voor hub-proef (nooit voor test of productie)"
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --aanvraag || "$MODE" == --installeren ]] || die "onbekende optie: $MODE (--installeren of --aanvraag)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock openssl sha256sum

OLD_APP_DIR="${OLD_APP_DIR:-/opt/apps/aquatech}"
PROD_DB_CONTAINER="${PROD_DB_CONTAINER:-aquatech-postgres}"
LEGACY_MASTER_KEY_SOURCE="${LEGACY_MASTER_KEY_SOURCE:-$OLD_APP_DIR/secrets/master-key}"
PROEF_MIN_FREE_MB="${PROEF_MIN_FREE_MB:-1800}"
REQUEST_FILE="$OLD_APP_DIR/update/request/proef-verversen.json"
STATUS_FILE="$OLD_APP_DIR/update/status/proef.json"

# Status for the old app (Beheer > Systeem > Updates): fixed fields only, never a secret or a link.
write_status() { # <state> <message>
  local dir tmp now
  dir="$(dirname "$STATUS_FILE")"
  [ -d "$dir" ] || return 0
  now="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  tmp="$(mktemp "$dir/.proef.XXXXXX")"
  printf '{"state":"%s","message":"%s","at":"%s","startedAt":"%s"}\n' "$1" "${2//\"/\'}" "$now" "${STARTED_AT:-$now}" >"$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$STATUS_FILE"
}
STARTED_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
FAILURE_LOG="$OLD_APP_DIR/update/status/proef-fout.log"
# Copies the cause of a failed start (written by 0002) to the old app's status directory, without passwords,
# tokens or keys, and prints the first line that names the error.
publish_failure_log() {
  local source="$STACK_DIR/laatste-fout.log" dir tmp
  dir="$(dirname "$FAILURE_LOG")"
  # A log of an earlier run never stands next to a new failure with another cause.
  rm -f "$FAILURE_LOG"
  [ -d "$dir" ] && [ -f "$source" ] && [ ! -L "$source" ] && [ "$source" -nt "$STATUS_FILE" ] || return 0
  tmp="$(mktemp "$dir/.proef-fout.XXXXXX")"
  # Masks key=value, key: value, quoted values with spaces (key = "a b c" or 'a b c'), JSON ("key":"value"),
  # Bearer and Basic credentials and passwords in URLs (up to the last @, so a password may contain @ or /).
  tail -n 200 "$source" | sed -E \
    -e 's/((bearer|basic)[[:space:]]+)[^[:space:],"]+/\1***/Ig' \
    -e "s/((password|passwd|pwd|secret|token|api[_-]?key|app_key|authorization)[^=:\"']{0,20}[\"']?[[:space:]]*[=:][[:space:]]*)\"[^\"]*\"/\\1\"***\"/Ig" \
    -e "s/((password|passwd|pwd|secret|token|api[_-]?key|app_key|authorization)[^=:\"']{0,20}[\"']?[[:space:]]*[=:][[:space:]]*)'[^']*'/\\1'***'/Ig" \
    -e 's/("?(password|passwd|pwd|secret|token|api[_-]?key|app_key|authorization)[^=:"]{0,20}"?[[:space:]]*[=:][[:space:]]*"?)[^[:space:],"]+/\1***/Ig' \
    -e 's#(://[^/[:space:]@:]+:)[^[:space:]]*@#\1***@#g' >"$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$FAILURE_LOG"
  grep -m1 -iE 'error|fatal|failed|exception|unhealthy' "$FAILURE_LOG" | tr -d '\\"\000-\037' | cut -c1-150 || true
}
finish() { # [exit code]
  local rc="${1:-$?}" cause
  if [ "$rc" -eq 0 ]; then
    rm -f "$FAILURE_LOG"
    write_status klaar "Proefomgeving ververst"
  else
    cause="$(publish_failure_log)"
    write_status mislukt "Verversen mislukt${cause:+: $cause} (logregels hieronder)"
  fi
}

if [ "$MODE" = --aanvraag ]; then
  # The request directory is writable for the old app: trust nothing in it, only "it exists".
  if [ -L "$REQUEST_FILE" ] || [ ! -e "$REQUEST_FILE" ]; then rm -f "$REQUEST_FILE"; log "geen aanvraag"; exit 0; fi
  rm -f "$REQUEST_FILE"
fi

[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001 (servertaak 025 doet dat)"

if [ "$MODE" = --installeren ]; then
  units="${SYSTEMD_DIR:-/etc/systemd/system}"
  tasks="$REPO_DIR/ops/servertaken"
  cat >"$units/hub-proef-verversen.service" <<UNIT
[Unit]
Description=AquaTech proefomgeving verversen (servertaak 0003)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $tasks/0003-proef-verversen.sh hub-proef --aanvraag
TimeoutStartSec=3600
UNIT
  cat >"$units/hub-proef-verversen.path" <<UNIT
[Unit]
Description=Knop Proefomgeving verversen in de oude app
[Path]
PathExists=$REQUEST_FILE
Unit=hub-proef-verversen.service
[Install]
WantedBy=multi-user.target
UNIT
  cat >"$units/hub-proef-bijwerken.service" <<UNIT
[Unit]
Description=AquaTech proefomgeving: nieuwste images (servertaak 0002)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $tasks/0002-stack-bijwerken.sh hub-proef
TimeoutStartSec=900
UNIT
  cat >"$units/hub-proef-bijwerken.timer" <<UNIT
[Unit]
Description=AquaTech proefomgeving elk kwartier bijwerken
[Timer]
OnCalendar=*:7/15
Persistent=true
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now hub-proef-verversen.path hub-proef-bijwerken.timer
  log "units hub-proef-verversen.path en hub-proef-bijwerken.timer staan aan"
fi
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = proef ] || die "DB_MODE in $STACK_DIR/.env moet proef zijn"
exec 9>"$STACK_DIR/.update.lock"
flock -w 600 9 || die "andere update of verversing loopt al"
trap 'finish $?' EXIT
write_status bezig "Proefomgeving wordt ververst"
require_disk

docker inspect --format '{{.State.Running}}' "$PROD_DB_CONTAINER" 2>/dev/null | grep -qx true \
  || die "productiedatabase $PROD_DB_CONTAINER draait niet"
[ -s "$LEGACY_MASTER_KEY_SOURCE" ] || die "hoofdsleutel van de oude app niet gevonden ($LEGACY_MASTER_KEY_SOURCE)"

# Secrets of this stack (0444 in a 0700 directory, like 0001).
put_secret() { # <name> <content on stdin>
  local file="$STACK_DIR/secrets/$1"
  ( umask 077; cat >"$file.new" ); chmod 0444 "$file.new"; mv -f "$file.new" "$file"
}
put_secret legacy_master_key <"$LEGACY_MASTER_KEY_SOURCE"
superuser_pw="$(cat "$STACK_DIR/secrets/db_superuser_password")"
printf 'postgres://postgres:%s@db:5432/%s?sslmode=disable' "$superuser_pw" "$(env_get DB_DATABASE "$STACK_DIR/.env")" | put_secret old_database_url
[ -s "$STACK_DIR/secrets/shop_api_key" ] || printf 'shp_%s' "$(openssl rand -hex 32)" | put_secret shop_api_key
touch "$STACK_DIR/images.env"

# Dump first, while the old test data is still there: when production cannot be read, nothing is wiped.
dump="$(mktemp "$STACK_DIR/.dump.XXXXXX")"
trap 'rc=$?; rm -f "$dump"; finish "$rc"' EXIT
log "kopie van productie maken (pg_dump, alleen lezen)"
docker exec "$PROD_DB_CONTAINER" pg_dump -U postgres -d aquatech -n aquatech -Fc --no-owner --no-acl >"$dump" \
  || die "pg_dump van productie mislukt; de proefomgeving is niet gewijzigd"
[ -s "$dump" ] || die "lege dump; de proefomgeving is niet gewijzigd"

# Before the images are known (first run) compose still needs APP_IMAGE/WEB_IMAGE/OLD_APP_IMAGE to read the files; these calls
# only touch db, so a placeholder is fine (the shell environment wins over images.env).
compose_db() { APP_IMAGE=placeholder.invalid/app WEB_IMAGE=placeholder.invalid/web OLD_APP_IMAGE=placeholder.invalid/oud compose "$@"; }

log "proefstack stoppen en eigen database en volumes wissen"
compose_db down --remove-orphans --volumes

# Memory, measured with the test stack stopped: it must never push production out. Not enough = it stays off.
free_mb="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}")"
[ "${free_mb:-0}" -ge "$PROEF_MIN_FREE_MB" ] \
  || die "te weinig geheugen vrij (${free_mb} MB, nodig ${PROEF_MIN_FREE_MB} MB); de proefomgeving blijft uit"

log "eigen database starten"
compose_db up -d --wait --wait-timeout 180 db
proef_psql() { compose_db exec -T db psql -X -q -v ON_ERROR_STOP=1 -U postgres -d "$(env_get DB_DATABASE "$STACK_DIR/.env")" "$@"; }

# Roles the old schema's policies name must exist, otherwise those statements fail during the restore.
proef_psql <<'SQL'
SELECT 'CREATE ROLE ' || r || ' NOLOGIN' FROM unnest(ARRAY['aquatech', 'aquatech_app', 'aquatech_runtime']) AS r
  WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = r) \gexec
SQL
log "kopie terugzetten in de proefdatabase"
compose_db exec -T db pg_restore -U postgres -d "$(env_get DB_DATABASE "$STACK_DIR/.env")" --no-owner --no-acl <"$dump" \
  || log "pg_restore meldde fouten (rechten of beleid van de oude app); de tabellen worden hieronder gecontroleerd"
rm -f "$dump"
tables="$(proef_psql -At -c "SELECT count(*) FROM pg_tables WHERE schemaname = 'aquatech'")"
[ "${tables:-0}" -gt 10 ] || die "kopie onvolledig ($tables tabellen in schema aquatech)"

# Keys of external services out of the COPY, before anything reads it: the test stack never holds a live Mollie key,
# a Visma or Google token, DPD or SMTP passwords, the captcha secret or the access code. The Graph secret stays
# (mail only goes to MAIL_ALWAYS_TO) and the AI key stays (the tenant's own key, no customer effect).
log "sleutels van externe diensten uit de kopie wissen"
proef_psql <<'SQL'
DELETE FROM aquatech.settings WHERE key IN (
  'mollieApiKey', 'vismaRefreshToken', 'vismaClientSecret', 'dpdPassword', 'backupDriveClientSecret',
  'backupDriveRefreshToken', 'captchaSecret', 'shopConsumerKey', 'shopConsumerSecret', 'mailPassword', 'accessCode');
-- Copied sessions of production: never valid here.
DELETE FROM aquatech.sessions;
-- The takeover reads the old schema as app_migrate (docs/omzetting/cutover.md). The copy keeps the old app's row
-- security, which would show that role no rows at all; in this throw-away database it may read past it.
ALTER ROLE app_migrate BYPASSRLS;
GRANT USAGE ON SCHEMA aquatech TO app_migrate;
GRANT SELECT ON ALL TABLES IN SCHEMA aquatech TO app_migrate;
SQL

# Mail: only to the mailbox mail is sent from (the test catch-all), read from the copied mail settings. Without
# one: the log mailer, so nothing leaves at all.
catch_all="$(proef_psql -At -c "SELECT substring(value::jsonb->>'from' from '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+') FROM aquatech.settings WHERE key = 'mailServer' ORDER BY (value::jsonb->>'from') IS NULL LIMIT 1" || true)"
set_env() { # <key> <value>: replaces or appends one line in .env
  local file="$STACK_DIR/.env"
  ( umask 077; grep -v -E "^$1=" "$file" >"$file.new" || true; printf '%s=%s\n' "$1" "$2" >>"$file.new" )
  chmod 0600 "$file.new"; mv -f "$file.new" "$file"
}
if [[ "$catch_all" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+$ ]]; then
  set_env MAIL_ALWAYS_TO "$catch_all"; set_env MAIL_MAILER graph
  log "mail gaat alleen naar de afzendermailbox $catch_all"
else
  set_env MAIL_ALWAYS_TO ""; set_env MAIL_MAILER log
  log "geen afzenderadres gevonden: mail gaat alleen naar de log"
fi
set_env OLD_APP_UPSTREAM oudeapp:3300

log "nieuwste images starten (migraties en overname draaien op de kopie)"
HUB_UPDATE_LOCKED=1 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force

# Shop key for the old webshop of this stack (ADR 0061): only the SHA-256 is stored, like the app does.
token="$(cat "$STACK_DIR/secrets/shop_api_key")"
hash="$(printf '%s' "$token" | sha256sum | cut -d' ' -f1)"
proef_psql -v hash="$hash" -v hint="${token: -4}" -v schema="$(env_get DB_SCHEMA "$STACK_DIR/.env")" <<'SQL'
INSERT INTO :"schema".shop_clients (id, tenant_id, name, token_hash, token_hint, created_at, updated_at)
SELECT gen_random_uuid(), (SELECT id FROM :"schema".tenants ORDER BY created_at LIMIT 1), 'Webshop proefomgeving', :'hash', :'hint', now(), now()
WHERE NOT EXISTS (SELECT 1 FROM :"schema".shop_clients WHERE token_hash = :'hash');
SQL
compose restart oudeapp >/dev/null

# Sign-in: one-time "wachtwoord instellen" links for the active managers of this copy (they only work here).
# Shown in this terminal only; with no account at all the catch-all mailbox becomes the first manager.
emails="$(proef_psql -At -v schema="$(env_get DB_SCHEMA "$STACK_DIR/.env")" <<'SQL'
SELECT u.email FROM :"schema".users u JOIN :"schema".roles r ON r.id = u.role_id
 WHERE r.key = 'beheerder' AND u.disabled_at IS NULL ORDER BY u.email;
SQL
)"
if [ -z "$emails" ] && [ -n "$catch_all" ]; then
  openssl rand -base64 30 | compose exec -T app php artisan auth:create-owner "$catch_all" --name=Beheerder --password-stdin >/dev/null || true
  emails="$catch_all"
fi
log "inloglinks (eenmalig, alleen voor de proefomgeving):"
for email in $emails; do
  printf '  %s\n    ' "$email"
  compose exec -T app php artisan gebruikers:wachtwoordlink "$email" 2>/dev/null | head -n1 || echo "(geen link)"
done
log "klaar: $(env_get APP_URL "$STACK_DIR/.env")"
