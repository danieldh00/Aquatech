#!/usr/bin/env bash
# Servertaak 0016 — copy of production for a develop stack (ADR 0164). Runs on apps01.
# Doel:      a one-off, encrypted copy of schema `hub` of the production database, to put on a develop stack (0017).
#            Read-only for production: only `pg_dump`. The copy is encrypted with a NEW random passphrase that is
#            written next to it (never the master key: the key of the real backups never leaves apps01).
# Gebruik:   sudo ops/servertaken/0016-productiekopie-maken.sh hub-prod [--verzenden <gebruiker@host>]
#            --verzenden  copies the two files with scp to /root/hub-kopie/ on that host (scp asks for the password).
#            Without it the files stay in <stack>/backups/kopie/ and you copy them yourself.
# Vereist:   root; docker; the production database container (PROD_DB_CONTAINER, default aquatech-postgres, healthy).
# Idempotent: yes; every run makes a fresh pair and removes the older pairs of this task (only this folder).
# Terugdraaien: remove <stack>/backups/kopie/. Nothing else changed.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
MODE="${2:-}"; TARGET="${3:-}"
case "$MODE" in
  '') ;;
  --verzenden) [[ "$TARGET" =~ ^[A-Za-z0-9._-]+@[A-Za-z0-9.:-]+$ ]] || die "geef --verzenden <gebruiker@host>" ;;
  *) die "onbekende optie: $MODE (alleen --verzenden <gebruiker@host>)" ;;
esac
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl sha256sum
[ "$MODE" != --verzenden ] || require_cmd scp
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt"

PROD_DB_CONTAINER="${PROD_DB_CONTAINER:-aquatech-postgres}"
DB="$(env_get DB_DATABASE "$STACK_DIR/.env")"; DB="${DB:-aquatech}"
SCHEMA="$(env_get DB_SCHEMA "$STACK_DIR/.env")"; SCHEMA="${SCHEMA:-hub}"
[[ "$DB" =~ ^[A-Za-z0-9_]+$ && "$SCHEMA" =~ ^[A-Za-z0-9_]+$ ]] || die "ongeldige database- of schemanaam in .env"
[ "$(docker inspect -f '{{.State.Health.Status}}' "$PROD_DB_CONTAINER" 2>/dev/null || true)" = healthy ] \
  || die "container $PROD_DB_CONTAINER draait niet (healthy)"
require_disk

OUT="$STACK_DIR/backups/kopie"
umask 077
install -d -m 0700 "$STACK_DIR/backups" "$OUT"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
FILE="$OUT/hub-kopie-$STAMP.dump.enc"; KEY="$OUT/hub-kopie-$STAMP.sleutel"
trap 'rm -f "$FILE.bezig" "$KEY.bezig"' EXIT
openssl rand -hex 24 >"$KEY.bezig"

log "schema $SCHEMA kopiëren (alleen lezen)"
docker exec "$PROD_DB_CONTAINER" pg_dump -U postgres -d "$DB" -n "$SCHEMA" -Fc --no-owner --no-acl \
  | openssl enc -aes-256-cbc -pbkdf2 -salt -pass "file:$KEY.bezig" -out "$FILE.bezig"
[ -s "$FILE.bezig" ] || die "de kopie is leeg"

# Check right away: decrypt and read the table of contents (captured first: pg_restore -l stops early).
contents="$( { openssl enc -d -aes-256-cbc -pbkdf2 -pass "file:$KEY.bezig" -in "$FILE.bezig" 2>/dev/null || true; } \
  | docker exec -i "$PROD_DB_CONTAINER" pg_restore -l 2>/dev/null || true )"
grep -q 'TABLE DATA' <<<"$contents" || die "controle mislukt: de kopie is niet te lezen of heeft geen tabellen"

mv "$KEY.bezig" "$KEY"; mv "$FILE.bezig" "$FILE"
# Older pairs of this task go; only files of this folder.
find "$OUT" -maxdepth 1 -type f \( -name 'hub-kopie-*.dump.enc' -o -name 'hub-kopie-*.sleutel' \) \
  ! -name "hub-kopie-$STAMP.*" -delete
log "klaar: $FILE ($(du -h "$FILE" | cut -f1), sha256 $(sha256sum "$FILE" | cut -c1-16)…)"

if [ "$MODE" = --verzenden ]; then
  log "versturen naar $TARGET:/root/hub-kopie/ (scp vraagt om het wachtwoord)"
  ssh "$TARGET" 'umask 077; mkdir -p /root/hub-kopie' || die "verbinding met $TARGET mislukt"
  scp "$FILE" "$KEY" "$TARGET:/root/hub-kopie/" || die "versturen mislukt"
  log "verstuurd. Op de VPS: servertaak 0017 met deze twee bestanden"
else
  log "kopieer beide bestanden apart naar de VPS (de .sleutel hoort er nooit in dezelfde chat of mail bij)"
fi
