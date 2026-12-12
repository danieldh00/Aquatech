#!/usr/bin/env bash
# PHP 8.5 for the new backend in a cloud session (Ubuntu 24.04, no PHP 8.5 package and no access to ppa.launchpadcontent.net
# or dl.static-php.dev). Afterwards `php artisan test` and PHPStan run locally instead of only in CI.
#
#  1. /opt/php85 from a prebuilt archive in the project files (fast), otherwise built from php-src (about 5 minutes);
#     a fresh build is stored as that archive for the next session.
#  2. runtime libraries via apt, /usr/local/bin/php points at /opt/php85.
#  3. backend/vendor from an archive per composer.lock in the project files; otherwise composer install (about 9 minutes,
#     the result is stored as that archive) with two workarounds for the proxy (api.github.com zipballs give 403):
#     - phpstan/phpstan only has a dist: its zip is built from git and put in Composer's download cache;
#     - a locked commit that the git mirror does not have (phpunit) is fetched into the mirror.
#
# Usage: bash scripts/php85-installeren.sh [--alleen-php]
# Idempotent: does nothing that is already done. Exit code 0 = PHP 8.5 and vendor/ are there.
set -euo pipefail

PHP_TAG="php-8.5.9"
PREFIX=/opt/php85
ARCHIVE_DIR="${PHP85_ARCHIVE_DIR:-/mnt/project-files/tools}"
ARCHIVE="$ARCHIVE_DIR/${PHP_TAG}-linux-$(uname -m).tar.gz"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
say() { printf '[php85] %s\n' "$*"; }

runtime_packages=(libonig5 libzip4 libpq5 libicu74 libcurl4t64 libxml2 libsqlite3-0)
build_packages=(build-essential autoconf bison re2c pkg-config libpq-dev libicu-dev libonig-dev libxml2-dev libssl-dev libzip-dev libcurl4-openssl-dev libsqlite3-dev)

apt_install() {
  DEBIAN_FRONTEND=noninteractive apt-get install -y -q "$@" >/dev/null 2>&1 || {
    apt-get update -q >/dev/null 2>&1 && DEBIAN_FRONTEND=noninteractive apt-get install -y -q "$@" >/dev/null 2>&1
  }
  # apt can upgrade the PostgreSQL packages along the way; a server still running the old binary then fails on
  # plpgsql ("undefined symbol"). A restart loads the new one.
  if command -v pg_lsclusters >/dev/null 2>&1; then
    pg_lsclusters --no-header 2>/dev/null | awk '$4 == "online" { print $1, $2 }' |
      while read -r version cluster; do pg_ctlcluster "$version" "$cluster" restart >/dev/null 2>&1 || true; done
  fi
}

# 1. PHP itself
if [ ! -x "$PREFIX/bin/php" ]; then
  if [ -f "$ARCHIVE" ]; then
    say "uitpakken uit $ARCHIVE"
    apt_install "${runtime_packages[@]}"
    tar -C "$(dirname "$PREFIX")" -xzf "$ARCHIVE"
  else
    say "bouwen uit $PHP_TAG (ongeveer 5 minuten)"
    apt_install "${build_packages[@]}"
    src="$(mktemp -d)"
    git clone -q --depth 1 --branch "$PHP_TAG" https://github.com/php/php-src "$src"
    (
      cd "$src"
      ./buildconf --force >/dev/null
      ./configure --prefix="$PREFIX" --disable-cgi --enable-mbstring --enable-intl --with-pdo-pgsql --with-pgsql \
        --with-openssl --with-zlib --with-curl --with-zip --enable-bcmath --enable-pcntl --enable-sockets >/dev/null
      make -j"$(nproc)" >/dev/null
      make install >/dev/null
    )
    rm -rf "$src"
    if [ -d "$ARCHIVE_DIR" ] || mkdir -p "$ARCHIVE_DIR" 2>/dev/null; then
      tar -C "$(dirname "$PREFIX")" -czf "$ARCHIVE" "$(basename "$PREFIX")" && say "archief bewaard: $ARCHIVE"
    fi
  fi
