#!/usr/bin/env bash
# Servertaak 0020 — put the app key and uploaded files of production on a develop stack (ADR 0164). Only hub-test.
# Doel:      installs the production app_key and replaces the uploaded files (`storage` volume) with the archive of 0019,
#            so the copy of 0017 works 1-to-1 (2FA, photos, documents). Safety stays as 0017 set it: egress closed,
#            mail on the log, secrets of external services wiped. The old develop key is kept as secrets/app_key.oud.
#            Copies of API token hashes in the uploads (*-token.sha256) are not restored; after a good run the archive
#            and its key are deleted from disk.
# Gebruik:   sudo ops/servertaken/0020-productiebestanden-terugzetten.sh hub-test <….bestanden.enc> <….sleutel>
# Vereist:   root; docker; hub-test (DB_MODE=eigen) with the copy of 0017 already in place; EGRESS=dicht.
# Idempotent: yes; every run replaces the uploads and the key with the archive's.
# Terugdraaien: restore secrets/app_key.oud and run 0002 --force (the database copy then no longer matches).
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-test ] || die "deze taak is alleen voor hub-test (nooit voor productie)"
ARCH="${2:-}"; KEYFILE="${3:-}"
[ -s "$ARCH" ] && [ -s "$KEYFILE" ] || die "geef <….bestanden.enc> en <….sleutel> (bestaande, niet lege bestanden)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = eigen ] || die "alleen voor een stack met een eigen database (DB_MODE=eigen)"
[ "$(env_get EGRESS "$STACK_DIR/.env")" = dicht ] || die "EGRESS is niet dicht; draai eerst 0017, of taak 0027 --dicht als de kopie er al staat"
VOLUME="${STACK}_storage"
docker volume inspect "$VOLUME" >/dev/null 2>&1 || die "volume $VOLUME bestaat niet; draai eerst 0002 hub-test"
IMAGE="$(compose config --images 2>/dev/null | grep -i postgres | head -n1 || true)"
[ -n "$IMAGE" ] || die "geen lokaal image met tar gevonden"
require_disk

WORK="$(mktemp -d "$STACK_DIR/.bestanden.XXXXXX")"; chmod 700 "$WORK"
trap 'rm -rf "$WORK"' EXIT
log "ontsleutelen en controleren"
openssl enc -d -aes-256-cbc -pbkdf2 -pass "file:$KEYFILE" -in "$ARCH" -out "$WORK/a.tar" 2>/dev/null \
  || die "ontsleutelen mislukt: klopt de .sleutel bij deze kopie?"
# List once into a file: a pipe into `grep -q` can end tar early (SIGPIPE) and, under pipefail, skip the guards.
tar -tvf "$WORK/a.tar" >"$WORK/lijst.txt"
grep -Eq ' k/app_key$' "$WORK/lijst.txt" || die "archief bevat geen app_key; niets gewijzigd"
# Only plain relative names inside s/ and k/: no absolute paths, no .., no links.
if grep -Eq '(^| )/|(^|/)\.\./' "$WORK/lijst.txt"; then die "archief bevat onveilige paden; niets gewijzigd"; fi
if grep -Eq '^[lh]' "$WORK/lijst.txt"; then die "archief bevat links; niets gewijzigd"; fi
mkdir "$WORK/x"; tar -xf "$WORK/a.tar" -C "$WORK/x" --no-same-owner
[ -s "$WORK/x/k/app_key" ] || die "app_key in het archief is leeg"

log "app stoppen"
compose stop web app queue scheduler ssr >/dev/null
log "app_key installeren (oude blijft als app_key.oud)"
[ -e "$STACK_DIR/secrets/app_key.oud" ] || cp -p "$STACK_DIR/secrets/app_key" "$STACK_DIR/secrets/app_key.oud"
( umask 077; cp -f "$WORK/x/k/app_key" "$STACK_DIR/secrets/app_key.new" )
chmod 0444 "$STACK_DIR/secrets/app_key.new"  # like 0001: readable for the container user (0700 dir keeps other host users out)
mv -f "$STACK_DIR/secrets/app_key.new" "$STACK_DIR/secrets/app_key"
log "uploads terugzetten in $VOLUME"
docker run --rm --network none --entrypoint sh -v "$VOLUME:/v" -v "$WORK/x/s:/w:ro" "$IMAGE" -c \
  'cd /v && find . -mindepth 1 -maxdepth 1 ! -name framework ! -name logs -exec rm -rf {} + && cp -a /w/. /v/ && rm -f /v/app/private/*-token.sha256 && chown -R 82:82 /v' \
  || die "terugzetten mislukt; draai de taak opnieuw"
log "stack starten"
HUB_UPDATE_WAIT=900 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force
rm -f "$ARCH" "$KEYFILE"  # production key and uploads do not stay behind on disk
log "archief en sleutel verwijderd"
log "klaar. 2FA en afbeeldingen werken nu zoals op productie. Uitgaand verkeer blijft dicht."
