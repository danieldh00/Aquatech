#!/usr/bin/env bash
# Tests ops/wpshop/wordpress/zijmenu.php with stand-ins for the functions of WordPress: which items of the live menu stay, that a new
# plugin always shows, and what the choice of a user does. Run: bash ops/servertaken/tests/0024-zijmenu.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
grep -q 'wordpress/zijmenu.php:/var/www/html/wp-content/mu-plugins/.*:ro' "$SHOP/compose.yaml" || { echo "FAIL: the plugin is not mounted" >&2; exit 1; }
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
fail() { echo "FAIL: $*" >&2; exit 1; }
cat >"$WORK/page.php" <<'PHP'
<?php
define( 'ABSPATH', '/' );
$hooks = array();
function add_action( $hook, $call ) { global $hooks; $hooks[ $hook ] = $call; }
function add_filter( $hook, $call ) { add_action( $hook, $call ); }
function get_user_setting( $name, $default ) { return 'wpshopmenu' === $name && getenv( 'CHOICE' ) ? getenv( 'CHOICE' ) : $default; }
require getenv( 'PLUGIN' );
echo 'body:', trim( $hooks['admin_body_class']( 'wp-admin' ) ), "\n";
$hooks['admin_head']();
$hooks['adminmenu']();
PHP
export PLUGIN="$SHOP/wordpress/zijmenu.php"
calm="$(php "$WORK/page.php" 2>&1)"
full="$(CHOICE=alles php "$WORK/page.php" 2>&1)"
grep -qx 'body:wp-admin wpshop-rustig' <<<"$calm" && grep -q '>Volledig menu<' <<<"$calm" || fail "the calm menu is the start: $calm"
grep -qx 'body:wp-admin' <<<"$full" && grep -q '>Rustig menu<' <<<"$full" || fail "a user who chose the full menu gets it"

css="$(grep '<style>' <<<"$calm")"
stays() { # <id>: no rule hides it
  ! grep -qF "#$1:not(.current):not(.wp-has-current-submenu)" <<<"$css"
}
# What people work with, and what only a new plugin would add.
for id in menu-dashboard menu-media menu-pages toplevel_page_flamingo toplevel_page_woocommerce menu-posts-product \
  toplevel_page_wc-admin-path--analytics-overview toplevel_page_stock-manager menu-appearance menu-plugins menu-users menu-settings \
  toplevel_page_new-plugin; do
  stays "$id" || fail "$id must stay in the menu"
done
# The rest of the menu of the live shop on 2026-12-30.
for id in toplevel_page_googlesitekit-dashboard toplevel_page_elementor-home menu-posts menu-posts-ts_portfolio menu-posts-ts_team \
  menu-posts-ts_testimonial menu-posts-ts_logo menu-posts-ts_footer_block toplevel_page_quick-featured-images-overview \
  menu-posts-ts_mega_menu menu-comments menu-posts-elementor_library toplevel_page_wpclever toplevel_page_wpcf7-dashboard \
  toplevel_page_cookie-law-info toplevel_page_wc-admin-path--payments-overview toplevel_page_woocommerce-marketing \
  toplevel_page_elementor toplevel_page_yith_plugin_panel toplevel_page_wpfactory toplevel_page_snippets menu-tools \
  toplevel_page_wp-mail-smtp toplevel_page_wpseo_dashboard toplevel_page_microsoft-clarity toplevel_page_duplicator \
  toplevel_page_dpdconnect toplevel_page_revslider toplevel_page_click-to-chat toplevel_page_loco; do
  ! stays "$id" || fail "$id must be hidden, except while its page is open"
done
# Every rule works in the calm menu only.
[ -z "$(sed 's/.*<style>//; s/{display:none}.*//' <<<"$css" | tr ',' '\n' | grep -v '^\.wpshop-rustig #adminmenu > ')" ] || fail "a rule also works in the full menu"
echo "all menu tests passed"
