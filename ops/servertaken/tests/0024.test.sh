#!/usr/bin/env bash
# Tests servertaak 0024 (WordPress shop) with a fake docker: the refusals and the preparation. The restore itself was tested
# with a real Duplicator backup in real containers (docs/vps-wordpress-shop.md). Run: bash ops/servertaken/tests/0024.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0024-wordpress-shop.sh"; SHOP="$HERE/../../wpshop"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export SHOP_DIR="$WORK/shop" SYSTEMD_DIR="$WORK/systemd" HOME_DIRS="$WORK/home/*/wpshop" HUB_ROOT="$WORK/hub" DOCKER_DATA_ROOT=/ MIN_MEM_MB=1 FAKE_CALLS="$WORK/calls" FAKE_LOG="$WORK/tunnel.log"
mkdir -p "$WORK/bin" "$SYSTEMD_DIR" "$WORK/home/x/wpshop" "$HUB_ROOT/hub-test/secrets"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$FAKE_CALLS"\n' >"$WORK/bin/systemctl"
printf '#!/usr/bin/env bash\necho "docker $*" >>"$FAKE_CALLS"\ncase "$*" in *Health.Status*) printf healthy ;; *" logs "*tunnel) cat "$FAKE_LOG" ;; *" ready") [ ! -s "$FAKE_LOG" ] ;; *WPMailSMTP*) printf "%%b" "${FAKE_MAILER:-}" >&2 ;; *fsockopen*) exit "${FAKE_PORT:-0}" ;; *wp-login.php) printf "${FAKE_LOGIN:-200}" ;; *" up "*) echo "size $WP_MEM_MB/$WP_MEMSWAP_MB/$WP_WORKERS database $DB_POOL_MB/$DB_MEM_MB/$DB_MEMSWAP_MB" >>"$FAKE_CALLS" ;; *"curl -sS -m 60"*) printf "${FAKE_HTTP:-200}" ;; esac\n' >"$WORK/bin/docker"
printf '#!/usr/bin/env bash\n' >"$WORK/bin/sleep"
printf '#!/usr/bin/env bash\necho "setpriv $* in $PWD" >>"$FAKE_CALLS"\nwhile [[ "$1" == --* ]]; do shift; done\nexec "$@"\n' >"$WORK/bin/setpriv"
# CI is not root, so without the owner.
printf '#!/usr/bin/env bash\nargs=()\nwhile [ $# -gt 0 ]; do case "$1" in -o | -g) shift 2 ;; *) args+=("$1"); shift ;; esac; done\nexec /usr/bin/install "${args[@]}"\n' >"$WORK/bin/install"
chmod +x "$WORK"/bin/*
export PATH="$WORK/bin:$PATH"
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2 2>/dev/null || true; exit 1; }
run() { : >"$FAKE_CALLS"; bash "$TASK" "$@" >"$WORK/out" 2>&1 </dev/null; }
refused() { grep -q "$1" "$WORK/out" || fail "expected: $1"; }

for options in '' '--weg' '--terugzetten --echt' '--installeren --live' '--back-up-terugzetten 1/../../etc'; do
  # shellcheck disable=SC2086 # split on purpose
  if run $options; then fail "accepted: $options"; fi
done
if run --terugzetten; then fail "restore before the preparation"; fi
refused 'draai eerst --installeren'
[ ! -e "$SHOP_DIR" ] && [ ! -s "$FAKE_CALLS" ] || fail "a refusal changes nothing"
echo "ok - unknown options and a restore without preparation are refused"

token() { printf '{"a":"%s","t":"tunnel-%s","s":"%s"}' "$1$1$1$1$1$1$1$1" "$1" "$1$1$1$1$1$1$1$1$1$1$1$1" | base64 -w0; }
token hub >"$HUB_ROOT/hub-test/secrets/tunnel_token"
if TUNNEL_TOKEN_FILE="$HUB_ROOT/hub-test/secrets/tunnel_token" run --installeren; then fail "token of the Hub"; fi
refused 'token van de Hub-tunnel'
head -c 60 /dev/zero | tr '\0' b >"$WORK/token"
if TUNNEL_TOKEN_FILE="$WORK/token" run --installeren; then fail "text that is no token"; fi
refused 'geen geldig tunnel-token'
echo "ok - refuses the tunnel of the Hub and text that is no token"

# The whole install command of Cloudflare, as people paste it.
token shop >"$WORK/token"; { printf 'sudo cloudflared service install '; cat "$WORK/token"; echo; } >"$WORK/pasted"
# The fixed command runs this: too little memory or a half upload must not hold up the later tasks.
: >"$WORK/home/x/wpshop/2026_y_archive.zip"
MIN_MEM_MB=99999999 TUNNEL_TOKEN_FILE="$WORK/pasted" run --installeren || fail "prepare"
if grep -qE 'compose|docker run' "$FAKE_CALLS"; then fail "the preparation starts nothing"; fi
rm "$WORK/home/x/wpshop/2026_y_archive.zip"
refused 'taak 0024 --terugzetten'
[ "$(cat "$SHOP_DIR/secrets/tunnel_token")" = "$(cat "$WORK/token")" ] || fail "token stored"
[ "$(stat -c %a "$SHOP_DIR/secrets")" = 700 ] && [ "$(stat -c %a "$SHOP_DIR/back-ups")" = 700 ] || fail "folders are closed"
grep -qx 'MODE=test' "$SHOP_DIR/.env" || fail "starts as a test copy"
grep -q '^test:\$6\$' "$SHOP_DIR/secrets/htpasswd" || fail "password file"
grep -qF -e "$(cat "$SHOP_DIR/secrets/db_password")" -e "$(cat "$WORK/token")" "$WORK/out" "$FAKE_CALLS" && fail "a secret was shown"
grep -q "$SHOP_DIR/bin/0024-wordpress-shop.sh --back-up" "$SYSTEMD_DIR/wpshop-back-up.service" && [ -x "$SHOP_DIR/bin/0024-wordpress-shop.sh" ] && [ -f "$SHOP_DIR/bin/lib.sh" ] || fail "backup unit runs its own copy"
grep -A1 -- ' --back-up$' "$SYSTEMD_DIR/wpshop-back-up.service" | grep -q -- ' --kopie$' && [ -f "$SHOP_DIR/bin/wpshop-kopie-lib.sh" ] || fail "the copy for home follows the backup"
[ -d "$SHOP_DIR/uitgifte" ] && [ ! -e "$SHOP_DIR/secrets/kopie_sleutel" ] || fail "only a live shop makes a copy for home"
grep -q 'enable --now wpshop-back-up.timer' "$FAKE_CALLS" || fail "timer"
[ ! -e "$SHOP_DIR/stand/token.sha256" ] || fail "only a live shop has a status monitor"
kept() { cat "$SHOP_DIR"/secrets/{db_root_password,db_password,toegang,tunnel_token} "$SHOP_DIR/.env" | sha256sum; }
before="$(kept)"
run --installeren || fail "second run"
[ "$(kept)" = "$before" ] || fail "the second run keeps passwords, token and settings"
run --back-up || fail "backup without a shop"
refused 'nog geen shop'
if run --terugzetten; then fail "restore without a backup"; fi
refused 'geen Duplicator-back-up gevonden'
: >"$WORK/home/x/wpshop/2026_x_archive.zip"
if run --terugzetten; then fail "archive without installer"; fi
refused 'installer.php ontbreekt'
: >"$WORK/home/x/wpshop/installer.php"
if MIN_MEM_MB=99999999 run --terugzetten; then fail "too little memory"; fi
refused 'zou de Hub in de weg zitten'
# A download with a BOM in front and as many characters missing at the end is repaired; a whole file stays the same.
# shellcheck disable=SC1090 # the function alone, from the task itself
source <(echo 'log() { :; }'; sed -n '/^repair_installer() {/,/^}/p' "$TASK")
printf '<?php\n/* x */\necho 1;\n/* DUPLICATOR_INSTALLER_EOF */' >"$WORK/whole.php"
for front in '' '\xEF\xBB\xBF' '\n\n'; do
  # shellcheck disable=SC2059 # escapes on purpose
  { printf "$front"; cat "$WORK/whole.php"; } | head -c "$(stat -c %s "$WORK/whole.php")" >"$WORK/half.php"
  repair_installer "$WORK/half.php"
  cmp -s "$WORK/half.php" "$WORK/whole.php" || fail "installer repaired ($front)"
