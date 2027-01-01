#!/usr/bin/env bash
# Servertaak 0024 — the WordPress shop from a Duplicator backup in its own containers on the VPS (ADR 0181).
# Doel:      own compose project `wpshop` (MariaDB, WordPress, nginx in front, own Cloudflare tunnel; ops/wpshop) in
#            /opt/aquatech-wpshop. It shares nothing with a hub stack. The restore runs Duplicator's own installer on the command
#            line in a container without internet, so installer.php is never reachable from outside. PHP version, address and
#            database come from the backup itself.
# Gebruik:   sudo ops/servertaken/0024-wordpress-shop.sh <option>        (or: aquatech-servertaken taak 0024 <option>)
#              --installeren      folders, passwords, tunnel token and the nightly backup; starts the shop again after --stoppen
#                                 and applies new settings: visitors keep the old containers until the new ones answer (database: the shop shows
#                                 its maintenance page for a few seconds)
#              --terugzetten      newest Duplicator backup from the folder `wpshop` in a home directory -> test copy: password
#                                 in front, not indexed, no way out to the internet (no mail, payments or webhooks)
#              --terugzetten --live   the same as the real shop: own address, open to visitors, mail and payments on
#              --back-up          database + files to back-ups/<stamp> (nightly 02:50, newest 3 stay)
#              --back-up-terugzetten <stamp>   puts such a backup back
#              --kopie            puts the newest backup ready, encrypted, for the VM at home (0029, ADR 0189); part of the nightly unit
#              --tunnel-token     (re)place the token of the tunnel
#              --status-token     makes a new token for the status monitor (https://<shop>/health); the old one stops at once.
#                                 The first --installeren of a live shop makes one by itself
#              --diagnose         containers, address, memory, backups, plugins that need attention; changes nothing
#              --stoppen          stops the containers; the data stays
# Vereist:   root, Docker with compose (0015), 1.8 GB free memory, disk: 8 GB + 4x the archive. The archive (.zip or .daf) and
#            its installer.php from Duplicator 5.2.0 or newer (older installers have no command line).
#            Asks on the terminal; without one: WPSHOP_URL=https://<host>, TUNNEL_TOKEN_FILE=<file>, YES=1.
# Duur:      a few minutes, depending on the size of the shop.
# Idempotent: yes. A restore builds the new shop next to the old one and switches only when it is complete; when the new
#            one does not answer, the old one comes back.
# Terugdraaien: --stoppen; to remove everything afterwards: `docker compose -p wpshop down -v`, the folder /opt/aquatech-wpshop
#            and the units wpshop-back-up.*. The Hub is not involved.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=ops/servertaken/lib.sh
source "$HERE/lib.sh"
# shellcheck source=ops/servertaken/wpshop-kopie-lib.sh
source "$HERE/wpshop-kopie-lib.sh"

SHOP_DIR="${SHOP_DIR:-/opt/aquatech-wpshop}"
SYSTEMD_DIR="${SYSTEMD_DIR:-/etc/systemd/system}"
HOME_DIRS="${HOME_DIRS:-/home/*/wpshop /root/wpshop}"
ENV_FILE="$SHOP_DIR/.env"
KEEP=3
# The copy for home: a new full copy of the files after this many days, only the changes in between.
KOPIE_KEY="$SHOP_DIR/secrets/kopie_sleutel"
KOPIE_FULL_DAYS=14
# Size of the containers of WordPress and the database, for ops/wpshop/compose.yaml. --installeren applies it; run that after an upgrade of the server.
# Workers x memory_limit (256 MB) + OPcache (320 MB) has to fit, otherwise the kernel stops a worker and a visitor gets error 502.
if [ "$(awk '/^MemTotal:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}")" -ge 7000 ]; then WP_MEM_MB=2600 WP_WORKERS=8 DB_POOL_MB=512 DB_MEM_MB=1024
else WP_MEM_MB=1400 WP_WORKERS=4 DB_POOL_MB=128 DB_MEM_MB=448; fi
# DB_POOL_MB is what MariaDB keeps of the tables in memory; the rest of its limit is for connections, sorting and MariaDB itself.
# Not larger without the sum for the whole server (docs/vps-wordpress-shop.md, "Memory"): when that is full, the kernel stops the shop first.
WP_MEMSWAP_MB=$((WP_MEM_MB + 256)) DB_MEMSWAP_MB=$((DB_MEM_MB + 128))
export WP_MEM_MB WP_WORKERS WP_MEMSWAP_MB DB_POOL_MB DB_MEM_MB DB_MEMSWAP_MB
MIN_MEM_MB="${MIN_MEM_MB:-$((WP_MEM_MB + DB_POOL_MB + 272))}"

MODE_ARG="${1:-}"; EXTRA="${2:-}"
case "$MODE_ARG $EXTRA" in
  '--installeren ' | '--terugzetten ' | '--terugzetten --live' | '--back-up ' | '--kopie ' | '--tunnel-token ' | '--status-token ' | '--diagnose ' | '--stoppen ') ;;
  '--back-up-terugzetten '[0-9]*) [[ "$EXTRA" =~ ^[0-9]{8}T[0-9]{6}Z$ ]] || die "ongeldige back-upnaam (zie --diagnose)" ;;
  *) die "geef --installeren, --terugzetten [--live], --back-up, --kopie, --back-up-terugzetten <naam>, --tunnel-token, --status-token, --diagnose of --stoppen" ;;
esac
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl flock tar gzip setpriv

# ---------- helpers ----------
# Official WordPress images (Apache + PHP) per PHP version; a version in between or newer gets the nearest one that exists.
php_image() { # <version from the backup>
  local tag digest
  case "$1" in
    5.* | 7.*) tag=7.4 digest=7e46cf3373751b6d62b7a0fc3a7d6686f641a34a2a0eb18947da5375c55fd009 ;;
    8.0*) tag=8.0 digest=824689613b4e7b027d0d36f264a53a159d6c7adcf5250539e56efe2940651e19 ;;
    8.1*) tag=8.1 digest=f73396626d2f1b89d4c556917c15f55cfcc6b5f80595205516e490f0f04015e4 ;;
    8.2*) tag=8.2 digest=ba9655c8b17ef2ea9e17ba2bd54a7545739e6c5f2b33fb7d79ce4776daaec931 ;;
    8.3*) tag=8.3 digest=02ef7e6591ddaf2d34d17412c4b2119a49097a125739e59ff4cac4c7866e47e8 ;;
    8.4*) tag=8.4 digest=0e2cddfaa14243973d6954a01d82f73e6c493cb350b4458a1a9230694118b311 ;;
    8.* | 9.*) tag=8.5 digest=3c32072a5633d6bb7ecaa3ed81f55c340c591523ea72622e53a1c8ab9b4f0f07 ;;
    *) return 1 ;;
  esac
  printf 'mirror.gcr.io/library/wordpress:php%s-apache@sha256:%s' "$tag" "$digest"
}

set_env() { # <key> <value>
  local tmp; tmp="$(mktemp "$SHOP_DIR/.env.XXXXXX")"
  { grep -v "^$1=" "$ENV_FILE" 2>/dev/null || true; printf '%s=%s\n' "$1" "$2"; } >"$tmp"
  chmod 600 "$tmp"; mv -f "$tmp" "$ENV_FILE"
}

dc() {
  local files=(-f "$SHOP_DIR/stack/compose.yaml") profile=()
  if [ "$(env_get MODE "$ENV_FILE")" = live ]; then files+=(-f "$SHOP_DIR/stack/compose.live.yaml"); fi
  if [ -s "$SHOP_DIR/secrets/tunnel_token" ]; then profile=(--profile tunnel); fi
  docker compose "${files[@]}" "${profile[@]}" --env-file "$ENV_FILE" "$@"
}

ask() { # <question> [secret]: the answer on stdout
  local answer=""
  printf '%s' "$1" >&2
  if [ "${2:-}" = secret ]; then { read -rs answer </dev/tty; } 2>/dev/null || return 1; echo >&2
  else { read -r answer </dev/tty; } 2>/dev/null || return 1; fi
  printf '%s' "$answer"
}
confirm() { # <question> <word to type>
  [ "${YES:-}" != 1 ] || return 0
  [ "$(ask "$1 Typ $2: " || true)" = "$2" ] || die "niet bevestigd; niets gewijzigd"
}

