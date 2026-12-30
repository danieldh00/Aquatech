#!/usr/bin/env bash
# Servertaak 0028 — update WooCommerce and the plugins around it in the WordPress shop of 0024 (Melding: TAK-0597).
# Doel:      WooCommerce to 10.3.9, the last version of the present series (security fixes, no database steps), and WP File Manager
#            off: it had known holes, and files are changed on the server (the owner's choice of 2026-12-30).
# Gebruik:   sudo ops/servertaken/0028-wordpress-plugins-bijwerken.sh <option>    (or: aquatech-servertaken taak 0028 <option>)
#              --klein    updates the live shop
#              --terug    the plugins of before the last round back; the database and the orders stay as they are
#              --status   versions; changes nothing
# How:       full backup (0024), new plugins ready next to the old ones, maintenance page, copy of the database, folders swapped,
#            database steps, checks behind the maintenance page. When something is not the same as before, files and database go
#            back to the moment the maintenance page came up. Nobody could order in between, so no order is lost. When a run was cut
#            off so long ago that the maintenance page ended by itself, only the plugins go back and the database stays.
# Vereist:   root, the shop of 0024 running as the live shop, 8 GB of disk plus the size of the shop, 500 MB of free memory.
# Duur:      a few minutes, of which 1 to 3 with the maintenance page.
# Idempotent: yes. A plugin that already has the new version is skipped; a run that was cut off is undone by the next run.
# Terugdraaien: --terug. In an emergency 0024 --back-up-terugzetten <name>, but then the orders after that backup are lost.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=ops/servertaken/lib.sh
source "$HERE/lib.sh"

SHOP_DIR="${SHOP_DIR:-/opt/aquatech-wpshop}"
ENV_FILE="$SHOP_DIR/.env"
SITE="$SHOP_DIR/site"
ROUND_DIR="$SHOP_DIR/plugin-ronde" # of www-data: nieuw and oud of the last round
CHECKS="$HERE/../wpshop/update"
DOWNLOADS="${DOWNLOADS:-https://downloads.wordpress.org/plugin}"
MIN_MEM_MB="${MIN_MEM_MB:-500}"
DRAIN_SECONDS="${DRAIN_SECONDS:-20}"

# plugin | versions it may have now | new version | sha256 of the zip
KLEIN=('woocommerce|10.3.5 10.3.6 10.3.7 10.3.8|10.3.9|57c34fee574afd10c4169d74963cfbc640fc946db2dd79b13d33ef35154cb6d1')
SWITCH_OFF=wp-file-manager
CLI_URL="${CLI_URL:-https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar}"
CLI_SHA=9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161

ACTION="${1:-}"
case "$ACTION" in --klein | --terug | --status) ;; *) die "geef --klein, --terug of --status" ;; esac
[ "$#" = 1 ] || die "geef één optie mee"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock gzip setpriv sha256sum curl openssl
[ -d "$SITE/wp-content/plugins" ] && [ -f "$ENV_FILE" ] || die "hier draait geen WordPress-shop (servertaak 0024)"
[ "$(env_get MODE "$ENV_FILE")" = live ] || die "dit is niet de echte shop maar een testkopie"
[ -f "$CHECKS/stand.php" ] || die "de bestanden in ops/wpshop/update ontbreken"

live_container() { docker ps -q --filter label=com.docker.compose.project=wpshop --filter "label=com.docker.compose.service=$1" | head -n1; }
LIVE_WP="$(live_container wordpress)"; LIVE_DB="$(live_container db)"
[ -n "$LIVE_WP" ] && [ -n "$LIVE_DB" ] || die "de shop draait niet; kijk met: aquatech-servertaken taak 0024 --diagnose"
IMAGE="$(env_get WP_IMAGE "$ENV_FILE")"; DB_NAME="$(env_get DB_NAME "$ENV_FILE")"
HOST="$(env_get SITE_URL "$ENV_FILE")"; HOST="${HOST#https://}"; HOST="${HOST%%/*}"
[[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ ]] || die "onverwachte databasenaam in .env"