done
for end in 'if (' '/*' '/**' '/* note'; do
  printf '<?php\necho 1;\n%s' "$end" >"$WORK/half.php"; cp "$WORK/half.php" "$WORK/same.php"; repair_installer "$WORK/half.php"
  cmp -s "$WORK/half.php" "$WORK/same.php" || fail "a file cut off in the code is not touched ($end)"
done
echo "ok - repairs an installer with characters in front and a cut off end"
mkdir "$SHOP_DIR/back-ups/20260101T000000Z"
printf 'MODE=live\nSITE_URL=https://shop.example\n' >"$SHOP_DIR/back-ups/20260101T000000Z/instellingen"
if run --back-up-terugzetten 20260101T000000Z; then fail "live backup without confirmation"; fi
refused 'ECHTE shop.*Typ live'
# The other way round: a test copy over the live shop.
sed -i 's/^MODE=.*/MODE=test/' "$SHOP_DIR/back-ups/20260101T000000Z/instellingen"; sed -i 's/^MODE=.*/MODE=live/' "$SHOP_DIR/.env"; mkdir "$SHOP_DIR/site"
if run --back-up-terugzetten 20260101T000000Z; then fail "test copy over the live shop without confirmation"; fi
refused 'neemt hem offline.*Typ vervangen'
: >"$FAKE_LOG"
TUNNEL_TOKEN_FILE="$WORK/token" run --tunnel-token || fail "new token"
refused 'de tunnel is verbonden'
grep -q 'force-recreate tunnel' "$FAKE_CALLS" || fail "a new token restarts the tunnel"
echo 'Provided Tunnel token is not valid.' >"$FAKE_LOG"
TUNNEL_TRIES=1 TUNNEL_TOKEN_FILE="$WORK/token" run --tunnel-token || fail "a tunnel without connection is a warning"
refused 'Provided Tunnel token is not valid'
refused 'de tunnel krijgt geen verbinding'
mkdir -p "$SHOP_DIR/site/wp-content/plugins/wp-mail-smtp"
mailer() { # <what WP Mail SMTP answers> <exit code of the connection> <expected message>
  FAKE_MAILER="$1" FAKE_PORT="$2" run --diagnose || fail "diagnose ($1)"
  refused "$3"
}
mailer '' 0 'niet te lezen'
mailer 'PHP Warning: x\nMAILER uit\n' 0 'staat uit'
mailer 'MAILER mail  \n' 0 'standaardmailer'
mailer 'MAILER smtp mail.example 587\n' 0 'mail.example:587 is bereikbaar'
mailer 'MAILER smtp mail.example 587\n' 1 'mail.example:587 is vanaf deze server niet bereikbaar'
mailer 'MAILER smtp  587\n' 0 'ontbreekt de mailserver'
mailer 'MAILER smtp2go  \n' 0 'via smtp2go'
rm -r "$SHOP_DIR/site/wp-content"
sed -i 's/^MODE=.*/MODE=live/' "$SHOP_DIR/.env"
FAKE_HTTP=503 run --installeren || fail "a shop in maintenance mode"
refused 'onderhoudsmodus'
if FAKE_HTTP=503 FAKE_LOGIN=503 run --installeren; then fail "503 on every page is no maintenance mode"; fi
refused 'antwoordt niet goed'
echo "ok - tells how the shop sends mail and accepts a shop in maintenance mode"
ini() { sed -n "s/^$1 *= *\([0-9]*\)M\{0,1\}$/\1/p" "$SHOP/wordpress/php.ini"; }
size() { # <MB in the server> <memory/with swap/workers> <database: tables in memory/memory/with swap>
  printf 'MemTotal: %s kB\nMemAvailable: 99999999 kB\n' "$(($1 * 1024))" >"$WORK/meminfo"
  MEMINFO="$WORK/meminfo" run --installeren || fail "installeren with $1 MB"
  grep -qx "size $2 database $3" "$FAKE_CALLS" || fail "size for $1 MB: $(grep size "$FAKE_CALLS")"
  # Every worker at the memory_limit of PHP plus a full OPcache has to fit, otherwise the kernel stops workers: error 502 for a visitor.
  [[ $(ini memory_limit) && $(ini opcache.memory_consumption) ]] || fail "memory_limit or the OPcache size in php.ini is no number of MB"
  [ $((${2##*/} * $(ini memory_limit) + $(ini opcache.memory_consumption))) -le "${2%%/*}" ] || fail "the workers of $2 do not fit in the memory"
  # MariaDB itself, 30 connections and their temporary tables took about 155 MB next to the tables (measured, docs/vps-wordpress-shop.md).
  local pool limit; IFS=/ read -r pool limit _ <<<"$3"
  [ $((pool + 300)) -le "$limit" ] || fail "the database of $3 does not fit in its memory"
}
size 3862 1400/1656/4 128/448/576
grep -q 'curl .*-b controle=1' "$FAKE_CALLS" || fail "the check of a new shop must not be answered by the page cache"
[ "$(stat -c %a "$SHOP_DIR/cache")" = 700 ] || fail "folder of the page cache"
size 7900 2600/2856/8 512/1024/1152
printf 'MemTotal: 8089600 kB\nMemAvailable: 2560000 kB\n' >"$WORK/meminfo"
if MIN_MEM_MB='' MEMINFO="$WORK/meminfo" run --installeren; then fail "2.5 GB free is too little for the larger size"; fi
refused 'nodig is 3384 MB'
grep -qx 'MaxRequestWorkers  *${WP_WORKERS}' "$SHOP/wordpress/mpm.conf" || fail "Apache takes the number of workers from 0024"
echo "ok - memory and workers follow the size of the server, and the worst case fits"
# New settings on a shop with visitors: the old container goes only after the new one answers, and stays when it does not.
# shellcheck disable=SC1090 # the functions alone, from the task itself
(
  source <(echo 'log() { :; }'; sed -n '/^replace() {/,/^}/p' "$TASK")
  dc() { case "$*" in 'ps -q wordpress' | 'ps -aq wordpress') cat "$WORK/running" ;; *scale*) grep -q '^other rm -f wordpress' "$FAKE_CALLS" || fail "stopped containers go first"; echo "start $*" >>"$FAKE_CALLS"; echo new >>"$WORK/running" ;; *) echo "other $*" >>"$FAKE_CALLS" ;; esac; }
  docker() { echo "$*" >>"$FAKE_CALLS"; [ "$1" != exec ] || [ "$ANSWERS" = 1 ]; }
  for ANSWERS in 1 0; do
    echo old >"$WORK/running"; : >"$FAKE_CALLS"
    REPLACE_TRIES=2 replace wordpress check >/dev/null && ok=1 || ok=0
    [ "$ok" = "$ANSWERS" ] || fail "result of the replacement ($ANSWERS)"
    grep -q 'start .*--no-recreate --scale wordpress=2 wordpress' "$FAKE_CALLS" || fail "starts next to the old one"
    if [ "$ANSWERS" = 1 ]; then expected='exec new check|stop -t 60 old|rm old'; else expected='exec new check|exec new check|logs --tail 20 new|stop -t 60 new|rm -f new'; fi
    [ "$(tail -n +3 "$FAKE_CALLS" | paste -sd'|')" = "$expected" ] || fail "order of the replacement: $(cat "$FAKE_CALLS")"
  done
  : >"$WORK/running"; : >"$FAKE_CALLS"; replace wordpress check
  grep -q 'other up .*--force-recreate wordpress' "$FAKE_CALLS" || fail "a stopped shop starts with the new settings"
) || exit 1
# Every visit goes through the tunnel: a container that works and has the right settings stays.
# shellcheck disable=SC1090
(
  source <(echo 'log() { :; }'; sed -n -e '/^same_settings() {/,/^}/p' -e '/^tunnel_unchanged() {/,/^}/p' "$TASK")
  dc() { case "$*" in 'ps -q tunnel') printf '%s\n' "$IDS" ;; 'config --hash tunnel') echo "$WANTED" ;; esac; }
  docker() { case "$1" in inspect) echo abc ;; exec) [ "$READY" = 1 ] ;; esac; }
  IDS=t1 WANTED='tunnel abc' READY=1; tunnel_unchanged || fail "a tunnel with the right settings stays"
  for case in 'WANTED="tunnel other"' 'WANTED=' 'READY=0' 'IDS=' 'IDS=$(printf "t1\nt2")'; do
    IDS=t1 WANTED='tunnel abc' READY=1; eval "$case"
    if tunnel_unchanged; then fail "the tunnel has to be replaced: $case"; fi
  done
) || exit 1
echo "ok - the tunnel is only replaced when its settings changed or it does not work"
# The database has to stop before the new one starts: only for other settings, and WordPress shows its maintenance page meanwhile.
# shellcheck disable=SC1090
(
  source <(sed -n -e '/^same_settings() {/,/^}/p' -e '/^DB_BUSY=0$/,/^# Tables that/p' "$TASK")
  page="$SHOP_DIR/site/.maintenance"; mkdir -p "$SHOP_DIR/site"
  log() { echo "$*" >>"$WORK/said"; }; die() { log "$*"; exit 1; }; sleep() { :; }; database_use() { :; }
  free_memory() { echo "$FREE"; }; starts() { [ "$STARTS" = 1 ] || [ "$(tail -n 1 "$FAKE_CALLS")" = "up 128/448/576 closed" ]; }
  shop_answers() { [ ! -e "$page" ] || fail "the shop is still closed"; }
  docker() { echo "$HASH"; }
  dc() {
    case "$*" in 'ps -q db') echo "$ID" ;; 'config --hash db') echo 'db new' ;;
      *--no-recreate*) ;; 'exec -T db healthcheck.sh '*) starts ;; 'up -d --no-deps -t 60 db') echo "up $DB_POOL_MB/$DB_MEM_MB/$DB_MEMSWAP_MB $([ -e "$page" ] && echo closed)" >>"$FAKE_CALLS" ;; *) fail "dc $*" ;; esac
  }
  try() { : >"$FAKE_CALLS"; : >"$WORK/said"; ID=d1 HASH=old FREE=5000 STARTS=1 DB_POOL_MB=512 DB_MEM_MB=1024 DB_MEMSWAP_MB=1152; eval "$1"; replace_db; { grep '^up' "$FAKE_CALLS" || true; } | paste -sd'|'; }
  [ "$(try :)" = 'up 512/1024/1152 closed' ] || fail "other settings: closed, replaced, open: $(cat "$FAKE_CALLS")"
  [ ! -e "$page" ] || fail "the maintenance page stays behind"
  for case in 'HASH=new' 'ID=' 'FREE=900'; do [ -z "$(try "$case")" ] || fail "the database has to stay: $case"; done
  [ "$(try 'STARTS=0')" = 'up 512/1024/1152 closed|up 128/448/576 closed' ] || fail "a database that does not start goes back: $(cat "$FAKE_CALLS")"
  echo other >"$page"
  [ -z "$(try :)" ] && [ "$(cat "$page")" = other ] || fail "the maintenance of somebody else stays"
  rm "$page"
) || exit 1
grep -q "^trap '.*; open_after_db; .*' EXIT$" "$TASK" || fail "a run that was cut off opens the shop again"
# A restore meets a shop with visitors: it may not replace the database on the way.
for part in activate undo_restore restore_backup restore_archive; do
  compose_up="$(sed -n "/^$part() {/,/^}/p" "$TASK" | grep 'dc up ')" || fail "$part starts the shop"
  if grep -vE -- '--no-deps|--no-recreate' <<<"$compose_up"; then fail "$part can replace the running database"; fi