db_sql() { dc exec -T db sh -c 'MYSQL_PWD="$(cat /run/secrets/db_root_password)" exec mariadb -uroot --default-character-set=utf8mb4 --max-allowed-packet=128M "$@"' sh "$@"; }

free_memory() { awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}"; }
require_memory() {
  local free
  if [ -n "$(docker ps -q --filter label=com.docker.compose.project=wpshop 2>/dev/null)" ]; then return 0; fi
  free="$(free_memory)"
  [ "$free" -ge "$MIN_MEM_MB" ] || die "maar $free MB geheugen vrij, nodig is $MIN_MEM_MB MB: de shop zou de Hub in de weg zitten. Neem eerst een grotere VPS"
}

STACK_REPLACED=0
# stack.werkend exists only while new files are not accepted yet. It holds the last files that worked, also after a run that was cut off.
accept_files() { rm -rf "$SHOP_DIR/stack.werkend"; STACK_REPLACED=0; }
restore_files() {
  [ "$STACK_REPLACED" = 1 ] || return 0
  STACK_REPLACED=0
  rm -rf "$SHOP_DIR/stack"; mv "$SHOP_DIR/stack.werkend" "$SHOP_DIR/stack"
}
# The compose files and this script get their own copy, so moving the checkout of the hub never touches the shop.
sync_files() {
  local source_dir="$HERE/../wpshop"
  if [ -d "$source_dir" ]; then
    # A new folder in place of the old one: running containers keep the files they started with. Copying over them would change
    # the shop at that moment, before anything is checked.
    rm -rf "$SHOP_DIR/stack.nieuw"; install -d -m 0755 "$SHOP_DIR/stack.nieuw" "$SHOP_DIR/bin"
    cp -R "$source_dir/." "$SHOP_DIR/stack.nieuw/"
    chmod -R u=rwX,go=rX "$SHOP_DIR/stack.nieuw"
    if [ -d "$SHOP_DIR/stack.werkend" ]; then STACK_REPLACED=1; rm -rf "$SHOP_DIR/stack"
    elif [ -d "$SHOP_DIR/stack" ]; then mv "$SHOP_DIR/stack" "$SHOP_DIR/stack.werkend"; STACK_REPLACED=1; fi
    mv "$SHOP_DIR/stack.nieuw" "$SHOP_DIR/stack"
    rm -rf "$SHOP_DIR/stack.vorig" # left behind by the previous version of this task
    install -m 0755 "$HERE/$(basename "$0")" "$SHOP_DIR/bin/0024-wordpress-shop.sh"
    install -m 0644 "$HERE/lib.sh" "$HERE/wpshop-kopie-lib.sh" "$SHOP_DIR/bin/"
  fi
  # Mounted in nginx, so it has to exist before the containers start.
  install -d -m 0755 "$SHOP_DIR/uitgifte"
  page_cache
  [ -f "$SHOP_DIR/stack/compose.yaml" ] || die "de bestanden van de shop ontbreken; draai eerst --installeren"
}

# The folder of the page cache, and in the shop the one where Docker mounts wpshop-paginacache.php. 33 = www-data in both containers.
page_cache() {
  install -d -m 0700 -o 33 -g 33 "$SHOP_DIR/cache"
  # WordPress can write in site/, so never as root in there: a symlink would lead to any folder of the server.
  local plugins="$SHOP_DIR/site/wp-content/mu-plugins"
  if [ -d "$SHOP_DIR/site/wp-content" ] && [ ! -e "$plugins" ] && [ ! -L "$plugins" ]; then
    setpriv --reuid=33 --regid=33 --clear-groups mkdir -m 0755 "$plugins" || log "LET OP: de map mu-plugins is niet aangemaakt; de paginacache leegt zich dan niet vanzelf"
  fi
}

# Pages made with the old settings would stay for up to 8 hours. As the user of the folder; the folders stay, nginx is running.
empty_page_cache() {
  [ -d "$SHOP_DIR/cache/paginas" ] || return 0
  # find goes back to where it started, and this user may not enter /root.
  (cd / && setpriv --reuid=33 --regid=33 --clear-groups find "$SHOP_DIR/cache/paginas" -type f -delete) || log "LET OP: de paginacache is niet geleegd; bezoekers zien tot 8 uur lang pagina's van voor deze wijziging"
}

# Docker leaves an empty file behind where a removed plugin was mounted, and WordPress keeps listing it. Only an empty one goes.
remove_old_plugins() {
  [ -d "$SHOP_DIR/site/wp-content/mu-plugins" ] || return 0
  (cd / && setpriv --reuid=33 --regid=33 --clear-groups find "$SHOP_DIR/site/wp-content/mu-plugins" -maxdepth 1 -name wpshop-meting.php -type f -empty -delete) \
    || log "LET OP: het lege bestand wpshop-meting.php staat nog in mu-plugins; dat kan geen kwaad"
}

need_install() { [ -f "$ENV_FILE" ] || die "de shop is nog niet ingericht; draai eerst --installeren"; }

store_token() {
  local file="$SHOP_DIR/secrets/tunnel_token" token
  if [ -n "${TUNNEL_TOKEN_FILE:-}" ]; then token="$(tr -d '[:space:]' <"$TUNNEL_TOKEN_FILE")"
  else token="$(ask 'Token van de Cloudflare-tunnel voor de WordPress-shop (niet die van de Hub; Enter = later; je ziet niets tijdens het plakken): ' secret || true)"; fi
  if [ -z "$token" ]; then log "geen token: de shop is nog niet van buiten bereikbaar (later: --tunnel-token)"; return 0; fi
  # Cloudflare shows the token at the end of an install command; with the whole line pasted only the token counts.
  if [[ "$token" =~ (eyJ[A-Za-z0-9+/=_-]{50,})$ ]]; then token="${BASH_REMATCH[1]}"; else token=""; fi
  # A token is base64 of JSON with the id of the tunnel in "t".
  grep -qs '"t":"' <<<"$(base64 -d <<<"$token" 2>/dev/null | tr -d '\0' || true)" \
    || die "dat is geen geldig tunnel-token (het begint met eyJ); niets opgeslagen"
  # A second connector on the tunnel of the Hub would get part of the Hub's visitors and answer them with an error.
  if grep -qsF -- "$token" "$HUB_ROOT"/hub-*/secrets/tunnel_token; then
    die "dit is het token van de Hub-tunnel; maak voor de shop een eigen tunnel"
  fi
  printf '%s' "$token" >"$file.nieuw"; chmod 0444 "$file.nieuw"; mv -f "$file.nieuw" "$file"
  log "tunnel-token opgeslagen"
}

tunnel_connected() { # a wrong token does not stop the container, so look for the connection itself
  local _
  [ -s "$SHOP_DIR/secrets/tunnel_token" ] || return 0
  for _ in $(seq 1 "${TUNNEL_TRIES:-15}"); do
    if dc exec -T tunnel cloudflared tunnel --metrics 127.0.0.1:20241 ready >/dev/null 2>&1; then log "de tunnel is verbonden"; return 0; fi
    sleep 2
  done
  dc logs --no-log-prefix --tail 5 tunnel 2>&1 | cut -c1-300 || true
  log "LET OP: de tunnel krijgt geen verbinding met Cloudflare, dus de shop is van buiten niet bereikbaar. Zet het token opnieuw met: aquatech-servertaken taak 0024 --tunnel-token"
}

wait_db() {
  local _
  for _ in $(seq 1 60); do
    [ "$(docker inspect -f '{{.State.Health.Status}}' wpshop-db-1 2>/dev/null)" = healthy ] && return 0
    sleep 2
  done
  die "de database start niet; kijk met: --diagnose"
}

