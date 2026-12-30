#!/usr/bin/env bash
# Servertaak 0028 — update WooCommerce and the other plugins in the WordPress shop of 0024 (Meldingen: TAK-0597, TAK-0598).
# Doel:      WooCommerce to 10.3.9, the last version of the present series (security fixes, no database steps), and WP File Manager
#            off: it had known holes, and files are changed on the server (the owner's choice of 2026-12-30). After that all free plugins
#            to the versions below, the form in the footer from Elementor Pro to Contact Form 7, and Elementor Pro off.
# Gebruik:   sudo ops/servertaken/0028-wordpress-plugins-bijwerken.sh <option>    (or: aquatech-servertaken taak 0028 <option>)
#              --klein    WooCommerce 10.3.9 and WP File Manager off, on the live shop
#              --proef    tries `groot` on a closed copy (no internet, no address): shop, checkout, a test order, the admin, speed, and
#                         the way back; removes the copy. The shop stays as it is
#              --groot    all free plugins, on the live shop; needs a trial that passed for exactly the plugins of this moment
#              --terug    the plugins of before the last round back; the database and the orders stay as they are
#              --status   versions; changes nothing
# How:       full backup (0024), new plugins ready next to the old ones, maintenance page, copy of the database, folders swapped,
#            database steps, checks behind the maintenance page. When something is not the same as before, files and database go
#            back to the moment the maintenance page came up. Nobody could order in between, so no order is lost. When a run was cut
#            off so long ago that the maintenance page ended by itself, only the plugins go back and the database stays.
# Vereist:   root, the shop of 0024 running as the live shop, 8 GB of disk plus the size of the shop (--proef: twice), 500 MB of free memory (--proef: 1 GB).
# Duur:      a few minutes, of which 1 to 5 with the maintenance page; --proef about 15 minutes.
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
COPY_DIR="$SHOP_DIR/kopie"
PASSED="$SHOP_DIR/proef-goed"
DRAIN_SECONDS="${DRAIN_SECONDS:-20}"

# plugin | versions it may have now | new version | sha256 of the zip
KLEIN=('woocommerce|10.3.5 10.3.6 10.3.7 10.3.8|10.3.9|57c34fee574afd10c4169d74963cfbc640fc946db2dd79b13d33ef35154cb6d1')
# WooCommerce first: the new Stripe and Tax need it. What is not on or not there any more is skipped. Paid plugins and the theme are not in here.
GROOT=('woocommerce|10.3.5 10.3.9|11.4.2|33b13884501c8365cbb413b7071604e2f0fa7e0bf9de7054b567f4e440498a79'
  'woocommerce-gateway-stripe|10.1.1|11.3.0|8b3ee8319147efacbb152c4c5792a34b023f04c9f5f0dab4e1bba4f9ae86de6b'
  'woocommerce-services|3.2.2|3.7.8|c4719025db07d860a4eaec3f6446ac53d35223e145264d9e0f173cbd3895cc6c'
  'woocommerce-payments|10.2.0|11.3.1|16e24c46d52ff6fd542b22b610d4e7f502217abdc57fc9f82eed1f423ec07655'
  'woo-smart-compare|6.5.2|6.7.2|14dc3e8c1187556ab26d488b75a5a36adda4cc6fb1170971e6d27e8d0ede0fc8'
  'code-snippets|3.9.5|4.2.1|6e0de5eb08673c2f32e2e90056219569074f082ace7e6fd9b94e5b9dfd75a461'
  'contact-form-7|6.1.5|6.2.7|feac80ac5b5a4dbdd3863e6e777aa04274bc41179a88a982c9d2c34b787c9643'
  'cookie-law-info|3.5.1|3.6.1|33b7f0c75953d6fa38a81d2fd997a75373e335e2db8e466057ebd702b5be6721'
  'elementor|3.33.0|4.4.6|b0d03f4cad10bfedd5b77842f083e4cecc2c28c39566afa93adb808135259be3'
  'google-listings-and-ads|3.6.2|3.14.0|45760235aae84dfbc37cd82858c7678f339cf954cb84fc3389f32062888f74de'
  'image-optimization|1.7.4|1.7.9|e8cce2cc36691cc6cb28e4db0a0dfdeb4587d2fd9709b147c2da2b282ec3b791'
  'leadinfo|2.1.4|2.1.5|756101006763120ea55257fd51fc255f4d6f44640b93cc4f1ef9bde01c4d5a38'
  'loco-translate|2.8.3|2.8.12|ca76736a058a7b5c76ac6b516d7b04c8b223270994a15d3cf7193f6d284ef468'
  'manage-notification-emails|1.8.6|1.9.2|627a3ad0ae62ad2494c8e6635f3cb91a9a3df57bfbb799ecb1520c9124b682be'
  'mailchimp-for-wp|4.12.2|4.15.1|2187a4553dc593a40d7e15bff29a11241f6ee32149e9ec9dc6302585dea355f2'
  'one-click-demo-import|3.4.0|3.4.2|ec6a24c7fc92ff88f3a5c8a44b0ff7ec10ed662a50eebec4567ac310ee006dfb'
  'bulk-price-converter-for-woocommerce|2.0.2|3.0.1|cdb361308a102173d1015b6842a10836c3194ccb1d1da2e105a99604fa8182f3'
  'redux-framework|4.5.11|4.5.20|be487578edb02c264faff04726f5cd027e97d8d4da4999c9f9a77d886c342535'
  'google-site-kit|1.177.0|1.194.0|45c033329c8e9804dae0df4a73e96c25e408ff9abb9932b17ac22ce3fe39925d'
  'woocommerce-stock-manager|3.7.0|3.13.1|62583ec930b66d94e59fc3257068d8fda24bd3a482d7f74f6ebc3478ff60552c'
  'stock-sync-for-woocommerce|2.10.0|3.0.0|cd41fdab14b90d64723d7e4c3385687eaf3e8c07fdff6b572e5e04b0691d3af2'
  'string-locator|2.6.7|2.6.8|3ad9cbe9d24565e44431146e109a2a87d0d15ff1ae26fb7f0c4af93814367e2c'
  'tax-switch-for-woocommerce|1.6.11|1.8.5|76d6c3b71428494453927d896f76ae46cb8353ceb0f7393265fdbb131fc7e4ff'
  'widget-options|4.1.3|4.2.9|3ceba67876e07d8bd27f1faab0ea02e9a0d7dbf46979bf9394cadb38c3db7393'
  'wpforms-lite|1.10.0.2|2.0.6|09b7c7f69cbd46fbcd53614284e7db61e82027120f76ec308af4bfa18b6eed76'
  'yith-woocommerce-request-a-quote|2.45.0|2.57.0|80730744dd3cfc939e78855cf35fe1d4d8bd305e839fafa8c498ae4aa9910f1c')