done
echo "ok - the database gets new settings behind the maintenance page, and goes back when it does not start"
# WordPress that does not work with the new settings never gets a visitor.
mkdir -p "$SHOP_DIR/site"
sed -i 's/^case "\$\*" in/case "$*" in "exec wpshop-proef "*) exit "${FAKE_TRIAL:-0}" ;;/' "$WORK/bin/docker"
sed -i 's/^case "\$\*" in/case "$*" in *" run --rm --no-deps wpshop-edge -t") exit "${FAKE_NGINX:-0}" ;; *" ps -q wordpress") echo "${FAKE_RUNNING:-}" ;;/' "$WORK/bin/docker"
echo '# works' >>"$SHOP_DIR/stack/compose.yaml"; before="$(stat -c %i "$SHOP_DIR/stack/wordpress/php.ini")"
if FAKE_RUNNING=old FAKE_TRIAL=1 REPLACE_TRIES=1 run --installeren; then fail "settings that do not work"; fi
refused 'draait door op de oude'
if grep -qE 'up .* wordpress$' "$FAKE_CALLS"; then fail "a broken WordPress was started for visitors"; fi
grep -qx '# works' "$SHOP_DIR/stack/compose.yaml" && [ "$(stat -c %i "$SHOP_DIR/stack/wordpress/php.ini")" = "$before" ] || fail "the files that work come back, and a running container never sees other ones"
[ ! -e "$SHOP_DIR/stack.werkend" ] || fail "nothing is left behind after a failure"
# A mistake in the configuration of nginx shows before anything is replaced.
if FAKE_RUNNING=old FAKE_NGINX=1 run --installeren; then fail "a mistake in the configuration of nginx"; fi
refused 'nginx start niet.*draait door op de oude'
if grep -qE 'wpshop-proef| up ' "$FAKE_CALLS"; then fail "something was started before the configuration of nginx was checked"; fi
grep -qx '# works' "$SHOP_DIR/stack/compose.yaml" || fail "the files that work come back after a mistake in nginx"
# After --stoppen there is no old shop that keeps running: it is started on the old files.
if FAKE_TRIAL=1 REPLACE_TRIES=1 run --installeren; then fail "settings that do not work on a stopped shop"; fi
refused 'de shop is gestart op de oude'
grep -qE ' up -d$' "$FAKE_CALLS" || fail "the stopped shop starts again"
if FAKE_TRIAL=1 FAKE_HTTP=500 REPLACE_TRIES=1 run --installeren; then fail "a stopped shop that does not start"; fi
refused 'de shop antwoordt niet; kijk'
# WordPress and nginx each start, but a visit through both fails: the files are not accepted yet.
if FAKE_HTTP=502 run --installeren; then fail "a shop that does not answer with the new settings"; fi
grep -qx '# works' "$SHOP_DIR/stack/compose.yaml" || fail "files are only accepted after a visit through the whole shop"
# With a running shop the new nginx has to show a page of WordPress before it gets visitors.
if FAKE_RUNNING=old FAKE_TRIAL=1 REPLACE_TRIES=1 run --installeren; then fail "nginx that does not find WordPress"; fi
refused 'nginx start niet.*draait door op de oude'
# A run that was killed halfway: its files were never accepted, so the ones before them stay the files that work.
mv "$SHOP_DIR/stack" "$SHOP_DIR/stack.werkend"; mkdir "$SHOP_DIR/stack"; echo '# half' >"$SHOP_DIR/stack/compose.yaml"
if FAKE_TRIAL=1 REPLACE_TRIES=1 run --installeren; then fail "settings that do not work after a killed run"; fi
grep -qx '# works' "$SHOP_DIR/stack/compose.yaml" || fail "a killed run threw away the files that work"
# Ctrl-C or a lost connection during the trial.
sed -i 's/"exec wpshop-proef "\*) /&[ -z "${FAKE_KILL:-}" ] || kill -"$FAKE_KILL" "$PPID"; /' "$WORK/bin/docker"
for signal in HUP TERM; do
  if FAKE_KILL="$signal" FAKE_TRIAL=1 REPLACE_TRIES=1 run --installeren; then fail "a run that was cut off ($signal)"; fi
  grep -qx '# works' "$SHOP_DIR/stack/compose.yaml" && [ ! -e "$SHOP_DIR/stack.werkend" ] || fail "a run that was cut off puts the files back ($signal)"
  [ "$(tail -n 1 "$FAKE_CALLS")" = 'docker rm -f wpshop-proef' ] || fail "the trial container stays behind ($signal)"
