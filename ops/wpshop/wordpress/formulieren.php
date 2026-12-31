<?php
/**
 * Plugin Name: Formulieren zonder bots
 * Description: Laadt de controle van Cloudflare Turnstile pas als een bezoeker een formulier gebruikt (contact, zakelijk account, registreren, review), en laat geen aanvraag verloren gaan als Cloudflare zelf niet werkt.
 *
 * Contact Form 7 has Turnstile built in: it adds the widget and checks the answer on the server. The keys are in WordPress (Contact >
 * Integration), never here; without keys this plugin does nothing. But it loads Turnstile on every page, because the form for
 * business accounts is in the footer. The same check, with the same keys, is added here to registration (WooCommerce) and to reviews
 * and comments of visitors who are not signed in. Signing in and the checkout have none. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Contact Form 7 puts its script in the list at 10; only there when the keys are set.
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! wp_script_is( 'cloudflare-turnstile', 'enqueued' ) ) {
			return;
		}
		wp_dequeue_script( 'cloudflare-turnstile' );
		// Turnstile starts at the first touch of a field, so the answer is there before somebody is done typing. Who sends sooner waits
		// for it and sees the spinner of the form. When it does not load in three tries (an ad blocker) or gives no answer in 15 seconds,
		// the form goes without: the shop then refuses it with its own message, and Flamingo keeps it under spam. No limit while the
		// visitor is asked to click.
		$script = <<<'JS'
(function(){
var LIMIT=15000,loading,forms=new Map();
function api(){
	return loading=loading||load(3).catch(function(){loading=null;throw 0});
}
function load(tries){
	return new Promise(function(done,fail){
		var s=document.createElement("script");
		s.src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
		s.onload=function(){window.turnstile?done(window.turnstile):fail()};
		s.onerror=function(){s.remove();fail()};
		document.head.appendChild(s);
	}).catch(function(){
		if(tries<2)throw 0;
		return new Promise(function(done){setTimeout(done,1000)}).then(function(){return load(tries-1)});
	});
}
function send(state){
	if(!state.waiting)return;
	var button=state.waiting.button;
	clearTimeout(state.timer);
	state.waiting=null;
	state.form.classList.remove("submitting");
	state.pass=true;
	state.form.requestSubmit(button);
	state.pass=false;
}
function limit(state){
	clearTimeout(state.timer);
	if(!state.waiting)return;
	state.form.classList.toggle("submitting",!state.asking);
	if(!state.asking)state.timer=setTimeout(send,LIMIT,state);
}
function start(form){
	var box=form.querySelector(".wpcf7-turnstile"),state=forms.get(form);
	if(!box||state&&state.busy)return state;
	if(!state)forms.set(form,state={form:form});
	state.busy=true;
	api().then(function(turnstile){
		var button=form.querySelector("[type=submit]");
		if(button)button.parentNode.insertBefore(box,button);
		state.id=turnstile.render(box,{
			sitekey:box.dataset.sitekey,
			"response-field-name":"_wpcf7_turnstile_response",
			appearance:"interaction-only",
			size:"flexible",
			theme:"light",
			language:"nl",
			callback:function(){state.asking=false;state.ready=true;send(state)},
			"expired-callback":function(){state.ready=false},
			"before-interactive-callback":function(){state.asking=true;limit(state)},
			"after-interactive-callback":function(){state.asking=false;limit(state)},
			// Turnstile tries again by itself, so a failure may not start the limit again; only when none ran, after a question.
			"error-callback":function(){var asked=state.asking;state.ready=false;state.asking=false;if(asked)limit(state)}
		});
	}).catch(function(){state.busy=false;send(state)});
	return state;
}
/** An answer counts once. */
function again(state){
	if(state.id===undefined)return;
	state.ready=false;
	window.turnstile.reset(state.id);
}
document.addEventListener("focusin",function(e){
	var form=e.target.closest&&e.target.closest("form");
	if(form)start(form);
});
document.addEventListener("submit",function(e){
	var state=start(e.target);
	if(!state||state.ready||state.pass)return;
	e.preventDefault();
	e.stopImmediatePropagation();
	// Pressing again does not make the wait longer.
	if(state.waiting)return;
	state.waiting={button:e.submitter};
	limit(state);
},true);
document.addEventListener("wpcf7submit",function(e){
	var state=forms.get(e.target);
	// A field that was not filled in properly comes before the check, so then the answer is still good.
	if(state&&e.detail.status!=="validation_failed")again(state);
});
// Back from the next page: the browser shows the page as it was, with an answer that was used.
window.addEventListener("pageshow",function(e){if(e.persisted)forms.forEach(again)});
})();
JS;
		wp_add_inline_script( 'contact-form-7', $script );
	},
	1000
);

