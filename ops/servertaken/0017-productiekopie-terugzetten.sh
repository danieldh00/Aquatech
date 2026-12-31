#!/usr/bin/env bash
# Servertaak 0017 — put a copy of production on a develop stack (ADR 0164). Runs on the VPS, only for hub-test.
# Doel:      replaces ALL data of the develop stack with the copy made by 0016 and makes it safe to run:
#              - the way out is closed (EGRESS=dicht: no Mollie, DPD, Visma, Graph, Drive, AI or push call can leave);
#              - mail stays on the log mailer and the copied mail settings are switched off (MAIL_SETTINGS_WIN=false), so
#                nothing is sent to a real person, also if the way out is opened later;
#              - every stored secret (Laravel-encrypted value) is deleted from the settings, plus sessions, shop
#                sessions, tokens, OAuth grants (MCP), queued and failed jobs, cache and push subscriptions, and the
#                tokens of the health API and the back-up pull API: nothing of production keeps working here.
#            After a good run the copy itself (the .dump.enc, and the .sleutel when no 0019 archive waits next to it)
#            is deleted from disk.
#            The stack's own app_key stays; the copy's encrypted values would be unreadable with it anyway.
# Gebruik:   sudo ops/servertaken/0017-productiekopie-terugzetten.sh hub-test <hub-kopie-….dump.enc> <hub-kopie-….sleutel> [--geheimen-houden]
#            --geheimen-houden keeps the encrypted settings (keys of external services) in the copy. They only work
#            after 0020 installed the production app_key, and stay inert while EGRESS=dicht (nothing can leave).
#            Sessions, tokens, OAuth grants and the two API tokens are wiped with this option too.
# Vereist:   root; docker; stack hub-test with DB_MODE=eigen created and running (0001, 0002).
# Idempotent: yes; every run starts with an empty schema. Whatever was entered on develop before is gone.
# Terugdraaien: run it again with another copy, or `docker compose -p hub-test down -v` and 0001/0002 for an empty stack.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-test ] || die "deze taak is alleen voor hub-test (nooit voor productie)"
DUMP="${2:-}"; KEYFILE="${3:-}"; KEEP_SECRETS=0
case "${4:-}" in
  '') ;;
  --geheimen-houden) KEEP_SECRETS=1 ;;
  *) die "onbekende optie: ${4} (alleen --geheimen-houden)" ;;
esac
[ -s "$DUMP" ] && [ -s "$KEYFILE" ] || die "geef <kopie.dump.enc> en <kopie.sleutel> (bestaande, niet lege bestanden)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = eigen ] || die "alleen voor een stack met een eigen database (DB_MODE=eigen)"
DB="$(env_get DB_DATABASE "$STACK_DIR/.env")"; DB="${DB:-aquatech}"
SCHEMA="$(env_get DB_SCHEMA "$STACK_DIR/.env")"; SCHEMA="${SCHEMA:-hub}"
[[ "$DB" =~ ^[A-Za-z0-9_]+$ && "$SCHEMA" =~ ^[A-Za-z0-9_]+$ ]] || die "ongeldige database- of schemanaam in .env"
require_disk

set_env() { # <key> <value>: replaces or appends one line in .env
  local file="$STACK_DIR/.env"
  ( umask 077; grep -v -E "^$1=" "$file" >"$file.new" || true; printf '%s=%s\n' "$1" "$2" >>"$file.new" )
  chmod 0600 "$file.new"; mv -f "$file.new" "$file"
}
dbexec() { compose exec -T db "$@"; }
psql_pg() { dbexec psql -X -q -v ON_ERROR_STOP=1 -U postgres -d "$DB" "$@"; }

# First close the way out and keep mail on the log, before any data is in the database.
set_env EGRESS dicht
set_env MAIL_MAILER log
set_env MAIL_ALWAYS_TO ''
set_env MAIL_SETTINGS_WIN false
log "uitgaand verkeer dicht, mail naar het log, mailinstellingen uit de kopie uitgeschakeld"

[ "$(compose ps --status running --format '{{.Service}}' db 2>/dev/null | grep -c '^db$')" = 1 ] \
  || die "de database van hub-test draait niet; draai eerst 0002 hub-test"

WORK="$(mktemp -d "$STACK_DIR/.kopie.XXXXXX")"; chmod 700 "$WORK"
trap 'rm -rf "$WORK"' EXIT
log "ontsleutelen en controleren"
openssl enc -d -aes-256-cbc -pbkdf2 -pass "file:$KEYFILE" -in "$DUMP" -out "$WORK/kopie.dump" 2>/dev/null \
  || die "ontsleutelen mislukt: klopt het .sleutel-bestand bij deze kopie?"