# WordPress can write in its own folder, so never as root in there: a symlink would lead to any folder of the server.
as_www() { (cd / && setpriv --reuid=33 --regid=33 --clear-groups "$@"); }
wp() { # <wp-cli arguments>; on the network of the database only, so nothing goes out
  docker run --rm -i --network wpshop_data --volumes-from "$LIVE_WP" -v "$WORK/wp.phar:/wp.phar:ro" --user 33:33 --read-only --tmpfs /tmp --cap-drop ALL \
    --security-opt no-new-privileges:true --memory 512m --oom-score-adj 600 -e HOME=/tmp -e WP_CLI_DISABLE_AUTO_CHECK_UPDATE=1 "$IMAGE" \
    php -d memory_limit=448M -d display_errors=stderr /wp.phar --path=/var/www/html --url="https://$HOST" "$@"
}
# shellcheck disable=SC2016 # expanded in the container
sql() { docker exec -i "$LIVE_DB" sh -c 'MYSQL_PWD="$(cat /run/secrets/db_root_password)" exec mariadb -uroot --default-character-set=utf8mb4 --max-allowed-packet=128M "$@"' sh "$@"; }
# shellcheck disable=SC2016 # expanded in the container
dump() { docker exec "$LIVE_DB" sh -c 'MYSQL_PWD="$(cat /run/secrets/db_root_password)" exec mariadb-dump -uroot --single-transaction --routines --triggers --events --default-character-set=utf8mb4 --max-allowed-packet=128M "$1"' sh "$DB_NAME"; }

# Without loading them: a plugin that breaks WordPress may not hide the list, least of all on the way back.
plugin_list() { wp plugin list --skip-plugins --skip-themes --fields=name,status,version --format=csv --skip-update-check 2>/dev/null | grep -E '^[A-Za-z0-9._-]+,(active|inactive),' | sort; }
version_of() { sed -n "s/^$1,[a-z]*,//p" <<<"$PLUGINS"; }

# ---------- preparing ----------
TODO=()
choose() { # <plan lines>: fills TODO with what is not there yet; stops at a version nobody tried
  local line name from to now
  PLUGINS="$(plugin_list)" || PLUGINS=""; [ -n "$PLUGINS" ] || die "de lijst met plugins is niet te lezen; er is niets gewijzigd"
  for line in "$@"; do
    IFS='|' read -r name from to _ <<<"$line"; now="$(version_of "$name")"
    if [ "$now" = "$to" ]; then log "$name is al $to"; continue; fi
    [[ -n "$now" && " $from " == *" $now "* ]] || die "$name heeft versie ${now:-geen}, en deze taak kent alleen $from. Er is niets gewijzigd"
    log "$name: $now wordt $to"; TODO+=("$line")
  done
}
get_file() { # <url> <file> <sha256>
  curl -fsSL -m 300 --retry 3 -o "$2" "$1" || die "ophalen van ${1##*/} is mislukt; er is niets gewijzigd"
  echo "$3  $2" | sha256sum -c --status || die "${1##*/} is niet het bestand dat is getest; er is niets gewijzigd"
}
unpack() { # <folder of www-data>: the new plugins ready in <folder>/nieuw
  local line name to sha
  install -d -m 0755 "$WORK/zips"
  for line in "${TODO[@]}"; do
    IFS='|' read -r name _ to sha <<<"$line"
    [ -f "$WORK/zips/$name.zip" ] || get_file "$DOWNLOADS/$name.$to.zip" "$WORK/zips/$name.zip" "$sha"
  done
  rm -rf "$1"; install -d -m 0700 -o 33 -g 33 "$1" "$1/nieuw" "$1/oud"
  chmod 0755 "$WORK"
  # shellcheck disable=SC2016 # PHP code
  docker run --rm --network none --user 33:33 --cap-drop ALL --memory 256m -v "$WORK/zips:/zips:ro" -v "$1/nieuw:/nieuw" "$IMAGE" \
    php -r 'foreach (glob("/zips/*.zip") as $f) { $z = new ZipArchive; if ($z->open($f) !== true || !$z->extractTo("/nieuw")) exit(1); }' \
    || die "uitpakken van de nieuwe plugins is mislukt; er is niets gewijzigd"
  for line in "${TODO[@]}"; do [ -d "$1/nieuw/${line%%|*}" ] || die "${line%%|*} zit niet in het opgehaalde bestand; er is niets gewijzigd"; done
}