fi
ln -sf "$PREFIX/bin/php" /usr/local/bin/php
say "$(php -r 'echo "PHP ", PHP_VERSION;')"
[ "${1:-}" = "--alleen-php" ] && exit 0

# 2. backend dependencies
cd "$ROOT/backend"
[ -f vendor/autoload.php ] && { say "vendor/ staat er al"; exit 0; }
# vendor/ of exactly this composer.lock from an earlier session: seconds instead of minutes.
# Stored in parts of 40 MB: the project files refuse larger files. Without .git (prefer-source) it is 1.8 GB unpacked.
VENDOR_ARCHIVE="$ARCHIVE_DIR/vendor-$(sha1sum composer.lock | cut -c1-12).tar.gz"
if compgen -G "$VENDOR_ARCHIVE.part-*" >/dev/null && cat "$VENDOR_ARCHIVE".part-* | tar -xz; then
  composer dump-autoload --quiet && say "vendor/ uit $VENDOR_ARCHIVE" && exit 0
  rm -rf vendor
fi
cache_dir="$(composer config --global cache-dir 2>/dev/null || echo "$HOME/.cache/composer")"

# phpstan/phpstan: dist-only package, zip from git into Composer's download cache (key = sha1 of the dist URL).
read -r stan_url stan_ref < <(php -r '
  foreach (json_decode(file_get_contents("composer.lock"), true)["packages-dev"] ?? [] as $p)
    if ($p["name"] === "phpstan/phpstan") echo $p["dist"]["url"], " ", $p["dist"]["reference"], "\n";')
if [ -n "${stan_url:-}" ]; then
  zip_path="$cache_dir/files/phpstan/phpstan/$(printf %s "$stan_url" | sha1sum | cut -c1-40).zip"
  if [ ! -f "$zip_path" ]; then
    tmp="$(mktemp -d)"
    git -C "$tmp" init -q && git -C "$tmp" fetch -q --depth 1 https://github.com/phpstan/phpstan.git "$stan_ref"
    git -C "$tmp" checkout -q FETCH_HEAD
    mkdir -p "$(dirname "$zip_path")"
    python3 - "$tmp" "$zip_path" <<'PY'
import os, sys, zipfile
source, target = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as archive:
    for root, dirs, files in os.walk(source):
        dirs[:] = [name for name in dirs if name != '.git']
        for name in files:
            path = os.path.join(root, name)
            archive.write(path, 'phpstan/' + os.path.relpath(path, source))
PY
    rm -rf "$tmp"
  fi
fi

# Locked commits that are on no branch or tag of the upstream repository: fetch them into Composer's git mirror.
php -r '
  $lock = json_decode(file_get_contents("composer.lock"), true);
  foreach (array_merge($lock["packages"] ?? [], $lock["packages-dev"] ?? []) as $p)
    if (($p["source"]["type"] ?? "") === "git") echo $p["source"]["url"], " ", $p["source"]["reference"], "\n";' |
while read -r url ref; do
  mirror="$cache_dir/vcs/$(printf %s "$url" | sed 's#[^a-zA-Z0-9.]#-#g')/"
  if [ -d "$mirror" ] && ! git -C "$mirror" cat-file -e "$ref^{commit}" 2>/dev/null; then
    git -C "$mirror" fetch -q origin "$ref" 2>/dev/null || true
  fi
done



if ! composer install --prefer-source --no-interaction --no-progress --quiet; then
  # The first run creates the git mirrors; a commit missing from one is fetched above on one more run.
  if [ "${PHP85_RETRY:-0}" = 1 ]; then say "composer install mislukt"; exit 1; fi
  PHP85_RETRY=1 exec bash "$0" "$@"
fi
say "composer install klaar"
if [ -d "$ARCHIVE_DIR" ] && ! compgen -G "$VENDOR_ARCHIVE.part-*" >/dev/null; then
  if tar -cz --exclude=.git vendor | split -b 40M - "$VENDOR_ARCHIVE.tmp-"; then
    for part in "$VENDOR_ARCHIVE".tmp-*; do mv "$part" "${part/.tmp-/.part-}"; done
    say "vendor-archief bewaard: $VENDOR_ARCHIVE.part-*"
  else
    rm -f "$VENDOR_ARCHIVE".tmp-*
  fi
fi