# A front-page request the way a visitor makes it: through nginx, with the password on the test copy. Prints the HTTP status.
# The cookie makes it a personal visit: the page cache would also answer for a shop that is broken.
request() { # [without password: -] [path]
  local host auth=""
  host="$(env_get SITE_URL "$ENV_FILE")"; host="${host#https://}"
  if [ "${1:-}" != - ] && [ "$(env_get MODE "$ENV_FILE")" = test ]; then auth="user = \"test:$(cat "$SHOP_DIR/secrets/toegang")\""; fi
  printf '%s\n' "$auth" | dc exec -T wordpress curl -sS -m 60 -K - -o /dev/null -w '%{http_code}' -b controle=1 -H "Host: ${host%%/*}" "http://wpshop-edge:8080${2:-/}" 2>/dev/null || true
}
shop_answers() {
  local _ code=""
  for _ in $(seq 1 15); do
    code="$(request)"
    [[ "$code" =~ ^(200|30[1278])$ ]] && { log "de shop antwoordt ($code)"; return 0; }
    # A backup of a shop in maintenance mode; the login page proves that WordPress and the database work.
    if [ "$code" = 503 ] && [ "$(request '' /wp-login.php)" = 200 ]; then
      log "LET OP: de shop draait, maar staat in onderhoudsmodus (503); zet die uit in WordPress zodra bezoekers erin mogen"; return 0
    fi
    sleep 2
  done
  log "de shop antwoordt niet goed (HTTP ${code:-geen})"; return 1
}
# The test copy must be closed on both sides; otherwise it does not stay up.
check_closed() {
  [ "$(env_get MODE "$ENV_FILE")" = test ] || return 0
  if [ "$(request -)" != 401 ]; then dc stop wordpress wpshop-edge; die "de testkopie vraagt niet om een wachtwoord; gestopt"; fi
  if dc exec -T wordpress curl -sS -m 5 -o /dev/null https://1.1.1.1 2>/dev/null; then
    dc stop wordpress; die "de testkopie kan bij het internet en zou echte mail of betalingen kunnen versturen; gestopt"
  fi
  log "gecontroleerd: wachtwoord ervoor en geen uitgaand verkeer"
}

# ---------- new settings without closing the shop ----------
# Starts a new container next to the running one. The old one stops only after the new one answers, and after it finished what it
# was doing (an order, for example). When the new one does not answer, the old one just stays.
replace() { # <service> <command in the new container that succeeds when it is ready>
  local service="$1" old new _; shift
  old="$(dc ps -q "$service")"
  if [ -z "$old" ]; then dc up -d --no-deps --force-recreate "$service"; return 0; fi
  # A stopped container of an earlier run would be started again with its old settings.
  dc rm -f "$service" >/dev/null 2>&1
  dc up -d --no-deps --no-recreate --scale "$service=$(($(wc -w <<<"$old") + 1))" "$service"
  new="$(dc ps -aq "$service" | grep -vxF -- "$old" | head -n 1 || true)"
  for _ in $(seq 1 "${REPLACE_TRIES:-30}"); do
    # shellcheck disable=SC2086 # a list of container ids
    if [ -n "$new" ] && docker exec "$new" "$@" >/dev/null 2>&1; then
      # nginx remembers the addresses of a name for 10 seconds, so it has to see the new one first.
      sleep 12
      docker stop -t 60 $old >/dev/null; docker rm $old >/dev/null
      log "$service vervangen"; return 0
    fi
    sleep 2
  done
  if [ -n "$new" ]; then docker logs --tail 20 "$new" 2>&1 | cut -c1-300 || true; docker stop -t 60 "$new" >/dev/null || true; docker rm -f "$new" >/dev/null; fi
  return 1
}
# The same container outside the network name of the service, so without visitors: Docker sends them to a new container from its first second.
TRYING=0
try_service() { # <service> <command that succeeds when it is ready>
  local service="$1" _ ok=1; shift
  TRYING=1
  docker rm -f wpshop-proef >/dev/null 2>&1 || true
  dc run -d --no-deps --name wpshop-proef "$service" >/dev/null || return 1
  for _ in $(seq 1 "${REPLACE_TRIES:-30}"); do
    if docker exec wpshop-proef "$@" >/dev/null 2>&1; then ok=0; break; fi
    sleep 2
  done
  [ "$ok" = 0 ] || docker logs --tail 20 wpshop-proef 2>&1 | cut -c1-300 || true
  docker rm -f wpshop-proef >/dev/null; TRYING=0
  return "$ok"
}
keep_old() { # <what does not start> <do the old containers still run>: also after a restart of the server the shop runs on the files that worked
  local had_files="$STACK_REPLACED"
  restore_files
  if [ "$2" = 1 ]; then die "$1 start niet met de nieuwe instellingen; de shop draait door op de oude"; fi
  # No old containers are left (after --stoppen, for example), so the shop has to be started on the old files. Compose does not see
  # a change inside a file, hence --force-recreate.
  if [ "$had_files" = 1 ] && dc up -d --force-recreate wordpress wpshop-edge && dc up -d && shop_answers; then
    check_closed
    die "$1 start niet met de nieuwe instellingen; de shop is gestart op de oude"
  fi
  die "$1 start niet met de nieuwe instellingen en de shop antwoordt niet; kijk met --diagnose"
}
apply_settings() {
  local host answers running=0; host="$(env_get SITE_URL "$ENV_FILE")"; host="${host#https://}"
  if [ -n "$(dc ps -q wordpress)" ]; then running=1; fi
  # Before anything is replaced: a mistake in the configuration of nginx. With a running shop also a real page through the new
  # nginx, because -t does not notice a wrong address of WordPress. A test copy answers 401.
  dc run --rm --no-deps wpshop-edge -t || keep_old nginx "$running"
  if [ "$running" = 1 ]; then
    # shellcheck disable=SC2016 # expanded in the container
    try_service wpshop-edge sh -c 'curl -s -m 60 -o /dev/null -w "%{http_code}" -b controle=1 -H "Host: $0" -H "X-Forwarded-Proto: https" http://127.0.0.1:8080/wp-login.php | grep -qE "^(200|30.|401)$"' "${host%%/*}" \
      || keep_old nginx "$running"
  fi
  # A database cannot run twice on the same files, so its own settings follow at the end (replace_db).
  dc up -d --no-recreate db; wait_db
  # The login page also answers in maintenance mode.
  # shellcheck disable=SC2016 # expanded in the container
  answers=(sh -c 'for p in / /wp-login.php; do curl -sSf -m 60 -o /dev/null -H "Host: $0" -H "X-Forwarded-Proto: https" "http://127.0.0.1$p" && exit 0; done; exit 1' "${host%%/*}")
  { try_service wordpress "${answers[@]}" && replace wordpress "${answers[@]}"; } \
    || keep_old WordPress "$running"
  replace wpshop-edge wget -qO /dev/null http://127.0.0.1:8080/edge-healthz || keep_old nginx "$running"
  # The first visit through all the new containers. The old ones are gone, so the old files get new containers.
  shop_answers || keep_old "De shop" 0
  accept_files
  empty_page_cache
  remove_old_plugins
  replace_db
  if [ -s "$SHOP_DIR/secrets/tunnel_token" ] && ! tunnel_unchanged; then
    replace tunnel cloudflared tunnel --metrics 127.0.0.1:20241 ready || log "LET OP: de nieuwe tunnelcontainer krijgt geen verbinding; de oude blijft draaien"
  fi
  fill_page_cache
}
# Compose does not see a change inside the script or a new cache folder, hence --force-recreate. A test copy has no such service.
fill_page_cache() {
  if [ "$(env_get MODE "$ENV_FILE")" = live ]; then
    dc up -d --no-deps --force-recreate voorverwarmen || log "LET OP: de paginacache wordt niet vooraf gevuld; de shop zelf werkt gewoon"
  fi
}
same_settings() { # <service> <container>
  local wanted; wanted="$(dc config --hash "$1" | awk -v name="$1" '$1 == name { print $2 }')"
  [ -n "$wanted" ] && [ "$(docker inspect -f '{{index .Config.Labels "com.docker.compose.config-hash"}}' "$2")" = "$wanted" ]
}