SWITCH_OFF=wp-file-manager
FORM_PLUGIN=elementor-pro # paid, no licence and a known hole; only used for the form in the footer
CLI_URL="${CLI_URL:-https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar}"
CLI_SHA=9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161

ACTION="${1:-}"
case "$ACTION" in --klein | --proef | --groot | --terug | --status) ;; *) die "geef --klein, --proef, --groot, --terug of --status" ;; esac
[ "$#" = 1 ] || die "geef één optie mee"
if [ "$ACTION" = --proef ]; then MIN_MEM_MB="${MIN_MEM_MB:-1000}"; else MIN_MEM_MB="${MIN_MEM_MB:-500}"; fi
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock gzip setpriv sha256sum curl openssl tar
[ -d "$SITE/wp-content/plugins" ] && [ -f "$ENV_FILE" ] || die "hier draait geen WordPress-shop (servertaak 0024)"
[ "$(env_get MODE "$ENV_FILE")" = live ] || die "dit is niet de echte shop maar een testkopie"
[ -f "$CHECKS/stand.php" ] || die "de bestanden in ops/wpshop/update ontbreken"

live_container() { docker ps -q --filter label=com.docker.compose.project=wpshop --filter "label=com.docker.compose.service=$1" | head -n1; }
LIVE_WP="$(live_container wordpress)"; LIVE_DB="$(live_container db)"
[ -n "$LIVE_WP" ] && [ -n "$LIVE_DB" ] || die "de shop draait niet; kijk met: aquatech-servertaken taak 0024 --diagnose"
IMAGE="$(env_get WP_IMAGE "$ENV_FILE")"; DB_NAME="$(env_get DB_NAME "$ENV_FILE")"
HOST="$(env_get SITE_URL "$ENV_FILE")"; HOST="${HOST#https://}"; HOST="${HOST%%/*}"
[[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ ]] || die "onverwachte databasenaam in .env"

# Where the work happens: the live shop, or the copy after make_copy.
WP="$LIVE_WP" DB="$LIVE_DB" WHERE="$SITE" NET=wpshop_data

