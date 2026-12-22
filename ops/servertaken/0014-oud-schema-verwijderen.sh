#!/usr/bin/env bash
# Servertaak 0014 — remove the old app's database schema `aquatech` after a verified final backup (Melding: TAK-0205).
# Goal:      the old app is gone (0013) and nothing reads schema `aquatech` any more: the new stack lives in schema `hub`
#            and the take-over code was removed (TAK-0203). This task keeps one final, verified, encrypted dump of the
#            old schema outside every clean-up and then drops the schema. The database container, schema `hub`, the
#            nightly backups, WAL and the tunnel are not touched.
#            Steps: checks (old app removed, no object outside the schema depends on it, no session of the old roles)
#            → the fixed pg-backup.sh in OLD_APP_DIR (it skips the old schema once it is gone) → final dump of `aquatech`
#            to OLD_APP_DIR/backups/oud-schema/ (+ .hmac) → verify (HMAC, full decrypt, the dump holds every table of
#            the schema) → DROP SCHEMA aquatech CASCADE in one transaction → login roles of the old app closed
#            (aquatech_runtime, aquatech_app dropped when they own nothing) → marker.
# Usage:     sudo ops/servertaken/0014-oud-schema-verwijderen.sh hub-prod
#            First time via servertaak 035 (runs 0001 on the fixed commit, refreshes the WAL scripts, then this).
# Requires:  root; hub-prod with DB_MODE=bestaand; 0013 done (marker OLD_APP_DIR/.oude-app-verwijderd); the database
#            container PROD_DB_CONTAINER running; the master key in OLD_APP_DIR/secrets/master-key.
# Idempotent: yes; when the schema is gone the task only refreshes pg-backup.sh and reports.
# Undo:      not by a fallback. To bring the old data back: decrypt the final dump with the master key and restore it,
#              openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass file:<OLD_APP_DIR>/secrets/master-key \
#                <OLD_APP_DIR>/backups/oud-schema/aquatech-laatste-<stamp>.dump.enc \
#                | docker exec -i aquatech-postgres pg_restore -U postgres -d aquatech
#            (pg_restore creates schema aquatech again; check the .hmac first with back-up-lib.sh check_mac).
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
[ "$#" -le 1 ] || die "onbekende optie: $2"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock openssl sha256sum

OLD_APP_DIR="${OLD_APP_DIR:-/opt/apps/aquatech}"
source "$(dirname "$0")/back-up-lib.sh"
OLD_SCHEMA=aquatech
FINAL_DIR="$OLD_APP_DIR/backups/oud-schema"
MARKER="$OLD_APP_DIR/.oud-schema-verwijderd"

[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = bestaand ] || die "DB_MODE in $STACK_DIR/.env moet bestaand zijn"
PROD_DB_NAME="$(env_get DB_DATABASE "$STACK_DIR/.env")"; PROD_DB_NAME="${PROD_DB_NAME:-aquatech}"
[ "$(env_get DB_SCHEMA "$STACK_DIR/.env")" != "$OLD_SCHEMA" ] || die "de nieuwe stack gebruikt zelf schema $OLD_SCHEMA; er is niets veranderd"
[ -e "$OLD_APP_DIR/.oude-app-verwijderd" ] || die "de oude app is nog niet verwijderd; draai eerst servertaak 034 (0013)"
[ -s "$KEY_FILE" ] || die "hoofdsleutel ontbreekt in $KEY_FILE"
docker inspect --format '{{.State.Running}}' "$PROD_DB_CONTAINER" 2>/dev/null | grep -qx true \
  || die "productiedatabase $PROD_DB_CONTAINER draait niet"
require_disk

exec 9>"$STACK_DIR/.update.lock"
flock -w 600 9 || die "andere update loopt al"

# The nightly backup must survive the drop: install the version that skips a missing schema first.
install -m 0755 "$REPO_DIR/deploy/apps01/localdb/pg-backup.sh" "$OLD_APP_DIR/pg-backup.sh"
log "pg-backup.sh bijgewerkt (slaat het oude schema over zodra het weg is)"

