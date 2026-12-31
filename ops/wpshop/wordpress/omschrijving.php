<?php
/**
 * Plugin Name: Omschrijving voor Google
 * Description: Geeft een categorie, product, bericht of pagina zonder meta-omschrijving in Yoast SEO er vanzelf een. Een ingevulde omschrijving gaat altijd voor.
 *
 * Yoast prints nothing when the field is empty and no template fills it. Nothing is saved: fill in the field, and that text is used.
 * Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Plain text on one line, without the headings, cut after a whole word at what Google shows (about 155 characters). */
function wpshop_description_text( $html ) {
	$html = preg_replace( '~<h([1-6])\b.*?</h\1>~is', ' ', strip_shortcodes( $html ) );
	$text = html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( preg_replace( '~[\s\x{00a0}]+~u', ' ', $text ) );
	if ( mb_strlen( $text ) <= 155 ) {
		return $text;
	}
	return rtrim( preg_replace( '~\s+\S*$~u', '', mb_substr( $text, 0, 155 ) ), ' ,.;:-|' ) . '…';
}

/** A category: its own text, or else its name with what is in it. */
function wpshop_describe_term( $term ) {
	$text = wpshop_description_text( $term->description );
	if ( mb_strlen( $text ) >= 50 ) {
		return $text;
	}
	$children = get_terms( array( 'taxonomy' => $term->taxonomy, 'parent' => $term->term_id, 'hide_empty' => true, 'number' => 3, 'fields' => 'names' ) );
	if ( $children && ! is_wp_error( $children ) ) {
		return wpshop_description_text( $term->name . ' koop je online bij Aquatechshop.nl. Bekijk onder andere ' . implode( ', ', $children ) . '.' );
	}
	$parent = $term->parent ? get_term( $term->parent, $term->taxonomy ) : null;
	$group  = $parent && ! is_wp_error( $parent ) ? ' uit ons assortiment ' . $parent->name : '';
	return wpshop_description_text( $term->name . $group . ' koop je online bij Aquatechshop.nl. Bekijk alle producten.' );
}

/** A product or message: its short text, else its long one, else a sentence with its name. A page has only parts of a layout, so always a sentence. */
function wpshop_describe_post( $post ) {
	foreach ( 'page' === $post->post_type ? array() : array( $post->post_excerpt, $post->post_content ) as $part ) {
		$text = wpshop_description_text( $part );
		if ( mb_strlen( $text ) >= 50 ) {
			return $text;
		}
	}
	return wpshop_description_text(
		'product' === $post->post_type
			? $post->post_title . ' koop je online bij Aquatechshop.nl. Bekijk de prijs en de specificaties.'
			: ucfirst( $post->post_title ) . ' van Aquatechshop.nl, de webshop voor beregening, pompen, leidingen en toebehoren.'
	);
}

add_filter(
	'wpseo_metadesc',
	function ( $description ) {
		// Page 2 and further of a category would get the same text as page 1.
		if ( '' !== trim( (string) $description ) || is_paged() ) {
			return $description;
		}
		$page = get_queried_object();
		if ( $page instanceof WP_Term && in_array( $page->taxonomy, array( 'product_cat', 'product_tag' ), true ) ) {
			return wpshop_describe_term( $page );
		}
		if ( $page instanceof WP_Post && is_singular( array( 'product', 'page', 'post' ) ) && 'publish' === $page->post_status && '' === $page->post_password ) {
			return wpshop_describe_post( $page );
		}
		return $description;
	}
);
