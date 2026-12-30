<?php
/**
 * Plugin Name: Meten na toestemming
 * Description: Laadt Google, Clarity en Leadinfo pas nadat een bezoeker cookies accepteert in de banner van CookieYes.
 *
 * CookieYes only asked; the scripts loaded for everybody, 0.5 to 0.7 MB per page. It can hold back scripts itself, but the list of
 * what to hold back is empty without an account. This fills the list. Without the banner nothing is held back. Mounted as a must-use
 * plugin by ops/wpshop/compose.yaml. Decided by the owner on 2026-12-30: who does not accept is not counted.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_enqueue_scripts',
	function () {
		// The names are the categories in the banner. Google also carries the advertisements; what it may do with those follows from the
		// choice for advertisements, which the plugins pass on.
		$held = array();
		foreach ( array( 'googletagmanager.com' => 'analytics', 'clarity.ms' => 'analytics', 'leadinfo.net' => 'advertisement' ) as $host => $category ) {
			$held[] = array( 're' => $host, 'categories' => array( $category ), 'fullPath' => false );
		}
		// The page has already queued its first visit when Google arrives, so the choice has to stand in front of it in the queue,
		// in the place of the refusal that the plugins put there while nothing was chosen.
		$script = <<<'JS'
(function(){
_ckyConfig._providersToBlock=(_ckyConfig._providersToBlock||[]).concat(HELD);
var q=window.dataLayer=window.dataLayer||[];
function choice(){return arguments}
function put(yes){
	if(window.google_tag_manager)return;
	function g(name){return yes(name)?"granted":"denied"}
	var ads=g("advertisement");
	for(var i=q.length;i--;)if(q[i]&&q[i][0]==="consent"&&q[i][1]==="update")q.splice(i,1);
	q.unshift(choice("consent","update",{analytics_storage:g("analytics"),ad_storage:ads,ad_user_data:ads,ad_personalization:ads}));
}
var c=decodeURIComponent((document.cookie.match(/(?:^|; )cookieyes-consent=([^;]*)/)||[])[1]||"");
if(c.indexOf("action:yes")>-1)put(function(name){return c.indexOf(name+":yes")>-1});
document.addEventListener("cookieyes_consent_update",function(e){var a=e.detail&&e.detail.accepted||[];put(function(name){return a.indexOf(name)>-1})});
})();
JS;
		wp_add_inline_script( 'cookie-law-info', str_replace( 'HELD', wp_json_encode( $held ), $script ), 'before' );
	},
	1000
);

/** CookieYes only holds back a script that is added by a script; the browser fetches one that is in the page itself right away. */
function wpshop_hold_google( $html ) {
	if ( false === strpos( $html, 'id="cookie-law-info-js"' ) ) {
		return $html;
	}
	$result = preg_replace_callback(
		'~<script\b[^>]*\bsrc=(["\'])(https://www\.googletagmanager\.com/[^"\']+)\1[^>]*></script>~i',
		function ( $tag ) {
			$address = wp_json_encode( html_entity_decode( $tag[2], ENT_QUOTES ), JSON_HEX_TAG );
			return '<script>(function(s){s.async=true;s.src=' . $address . ';document.head.appendChild(s)})(document.createElement("script"))</script>';
		},
		$html
	);
	// For a browser without scripts, where nobody can accept anything, and the early connection to Google.
	$result = null === $result ? null : preg_replace( '~<noscript>\s*<iframe\b[^>]*googletagmanager\.com[^>]*></iframe>\s*</noscript>|<link\b[^>]*rel=(["\'])(?:dns-prefetch|preconnect)\1[^>]*googletagmanager\.com[^>]*>~i', '', $result );
	return null === $result ? $html : $result;
}

/**
 * Elementor 4.4 switches off that WordPress collects the finished page, which all changes of this shop to that page need (also those in
 * snelheid.php and eerstebeeld.php). So the last word is here, only when somebody listens. Asked earlier in a request nobody does yet,
 * and then the answer of Elementor stands.
 */
add_filter(
	'wp_should_output_buffer_template_for_enhancement',
	function ( $on ) {
		return $on || has_filter( 'wp_template_enhancement_output_buffer' );
	},
	PHP_INT_MAX
);

add_action(
	'template_redirect',
	function () {
		if ( ! is_feed() ) {
			add_filter( 'wp_template_enhancement_output_buffer', 'wpshop_hold_google' );
		}
	}
);
