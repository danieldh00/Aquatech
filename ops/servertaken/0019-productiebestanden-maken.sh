#!/usr/bin/env bash
# Servertaak 0019 — app key and uploaded files of production for a develop stack (ADR 0164). Runs on apps01.
# Doel:      a 1-to-1 copy needs two more things than the database dump of 0016: the app_key (2FA secrets, encrypted
#            files and shop images in the database are readable only with it) and the uploaded files (the `storage`
#            volume: article photos, documents, PDFs; cache, sessions and logs are left out).
#            One archive, encrypted with the passphrase of the newest 0016 copy (.sleutel), next to it.
#            Read-only for production: the volume is mounted read-only.
# Gebruik:   sudo ops/servertaken/0019-productiebestanden-maken.sh hub-prod
# Vereist:   root; docker; a copy made by 0016 (its .sleutel is reused: both files belong together).
# Idempotent: yes; every run replaces the previous archive of this task.
# Terugdraaien: remove <stack>/backups/kopie/. Nothing else changed.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl sha256sum
[ -s "$STACK_DIR/secrets/app_key" ] || die "secrets/app_key ontbreekt"
OUT="$STACK_DIR/backups/kopie"
KEY="$(ls -1t "$OUT"/hub-kopie-*.sleutel 2>/dev/null | head -n1 || true)"
[ -n "$KEY" ] && [ -s "$KEY" ] || die "geen kopie gevonden; draai eerst 0016"
VOLUME="${STACK}_storage"
docker volume inspect "$VOLUME" >/dev/null 2>&1 || die "volume $VOLUME bestaat niet"
IMAGE="$(docker inspect -f '{{.Config.Image}}' "${PROD_DB_CONTAINER:-aquatech-postgres}" 2>/dev/null || true)"
[ -n "$IMAGE" ] || die "database-container niet gevonden (voor een lokaal image met tar)"
require_disk

umask 077
BASE="${KEY%.sleutel}"; FILE="$BASE.bestanden.enc"
trap 'rm -f "$FILE.bezig"' EXIT
log "app_key en uploads inpakken (alleen lezen)"
docker run --rm --network none --entrypoint tar -v "$VOLUME:/s:ro" -v "$STACK_DIR/secrets/app_key:/k/app_key:ro" "$IMAGE" \
  -C / --exclude='s/framework' --exclude='s/logs' -cf - s k/app_key \
  | openssl enc -aes-256-cbc -pbkdf2 -salt -pass "file:$KEY" -out "$FILE.bezig"
[ -s "$FILE.bezig" ] || die "het archief is leeg"
list="$(openssl enc -d -aes-256-cbc -pbkdf2 -pass "file:$KEY" -in "$FILE.bezig" | docker run --rm -i --network none --entrypoint tar "$IMAGE" -tf - 2>/dev/null || true)"
grep -q '^k/app_key$' <<<"$list" || die "controle mislukt: app_key niet in het archief"
mv "$FILE.bezig" "$FILE"
find "$OUT" -maxdepth 1 -type f -name 'hub-kopie-*.bestanden.enc' ! -name "$(basename "$FILE")" -delete
log "klaar: $FILE ($(du -h "$FILE" | cut -f1), sha256 $(sha256sum "$FILE" | cut -c1-16)…)"
log "kopieer dit bestand samen met de 0016-bestanden naar de VPS (zelfde map)"