done
mkdir "$SHOP_DIR/stack.vorig"; mkdir -p "$SHOP_DIR/cache/paginas/1/ab"; : >"$SHOP_DIR/cache/paginas/1/ab/oud"
if FAKE_HTTP=500 run --installeren; then fail "a shop that does not answer"; fi
[ -f "$SHOP_DIR/cache/paginas/1/ab/oud" ] || fail "known pages stay while the new settings are not accepted"
run --installeren || fail "a good run afterwards"
grep -q 'compose.live.yaml .*--force-recreate voorverwarmen$' "$FAKE_CALLS" || fail "the live shop fills its page cache"
sed -n '/^activate() {/,/^}/p' "$TASK" | grep -qx '  fill_page_cache' || fail "a restored shop gets a new cache folder, so the service that fills it starts again"
sed -n '/^activate() {/,/set_env MODE/p' "$TASK" | grep -q '^  dc rm -sf voorverwarmen' || fail "a test copy leaves the service of the live shop running"
[ ! -e "$SHOP_DIR/cache/paginas/1/ab/oud" ] && [ -d "$SHOP_DIR/cache/paginas" ] && grep -q 'setpriv --reuid=33 .*find .* in /$' "$FAKE_CALLS" || fail "pages of the old settings go, as the user of the folder"
if grep -qx '# works' "$SHOP_DIR/stack/compose.yaml" || [ -e "$SHOP_DIR/stack.werkend" ] || [ -e "$SHOP_DIR/stack.vorig" ]; then fail "accepted files replace the old ones"; fi
run --stoppen || fail "stoppen"
grep -q ' down --remove-orphans$' "$FAKE_CALLS" || fail "--stoppen also stops what another version of the shop started"
echo "ok - replaces a container only after the new one answers, and the files that work survive every failure"
# WordPress can write in its own folder, so nothing there is made or changed as root.
mkdir -p "$SHOP_DIR/site/wp-content" "$WORK/geheim"; chmod 700 "$WORK/geheim"
run --installeren || fail "folder for the plugin"
grep -q 'setpriv --reuid=33 .*mkdir' "$FAKE_CALLS" && [ -d "$SHOP_DIR/site/wp-content/mu-plugins" ] || fail "the folder for the plugin is made as the user of WordPress"
# What Docker leaves behind of a plugin that is no longer mounted.
: >"$SHOP_DIR/site/wp-content/mu-plugins/wpshop-meting.php"; : >"$SHOP_DIR/site/wp-content/mu-plugins/wpshop-beheer.php"
run --installeren || fail "an empty file of a removed plugin"
[ "$(ls "$SHOP_DIR/site/wp-content/mu-plugins")" = wpshop-beheer.php ] || fail "only the empty file of the removed plugin goes"
echo '<?php' >"$SHOP_DIR/site/wp-content/mu-plugins/wpshop-meting.php"
run --installeren || fail "a file with something in it"
[ -s "$SHOP_DIR/site/wp-content/mu-plugins/wpshop-meting.php" ] || fail "a file with something in it stays"
rm "$SHOP_DIR/site/wp-content/mu-plugins/"*
rmdir "$SHOP_DIR/site/wp-content/mu-plugins"; ln -s "$WORK/geheim" "$SHOP_DIR/site/wp-content/mu-plugins"
run --installeren || fail "a symlink in place of the folder"
[ "$(stat -c %a "$WORK/geheim")" = 700 ] || fail "a symlink of WordPress changed a folder outside the shop"
rm -r "$SHOP_DIR/site/wp-content"
echo "ok - does nothing as root in the folder of WordPress"
# The status monitor: only the hash of the token is kept, and it is shown once.
rm -rf "$SHOP_DIR/stand"; mkdir -p "$SHOP_DIR/back-ups/20260102T000000Z"
shown() { sed -n 's/.*getoond: \([0-9a-f]\{64\}\)$/\1/p' "$WORK/out"; }
hash_of() { printf '%s' "$1" | sha256sum | cut -d' ' -f1; }
run --installeren || fail "the live shop"
first="$(shown)"
[ "$(cat "$SHOP_DIR/stand/back-up")" = 20260102T000000Z ] || fail "the newest backup is known"
[ -n "$first" ] && [ "$(cat "$SHOP_DIR/stand/token.sha256")" = "$(hash_of "$first")" ] || fail "the token is shown and its hash kept"
grep -rqF -e "$first" "$SHOP_DIR" "$FAKE_CALLS" && fail "the token itself is kept somewhere"
run --installeren || fail "the live shop again"
[ -z "$(shown)" ] && [ "$(cat "$SHOP_DIR/stand/token.sha256")" = "$(hash_of "$first")" ] || fail "a second run keeps the token"
run --status-token || fail "another token"
[ -n "$(shown)" ] && [ "$(shown)" != "$first" ] && [ "$(cat "$SHOP_DIR/stand/token.sha256")" = "$(hash_of "$(shown)")" ] || fail "a new token takes the place of the old one"
[ "$(stat -c %a "$SHOP_DIR/stand" "$SHOP_DIR/stand/token.sha256" | paste -sd' ')" = '755 444' ] || fail "WordPress can read what is in the folder of the monitor"
# A backup from another server brings the password of the database there; the real line of the task repairs it.
line="$(grep 'sed -i .*DB_PASSWORD' "$HERE/../0024-wordpress-shop.sh")" || fail "the password of the database after a restore"
printf "%s\n" "define('DB_NAME', 'x');" "define( 'DB_PASSWORD', 'o\\'ud)&;' ); // oud" 'define("DB_PASSWORD","a");' >"$WORK/wp-config.php"
(config="$WORK/wp-config.php"; eval "$line")
[ "$(grep -c "'$(cat "$SHOP_DIR/secrets/db_password")' )" "$WORK/wp-config.php")" = 2 ] || fail "the password of the database after a restore"
echo "ok - one token for the status monitor, of which only the hash stays, and the moment of the last backup"
echo "ok - prepares folders, passwords and the nightly backup; twice does no harm; explains what is missing; a live backup asks for live"