present="$(prod_psql -c "SELECT count(*) FROM pg_namespace WHERE nspname = '$OLD_SCHEMA'" | tr -cd '0-9')"
# Closes the login roles of the old app: no LOGIN, no database rights, dropped when they own nothing (a role that still
# owns something stays, with a warning). Idempotent; runs on every run so a failed earlier attempt is retried.
close_old_roles() {
  local note rc=0
  note="$(prod_psql 2>&1 <<SQL
DO \$\$
DECLARE role_name text;
BEGIN
  FOREACH role_name IN ARRAY ARRAY['aquatech_runtime', 'aquatech_app'] LOOP
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = role_name) THEN
      EXECUTE format('ALTER ROLE %I NOLOGIN', role_name);
      EXECUTE format('REVOKE ALL ON DATABASE %I FROM %I', current_database(), role_name);
      BEGIN
        EXECUTE format('DROP ROLE %I', role_name);
      EXCEPTION WHEN dependent_objects_still_exist THEN
        RAISE WARNING 'rol % blijft bestaan (zonder inloggen): hij heeft nog rechten of objecten elders', role_name;
      END;
    END IF;
  END LOOP;
END
\$\$;
SQL
)" || rc=$?
  [ -z "$note" ] || printf '%s\n' "$note" | sed 's/^/  /'
  return "$rc"
}

if [ "$present" = 0 ]; then
  close_old_roles || die "oude rollen afsluiten mislukt; draai de taak opnieuw"
  [ -e "$MARKER" ] || date -u +%Y-%m-%dT%H:%M:%SZ >"$MARKER"
  log "schema $OLD_SCHEMA bestaat niet (meer); niets te doen"
  exit 0
fi
[ "$present" = 1 ] || die "kon niet vaststellen of schema $OLD_SCHEMA bestaat"

# 1. Nothing outside the old schema may depend on it: CASCADE would silently drop such an object (a view, a foreign key,
#    a default) in schema hub. Normal and automatic dependencies only; objects inside the schema itself are fine.
#    Column defaults, triggers, policies and rules have no schema of their own (pg_identify_object gives NULL): they
#    belong to the schema of their table, so look that up instead of counting them as "outside".
dependents="$(prod_psql <<SQL
SELECT DISTINCT o.type || ' ' || o.identity
FROM pg_depend d
CROSS JOIN LATERAL pg_identify_object(d.refclassid, d.refobjid, 0) r
CROSS JOIN LATERAL pg_identify_object(d.classid, d.objid, 0) o
CROSS JOIN LATERAL (
  SELECT COALESCE(o.schema, (
    SELECT c.relnamespace::regnamespace::text FROM pg_class c
    WHERE c.oid = CASE d.classid
      WHEN 'pg_attrdef'::regclass THEN (SELECT adrelid FROM pg_attrdef WHERE oid = d.objid)
      WHEN 'pg_trigger'::regclass THEN (SELECT tgrelid FROM pg_trigger WHERE oid = d.objid)
      WHEN 'pg_policy'::regclass THEN (SELECT polrelid FROM pg_policy WHERE oid = d.objid)
      WHEN 'pg_rewrite'::regclass THEN (SELECT ev_class FROM pg_rewrite WHERE oid = d.objid)
    END)) AS schema
) owner
WHERE d.deptype IN ('n', 'a')
  AND (r.schema = '$OLD_SCHEMA' OR (d.refclassid = 'pg_namespace'::regclass AND d.refobjid = '$OLD_SCHEMA'::regnamespace))
  AND owner.schema IS DISTINCT FROM '$OLD_SCHEMA'
  AND NOT (d.classid = 'pg_namespace'::regclass AND d.objid = '$OLD_SCHEMA'::regnamespace)
ORDER BY 1
LIMIT 20;
SQL
)" || die "afhankelijkheden controleren mislukt; er is niets veranderd"
if [ -n "$dependents" ]; then
  log "objecten buiten schema $OLD_SCHEMA die ervan afhangen:"
  printf '%s\n' "$dependents" | sed 's/^/  /'
  die "schema $OLD_SCHEMA wordt nog gebruikt; er is niets veranderd"
