<?php
/**
 * Replaces the form of Elementor Pro in the footer by the same form in Contact Form 7, for servertaak 0028. Run with `wp eval-file`:
 * `maak` does it, `terug` puts the old form back. Prints `EINDE formulier ok` when it is done. The recipient comes from the old form.
 */

$mode   = $args[0] ?? '';
$title  = 'Zakelijk account aanvragen (footer)';
$backup = '_wpshop_formulier_oud';
$stop   = function ( $why ) {
	echo "\nFOUT formulier: $why\n";
	exit( 1 );
};
global $wpdb;

$save = function ( $post, $json ) {
	// update_post_meta removes one layer of slashes.
	update_post_meta( $post, '_elementor_data', wp_slash( $json ) );
	delete_post_meta( $post, '_elementor_element_cache' );
	if ( class_exists( '\Elementor\Plugin' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
};
$css = function ( $rules ) {
	$now = preg_replace( '~\s*/\* formulier-footer \*/.*?/\* einde formulier-footer \*/~s', '', wp_get_custom_css() );
	$new = trim( $now . ( $rules ? "\n\n/* formulier-footer */\n$rules\n/* einde formulier-footer */" : '' ) );
	if ( trim( wp_get_custom_css() ) !== $new && is_wp_error( wp_update_custom_css_post( $new ) ) ) {
		return false;
	}
	return true;
};

if ( 'terug' === $mode ) {
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s", $backup ) ) as $post ) {
		$save( (int) $post, get_post_meta( $post, $backup, true ) );
		delete_post_meta( $post, $backup );
	}
	$css( '' );
	echo "\nEINDE formulier ok\n";
	return;
}
if ( 'maak' !== $mode ) {
	$stop( 'geef maak of terug' );
}
if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
	$stop( 'Contact Form 7 staat niet aan' );
}

// Every use of a form of Elementor Pro, also in concepts and templates; there may be exactly one, with the fields we know.
$posts = $wpdb->get_col( "SELECT m.post_id FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND m.meta_value LIKE '%\"widgetType\":\"form\"%' AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash', 'auto-draft')" );
if ( ! $posts && $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key = %s", $backup ) ) ) {
	echo "\nHet formulier is al vervangen\nEINDE formulier ok\n";
	return;
}
if ( 1 !== count( $posts ) ) {
	$stop( count( $posts ) . ' plekken met een Elementor-formulier, verwacht is er 1: ' . implode( ' ', $posts ) );
}
$post = (int) $posts[0];
$old  = get_post_meta( $post, '_elementor_data', true );
$data = json_decode( $old, true );
$form = null;
$walk = function ( &$elements, $callback ) use ( &$walk ) {
	foreach ( $elements as &$element ) {
		if ( 'form' === ( $element['widgetType'] ?? '' ) ) {
			$callback( $element );
		}
		if ( ! empty( $element['elements'] ) ) {
			$walk( $element['elements'], $callback );
		}
	}
};
$found = 0;
$walk( $data, function ( $element ) use ( &$form, &$found ) {
	$form = $element;
	$found++;
} );
$fields = array_column( $form['settings']['form_fields'] ?? array(), 'field_label', 'custom_id' );
if ( 1 !== $found || array( 'Bedrijfsnaam*', 'E-mail*', 'Telefoonnummer*', 'Bericht (optioneel)' ) !== array_values( $fields ) ) {
	$stop( 'het formulier heeft andere velden dan verwacht' );
}
$set = $form['settings'];
$to  = trim( $set['email_to'] ?? '' );
foreach ( explode( ',', $to ) as $address ) {
	if ( ! is_email( trim( $address ) ) ) {
		$stop( 'het oude formulier heeft geen geldige ontvanger' );
	}
}
$from = is_email( $set['email_from'] ?? '' ) ? $set['email_from'] : get_option( 'admin_email' );

// The classes of Elementor, so the form looks the same. Its style comes along below: that of Pro is gone when Pro is off.
$row   = '<div class="elementor-field-group elementor-column elementor-col-100"><label for="%1$s" class="elementor-field-label">%2$s</label>%3$s</div>';
$class = 'class:elementor-field class:elementor-size-sm class:elementor-field-textual';
$body  = '<div class="elementor-form-fields-wrapper elementor-labels-above">' . "\n"
	. sprintf( $row, 'zakelijk-bedrijf', 'Bedrijfsnaam*', "[text* bedrijfsnaam id:zakelijk-bedrijf $class autocomplete:organization]" ) . "\n"
	. sprintf( $row, 'zakelijk-email', 'E-mail*', "[email* email id:zakelijk-email $class autocomplete:email placeholder \"E-mail\"]" ) . "\n"
	. sprintf( $row, 'zakelijk-telefoon', 'Telefoonnummer*', "[tel* telefoon id:zakelijk-telefoon $class autocomplete:tel]" ) . "\n"
	. sprintf( $row, 'zakelijk-bericht', 'Bericht (optioneel)', "[textarea bericht x4 id:zakelijk-bericht $class placeholder \"Bericht\"]" ) . "\n"
	. '<div class="elementor-field-group elementor-column elementor-field-type-submit elementor-col-100"><button class="elementor-button elementor-size-sm" type="submit"><span class="elementor-button-content-wrapper"><span class="elementor-button-text">' . esc_html( $set['button_text'] ?? 'Verstuur' ) . '</span></span></button></div>' . "\n"
	. '</div>';

