<?php
/**
 * Plugin Name: Formulieren zonder bots
 * Description: Laadt de controle van Cloudflare Turnstile pas als een bezoeker een formulier van Contact Form 7 gebruikt, en laat geen aanvraag verloren gaan als Cloudflare zelf niet werkt.
 *
 * Contact Form 7 has Turnstile built in: it adds the widget and checks the answer on the server. The keys are in WordPress (Contact >
 * Integration), never here; without keys this plugin does nothing. But it loads Turnstile on every page, because the form for
 * business accounts is in the footer. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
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
var LIMIT=15000,loading,forms=new WeakMap();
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
document.addEventListener("focusin",function(e){
	var form=e.target.closest&&e.target.closest(".wpcf7-form");
	if(form)start(form);
});
document.addEventListener("submit",function(e){
	var form=e.target,state=form.matches(".wpcf7-form")&&start(form);
	if(!state||state.ready||state.pass)return;
	e.preventDefault();
	e.stopImmediatePropagation();
	state.waiting={button:e.submitter};
	limit(state);
},true);
document.addEventListener("wpcf7submit",function(e){
	var state=forms.get(e.target);
	// An answer counts once. A field that was not filled in properly comes before the check, so then it is still good.
	if(state&&state.id!==undefined&&e.detail.status!=="validation_failed"){state.ready=false;window.turnstile.reset(state.id)}
});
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

// Contact Form 7 adds its check (9) at plugins_loaded. Added later with the same number, so this comes right after that check and
// before every other spam check (10).
add_action(
	'plugins_loaded',
	function () {
		$down = false;
		add_action(
			'http_api_debug',
			function ( $response, $context, $class, $request, $url ) use ( &$down ) {
				if ( 'https://challenges.cloudflare.com/turnstile/v0/siteverify' === $url ) {
					$down = wpshop_turnstile_is_down( $response );
				}
			},
			10,
			5
		);
		add_filter(
			'wpcf7_spam',
			function ( $spam ) use ( &$down ) {
				if ( ! $spam || ! $down ) {
					return $spam;
				}
				$down = false;
				error_log( 'Turnstile: Cloudflare gaf geen oordeel, het formulier is zonder controle verstuurd. Blijft dit komen, controleer dan de sleutels bij Contact > Integratie.' ); // phpcs:ignore
				return false;
			},
			9
		);
	},
	1000
);