# ---------- new settings of the database ----------
# The only part that has to stop before the new one starts. In those seconds WordPress shows its own maintenance page, which needs no
# database, instead of an error. The page cache goes on as always.
DB_BUSY=0
maintenance_file() { (cd / && setpriv --reuid=33 --regid=33 --clear-groups "$@"); }
# Also when the run is cut off: a database that runs, and the shop open again. The page ends by itself after 10 minutes.
open_after_db() {
  [ "$DB_BUSY" = 1 ] || return 0
  DB_BUSY=0
  dc up -d --no-deps --no-recreate db || true
  maintenance_file rm -f "$SHOP_DIR/site/.maintenance" || log "LET OP: de onderhoudspagina gaat niet vanzelf uit; verwijder $SHOP_DIR/site/.maintenance (na 10 minuten stopt hij uit zichzelf)"
}
# Asks the database itself: Docker looks only every 15 seconds, and the shop is closed until then.
db_ready() {
  local _
  for _ in $(seq 1 60); do
    if dc exec -T db healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then return 0; fi
    sleep 1
  done
  return 1
}
replace_db() {
  local id result="database vervangen" page="$SHOP_DIR/site/.maintenance"; id="$(dc ps -q db)"
  if [ -z "$id" ] || same_settings db "$id"; then return 0; fi
  if [ "$(free_memory)" -lt "$DB_MEM_MB" ]; then log "LET OP: te weinig geheugen vrij ($(free_memory) MB) voor de nieuwe instellingen van de database; die draait door op de oude"; return 0; fi
  # Of an update of WordPress or of servertaak 0028, which needs its database now.
  if [ -e "$page" ] || [ -L "$page" ]; then log "LET OP: de shop staat in onderhoud; de database draait door op de oude instellingen. Draai --installeren later nog eens"; return 0; fi
  database_use || true
  DB_BUSY=1
  # shellcheck disable=SC2016 # expanded by the inner shell
  maintenance_file sh -c 'printf "<?php \$upgrading = %s;\n" "$(date +%s)" >"$1"' sh "$page"
  sleep "${DRAIN_SECONDS:-10}" # an order that is being placed gets time to finish
  if ! { dc up -d --no-deps -t 60 db && db_ready; }; then
    result="LET OP: de database start niet met de nieuwe instellingen en draait weer op de kleinste grootte"
    DB_POOL_MB=128 DB_MEM_MB=448 DB_MEMSWAP_MB=576 dc up -d --no-deps -t 60 db || true
    db_ready || die "de database start niet; kijk met --diagnose"
  fi
  open_after_db
  shop_answers || die "de shop antwoordt niet na het vervangen van de database; kijk met --diagnose"
  log "$result"
}
# Tables that do not fit in memory are read from the disk again and again.
database_use() {
  local name; name="$(env_get DB_NAME "$ENV_FILE")"
  log "$(db_sql -N -e "SELECT CONCAT('database: ', ROUND(SUM(data_length + index_length) / 1048576), ' MB, plaats in het geheugen: ', @@innodb_buffer_pool_size DIV 1048576, ' MB, van schijf gelezen: ',
    ROUND(100 * (SELECT variable_value FROM information_schema.global_status WHERE variable_name = 'Innodb_buffer_pool_reads')
      / (SELECT variable_value FROM information_schema.global_status WHERE variable_name = 'Innodb_buffer_pool_read_requests'), 2), '%') FROM information_schema.tables WHERE table_schema = '$name'")"
}

# Every visit goes through the tunnel, so a container that works and already has the right settings stays: replacing it can cost a
# visitor a file.
tunnel_unchanged() {
  local id; id="$(dc ps -q tunnel)"
  [ "$(wc -w <<<"$id")" = 1 ] || return 1
  same_settings tunnel "$id" || return 1
  docker exec "$id" cloudflared tunnel --metrics 127.0.0.1:20241 ready >/dev/null 2>&1 && log "de tunnel is niet gewijzigd en blijft draaien"
}

# ---------- switching to a new shop ----------
# Expects the files in <shop>/nieuw and the tables in database $1. The previous shop stays until the new one answers.
activate() { # <database> <image> <mode> <url>
  local old_db old_site=0
  RESTORING=0
  old_db="$(env_get DB_NAME "$ENV_FILE")"
  dc stop wordpress wpshop-edge >/dev/null 2>&1 || true
  # Only the live shop has this service; after the switch to a test copy compose no longer knows it.
  dc rm -sf voorverwarmen >/dev/null 2>&1 || true
  rm -rf "$SHOP_DIR/vorig" "$SHOP_DIR/cache"; cp -p "$ENV_FILE" "$SHOP_DIR/.env.vorig"
  if [ -d "$SHOP_DIR/site" ]; then mv "$SHOP_DIR/site" "$SHOP_DIR/vorig"; old_site=1; fi
  mv "$SHOP_DIR/nieuw" "$SHOP_DIR/site"
  page_cache
  set_env DB_NAME "$1"; set_env WP_IMAGE "$2"; set_env MODE "$3"; set_env SITE_URL "$4"
  # Never the database: only replace_db gives it other settings, with the shop closed and a way back.
  if ! { dc up -d --no-deps --force-recreate wordpress wpshop-edge && dc up -d --no-recreate && shop_answers; }; then
    # The PHP and Apache errors, not the visits.
    dc logs --no-log-prefix --tail 200 wordpress 2>&1 | grep -v '" [1-5][0-9][0-9] ' | tail -n 20 | cut -c1-300 || true
    if [ "$old_site" = 0 ]; then die "de nieuwe shop start niet goed; hij blijft staan om te onderzoeken (zie de regels hierboven)"; fi
    dc stop wordpress >/dev/null 2>&1 || true
    rm -rf "$SHOP_DIR/site"; mv "$SHOP_DIR/vorig" "$SHOP_DIR/site"
    mv -f "$SHOP_DIR/.env.vorig" "$ENV_FILE"
    rm -rf "$SHOP_DIR/cache"; page_cache
    restore_files
    dc up -d --no-deps --force-recreate wordpress wpshop-edge
    fill_page_cache
    db_sql -e "DROP DATABASE IF EXISTS \`$1\`"
    die "de nieuwe shop start niet goed; de vorige shop draait weer"
  fi
  accept_files
  check_closed
  fill_page_cache
  rm -rf "$SHOP_DIR/vorig" "$SHOP_DIR/.env.vorig"
  if [ -n "$old_db" ] && [ "$old_db" != "$1" ]; then db_sql -e "DROP DATABASE IF EXISTS \`$old_db\`"; fi
}

# A restore that stops halfway leaves nothing behind, and the shop that was there runs again.
NEW_DB="" RESTORING=0
undo_restore() {
  [ "$RESTORING" = 1 ] || return 0
  RESTORING=0
  : >"$SHOP_DIR/secrets/installer.json"
  rm -rf "$SHOP_DIR/nieuw" "$SHOP_DIR/uitpakken"
  if [ -n "$NEW_DB" ]; then db_sql -e "DROP DATABASE IF EXISTS \`$NEW_DB\`" || true; fi
  if [ -d "$SHOP_DIR/site" ]; then dc up -d --no-recreate db wordpress || true; fi
}

new_database() { # sets NEW_DB
  local name
  name="wpshop_$(date -u +%Y%m%d%H%M%S)"
  NEW_DB="$name"
  db_sql -e "CREATE DATABASE \`$name\` CHARACTER SET utf8mb4; GRANT ALL PRIVILEGES ON \`$name\`.* TO 'wpshop'@'%';"
}

# ---------- status monitor ----------
# What WordPress may know of the server for https://<shop>/health (ops/wpshop/wordpress/status/status.php): the hash of the token and
# the moment of the last backup. Mounted read-only; the backups themselves stay closed.
write_status() { # <file> <text>
  install -d -m 0755 "$SHOP_DIR/stand"
  printf '%s\n' "$2" >"$SHOP_DIR/stand/$1.nieuw"; chmod 0444 "$SHOP_DIR/stand/$1.nieuw"; mv -f "$SHOP_DIR/stand/$1.nieuw" "$SHOP_DIR/stand/$1"
}
note_backup() {
  write_status back-up "$(newest_backup)"
}
status_token() {
  local token; token="$(openssl rand -hex 32)"
  write_status token.sha256 "$(printf '%s' "$token" | sha256sum | cut -d' ' -f1)"
  log "token voor de statusmonitor, wordt één keer getoond: $token"
  log "zet het in het dashboard: Status > Nieuwe monitor, soort health API, adres $(env_get SITE_URL "$ENV_FILE")/health"
}