$known = WPCF7_ContactForm::find( array( 'title' => $title, 'posts_per_page' => 1 ) );
$cf7   = $known ? $known[0] : WPCF7_ContactForm::get_template( array( 'title' => $title, 'locale' => get_locale() ) );
$mail  = $cf7->prop( 'mail' );
$cf7->set_properties( array(
	'form'     => $body,
	'mail'     => array_merge( $mail, array(
		'active'             => true,
		'recipient'          => $to,
		'sender'             => wp_specialchars_decode( $set['email_from_name'] ?? 'Website', ENT_QUOTES ) . " <$from>",
		'subject'            => wp_specialchars_decode( $set['email_subject'] ?? 'Nieuw bericht', ENT_QUOTES ),
		'additional_headers' => 'Reply-To: [email]',
		'body'               => "Bedrijfsnaam: [bedrijfsnaam]\nE-mail: [email]\nTelefoonnummer: [telefoon]\nBericht:\n[bericht]\n\n---\nDatum: [_date] [_time]\nPagina: [_url]",
		'use_html'           => false,
	) ),
	'messages' => array_merge( $cf7->prop( 'messages' ), array(
		'mail_sent_ok'     => 'Bedankt! Je aanvraag is verstuurd.',
		'mail_sent_ng'     => 'Versturen is niet gelukt. Probeer het later opnieuw of bel ons.',
		'validation_error' => 'Een of meer velden zijn niet goed ingevuld. Controleer ze en probeer het opnieuw.',
		'spam'             => 'Versturen is niet gelukt. Probeer het later opnieuw of bel ons.',
		'invalid_required' => 'Vul dit veld in.',
		'invalid_email'    => 'Vul een geldig e-mailadres in.',
		'invalid_tel'      => 'Vul een geldig telefoonnummer in.',
	) ),
) );
$cf7->save();
if ( ! $cf7->id() ) {
	$stop( 'het nieuwe formulier is niet opgeslagen' );
}

$walk( $data, function ( &$element ) use ( $cf7, $title ) {
	$element['widgetType'] = 'shortcode';
	$element['settings']   = array( 'shortcode' => sprintf( '[contact-form-7 id="%s" title="%s"]', $cf7->hash() ? substr( $cf7->hash(), 0, 7 ) : $cf7->id(), $title ) );
} );
update_post_meta( $post, $backup, wp_slash( $old ) );
$save( $post, wp_json_encode( $data ) );

$in    = '.elementor-element-' . sanitize_html_class( $form['id'] );
$rules = <<<CSS
$in .elementor-form-fields-wrapper { display: flex; flex-wrap: wrap; margin: 0 -5px -10px; }
$in .elementor-field-group { flex-wrap: wrap; align-items: center; width: 100%; padding: 0 5px; margin-bottom: 10px; }
$in .elementor-field-group p { width: 100%; margin: 0; padding: 0; }
$in .elementor-field-group br { display: none; }
$in .elementor-field-group .elementor-field-label { display: inline-block; padding: 0; color: var(--e-global-color-6b71d4c); }
$in .wpcf7 .wpcf7-form .wpcf7-form-control-wrap { display: block; width: 100%; }
$in .wpcf7 .wpcf7-form .elementor-field-textual { width: 100%; max-width: 100%; height: 50px; min-height: 40px; margin: 0 0 10px; padding: 12px 26px; border-radius: 60px; background-color: #fff; color: #1f2124; font-size: 15px; line-height: 24px; vertical-align: middle; }
$in .wpcf7 .wpcf7-form textarea.elementor-field-textual { display: block; height: 150px; margin: 0; padding: 5px 14px; border-radius: 3px; line-height: 21px; }
$in .wpcf7 .wpcf7-form .elementor-button { display: block; width: 100%; height: 40px; padding: 0; border: 0; color: #fff; line-height: 15px; }
$in .wpcf7-spinner { position: absolute; }
$in .wpcf7-response-output { margin: 10px 0 0; }
CSS;
if ( ! $css( $rules ) ) {
	$stop( 'de opmaak is niet opgeslagen' );
}
echo "\nHet formulier in $post is vervangen door Contact Form 7\nEINDE formulier ok\n";