# ---------- maintenance page ----------
CODE="$(openssl rand -hex 16)" CLOSED=0
# It ends by itself after 15 minutes, so a server that restarts halfway never leaves the shop closed. With `lang` it stays: the
# database is not whole then, so there is nothing to open.
maintenance_page() { # [lang]
  local since; since="$(($(date +%s) + 300))"; [ "${1:-}" != lang ] || since='time()'
  CLOSED=1
  # shellcheck disable=SC2016 # PHP code
  printf '<?php $upgrading = hash_equals( "%s", $_SERVER["HTTP_X_WPSHOP_CONTROLE"] ?? "" ) ? 0 : %s;\n' "$CODE" "$since" \
    | as_www sh -c 'cat >"$1/.maintenance.nieuw" && mv -f "$1/.maintenance.nieuw" "$1/.maintenance"' sh "$SITE"
}
# Visits that were already busy (an order, a payment) get time to finish.
close_shop() { maintenance_page; sleep "$DRAIN_SECONDS"; }
# Only then nobody can have ordered since the copy of the database. One minute less than the 15, for the restore that follows.
still_closed() { [ -f "$SITE/.maintenance" ] && [ $(($(date +%s) - $(stat -c %Y "$SITE/.maintenance"))) -lt 840 ]; }
open_shop() { as_www rm -f "$SITE/.maintenance"; CLOSED=0; }

# ---------- checking ----------
STAND="" VISIT=""
# Something that does not work now either may not stop a security fix, so pages count by comparing: only a new fault stops the round.
measure() { # <file>: visits the shop and writes everything that has to stay the same; 1 when that is not possible or the front page is broken
  local since; since="$(date +%s)"
  STAND="$(wp eval-file - <"$CHECKS/stand.php" 2>"$WORK/fouten" || true)"
  grep -q '^EINDE stand ok$' <<<"$STAND" || { log "de stand van de shop is niet te lezen:"; tail -n 5 "$WORK/fouten" | cut -c1-300; return 1; }
  VISIT="$(STAND="$STAND" WINKEL_HOST="$HOST" WINKEL_CODE="$CODE" docker exec -i -e STAND -e WINKEL_HOST -e WINKEL_CODE "$LIVE_WP" php <"$CHECKS/bezoek.php" 2>&1 || true)"
  grep -q '^EINDE bezoek ok$' <<<"$VISIT" || { log "de controle is niet afgemaakt:"; tail -n 3 <<<"$VISIT" | cut -c1-300; return 1; }
  { grep '^STAND ' <<<"$STAND"; grep -E '^(ZICHT|GOED|FOUT) ' <<<"$VISIT"; } >"$1"
  # Only errors that stop a page; the shop logs notices all day.
  docker logs --since "$since" "$LIVE_WP" 2>&1 | grep -E 'PHP (Fatal|Parse) error' | cut -c1-300 | sort | uniq -c | sed 's/^/    /' || true
  grep '^FOUT ' <<<"$VISIT" | sed 's/^/    /' || true
  log "$(grep -c '^GOED ' <<<"$VISIT" || true) pagina's en stappen goed, $(grep -c '^FOUT ' <<<"$VISIT" || true) fout"
  grep -q '^GOED home$' <<<"$VISIT"
}
same() { # <before> <after>
  if cmp -s "$1" "$2"; then log "pagina's, prijzen, voorraad, btw, bestellingen, totaal en betaalmethoden zijn hetzelfde als ervoor"; return 0; fi
  log "dit is niet hetzelfde als ervoor (< ervoor, > erna):"; diff "$1" "$2" | grep '^[<>]' | cut -c1-300 | sed 's/^/    /' || true
  return 1
}