contents="$(dbexec pg_restore -l <"$WORK/kopie.dump" 2>/dev/null || true)"
grep -q 'TABLE DATA' <<<"$contents" || die "de kopie heeft geen tabellen; niets gewijzigd"

log "app stoppen (de edge toont het onderhoudsscherm)"
compose stop web app queue scheduler ssr >/dev/null

log "schema $SCHEMA vervangen door de kopie"
psql_pg -v schema="$SCHEMA" <<'SQL'
DROP SCHEMA IF EXISTS :"schema" CASCADE;
CREATE SCHEMA :"schema" AUTHORIZATION app_migrate;
REVOKE ALL ON SCHEMA :"schema" FROM PUBLIC;
GRANT USAGE ON SCHEMA :"schema" TO app;
-- Dropping the schema dropped these too (10-roles.sh sets them once): without them the app cannot read a table that a
-- later migration creates (Melding: TAK-0349).
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA :"schema" GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA :"schema" GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA :"schema" GRANT EXECUTE ON FUNCTIONS TO app;
SQL
docker cp "$WORK/kopie.dump" "$(compose ps -q db)":/tmp/kopie.dump
# The dump holds a CREATE SCHEMA entry; the schema is made above (owner app_migrate, no CREATE right on the database
# needed), so that one entry is left out of the restore list (as 0007 does).
dbexec sh -c "pg_restore -l /tmp/kopie.dump | grep -v ' SCHEMA - $SCHEMA ' >/tmp/kopie.lijst"
dbexec pg_restore -U postgres -d "$DB" --role=app_migrate --no-owner --no-acl --exit-on-error -L /tmp/kopie.lijst /tmp/kopie.dump \
  || { dbexec rm -f /tmp/kopie.dump /tmp/kopie.lijst; die "terugzetten mislukt; het schema is leeg of half. Draai de taak opnieuw"; }
dbexec rm -f /tmp/kopie.dump /tmp/kopie.lijst
psql_pg -v schema="$SCHEMA" <<'SQL'
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA :"schema" TO app;
GRANT USAGE, SELECT, UPDATE ON ALL SEQUENCES IN SCHEMA :"schema" TO app;
GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA :"schema" TO app;
-- The audit log stays append-only for the app (migration 0006).
REVOKE UPDATE, DELETE, TRUNCATE ON :"schema".audit_log FROM app;
SQL

log "geheimen, sessies en wachtrij uit de kopie wissen"
psql_pg -v schema="$SCHEMA" -v keep="$KEEP_SECRETS" <<'SQL'
SET search_path = :"schema";
-- Every secret setting is a Laravel-encrypted value ({"enc": ...}, also nested in a service's config).
\if :keep
\else
DELETE FROM settings WHERE value::text LIKE '%eyJpdiI6%';
\endif
-- Bearer tokens of production (health API, back-up pull API) never work on the copy, also with --geheimen-houden.
DELETE FROM settings WHERE key IN ('healthApi', 'backupPullApi', 'inquiriesShopApi', 'inquiriesServiceApi');
DO $$
DECLARE t text;
BEGIN
  FOREACH t IN ARRAY ARRAY['sessions', 'personal_access_tokens', 'password_reset_tokens', 'invitation_tokens', 'jobs', 'failed_jobs',
                           'job_batches', 'cache', 'cache_locks', 'push_subscriptions', 'oauth_grants', 'shop_sessions']
  LOOP
    IF to_regclass(format('%I.%I', current_schema(), t)) IS NOT NULL THEN
      EXECUTE format('DELETE FROM %I', t);
    END IF;
  END LOOP;
END $$;
SQL
left="$(psql_pg -At -v schema="$SCHEMA" -c "SELECT count(*) FROM $SCHEMA.settings WHERE value::text LIKE '%eyJpdiI6%'")"
[ "$KEEP_SECRETS" = 1 ] || [ "$left" = 0 ] || die "er staan nog $left versleutelde instellingen in de kopie; de app is niet gestart"

log "stack starten (migraties lopen mee)"
# Wait for a running timer update instead of skipping: the copy is only deleted below once this start really ran.
HUB_UPDATE_WAIT=900 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force
# The copy is on the stack now: do not leave production data lying around. The key stays while its 0019 archive
# (same name, .bestanden.enc) waits next to it (0020 needs it and deletes it afterwards).
rm -f "$DUMP"
if [ -e "${KEYFILE%.sleutel}.bestanden.enc" ]; then
  log "kopie $DUMP verwijderd; de sleutel blijft voor servertaak 0020"
else
  rm -f "$KEYFILE"; log "kopie $DUMP en de sleutel verwijderd"
fi
log "klaar. Log in op de develop-hostname met je gewone account. Sleutels van externe diensten zijn gewist; voer in Beheer"
log "alleen testsleutels in. Wil je de kopie vernieuwen: 0016 op apps01, dan deze taak opnieuw."