/**
 * Whether the check itself failed instead of the visitor: Cloudflare is down, or refuses our own key. Nobody could send a form then,
 * and a visitor cannot cause it, so a form with an answer goes through.
 */
function wpshop_turnstile_is_down( $response ) {
	if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 500 ) {
		return true;
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	return (bool) array_intersect( (array) ( $body['error-codes'] ?? array() ), array( 'internal-error', 'missing-input-secret', 'invalid-input-secret' ) );
}

/** Whether the last question to Cloudflare failed. Empty when read, so it only counts for that question. */
function wpshop_turnstile_failed( $set = null ) {
	static $failed = false;
	$was    = $failed;
	$failed = (bool) $set;
	if ( null === $set && $was ) {
		error_log( 'Turnstile: Cloudflare gaf geen oordeel, het formulier is zonder controle verstuurd. Blijft dit komen, controleer dan de sleutels bij Contact > Integratie.' ); // phpcs:ignore
	}
	return $was;
}

add_action(
	'http_api_debug',
	function ( $response, $context, $class, $request, $url ) {
		if ( 'https://challenges.cloudflare.com/turnstile/v0/siteverify' === $url ) {
			wpshop_turnstile_failed( wpshop_turnstile_is_down( $response ) );
		}
	},
	10,
	5
);

// Contact Form 7 adds its check (9) at plugins_loaded. Added later with the same number, so this comes right after that check and
// before every other spam check (10).
add_action(
	'plugins_loaded',
	function () {
		add_filter(
			'wpcf7_spam',
			function ( $spam ) {
				return $spam && ! wpshop_turnstile_failed();
			},
			9
		);
	},
	1000
);

/** The part of Contact Form 7 that holds the keys and asks Cloudflare; null without keys. */
function wpshop_turnstile() {
	$service = class_exists( 'WPCF7_Turnstile' ) ? WPCF7_Turnstile::get_instance() : null;
	return $service && $service->is_active() ? $service : null;
}

/** The place of the check in a form of another plugin, the same as Contact Form 7 makes. Those forms have no spinner for the wait. */
function wpshop_turnstile_box() {
	$service = wpshop_turnstile();
	if ( $service ) {
		echo '<div class="wpcf7-turnstile" data-sitekey="' . esc_attr( $service->get_sitekey() ) . '"></div><style>form.submitting [type=submit]{opacity:.5;cursor:progress}</style>';
	}
}

/** Whether a form of another plugin may go on. */
function wpshop_turnstile_passes() {
	$service = wpshop_turnstile();
	if ( ! $service ) {
		return true;
	}
	$answer = $_POST['_wpcf7_turnstile_response'] ?? ''; // phpcs:ignore
	return is_string( $answer ) && '' !== $answer && ( $service->verify( $answer ) || wpshop_turnstile_failed() );
}

const WPSHOP_TURNSTILE_REFUSED = 'We konden niet controleren of je een mens bent. Probeer het opnieuw, zo nodig zonder adblocker, of neem contact met ons op.';

// Registration on the account page. An account that is made during the checkout does not pass here.
add_action( 'woocommerce_register_form', 'wpshop_turnstile_box', 30 );
add_filter(
	'woocommerce_process_registration_errors',
	function ( $errors ) {
		if ( ! $errors->has_errors() && ! wpshop_turnstile_passes() ) {
			$errors->add( 'wpshop_turnstile', WPSHOP_TURNSTILE_REFUSED );
		}
		return $errors;
	},
	1000
);

// Reviews and comments through the form on the page; an answer from the admin comes in another way.
add_action(
	'comment_form',
	function () {
		if ( ! is_user_logged_in() ) {
			wpshop_turnstile_box();
		}
	}
);
add_action(
	'pre_comment_on_post',
	function () {
		if ( ! is_user_logged_in() && ! wpshop_turnstile_passes() ) {
			wp_die( esc_html( WPSHOP_TURNSTILE_REFUSED ), '', array( 'response' => 403, 'back_link' => true ) );
		}
	}
);