grep -qx 'output_buffering = 4096' "$SHOP/wordpress/php.ini" || fail "without a buffer a stray blank line gives a white page at /wp-admin/"

python3 - "$SHOP" <<'PY' || fail "compose rules"
import re, sys
text = open(f"{sys.argv[1]}/compose.yaml").read()
services = text.split("\nservices:\n")[1].split("\nnetworks:\n")[0]
blocks = dict(re.findall(r"^  ([a-z-]+):\n(.*?)(?=^  [a-z-]+:\n|\Z)", services, re.M | re.S))
networks = text.split("\nnetworks:\n")[1].split("\nvolumes:\n")[0]
if set(blocks) != {"db", "wordpress", "wpshop-edge", "tunnel"}: sys.exit(f"services: {list(blocks)}")
if re.search(r"^\s+ports:", text, re.M) or "external:" in text: sys.exit("no host ports and no network of another stack")
for name, block in blocks.items():
    if "mem_limit:" not in block: sys.exit(f"{name} has no memory limit")
    if name != "tunnel" and "egress" in re.search(r"^    networks: (.*)$", block, re.M).group(1): sys.exit(f"{name} may not reach the internet")
for name in ("data", "front", "ingang"):
    if f"{name}: {{ internal: true }}" not in networks: sys.exit(f"network {name} must be internal")
live = open(f"{sys.argv[1]}/compose.live.yaml").read()
warmer = live.split("\n  voorverwarmen:\n")[1]
if "networks: [front]" not in warmer or "mem_limit:" not in warmer or "read_only: true" not in warmer or "ports:" in live: sys.exit("the service that fills the page cache stays inside, with a limit")
if re.search(r"^    image: (.*)$", warmer, re.M).group(1) != re.search(r"^    image: (.*)$", blocks["wpshop-edge"], re.M).group(1): sys.exit("voorverwarmen uses the image of nginx")
test = open(f"{sys.argv[1]}/edge/toegang-test.conf").read()
if "auth_basic_user_file" not in test or "noindex" not in test: sys.exit("the test copy needs a password and noindex")
PY
echo "ok - the test copy has no way out, no host ports, a password and a memory limit per container"
echo "all 0024 tests passed"