# ---------- updating ----------
swap() { # <from folder> <to folder>: the plugins of TODO out of the shop into <to>, those of <from> into the shop
  local line name plugins="$SITE/wp-content/plugins"
  for line in "${TODO[@]}"; do
    name="${line%%|*}"
    [ -n "$name" ] && [ -d "$1/$name" ] || return 1
    as_www mv -T "$plugins/$name" "$2/$name" || return 1
    as_www mv -T "$1/$name" "$plugins/$name" || return 1
  done
  # PHP looks after 2 seconds whether a file changed.
  sleep 4
}
update() { # <round folder>
  local line pending
  swap "$1/nieuw" "$1/oud" || { log "het wisselen van de plugins is mislukt"; return 1; }
  if ! wp wc update >"$WORK/stappen" 2>"$WORK/fouten"; then log "de databasestappen van WooCommerce zijn mislukt:"; tail -n 5 "$WORK/fouten" | cut -c1-300; return 1; fi
  grep '^Success' "$WORK/stappen" | tail -n1 | sed 's/^/    /' || true
  # shellcheck disable=SC2016 # PHP code
  pending="$(wp eval 'echo "\nOPEN=", WC_Install::needs_db_update() ? "ja" : "nee", "\n";' 2>/dev/null | sed -n 's/^OPEN=//p')"
  [ "$pending" = nee ] || { log "er staan nog databasestappen van WooCommerce open"; return 1; }
  if grep -q "^$SWITCH_OFF,active," <<<"$PLUGINS"; then
    wp plugin deactivate "$SWITCH_OFF" >/dev/null 2>"$WORK/fouten" || { log "$SWITCH_OFF gaat niet uit"; return 1; }
    log "$SWITCH_OFF staat uit"
  fi
  PLUGINS="$(plugin_list)" || { log "de lijst met plugins is niet te lezen"; return 1; }
  for line in "${TODO[@]}"; do
    IFS='|' read -r name _ to _ <<<"$line"
    grep -q "^$name,active,$to$" <<<"$PLUGINS" || { log "$name staat niet aan met versie $to"; return 1; }
  done
}