# WordPress can write in its own folder, so never as root in there: a symlink would lead to any folder of the server.
as_www() { (cd / && setpriv --reuid=33 --regid=33 --clear-groups "$@"); }
wp() { # <wp-cli arguments>; on the network of the database only, so nothing goes out
  docker run --rm -i --network "$NET" --volumes-from "$WP" -v "$WORK/wp.phar:/wp.phar:ro" --user 33:33 --read-only --tmpfs /tmp --cap-drop ALL \
    --security-opt no-new-privileges:true --memory 512m --oom-score-adj 600 -e HOME=/tmp -e WP_CLI_DISABLE_AUTO_CHECK_UPDATE=1 "$IMAGE" \
    php -d memory_limit=448M -d display_errors=stderr /wp.phar --path=/var/www/html --url="https://$HOST" "$@"
}
# shellcheck disable=SC2016 # expanded in the container
sql() { docker exec -i "$DB" sh -c 'MYSQL_PWD="$(cat /run/secrets/db_root_password)" exec mariadb -uroot --default-character-set=utf8mb4 --max-allowed-packet=128M "$@"' sh "$@"; }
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
    if [ "$ACTION" != --klein ] && ! grep -q "^$name,active," <<<"$PLUGINS"; then log "$name staat niet aan en wordt overgeslagen"; continue; fi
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
    | as_www sh -c 'cat >"$1/.maintenance.nieuw" && mv -f "$1/.maintenance.nieuw" "$1/.maintenance"' sh "$WHERE"
}
# Visits that were already busy (an order, a payment) get time to finish.
close_shop() { maintenance_page; sleep "$DRAIN_SECONDS"; }
# Only then nobody can have ordered since the copy of the database. One minute less than the 15, for the restore that follows.
still_closed() { [ -f "$WHERE/.maintenance" ] && [ $(($(date +%s) - $(stat -c %Y "$WHERE/.maintenance"))) -lt 840 ]; }
open_shop() { as_www rm -f "$WHERE/.maintenance"; CLOSED=0; }

# ---------- checking ----------
STAND="" VISIT=""
# Something that does not work now either may not stop a security fix, so pages count by comparing: only a new fault stops the round.
measure() { # <file> [1 = also a test order, only in the copy]: visits the shop and writes everything that has to stay the same; 1 when that is not possible or the front page is broken
  local since kind=() order=0; since="$(date +%s)"
  if [ "$WHERE" != "$SITE" ]; then kind=(beheer); order="${2:-0}"; fi
  STAND="$(wp eval-file - "${kind[@]}" <"$CHECKS/stand.php" 2>"$WORK/fouten" || true)"
  grep -q '^EINDE stand ok$' <<<"$STAND" || { log "de stand van de shop is niet te lezen:"; tail -n 5 "$WORK/fouten" | cut -c1-300; return 1; }
  VISIT="$(STAND="$STAND" WINKEL_HOST="$HOST" WINKEL_CODE="$CODE" BESTELLEN="$order" docker exec -i -e STAND -e WINKEL_HOST -e WINKEL_CODE -e BESTELLEN "$WP" php <"$CHECKS/bezoek.php" 2>&1 || true)"
  grep -q '^EINDE bezoek ok$' <<<"$VISIT" || { log "de controle is niet afgemaakt:"; tail -n 3 <<<"$VISIT" | cut -c1-300; return 1; }
  { grep '^STAND ' <<<"$STAND"; grep -E '^(ZICHT|GOED|FOUT) ' <<<"$VISIT"; } >"$1"
  grep '^TEKST ' <<<"$VISIT" >"$1.tekst" || true
  # Only errors that stop a page; the shop logs notices all day.
  docker logs --since "$since" "$WP" 2>&1 | grep -E 'PHP (Fatal|Parse) error' | cut -c1-300 | sort | uniq -c | sed 's/^/    /' || true
  grep '^FOUT ' <<<"$VISIT" | sed 's/^/    /' || true
  log "$(grep -c '^GOED ' <<<"$VISIT" || true) pagina's en stappen goed, $(grep -c '^FOUT ' <<<"$VISIT" || true) fout"
  grep -q '^GOED home$' <<<"$VISIT"
}
same() { # <before> <after>
  local page
  if cmp -s "$1" "$2"; then log "pagina's, prijzen, voorraad, btw, bestellingen, totaal en betaalmethoden zijn hetzelfde als ervoor"; return 0; fi
  log "dit is niet hetzelfde als ervoor (< ervoor, > erna):"; diff "$1" "$2" | grep '^[<>]' | cut -c1-300 | sed 's/^/    /' || true
  # Of a page with other text also the words themselves.
  while read -r page; do
    words() { sed -n "s/^TEKST $page //p" "${1%.vast}.tekst" | tr ' ' '\n'; }
    log "$page, woorden erbij (>) of weg (<): $(diff <(words "$1") <(words "$2") | sed -n 's/^\([<>]\) /\1/p' | tr '\n' ' ' | cut -c1-400)"
  done < <(diff "$1" "$2" | sed -n 's/^> ZICHT \(pagina-[0-9]*\) .*/\1/p')
  return 1
}

# A page that already changes between visits without any update (random products, a counter) says nothing, so it does not count. Only the
# text of pages: prices, stock, orders, VAT and payment methods always count.
unsteady() { # <file>...: the pages that differ between these
  local first="$1" file; shift
  for file in "$@"; do diff "$first" "$file" | sed -n 's/^[<>] \(ZICHT pagina-[0-9]*\) .*/\1/p' || true; done | sort -u
}
without() { # <file>: writes <file>.vast, without those pages
  local name; cp "$1" "$1.vast"
  while read -r name; do if [ -n "$name" ]; then awk -v n="$name " 'index($0, n) != 1' "$1.vast" >"$1.tmp"; mv "$1.tmp" "$1.vast"; fi; done <<<"$LOOSE"
}
set_loose() { LOOSE="$(unsteady "$@")"; [ -z "$LOOSE" ] || log "telt niet mee, want wisselt ook zonder update: ${LOOSE//$'\n'/, }"; }
same_steady() { without "$1"; without "$2"; same "$1.vast" "$2.vast"; }