# ---------- actions ----------
make_backup() {
  local name out used free
  name="$(env_get DB_NAME "$ENV_FILE")"
  if [ -z "$name" ] || [ ! -d "$SHOP_DIR/site" ]; then log "nog geen shop: geen back-up nodig"; return 0; fi
  used="$(du -s --block-size=1G "$SHOP_DIR/site" | cut -f1)"; free="$(disk_free_gb "$SHOP_DIR")"
  # The backup on this server goes before the copy for home, which also takes room here. What is at home already stays there.
  if [ "${free:-0}" -lt $((used + 8)) ] && [ -s "$SHOP_DIR/uitgifte/lijst" ]; then
    rm -f "${SHOP_DIR:?}"/uitgifte/*; free="$(disk_free_gb "$SHOP_DIR")"
    log "LET OP: te weinig schijfruimte; de kopie voor thuis is van deze server verwijderd om de back-up door te laten gaan"
  fi
  [ "${free:-0}" -ge $((used + 8)) ] || die "te weinig schijfruimte voor een back-up (${free:-?} GB vrij)"
  STAMP="$(date -u +%Y%m%dT%H%M%SZ)"; out="$SHOP_DIR/back-ups/.bezig"
  rm -rf "$out"; install -d -m 0700 "$out"
  dc exec -T db sh -c 'MYSQL_PWD="$(cat /run/secrets/db_root_password)" exec mariadb-dump -uroot --single-transaction --routines --triggers --events --default-character-set=utf8mb4 --max-allowed-packet=128M "$1"' sh "$name" | gzip >"$out/database.sql.gz" \
    || die "de databasedump is mislukt; geen back-up gemaakt"
  # mariadb-dump writes this line last; without it the dump was cut off. The whole file is read, so gzip is checked too.
  [[ "$(gzip -dc "$out/database.sql.gz" | tail -n 1)" == '-- Dump completed'* ]] || die "de databasedump is niet compleet; geen back-up gemaakt"
  # 1 = a file changed while it was read, which is normal for a shop that is in use.
  tar -czf "$out/site.tar.gz" -C "$SHOP_DIR" site || [ $? = 1 ] || die "het inpakken van de bestanden is mislukt"
  grep -E '^(DB_NAME|WP_IMAGE|MODE|SITE_URL)=' "$ENV_FILE" >"$out/instellingen"
  mv "$out" "$SHOP_DIR/back-ups/$STAMP"
  note_backup
  log "back-up gemaakt: $STAMP ($(du -sh "$SHOP_DIR/back-ups/$STAMP" | cut -f1))"
}
prune_backups() {
  local old
  while read -r old; do rm -rf "${SHOP_DIR:?}/back-ups/$old"; log "oude back-up verwijderd: $old"; done \
    < <(find "$SHOP_DIR/back-ups" -mindepth 1 -maxdepth 1 -type d -name '20*Z' -printf '%f\n' | sort -r | tail -n +$((KEEP + 1)))
}

# ---------- the copy for home (ADR 0189) ----------
newest_backup() { find "$SHOP_DIR/back-ups" -mindepth 1 -maxdepth 1 -type d -name '20*Z' -printf '%f\n' | sort | tail -n 1; }
# Only a live shop. The key comes from the master key of the Hub on this server; the VM at home has the same one.
COPY_IS_NEW=0
set_up_copy() {
  local file found="" key
  [ "$(env_get MODE "$ENV_FILE")" = live ] || return 0
  for file in "$HUB_ROOT"/hub-*/.env; do
    [ -f "$file" ] || continue
    found="$(STACK_DIR="${file%/.env}" backup_home)/secrets/master-key"
    if [ -s "$found" ]; then break; fi
    found=""
  done
  if [ -z "$found" ]; then log "LET OP: geen hoofdsleutel van de Hub op deze server, dus er komt geen kopie van de back-ups naar huis"; return 0; fi
  key="$(kopie_derive kopie "$found")"
  if [ "$(cat "$KOPIE_KEY" 2>/dev/null)" != "$key" ]; then
    # Another key makes the files that are ready useless at home: start again with a full copy.
    rm -f "${SHOP_DIR:?}"/uitgifte/* "${SHOP_DIR:?}/kopie/stand"
    (umask 077; printf '%s\n' "$key" >"$KOPIE_KEY.nieuw"); chmod 0400 "$KOPIE_KEY.nieuw"; mv -f "$KOPIE_KEY.nieuw" "$KOPIE_KEY"
    write_status kopie.sha256 "$(printf '%s' "$(kopie_token)" | sha256sum | cut -d' ' -f1)"
  fi
  [ -s "$SHOP_DIR/uitgifte/lijst" ] || COPY_IS_NEW=1
}
# Encrypted in uitgifte/, where nginx hands it out to who has the token (ops/wpshop/wordpress/status/status.php).
make_copy() {
  local out="$SHOP_DIR/uitgifte" work="$SHOP_DIR/kopie" busy="$SHOP_DIR/kopie/.bezig" stamp full kind=deel oldest used free inode file name
  if [ "$(env_get MODE "$ENV_FILE")" != live ] || [ ! -s "$KOPIE_KEY" ]; then log "geen kopie naar huis: niet ingericht"; return 0; fi
  stamp="$(newest_backup)"; [ -n "$stamp" ] || die "nog geen back-up om te kopiëren"
  if grep -qs " shop-$stamp-gegevens.enc$" "$out/lijst"; then log "de kopie van $stamp staat al klaar"; return 0; fi
  install -d -m 0700 "$work"; rm -rf "${busy:?}"; install -d -m 0700 "$busy"

  # Half a day less, because a night never starts at exactly the same second.
  oldest="$(date -u -d "@$(($(date -u -d "${stamp:0:8} ${stamp:9:2}:${stamp:11:2}:${stamp:13:2} UTC" +%s) - KOPIE_FULL_DAYS * 86400 + 43200))" +%Y%m%dT%H%M%SZ)"
  # A restored shop is another folder, so it starts again with a full copy.
  full="$(sed -n 's/^.* shop-\(.*\)-vol\.enc$/\1/p' "$out/lijst" 2>/dev/null || true)"; inode="$(stat -c %i "$SHOP_DIR/site")"
  if [ -z "$full" ] || [ ! -s "$work/stand" ] || [ "$(cat "$work/map" 2>/dev/null)" != "$inode" ]; then kind=vol full=""
  elif [[ "$full" < "$oldest" ]]; then kind=vol; fi
  # What stays after the copy has to be enough for the next backup (make_backup), otherwise the copy would stop that one.
  used="$(du -s --block-size=1G "$SHOP_DIR/site" | cut -f1)"; free="$(disk_free_gb "$SHOP_DIR")"
  if [ "$kind" = vol ] && [ "${free:-0}" -lt $((2 * used + 8)) ]; then
    [ -n "$full" ] || die "te weinig schijfruimte voor de kopie naar huis (${free:-?} GB vrij, nodig $((2 * used + 8)) GB)"
    log "LET OP: geen ruimte voor een nieuwe volledige kopie (${free:-?} GB vrij, nodig $((2 * used + 8)) GB); alleen de wijzigingen"; kind=deel
  fi
  [ "${free:-0}" -ge $((used + 8)) ] || die "te weinig schijfruimte voor de kopie naar huis (${free:-?} GB vrij, nodig $((used + 8)) GB)"

  tar -cf - -C "$SHOP_DIR/back-ups/$stamp" database.sql.gz instellingen | kopie_encrypt >"$busy/shop-$stamp-gegevens.enc" || die "de kopie van de database is mislukt"
  if [ "$kind" = deel ]; then cp "$work/stand" "$busy/stand"; fi
  # Without the archives of Duplicator and the cache of plugins: large, and nothing a restored shop needs. 1 = a file changed meanwhile.
  { tar --listed-incremental="$busy/stand" --no-check-device --exclude='site/wp-content/duplicator-backups' --exclude='site/wp-content/backups-dup-*' \
      --exclude='site/wp-content/cache' -czf - -C "$SHOP_DIR" site || [ $? = 1 ]; } | kopie_encrypt >"$busy/shop-$stamp-$kind.enc" || die "de kopie van de bestanden is mislukt"

  { printf 'shop-kopie 1 %s\n' "$stamp"
    if [ "$kind" = deel ]; then kopie_list_files "$out/lijst"; fi
    for file in "$busy"/shop-*; do printf '%s %s %s\n' "$(sha256sum <"$file" | cut -d' ' -f1)" "$(stat -c %s "$file")" "${file##*/}"; done; } >"$busy/lijst"
  kopie_sign "$busy/lijst" || die "de lijst van de kopie is niet te ondertekenen"
  # The list last, because it is what the other side looks at; then the state of tar: cut off in between, the next part only holds more.
  chmod 0444 "$busy"/shop-* "$busy/lijst"
  mv -f "$busy"/shop-* "$out/"; mv -f "$busy/lijst" "$out/lijst"; mv -f "$busy/stand" "$work/stand"; printf '%s\n' "$inode" >"$work/map"
  rm -rf "${busy:?}"
  for file in "$out"/shop-*; do name="${file##*/}"; grep -q " $name$" "$out/lijst" || rm -f "${file:?}"; done
  log "kopie voor thuis klaar: $stamp ($kind, $(du -h "$out/shop-$stamp-$kind.enc" | cut -f1)); samen $(du -sh "$out" | cut -f1)"
}