forget_round() { rm -f "$SHOP_DIR/plugin-ronde.bezig" "$SHOP_DIR/plugin-ronde.database" "$SHOP_DIR/plugin-ronde.sql.gz"; }
# Every table is replaced by its copy, and tables the new plugins made go away. The database is never empty: WordPress would then offer
# every visitor its install screen, also behind the maintenance page.
database_back() {
  local tables table
  gzip -dc "$SHOP_DIR/plugin-ronde.sql.gz" | sql "$DB_NAME" || return 1
  # shellcheck disable=SC2016 # backticks of SQL
  tables="$(gzip -dc "$SHOP_DIR/plugin-ronde.sql.gz" | sed -n 's/^CREATE TABLE `\([A-Za-z0-9_]*\)`.*/\1/p')"; [ -n "$tables" ] || return 1
  while read -r table; do
    [ -z "$table" ] || grep -qx "$table" <<<"$tables" || sql "$DB_NAME" -e "SET foreign_key_checks = 0; DROP TABLE \`$table\`;" </dev/null || return 1
  done < <(sql -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '$DB_NAME' AND table_type = 'BASE TABLE' AND table_name REGEXP '^[A-Za-z0-9_]+\$';" </dev/null)
}
# Back to the moment the maintenance page came up. The mark `bezig` says that this is needed, also after a run that was cut off.
# The mark `database` says that putting the database back has begun: that is then always finished, however long ago it was.
undo_round() {
  local folder name database=1 plugins="$SITE/wp-content/plugins"
  log "terug naar de stand van vóór deze ronde"
  if [ -f "$SHOP_DIR/plugin-ronde.database" ]; then maintenance_page lang
  elif still_closed; then maintenance_page
  else database=0; close_shop; fi
  for folder in "$ROUND_DIR"/oud/*/; do
    [ -d "$folder" ] || continue
    name="$(basename "$folder")"
    if [ -e "$plugins/$name" ]; then as_www rm -rf "$plugins/$name" || return 1; fi
    as_www mv -T "$ROUND_DIR/oud/$name" "$plugins/$name" || return 1
  done
  if [ "$database" = 0 ]; then
    log "de shop is intussen open geweest: alleen de plugins gaan terug, de database blijft, want er kan besteld zijn"
    forget_round; sleep 4; return 0
  fi
  maintenance_page lang; : >"$SHOP_DIR/plugin-ronde.database"
  database_back || return 1
  forget_round
  sleep 4
}
empty_page_cache() {
  [ -d "$SHOP_DIR/cache/paginas" ] || return 0
  as_www find "$SHOP_DIR/cache/paginas" -type f -delete || log "LET OP: de paginacache is niet geleegd; bezoekers zien tot 8 uur lang pagina's van voor deze wijziging"
}
reachable() { # through nginx, the way a visitor comes in; the cookie skips the page cache
  local code
  code="$(docker exec "$LIVE_WP" curl -sS -m 60 -o /dev/null -w '%{http_code}' -b controle=1 -H "Host: $HOST" http://wpshop-edge:8080/ 2>/dev/null || true)"
  [ "$code" = 200 ] || { log "LET OP: de shop antwoordt met HTTP ${code:-geen}; kijk met: aquatech-servertaken taak 0024 --diagnose"; return 1; }
  log "de shop is open en antwoordt"
}

update_live() {
  local answer="" free used
  free="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}")"
  [ "$free" -ge "$MIN_MEM_MB" ] || die "maar $free MB geheugen vrij, nodig is $MIN_MEM_MB MB; er is niets gewijzigd"
  used="$(du -s --block-size=1G "$SITE" | cut -f1)"
  REQUIRE_DISK_MIN_GB=$((8 + used)) require_disk "$SHOP_DIR"
  # Its own full backup first; 0024 takes the lock itself.
  bash "$HERE/0024-wordpress-shop.sh" --back-up
  take_lock
  unpack "$ROUND_DIR"
  log "de onderhoudspagina gaat aan; bezoekers zien die 1 tot 3 minuten"
  close_shop
  if ! measure "$WORK/voor"; then open_shop; die "de shop werkt nu al niet goed (zie hierboven); er is niets gewijzigd"; fi
  (umask 077; dump | gzip >"$SHOP_DIR/plugin-ronde.sql.gz") || { open_shop; die "de kopie van de database is mislukt; er is niets gewijzigd"; }
  # mariadb-dump writes this line last; the whole file is read, so gzip is checked too.
  [[ "$(gzip -dc "$SHOP_DIR/plugin-ronde.sql.gz" | tail -n 1)" == '-- Dump completed'* ]] || { open_shop; die "de kopie van de database is niet compleet; er is niets gewijzigd"; }
  # The name of the database: 0024 puts a backup back in a new one, and then this round is history.
  printf '%s\n' "$DB_NAME" >"$SHOP_DIR/plugin-ronde.bezig"
  if update "$ROUND_DIR" && measure "$WORK/na" && same "$WORK/voor" "$WORK/na"; then
    forget_round
    printf '%s\n' "${TODO[@]}" >"$SHOP_DIR/plugin-ronde.lijst"
    open_shop; empty_page_cache
    reachable || true
    log "klaar: de plugins zijn bijgewerkt. Terug kan met: aquatech-servertaken taak 0028 --terug"
    return 0
  fi
  undo_round || die "TERUGZETTEN MISLUKT. De shop blijft dicht. Draai dit commando eerst opnieuw. Lukt dat niet: aquatech-servertaken taak 0024 --back-up-terugzetten <naam>, met de back-up die hierboven is gemaakt"
  measure "$WORK/terug" && same "$WORK/voor" "$WORK/terug" || answer=" Controleer de shop: na het terugzetten was niet alles hetzelfde (zie hierboven)."
  open_shop; empty_page_cache; reachable || true
  die "de update is niet doorgegaan; de shop draait weer op de oude versies en er is geen bestelling verloren.$answer"
}

# ---------- the way back ----------
plugins_back() {
  local line name to ok=1 compare=1
  take_lock
  [ -s "$SHOP_DIR/plugin-ronde.lijst" ] || die "er is geen ronde om terug te draaien"
  mapfile -t TODO <"$SHOP_DIR/plugin-ronde.lijst"
  PLUGINS="$(plugin_list)" || { PLUGINS=""; log "de lijst met plugins is niet te lezen; het terugzetten gaat door"; }
  for line in "${TODO[@]}"; do
    IFS='|' read -r name _ to _ <<<"$line"
    [ -n "$name" ] && [ -d "$ROUND_DIR/oud/$name" ] || die "de oude versie van ${name:-de plugins} staat er niet meer; er is niets gewijzigd"
    [ -z "$PLUGINS" ] || [ "$(version_of "$name")" = "$to" ] || die "$name is na deze ronde nog gewijzigd; er is niets teruggezet"
  done
  as_www rm -rf "$ROUND_DIR/weg"; install -d -m 0700 -o 33 -g 33 "$ROUND_DIR/weg"
  close_shop
  # A shop that is broken now has nothing to compare with.
  measure "$WORK/voor" || compare=0
  swap "$ROUND_DIR/oud" "$ROUND_DIR/weg" || die "het terugzetten is halverwege gestopt; kijk in $ROUND_DIR"
  rm -f "$SHOP_DIR/plugin-ronde.lijst"
  measure "$WORK/na" || ok=0
  [ "$compare" = 0 ] || same "$WORK/voor" "$WORK/na" || ok=0
  open_shop; empty_page_cache; reachable || ok=0
  [ "$ok" = 1 ] || die "de oude plugins staan terug, maar niet alles is goed (zie hierboven)"
  log "klaar: de oude plugins staan terug; bestellingen en database zijn gebleven. Wat deze taak uitzette, blijft uit"
}

# ---------- run ----------
WORK="$(mktemp -d)"
finish() {
  # Ctrl-C or a lost connection in the middle of a round.
  if [ -f "$SHOP_DIR/plugin-ronde.bezig" ] && [ "$CLOSED" = 1 ]; then undo_round || log "TERUGZETTEN MISLUKT; draai dit commando opnieuw"; fi
  if [ "$CLOSED" = 1 ] && [ ! -f "$SHOP_DIR/plugin-ronde.bezig" ]; then open_shop; fi
  rm -rf "$WORK"
}
trap finish EXIT
trap 'exit 130' INT TERM HUP
take_lock() { exec 9>"$SHOP_DIR/.lock"; flock -n 9 || die "er loopt al een taak voor de shop; probeer het zo opnieuw"; }
get_file "$CLI_URL" "$WORK/wp.phar" "$CLI_SHA"; chmod 0755 "$WORK"; chmod 0644 "$WORK/wp.phar"

if [ "$ACTION" = --status ]; then
  PLUGINS="$(plugin_list)" || die "de lijst met plugins is niet te lezen; kijk met: aquatech-servertaken taak 0024 --diagnose"
  printf '%s\n' "$PLUGINS" | grep -E "^(woocommerce|$SWITCH_OFF)," | sed 's/^/    /'
  if [ -f "$SHOP_DIR/plugin-ronde.bezig" ]; then log "een ronde is afgebroken; draai --klein om dat te herstellen"; fi
  if [ -s "$SHOP_DIR/plugin-ronde.lijst" ]; then log "terug met --terug kan"; fi
  exit 0
fi
if [ -f "$SHOP_DIR/plugin-ronde.bezig" ] && [ "$(cat "$SHOP_DIR/plugin-ronde.bezig")" != "$DB_NAME" ]; then forget_round; fi
if [ -f "$SHOP_DIR/plugin-ronde.bezig" ]; then
  log "een vorige ronde is afgebroken"
  take_lock; undo_round || die "TERUGZETTEN MISLUKT; de shop blijft dicht. Zet de laatste back-up terug met 0024 --back-up-terugzetten"
  open_shop; empty_page_cache; exec 9>&-
fi
case "$ACTION" in
  --klein)
    choose "${KLEIN[@]}"
    if (( ${#TODO[@]} > 0 )); then update_live; exit 0; fi
    grep -q "^$SWITCH_OFF,active," <<<"$PLUGINS" || { log "niets te doen"; exit 0; }
    # No round for one switch, so the way back of the last round stays.
    take_lock
    wp plugin deactivate "$SWITCH_OFF" >/dev/null 2>"$WORK/fouten" || die "$SWITCH_OFF gaat niet uit"
    log "$SWITCH_OFF staat uit" ;;
  --terug) plugins_back ;;
esac