# ---------- updating ----------
swap() { # <from folder> <to folder>: the plugins of TODO out of the shop into <to>, those of <from> into the shop; run again it goes on where it stopped
  local line name plugins="$WHERE/wp-content/plugins"
  for line in "${TODO[@]}"; do
    name="${line%%|*}"
    [ -n "$name" ] || return 1
    if [ ! -d "$1/$name" ] && [ -d "$2/$name" ] && [ -d "$plugins/$name" ]; then continue; fi
    [ -d "$1/$name" ] || return 1
    if [ -d "$plugins/$name" ] || [ ! -d "$2/$name" ]; then as_www mv -T "$plugins/$name" "$2/$name" || return 1; fi
    as_www mv -T "$1/$name" "$plugins/$name" || return 1
  done
  # PHP looks after 2 seconds whether a file changed.
  sleep 4
  main_files
}
# WordPress remembers a plugin by its main file. When a version renames that (YITH Request a Quote did), WordPress silently leaves the plugin off.
main_files() {
  # shellcheck disable=SC2016 # PHP code
  wp eval --skip-plugins --skip-themes '
    require_once ABSPATH . "wp-admin/includes/plugin.php";
    $on = (array) get_option( "active_plugins" ); $new = $on;
    foreach ( $on as $i => $file ) {
      if ( file_exists( WP_PLUGIN_DIR . "/" . $file ) || false === strpos( $file, "/" ) || ! is_dir( WP_PLUGIN_DIR . "/" . dirname( $file ) ) ) { continue; }
      $found = array_keys( get_plugins( "/" . dirname( $file ) ) );
      if ( 1 === count( $found ) ) { $new[ $i ] = dirname( $file ) . "/" . $found[0]; }
    }
    if ( $new !== $on ) { update_option( "active_plugins", $new ); }' >/dev/null 2>"$WORK/fouten" || { log "de lijst met actieve plugins is niet bijgewerkt"; return 1; }
}
form() { # maak|terug
  local answer; answer="$(wp eval-file - "$1" <"$CHECKS/formulier.php" 2>"$WORK/fouten" || true)"
  grep -q '^EINDE formulier ok$' <<<"$answer" && return 0
  log "het formulier in de footer is niet omgezet:"; { grep '^FOUT' <<<"$answer" || tail -n 5 "$WORK/fouten"; } | cut -c1-300 | sed 's/^/    /'
  return 1
}
update() { # <round folder>
  local line pending
  if grep -q '^woocommerce-gateway-stripe|' < <(printf '%s\n' "${TODO[@]}"); then
    # From 10.8 on Stripe switches on another payment form and other currencies by itself. This says that it did so already.
    wp option update wc_stripe_ocs_ap_default_on_migration_ran yes >/dev/null 2>"$WORK/fouten" || { log "de instelling van Stripe is niet opgeslagen"; return 1; }
  fi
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
  if [ "$ACTION" != --klein ] && grep -q "^$FORM_PLUGIN,active," <<<"$PLUGINS"; then
    form maak || return 1
    wp plugin deactivate "$FORM_PLUGIN" >/dev/null 2>"$WORK/fouten" || { log "$FORM_PLUGIN gaat niet uit"; return 1; }
    log "het formulier in de footer loopt via Contact Form 7; $FORM_PLUGIN staat uit"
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
form_back() { # the form of Elementor Pro again, when a round replaced it
  local open
  # shellcheck disable=SC2016 # PHP code
  open="$(wp eval 'global $wpdb; echo "\nOUD=", $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key = \"_wpshop_formulier_oud\"" ), "\n";' 2>/dev/null | sed -n 's/^OUD=//p')" || return 1
  if [ "$open" = 0 ]; then return 0; fi
  wp plugin activate "$FORM_PLUGIN" >/dev/null 2>"$WORK/fouten" && form terug
}
# Elementor remembers in the database which style files it made and never looks whether they are there. After a way back these two can
# differ, and a page then has no styling. This lets it make them again.
fresh_styles() {
  # shellcheck disable=SC2016 # PHP code
  wp eval 'if ( class_exists( "\Elementor\Plugin" ) ) { \Elementor\Plugin::$instance->files_manager->clear_cache(); }' >/dev/null 2>"$WORK/fouten" \
    || log "LET OP: de opmaak van Elementor is niet vernieuwd; doe dat in het beheer met Elementor > Hulpmiddelen"
}
undo_round() {
  WP="$LIVE_WP" DB="$LIVE_DB" WHERE="$SITE" NET=wpshop_data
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
    sleep 4
    main_files || log "LET OP: kijk in het beheer bij Plugins of alles aan staat"
    form_back || log "LET OP: het formulier in de footer staat niet goed; kijk op de homepagina"
    fresh_styles; forget_round; return 0
  fi
  maintenance_page lang; : >"$SHOP_DIR/plugin-ronde.database"
  database_back || return 1
  sleep 4
  fresh_styles
  forget_round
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
  # Twice while the shop is still open, to see which pages change by themselves.
  if ! measure "$WORK/open1" || ! measure "$WORK/open2" >/dev/null; then die "de shop werkt nu al niet goed; er is niets gewijzigd"; fi
  log "de onderhoudspagina gaat aan; bezoekers zien die 1 tot 5 minuten"
  close_shop
  if ! measure "$WORK/voor"; then open_shop; die "de shop werkt nu al niet goed (zie hierboven); er is niets gewijzigd"; fi
  set_loose "$WORK/voor" "$WORK/open1" "$WORK/open2"
  (umask 077; dump | gzip >"$SHOP_DIR/plugin-ronde.sql.gz") || { open_shop; die "de kopie van de database is mislukt; er is niets gewijzigd"; }
  # mariadb-dump writes this line last; the whole file is read, so gzip is checked too.
  [[ "$(gzip -dc "$SHOP_DIR/plugin-ronde.sql.gz" | tail -n 1)" == '-- Dump completed'* ]] || { open_shop; die "de kopie van de database is niet compleet; er is niets gewijzigd"; }
  # The name of the database: 0024 puts a backup back in a new one, and then this round is history.
  printf '%s\n' "$DB_NAME" >"$SHOP_DIR/plugin-ronde.bezig"
  if update "$ROUND_DIR" && measure "$WORK/na" && same_steady "$WORK/voor" "$WORK/na"; then
    forget_round
    printf '%s\n' "${TODO[@]}" >"$SHOP_DIR/plugin-ronde.lijst"
    open_shop; empty_page_cache
    reachable || true
    log "klaar: de plugins zijn bijgewerkt. Terug kan met: aquatech-servertaken taak 0028 --terug"
    return 0
  fi
  undo_round || die "TERUGZETTEN MISLUKT. De shop blijft dicht. Draai dit commando eerst opnieuw. Lukt dat niet: aquatech-servertaken taak 0024 --back-up-terugzetten <naam>, met de back-up die hierboven is gemaakt"
  measure "$WORK/terug" && same_steady "$WORK/voor" "$WORK/terug" || answer=" Controleer de shop: na het terugzetten was niet alles hetzelfde (zie hierboven)."
  open_shop; empty_page_cache; reachable || true
  die "de update is niet doorgegaan; de shop draait weer op de oude versies en er is geen bestelling verloren.$answer"
}