restore_backup() { # <stamp>
  local dir="$SHOP_DIR/back-ups/$1" config
  [ -f "$dir/instellingen" ] || die "back-up $1 bestaat niet (zie --diagnose)"
  # The backup decides whether this becomes a closed test copy or the open shop, whatever runs now.
  if [ "$(env_get MODE "$dir/instellingen")" = live ]; then
    confirm "Deze back-up is van de ECHTE shop op $(env_get SITE_URL "$dir/instellingen"): na het terugzetten is die open voor bezoekers, met echte mail en betalingen. Wijzigingen en bestellingen van na $1 verdwijnen uit de shop." live
  elif [ "$(env_get MODE "$ENV_FILE")" = live ] && [ -d "$SHOP_DIR/site" ]; then
    confirm "Hier draait de ECHTE shop. De testkopie van $1 vervangt hem en neemt hem offline." vervangen
  else
    confirm "De shop wordt vervangen door de testkopie van $1; wijzigingen en bestellingen van daarna verdwijnen uit de shop." ja
  fi
  require_disk "$SHOP_DIR"
  dc up -d --no-recreate db; wait_db
  make_backup
  RESTORING=1; rm -rf "$SHOP_DIR/nieuw" "$SHOP_DIR/uitpakken"; install -d -m 0755 "$SHOP_DIR/uitpakken"
  tar -xzf "$dir/site.tar.gz" -C "$SHOP_DIR/uitpakken"
  mv "$SHOP_DIR/uitpakken/site" "$SHOP_DIR/nieuw"; rmdir "$SHOP_DIR/uitpakken"
  new_database
  gzip -dc "$dir/database.sql.gz" | db_sql "$NEW_DB"
  config="$SHOP_DIR/nieuw/wp-config.php"
  sed -i "s/$(env_get DB_NAME "$dir/instellingen")/$NEW_DB/" "$config"
  grep -q "$NEW_DB" "$config" || die "wp-config.php wijst niet naar de nieuwe database; de huidige shop is niet gewijzigd"
  # A backup that comes from another server (the copy at home) has the password of the database there.
  sed -i -E "s/^([[:space:]]*define\([[:space:]]*['\"]DB_PASSWORD['\"][[:space:]]*,[[:space:]]*).*(\)[[:space:]]*;.*)$/\1'$(cat "$SHOP_DIR/secrets/db_password")' \2/" "$config"
  activate "$NEW_DB" "$(env_get WP_IMAGE "$dir/instellingen")" "$(env_get MODE "$dir/instellingen")" "$(env_get SITE_URL "$dir/instellingen")"
  set_up_copy
  tunnel_connected
  log "back-up $1 staat terug"
}

find_archive() { # newest archive in the upload folders, else the one of the last restore
  # shellcheck disable=SC2086 # HOME_DIRS is a list of patterns
  { find $HOME_DIRS -maxdepth 1 -type f \( -name '*_archive.zip' -o -name '*_archive.daf' \) -printf '%T@ %p\n' 2>/dev/null || true; } | sort -rn | head -n1 | cut -d' ' -f2-
}

# Some shops print a few characters (a BOM of a theme or plugin) in front of every download through WordPress. The file then
# starts with them and misses as many at the end, where only the end marker of Duplicator stands. Anything worse stays as it is.
repair_installer() { # <file>
  local start last marker='/* DUPLICATOR_INSTALLER_EOF */'
  start="$(LC_ALL=C grep -abo -m1 '<?php' "$1" | head -n1 | cut -d: -f1 || true)"
  if [ "${start:-0}" -gt 0 ] && [ "$start" -lt 100 ]; then
    tail -c "+$((start + 1))" "$1" >"$1.heel"; cat "$1.heel" >"$1"; rm -f "$1.heel"
    log "installer.php: $start tekens vóór het begin verwijderd"
  fi
  # Only a beginning of the marker itself; any other comment there means that code is missing.
  last="$(tail -n 1 "$1" | tr -d '\0')"
  if [ "${#last}" -ge 4 ] && [ "$last" != "$marker" ] && [[ "$marker" == "$last"* ]]; then
    sed -i "\$s|.*|$marker|" "$1"
    log "installer.php: het afgekapte einde hersteld"
  fi
}