fi
sessions="$(prod_psql -c "SELECT count(*) FROM pg_stat_activity WHERE usename IN ('aquatech', 'aquatech_runtime') AND pid <> pg_backend_pid()" | tr -cd '0-9')"
[ "${sessions:-1}" = 0 ] || die "er zijn nog $sessions verbinding(en) van de oude app-rollen; er is niets veranderd"

# 2. Final dump of the old schema, outside the nightly retention (pg-backup.sh) and the clean-up of 0010.
STAMP="$(date -u +%Y%m%d-%H%M%S)"
FINAL="$FINAL_DIR/$OLD_SCHEMA-laatste-$STAMP.dump.enc"
install -d -m 0700 "$FINAL_DIR"
TMP="$FINAL_DIR/.bezig-$STAMP"
trap 'rm -f "$TMP" "$FINAL.hmac.bezig"' EXIT
log "laatste versleutelde dump van schema $OLD_SCHEMA: $FINAL"
docker exec "$PROD_DB_CONTAINER" pg_dump -U postgres -d "$PROD_DB_NAME" -n "$OLD_SCHEMA" -Fc --no-owner --no-acl | encrypt >"$TMP" \
  || die "dump mislukt; er is niets veranderd"
[ -s "$TMP" ] || die "dump is leeg; er is niets veranderd"
mac_of "$TMP" >"$FINAL.hmac.bezig" || die "HMAC maken mislukt; er is niets veranderd"
mv -f "$FINAL.hmac.bezig" "$FINAL.hmac"
mv -f "$TMP" "$FINAL"
chmod 0600 "$FINAL" "$FINAL.hmac"

# 3. Verify before anything goes: the HMAC matches, the whole file decrypts, and the dump holds every table of the schema.
check_mac "$FINAL" || die "HMAC van de laatste dump klopt niet; er is niets veranderd"
decrypt_file "$FINAL" >/dev/null 2>&1 || die "laatste dump is niet te ontsleutelen; er is niets veranderd"
live_tables="$(prod_psql -c "SELECT count(*) FROM pg_tables WHERE schemaname = '$OLD_SCHEMA'" | tr -cd '0-9')"
# pg_restore -l stops reading once it has the table of contents; capture first so pipefail does not count that as an error.
contents="$( { decrypt_file "$FINAL" 2>/dev/null || true; } | docker exec -i "$PROD_DB_CONTAINER" pg_restore -l 2>/dev/null || true )"
dump_tables="$(grep -cE "^[0-9]+; [0-9]+ [0-9]+ TABLE $OLD_SCHEMA " <<<"$contents" || true)"
[[ "$live_tables" =~ ^[0-9]+$ ]] || die "aantal tabellen in schema $OLD_SCHEMA niet te bepalen; er is niets veranderd"
[ "$dump_tables" = "$live_tables" ] \
  || die "laatste dump bevat $dump_tables van de $live_tables tabellen; er is niets veranderd (dump blijft staan: $FINAL)"
log "laatste dump gecontroleerd: HMAC klopt, $dump_tables tabellen, $(stat -c %s "$FINAL") bytes"

# 4. Drop the schema in one transaction, then close the login roles of the old app. The owner role (`aquatech`) owns the
#    database itself and stays; a role that still owns something stays too (a warning, not a failure).
log "schema $OLD_SCHEMA verwijderen"
prod_psql <<SQL || die "schema verwijderen mislukt; de database is ongewijzigd (transactie teruggedraaid)"
BEGIN;
DROP SCHEMA $OLD_SCHEMA CASCADE;
COMMIT;
SQL
close_old_roles || die "schema $OLD_SCHEMA is verwijderd, maar de oude rollen afsluiten mislukte; draai de taak opnieuw"

date -u +%Y-%m-%dT%H:%M:%SZ >"$MARKER"
log "klaar: schema $OLD_SCHEMA verwijderd. Laatste dump: $FINAL (+ .hmac). Schema hub, back-ups, WAL en tunnel staan er nog."