# ---------- the closed copy ----------
remove_copy() {
  docker rm -fv wpshop-kopie-wp wpshop-kopie-db >/dev/null 2>&1 || true
  docker network rm wpshop-kopie >/dev/null 2>&1 || true
  rm -rf "$COPY_DIR"
}
make_copy() {
  local mounts=() source target _
  local limits=(--cap-drop ALL --security-opt no-new-privileges:true --oom-score-adj 900 --cpu-shares 128 --log-opt max-size=5m)
  remove_copy
  install -d -m 0711 "$COPY_DIR"; install -d -m 0700 -o 33 -g 33 "$COPY_DIR/cache"
  # Old backups in the web folder are not needed for the trial. 1 = a file changed while it was read.
  { tar -cf - -C "$SHOP_DIR" --exclude='site/wp-content/duplicator-backups' --exclude='site/wp-content/upgrade-temp-backup' site || [ $? = 1 ]; } | tar -xpf - -C "$COPY_DIR"
  # Internal: no way out, and no port or tunnel leads to it.
  docker network create --internal wpshop-kopie >/dev/null
  docker run -d --name wpshop-kopie-db --network wpshop-kopie --network-alias db "${limits[@]}" --memory 384m \
    --cap-add CHOWN --cap-add DAC_OVERRIDE --cap-add FOWNER --cap-add SETGID --cap-add SETUID \
    -e MARIADB_ROOT_PASSWORD_FILE=/run/secrets/db_root_password -e "MARIADB_DATABASE=$DB_NAME" -e MARIADB_USER=wpshop -e MARIADB_PASSWORD_FILE=/run/secrets/db_password -e TZ=Europe/Amsterdam \
    -v "$SHOP_DIR/secrets/db_root_password:/run/secrets/db_root_password:ro" -v "$SHOP_DIR/secrets/db_password:/run/secrets/db_password:ro" \
    "$(docker inspect -f '{{.Config.Image}}' "$LIVE_DB")" --innodb-buffer-pool-size=64M --max-connections=20 --max-allowed-packet=128M --performance-schema=OFF >/dev/null
  # The same settings and must-use plugins as the shop, with the files and the page cache of the copy.
  while IFS='|' read -r source target; do
    case "$target" in '') continue ;; /var/www/html) source="$COPY_DIR/site" ;; /var/cache/shop) source="$COPY_DIR/cache" ;; esac
    if [ "$target" = /var/www/html ] || [ "$target" = /var/cache/shop ]; then mounts+=(-v "$source:$target"); else mounts+=(-v "$source:$target:ro"); fi
  done < <(docker inspect -f '{{range .Mounts}}{{if eq .Type "bind"}}{{.Source}}|{{.Destination}}{{println}}{{end}}{{end}}' "$LIVE_WP" | sort -t'|' -k2)
  docker run -d --name wpshop-kopie-wp --network wpshop-kopie "${limits[@]}" --memory 768m --user 33:33 --read-only --tmpfs /tmp --tmpfs /var/run/apache2:uid=33,gid=33 \
    -e TZ=Europe/Amsterdam -e WP_WORKERS=2 "${mounts[@]}" "$IMAGE" >/dev/null
  WP=wpshop-kopie-wp DB=wpshop-kopie-db WHERE="$COPY_DIR/site" NET=wpshop-kopie
  # Over the network: during its first start MariaDB also runs, without one, to make the database.
  for _ in $(seq 1 60); do if docker exec "$DB" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then break; fi; sleep 2; done
  dump | sql "$DB_NAME" || die "de database staat niet goed in de kopie; de echte shop is niet gewijzigd"
  if docker exec "$WP" curl -sS -m 5 -o /dev/null https://1.1.1.1 2>/dev/null; then die "de kopie kan bij het internet; de proef gaat niet door"; fi
  log "de kopie draait: geen internet, geen adres"
}
fingerprint() { { printf '%s\n' "${GROOT[@]}"; printf '%s\n' "$PLUGINS"; } | sha256sum | cut -d' ' -f1; }
# Milliseconds per page without the page cache: front page, shop, category and product together, each the middle one of 7 visits.
speed() {
  local name to sum=0 one
  while read -r name to; do
    # shellcheck disable=SC2016 # expanded in the container
    one="$(docker exec "$WP" sh -c 'for i in 1 2 3 4 5 6 7 8 9; do curl -s -m 60 -o /dev/null -w "%{time_total}\n" -H "Host: $1" -H "X-Forwarded-Proto: https" "http://127.0.0.1$2"; done' sh "$HOST" "$to" | tail -n 7 | sort -n | sed -n 4p)"
    sum="$(awk -v s="$sum" -v o="${one:-0}" 'BEGIN { print s + o * 1000 }')"
  done < <(echo "home /"; sed -n 's/^PAD \(winkel\|categorie\|artikel\) /\1 /p' <<<"$STAND")
  printf '%.0f\n' "$sum"
}
trial() {
  local free used mark result=0 before after
  take_lock
  mark="$(fingerprint)"; rm -f "$PASSED"
  free="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}")"
  [ "$free" -ge "$MIN_MEM_MB" ] || die "maar $free MB geheugen vrij, nodig is $MIN_MEM_MB MB. De shop en de Hub gaan voor; er is niets gewijzigd"
  used="$(du -s --block-size=1G "$SITE" | cut -f1)"
  REQUIRE_DISK_MIN_GB=$((8 + 2 * used)) require_disk "$SHOP_DIR"
  COPYING=1
  log "de shop wordt gekopieerd (${used} GB)"
  make_copy
  unpack "$COPY_DIR/ronde"
  # A payment method that needs no internet, for the test order in the copy.
  # shellcheck disable=SC2016 # PHP code
  wp eval '$o = (array) get_option("woocommerce_bacs_settings", array()); $o["enabled"] = "yes"; update_option("woocommerce_bacs_settings", $o);' >/dev/null 2>&1
  log "1. de kopie zoals de shop nu is"
  # The first visit fills caches and may look up a VAT rate, so it does not count.
  measure "$WORK/warm" >/dev/null || true
  measure "$WORK/voor1" || log "LET OP: dit gaat in de kopie nu al niet goed"
  measure "$WORK/voor" >/dev/null || true
  before="$(speed)"
  set_loose "$WORK/voor1" "$WORK/voor"
  log "2. de kopie met de nieuwe versies"
  if update "$COPY_DIR/ronde"; then
    measure "$WORK/warm" >/dev/null || true
    measure "$WORK/na" || true
    after="$(speed)"
    same_steady "$WORK/voor" "$WORK/na" || result=1
    log "snelheid zonder paginacache (home, winkel, categorie en artikel samen): $before ms werd $after ms"
    [ "${after:-0}" -le $((${before:-0} * 125 / 100)) ] || { log "de shop is meer dan een kwart trager geworden"; result=1; }
    log "3. een proefbestelling in de kopie"
    measure "$WORK/bestelling" 1 >/dev/null || true
    if grep -q '^GOED proefbestelling' <<<"$VISIT"; then log "de proefbestelling is gelukt"; else log "de proefbestelling is niet gelukt: $(grep proefbestelling <<<"$VISIT" || true)"; result=1; fi
    log "4. de oude plugins terug, met de bijgewerkte database"
    install -d -m 0700 -o 33 -g 33 "$COPY_DIR/ronde/weg"
    measure "$WORK/voor-terug" >/dev/null || true
    if swap "$COPY_DIR/ronde/oud" "$COPY_DIR/ronde/weg" && form_back; then
      fresh_styles
      measure "$WORK/warm" >/dev/null || true
      measure "$WORK/na-terug" || true
      same_steady "$WORK/voor-terug" "$WORK/na-terug" || { log "LET OP: --terug is na de update geen goede weg terug"; result=1; }
    else log "het terugzetten in de kopie is mislukt"; result=1; fi
  else result=1; fi
  remove_copy; COPYING=0
  log "de kopie is verwijderd; de echte shop is niet gewijzigd"
  [ "$result" = 0 ] || die "de proef is niet goed gegaan. Stuur de regels hierboven door; werk de shop nog niet bij"
  printf '%s %s\n' "$mark" "$(date +%s)" >"$PASSED"; chmod 0600 "$PASSED"
  log "DE PROEF IS GOED. De echte shop bijwerken kan nu met: aquatech-servertaken taak 0028 --groot"
}
require_trial() {
  local mark at
  read -r mark at <"$PASSED" 2>/dev/null || die "eerst de proef: aquatech-servertaken taak 0028 --proef"
  [ "$mark" = "$(fingerprint)" ] || die "de plugins zijn veranderd na de proef; draai de proef opnieuw: aquatech-servertaken taak 0028 --proef"
  [ $(($(date +%s) - at)) -lt 1209600 ] || die "de proef is ouder dan twee weken; draai hem opnieuw: aquatech-servertaken taak 0028 --proef"
}