restore_archive() { # [--live]
  local archive installer base dir work raw info php image url mode=test size
  if [ "${1:-}" = --live ]; then mode=live; fi
  archive="$(find_archive)"
  [ -n "$archive" ] || archive="$(find "$SHOP_DIR/archief" -maxdepth 1 -name '*_archive.*' 2>/dev/null | head -n1)"
  [ -n "$archive" ] || die "geen Duplicator-back-up gevonden; zet het archief (.zip of .daf) en installer.php in de map wpshop in je thuismap"
  dir="$(dirname "$archive")"; base="$(basename "$archive")"
  # The installer that belongs to it: same name, or the plain name the download can have.
  for installer in "$dir/${base%_archive.*}_installer.php" "$dir/${base%_archive.*}_installer.php.bak" "$dir/installer.php" ''; do
    [ -z "$installer" ] || [ ! -f "$installer" ] || break
  done
  [ -n "$installer" ] || die "installer.php ontbreekt naast $base"
  log "back-up: $base ($(du -h "$archive" | cut -f1))"
  require_memory
  size="$(du -s --block-size=1G "$archive" | cut -f1)"
  REQUIRE_DISK_MIN_GB=$((8 + 4 * size)) require_disk "$SHOP_DIR"

  RESTORING=1; work="$SHOP_DIR/nieuw"; rm -rf "$work"; install -d -m 0755 -o 33 -g 33 "$work"
  install -m 0644 -o 33 -g 33 "$installer" "$work/installer.php"
  repair_installer "$work/installer.php"
  dc up -d --no-recreate db; wait_db
  # The installer in a container that only reaches the database. The archive is read as www-data, so the folder is opened by the mount.
  chmod a+r "$archive"
  run_installer() { # <image> [installer options]
    docker run --rm -i --network wpshop_data --user 33:33 --cap-drop ALL --security-opt no-new-privileges:true --memory 512m --oom-score-adj 500 \
      -v "$work:/var/www/html" -v "$archive:/archief/$base:ro" -v "$SHOP_DIR/secrets/installer.json:/run/installer.json:ro" -w /var/www/html \
      "$1" php -d memory_limit=384M installer.php --params=/run/installer.json --archive-path="/archief/$base" "${@:2}"
  }
  printf '{}' >"$SHOP_DIR/secrets/installer.json"; chmod 0444 "$SHOP_DIR/secrets/installer.json"
  # First pull, else the progress of the download ends up in the answer of the installer.
  docker pull -q "$(php_image 8.3)" >/dev/null || die "ophalen van het PHP-image is mislukt; er is niets gewijzigd"
  raw="$(run_installer "$(php_image 8.3)" --info --format=json </dev/null 2>&1 || true)"
  # shellcheck disable=SC2016 # PHP code
  info="$(docker run --rm -i --network none "$(php_image 8.3)" php -r '$b = json_decode(stream_get_contents(STDIN), true)["backup"] ?? null;
    if (!$b) exit(1);
    foreach (["php", "url", "database", "wordpress", "site", "database only", "no database"] as $k) echo str_replace(" ", "_", $k), "=", preg_replace("/[^\w.:\/ -]/", "", is_bool($b[$k]) ? ($b[$k] ? "ja" : "nee") : (string) $b[$k]), "\n";' <<<"$raw")" \
    || { tail -n 5 <<<"$raw" | cut -c1-300 >&2; die "installer.php kan deze back-up niet lezen. Is hij volledig gedownload, hoort hij bij dit archief, is de back-up zonder wachtwoord gemaakt en is Duplicator 5.2.0 of nieuwer?"; }
  printf '%s\n' "$info" | sed 's/^/    /'
  get() { sed -n "s/^$1=//p" <<<"$info"; }
  [ "$(get site)" = 'single site' ] || die "dit is een WordPress-netwerk (multisite); dat ondersteunt deze taak niet"
  [ "$(get database_only)$(get no_database)" = neenee ] || die "de back-up is niet volledig: maak er een met alle bestanden en de database"
  php="$(get php)"; image="$(php_image "$php")" || die "onbekende PHP-versie in de back-up: $php"

  if [ "$mode" = live ]; then
    url="$(get url)"; url="https://${url#*://}"
    confirm "Dit wordt de ECHTE shop op $url: open voor bezoekers, met echte mail en betalingen. Is de back-up vers en staat de oude shop in onderhoud?" live
  else
    if [ "$(env_get MODE "$ENV_FILE")" = live ] && [ -d "$SHOP_DIR/site" ]; then
      confirm "Hier draait de ECHTE shop. Een testkopie vervangt hem en neemt hem offline." vervangen
    fi
    url="${WPSHOP_URL:-$(env_get TEST_URL "$ENV_FILE")}"
    [ -n "$url" ] || url="$(ask 'Testadres van de shop (https://<hostnaam>): ')" || die "geen terminal om het testadres te typen; geef WPSHOP_URL=https://<hostnaam> mee"
    url="${url%/}"
  fi
  [[ "$url" =~ ^https://[a-z0-9.-]+\.[a-z]+(/[a-zA-Z0-9/_-]*)?$ ]] || die "ongeldig adres: $url"
  if [ "$mode" = test ]; then
    if [ "${url#https://}" = "$(get url | sed 's#^[a-z]*://##')" ]; then die "het testadres is het adres van de echte shop; kies een ander adres"; fi
    set_env TEST_URL "$url"
  fi

  make_backup
  log "PHP $php in de back-up; image ${image%@*}"
  docker pull -q "$image" >/dev/null || die "ophalen van ${image%@*} mislukt"
  dc stop wordpress >/dev/null 2>&1 || true
  new_database
  # The password goes through a file, never on a command line. 33 must be able to read it, so it only exists during the restore.
  cat >"$SHOP_DIR/secrets/installer.json" <<JSON
{"url_new": {"value": "$url"}, "dbaction": {"value": "empty"}, "dbhost": {"value": "db"}, "dbname": {"value": "$NEW_DB"},
 "dbuser": {"value": "wpshop"}, "dbpass": {"value": "$(cat "$SHOP_DIR/secrets/db_password")"}, "db_remove_definer": {"value": true}}
JSON
  log "bestanden en database terugzetten"
  # --accept-warnings: the closing test of the installer opens the new address, which does not answer yet at that moment.
  run_installer "$image" --yes --accept-warnings </dev/null || die "het terugzetten is mislukt (zie hierboven); de vorige shop is niet gewijzigd"
  : >"$SHOP_DIR/secrets/installer.json"
  grep -q "$NEW_DB" "$work/wp-config.php" || die "wp-config.php wijst niet naar de nieuwe database"
  # What the installer leaves behind holds passwords and paths; its log is kept out of the web folder.
  find "$work/wp-content" -maxdepth 4 -name 'dup-installer-log__*' -exec cp -f {} "$SHOP_DIR/installatie.log" \; ; chmod 600 "$SHOP_DIR/installatie.log" 2>/dev/null || true
  rm -rf "$work"/dup-installer* "$work"/installer.php "$work"/installer-backup.php "$work/wp-content/duplicator-backups/installer"
  chmod 0640 "$work/wp-config.php"
  activate "$NEW_DB" "$image" "$mode" "$url"
  set_up_copy

  if [ "$dir" != "$SHOP_DIR/archief" ]; then
    # Customer data does not stay in a home directory. The newest one is kept, to restore again without uploading.
    rm -f "$SHOP_DIR"/archief/*; mv "$archive" "$installer" "$SHOP_DIR/archief/"; chmod 0600 "$SHOP_DIR"/archief/*
    log "de back-up is verplaatst naar $SHOP_DIR/archief"
  fi
  tunnel_connected
  attention
  log "klaar: $url"
  if [ "$mode" = test ]; then log "inloggen op de testkopie: gebruiker test, wachtwoord $(cat "$SHOP_DIR/secrets/toegang"); daarna je gewone WordPress-account"; fi
}

# Many VPS providers block outgoing mail ports. Tested from outside the shop's networks, so it also works for a test copy.
mail_reachable() {
  local mailer host port
  [ -d "$SHOP_DIR/site/wp-content/plugins/wp-mail-smtp" ] || return 0
  # shellcheck disable=SC2016 # PHP code
  read -r mailer host port < <(dc exec -T wordpress php -r '$_SERVER["HTTP_HOST"] = "localhost"; $_SERVER["REQUEST_URI"] = "/"; require "/var/www/html/wp-load.php";
    if (!class_exists("WPMailSMTP\\Options")) { fwrite(STDERR, "\nMAILER uit\n"); exit; }
    $o = WPMailSMTP\Options::init(); fwrite(STDERR, "\nMAILER " . ($o->get("mail", "mailer") ?: "mail") . " " . $o->get("smtp", "host") . " " . $o->get("smtp", "port") . "\n");' 2>&1 >/dev/null | sed -n 's/^MAILER //p') || true
  case "${mailer:-}" in
    '') log "LET OP: de instellingen van WP Mail SMTP zijn niet te lezen; verstuur zelf een testmail" ;;
    uit) log "LET OP: de plugin WP Mail SMTP staat uit; zonder een andere mailplugin kan de shop geen mail versturen" ;;
    mail) log "LET OP: WP Mail SMTP staat op de standaardmailer van PHP en die werkt hier niet; kies een andere mailer vóór de shop live gaat" ;;
    smtp)
      if ! [[ "$host" =~ ^[A-Za-z0-9.-]+$ && "$port" =~ ^[0-9]+$ ]]; then log "LET OP: in WP Mail SMTP ontbreekt de mailserver of de poort"
      elif docker run --rm "$(env_get WP_IMAGE "$ENV_FILE")" php -r 'exit(@fsockopen($argv[1], (int) $argv[2], $n, $e, 8) ? 0 : 1);' "$host" "$port" >/dev/null 2>&1; then
        log "de mailserver $host:$port is bereikbaar; of het wachtwoord klopt, blijkt pas uit een testmail"
      else log "LET OP: de mailserver $host:$port is vanaf deze server niet bereikbaar, dus de shop kan geen mail versturen. Regel dat vóór de DNS omgaat (docs/vps-wordpress-shop.md)"; fi ;;
    *) log "WP Mail SMTP verstuurt via $mailer (over HTTPS); controleer het met een testmail" ;;
  esac
}

# Things that work on the old server and not here by themselves.
attention() {
  local plugins="$SHOP_DIR/site/wp-content/plugins" hits
  [ -d "$plugins" ] || return 0
  hits="$(grep -rlE --include='*.php' 'new \\?SoapClient' "$plugins" 2>/dev/null | sed "s#^$plugins/##; s#/.*##" | sort -u | paste -sd' ' || true)"
  [ -z "$hits" ] || log "LET OP: deze plugins gebruiken SOAP en dat zit niet in deze PHP: $hits"
  hits="$(grep -rlF --include='*.php' 'ionCube Loader' "$plugins" 2>/dev/null | sed "s#^$plugins/##; s#/.*##" | sort -u | paste -sd' ' || true)"
  [ -z "$hits" ] || log "LET OP: deze plugins zijn versleuteld met ionCube en starten hier niet: $hits"
  [ ! -f "$SHOP_DIR/site/wp-content/object-cache.php" ] || log "LET OP: object-cache.php verwacht een cacheserver (Redis of Memcached) die hier niet draait"
  if [ -z "$(find "$plugins" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | grep -iE 'smtp|mailer|mailgun|sendgrid|postmark|brevo|microsoft|office365' || true)" ]; then
    log "LET OP: geen mailplugin gevonden. De container kan zelf geen mail versturen; regel dat vóór de shop live gaat"
  fi
  mail_reachable
  # Text before the first header breaks redirects, cookies and downloads. PHP knows which line printed it.
  hits="$(dc exec -T wordpress php -d output_buffering=0 -r '$_SERVER["HTTP_HOST"] = "localhost"; $_SERVER["REQUEST_URI"] = "/"; require "/var/www/html/wp-load.php"; if (headers_sent($file, $line)) fwrite(STDERR, "TEKST-VOORAF $file:$line\n");' 2>&1 >/dev/null | sed -n 's#^TEKST-VOORAF /var/www/html/##p' || true)"
  [ -z "$hits" ] || log "LET OP: dit bestand stuurt al tekst mee vóór de pagina begint (vaak een lege regel vóór <?php of na ?>): $hits"
  [ "$(request '' /wp-admin/)" != 200 ] || log "LET OP: /wp-admin/ stuurt niet door naar het inlogscherm; het beheerdeel blijft dan wit"
}

# Part of the fixed command, where a failing task holds up every later one. So without a shop this only prepares: no memory
# check and no restore.
install_all() {
  if [ -d "$SHOP_DIR/site" ]; then require_memory; fi
  install -d -m 0755 "$SHOP_DIR"; install -d -m 0700 "$SHOP_DIR/secrets" "$SHOP_DIR/back-ups" "$SHOP_DIR/archief"
  note_backup
  sync_files
  local secret
  for secret in db_root_password db_password toegang; do
    [ -s "$SHOP_DIR/secrets/$secret" ] || { openssl rand -hex 16 >"$SHOP_DIR/secrets/$secret"; log "wachtwoord $secret aangemaakt"; }
  done
  chmod 0444 "$SHOP_DIR/secrets/db_root_password" "$SHOP_DIR/secrets/db_password"; chmod 0400 "$SHOP_DIR/secrets/toegang"
  if [ ! -s "$SHOP_DIR/secrets/htpasswd" ]; then
    printf 'test:%s\n' "$(openssl passwd -6 -stdin <"$SHOP_DIR/secrets/toegang")" >"$SHOP_DIR/secrets/htpasswd"; chmod 0444 "$SHOP_DIR/secrets/htpasswd"
  fi
  if [ ! -f "$ENV_FILE" ]; then
    set_env SHOP_DIR "$SHOP_DIR"; set_env MODE test; set_env WP_IMAGE "$(php_image 8.3)"
  fi
  [ -e "$SHOP_DIR/secrets/tunnel_token" ] || { : >"$SHOP_DIR/secrets/tunnel_token"; chmod 0444 "$SHOP_DIR/secrets/tunnel_token"; }
  [ -s "$SHOP_DIR/secrets/tunnel_token" ] || store_token
  cat >"$SYSTEMD_DIR/wpshop-back-up.service" <<UNIT
[Unit]
Description=WordPress-shop: back-up van database en bestanden (servertaak 0024)
After=docker.service

[Service]
Type=oneshot
Nice=10
IOSchedulingClass=idle
ExecStart=/usr/bin/env bash $SHOP_DIR/bin/0024-wordpress-shop.sh --back-up
ExecStart=/usr/bin/env bash $SHOP_DIR/bin/0024-wordpress-shop.sh --kopie
UNIT
  cat >"$SYSTEMD_DIR/wpshop-back-up.timer" <<'UNIT'
[Unit]
Description=WordPress-shop: elke nacht een back-up

[Timer]
OnCalendar=*-*-* 02:50:00
Persistent=true

[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload; systemctl enable --now wpshop-back-up.timer >/dev/null
  set_up_copy
  [ -d "$SHOP_DIR/site" ] || accept_files
  if [ -d "$SHOP_DIR/site" ]; then apply_settings; check_closed; tunnel_connected
    # Last, so it is not lost above other lines, and only for a shop that works.
    if [ "$(env_get MODE "$ENV_FILE")" = live ] && [ ! -s "$SHOP_DIR/stand/token.sha256" ]; then status_token; fi
  elif [ -n "$(find_archive)" ]; then log "ingericht. Er staat een back-up klaar; zet hem terug met: aquatech-servertaken taak 0024 --terugzetten"
  else log "ingericht. Zet het archief en installer.php in de map wpshop in je thuismap en draai: aquatech-servertaken taak 0024 --terugzetten"; fi
}

diagnose() {
  log "stand: $(env_get MODE "$ENV_FILE"), adres: $(env_get SITE_URL "$ENV_FILE"), image: $(env_get WP_IMAGE "$ENV_FILE" | cut -d@ -f1)"
  dc ps -a || true
  # All containers, also of the Hub and the website: together they have to fit in the memory of the server.
  docker stats --no-stream --format '{{.Name}}  {{.MemUsage}}  {{.CPUPerc}}' 2>/dev/null || true
  free -m 2>/dev/null || true
  database_use || true
  log "schijf: $(disk_free_gb "$SHOP_DIR") GB vrij; back-ups:"; du -sh "$SHOP_DIR"/back-ups/20* 2>/dev/null || echo "  geen"
  if [ -s "$SHOP_DIR/uitgifte/lijst" ]; then log "kopie voor thuis: $(kopie_list_stamp "$SHOP_DIR/uitgifte/lijst"), samen $(du -sh "$SHOP_DIR/uitgifte" | cut -f1)"; else log "kopie voor thuis: nog niet gemaakt"; fi
  if [ -d "$SHOP_DIR/site" ]; then log "antwoord van de shop: HTTP $(request)"; log "plugins: $(find "$SHOP_DIR/site/wp-content/plugins" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort | paste -sd' ')"; attention; fi
  dc logs --tail 15 wordpress 2>&1 || true
  if [ -s "$SHOP_DIR/secrets/tunnel_token" ]; then dc logs --tail 10 tunnel 2>&1 || true; fi
}

if [ "$MODE_ARG" = --diagnose ]; then need_install; diagnose; exit 0; fi
[ "$MODE_ARG" = --installeren ] || need_install
install -d -m 0755 "$SHOP_DIR"
# Also when the run is cut off (Ctrl-C, a lost connection): first the files, then the shop that starts on them.
trap '[ "$TRYING" = 0 ] || docker rm -f wpshop-proef >/dev/null 2>&1 || true; open_after_db; restore_files; undo_restore' EXIT
exec 9>"$SHOP_DIR/.lock"
flock -n 9 || die "er loopt al een taak voor de shop; probeer het zo opnieuw"
case "$MODE_ARG" in
  --installeren)
    install_all
    # The first copy for home does not wait for the night. It needs the lock of this run.
    if [ "$COPY_IS_NEW" = 1 ]; then
      flock -u 9; systemctl start --no-block wpshop-back-up.service && log "een back-up met de eerste kopie voor thuis loopt nu op de achtergrond"
    fi ;;
  --terugzetten) sync_files; restore_archive "$EXTRA" ;;
  --back-up) make_backup; prune_backups ;;
  --kopie) make_copy ;;
  --back-up-terugzetten) sync_files; restore_backup "$EXTRA" ;;
  --tunnel-token) store_token; if [ -d "$SHOP_DIR/site" ]; then dc up -d --force-recreate tunnel; tunnel_connected; fi ;;
  --status-token) status_token ;;
  --stoppen) dc --profile tunnel down --remove-orphans; log "gestopt; de gegevens blijven staan. Weer starten: --installeren" ;;
esac