# ---------- the way back ----------
plugins_back() {
  local line name to ok=1 compare=1 again=0
  take_lock
  # The mark `terug` says that an earlier way back stopped halfway: old and new plugins are mixed, so this one finishes it.
  if [ -f "$SHOP_DIR/plugin-ronde.terug" ]; then again=1; log "een vorige keer terugzetten is afgebroken en gaat nu verder"; fi
  [ -s "$SHOP_DIR/plugin-ronde.lijst" ] || die "er is geen ronde om terug te draaien"
  mapfile -t TODO <"$SHOP_DIR/plugin-ronde.lijst"
  PLUGINS="$(plugin_list)" || { PLUGINS=""; log "de lijst met plugins is niet te lezen; het terugzetten gaat door"; }
  for line in "${TODO[@]}"; do
    IFS='|' read -r name _ to _ <<<"$line"
    if [ "$again" = 1 ] && [ -n "$name" ]; then continue; fi
    [ -n "$name" ] && [ -d "$ROUND_DIR/oud/$name" ] || die "de oude versie van ${name:-de plugins} staat er niet meer; er is niets gewijzigd"
    [ -z "$PLUGINS" ] || [ "$(version_of "$name")" = "$to" ] || die "$name is na deze ronde nog gewijzigd; er is niets teruggezet"
  done
  if [ "$again" = 0 ]; then as_www rm -rf "$ROUND_DIR/weg"; install -d -m 0700 -o 33 -g 33 "$ROUND_DIR/weg"; fi
  # A shop that is broken now has nothing to compare with.
  if [ "$again" = 1 ]; then compare=0; elif ! measure "$WORK/open1" >/dev/null || ! measure "$WORK/open2" >/dev/null; then compare=0; fi
  # Half a way back keeps the page that never ends, also while visits finish.
  if [ "$again" = 1 ]; then maintenance_page lang; sleep "$DRAIN_SECONDS"; else close_shop; fi
  [ "$again" = 1 ] || measure "$WORK/voor" || compare=0
  if [ "$compare" = 1 ]; then set_loose "$WORK/voor" "$WORK/open1" "$WORK/open2"; fi
  printf '%s\n' "$DB_NAME" >"$SHOP_DIR/plugin-ronde.terug"; maintenance_page lang
  swap "$ROUND_DIR/oud" "$ROUND_DIR/weg" || die "het terugzetten is niet afgemaakt"
  form_back || { log "het formulier in de footer is niet teruggezet"; ok=0; }
  fresh_styles
  # In this order: a cut in between never leaves the shop closed for good without a mark, or a mark without its list.
  maintenance_page; rm -f "$SHOP_DIR/plugin-ronde.terug" "$SHOP_DIR/plugin-ronde.lijst"
  measure "$WORK/na" || ok=0
  [ "$compare" = 0 ] || same_steady "$WORK/voor" "$WORK/na" || ok=0
  open_shop; empty_page_cache; reachable || ok=0
  [ "$ok" = 1 ] || die "de oude plugins staan terug, maar niet alles is goed (zie hierboven)"
  log "klaar: de oude plugins staan terug; bestellingen en database zijn gebleven. WP Bestandsbeheer blijft uit"
}

# ---------- run ----------
WORK="$(mktemp -d)" COPYING=0 LOOSE=""
finish() {
  if [ "$COPYING" = 1 ]; then remove_copy; fi
  # Ctrl-C or a lost connection in the middle of a round.
  if [ -f "$SHOP_DIR/plugin-ronde.bezig" ] && [ "$CLOSED" = 1 ]; then undo_round || log "TERUGZETTEN MISLUKT; draai dit commando opnieuw"; fi
  if [ "$CLOSED" = 1 ] && [ -f "$SHOP_DIR/plugin-ronde.terug" ]; then log "LET OP: de shop blijft dicht, want oude en nieuwe plugins staan door elkaar. Draai --terug nog een keer; dat maakt het af"
  elif [ "$CLOSED" = 1 ] && [ ! -f "$SHOP_DIR/plugin-ronde.bezig" ]; then open_shop; empty_page_cache; fi
  rm -rf "$WORK"
}
trap finish EXIT
trap 'exit 130' INT TERM HUP
take_lock() { exec 9>"$SHOP_DIR/.lock"; flock -n 9 || die "er loopt al een taak voor de shop; probeer het zo opnieuw"; }
get_file "$CLI_URL" "$WORK/wp.phar" "$CLI_SHA"; chmod 0755 "$WORK"; chmod 0644 "$WORK/wp.phar"

if [ "$ACTION" = --status ]; then
  # First, because a shop with half a round in it may not be able to give the list.
  if [ -f "$SHOP_DIR/plugin-ronde.bezig" ]; then log "een ronde is afgebroken; draai --klein om dat te herstellen"; fi
  if [ -f "$SHOP_DIR/plugin-ronde.terug" ]; then log "het terugzetten is afgebroken; draai --terug om het af te maken"; fi
  PLUGINS="$(plugin_list)" || die "de lijst met plugins is niet te lezen; kijk met: aquatech-servertaken taak 0024 --diagnose"
  printf '%s\n' "$PLUGINS" | grep -E "^($(printf '%s\n' "${GROOT[@]%%|*}" | paste -sd'|')|$SWITCH_OFF|$FORM_PLUGIN)," | sed 's/^/    /'
  if [ -f "$PASSED" ] && [ "$(cut -d' ' -f1 "$PASSED")" = "$(fingerprint)" ]; then log "de proef is goed; --groot kan"; fi
  if [ -s "$SHOP_DIR/plugin-ronde.lijst" ]; then log "terug met --terug kan"; fi
  exit 0
fi
if [ -f "$SHOP_DIR/plugin-ronde.bezig" ] && [ "$(cat "$SHOP_DIR/plugin-ronde.bezig")" != "$DB_NAME" ]; then forget_round; fi
if [ -f "$SHOP_DIR/plugin-ronde.terug" ] && [ "$(cat "$SHOP_DIR/plugin-ronde.terug")" != "$DB_NAME" ]; then rm -f "$SHOP_DIR/plugin-ronde.terug" "$SHOP_DIR/plugin-ronde.lijst"; fi
if [ -f "$SHOP_DIR/plugin-ronde.bezig" ]; then
  log "een vorige ronde is afgebroken"
  take_lock; undo_round || die "TERUGZETTEN MISLUKT; de shop blijft dicht. Zet de laatste back-up terug met 0024 --back-up-terugzetten"
  open_shop; empty_page_cache; exec 9>&-
fi
if [ -f "$SHOP_DIR/plugin-ronde.terug" ] && [ "$ACTION" != --terug ]; then die "het terugzetten is afgebroken; maak dat eerst af met --terug. Er is niets gewijzigd"; fi
case "$ACTION" in
  --klein)
    choose "${KLEIN[@]}"
    if (( ${#TODO[@]} > 0 )); then update_live; exit 0; fi
    grep -q "^$SWITCH_OFF,active," <<<"$PLUGINS" || { log "niets te doen"; exit 0; }
    # No round for one switch, so the way back of the last round stays.
    take_lock
    wp plugin deactivate "$SWITCH_OFF" >/dev/null 2>"$WORK/fouten" || die "$SWITCH_OFF gaat niet uit"
    log "$SWITCH_OFF staat uit" ;;
  --proef) choose "${GROOT[@]}"; (( ${#TODO[@]} > 0 )) || { log "niets te doen"; exit 0; }; trial ;;
  --groot) choose "${GROOT[@]}"; (( ${#TODO[@]} > 0 )) || { log "niets te doen"; exit 0; }; require_trial; update_live ;;
  --terug) plugins_back ;;
esac
