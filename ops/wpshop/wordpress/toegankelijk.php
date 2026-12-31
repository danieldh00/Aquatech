<?php
/**
 * Plugin Name: Toegankelijkheid
 * Description: Maakt de shop bruikbaar voor wie inzoomt, een schermlezer gebruikt of met het toetsenbord werkt. Aan het uiterlijk verandert niets.
 *
 * Works on the finished page, so theme and plugins stay as they are. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpshop_Accessible {
	/** An iPhone zooms in by itself at a tap on a field with smaller letters. The theme prevented that by forbidding all zooming. */
	const FIELDS = '<style id="wpshop-invulvelden">@supports (-webkit-touch-callout:none){input:not([type="submit"]):not([type="button"]),select,textarea{font-size:16px!important}}</style>';

	/** Parts of a page that hold code or text for later; what looks like a tag in there is none. */
	const CODE = '<(?:script|style|template|textarea|noscript)\b.*?</(?:script|style|template|textarea|noscript)>(*SKIP)(*FAIL)|<!--.*?-->(*SKIP)(*FAIL)|';

	public function page( $html ) {
		foreach ( array( 'zoom', 'main', 'double_links', 'quantity', 'headings' ) as $step ) {
			$result = $this->$step( $html );
			$html   = null === $result ? $html : $result;
		}
		return $html;
	}

	/** Two fingers make the page larger again. */
	private function zoom( $html ) {
		return preg_replace( '~(<meta name="viewport" content="[^"]*?),\s*maximum-scale=1(?:\.0)?(?=[",])([^"]*"[^>]*>)~', '$1$2' . self::FIELDS, $html, 1 );
	}

	/** The content between header and footer, where a screen reader can jump to. */
	private function main( $html ) {
		return preg_match( '~<main\b|\brole="main"~', $html ) ? $html : preg_replace( '~<div id="main"(?=[\s>])~', '$0 role="main"', $html, 1 );
	}

	/**
	 * The photo of a product or category and the surface of a banner are links without a name, next to a link with a name to the same
	 * page. A screen reader and the Tab key skip them; for mouse and finger they stay links. Without that other link, or with text in
	 * the link itself, nothing changes.
	 */
	private function double_links( $html ) {
		preg_match_all( '~<a\b[^>]*\bhref="([^"]+)"[^>]*>\s*[^<\s]~', $html, $named );
		$named = array_flip( $named[1] );
		return preg_replace_callback(
			'~(?:<div class="thumbnail-wrapper[^"]*">\s*\K<a|<a(?=[^>]*\bclass="(?:term|banner)-link"))(?=[^>]*\bhref="([^"]+)")(?![^>]*\b(?:aria-|tabindex))(?=[^>]*>(?:\s|<(?!/a>)(?![^>]*\balt="[^"])[^>]*>)*</a>)~',
			function ( $link ) use ( $named ) {
				return $link[0] . ( isset( $named[ $link[1] ] ) ? ' aria-hidden="true" tabindex="-1"' : '' );
			},
			$html
		);
	}

	/** The theme hides the label of the quantity completely, also for a screen reader. The field gets the same text itself. */
	private function quantity( $html ) {
		return preg_replace( '~<label class="screen-reader-text" for="(quantity_\w+)">([^<"]+)</label>\s*<input(?![^>]*\baria-label=)(?=[^>]*\bid="\1")~', '$0 aria-label="$2"', $html );
	}

	/** Headings chosen for their size skip levels (2, then 5). A screen reader gets the levels without gaps. */
	private function headings( $html ) {
		$above = array(); // Level in the page => level without gaps, of the headings this one falls under.
		return preg_replace_callback(
			'~' . self::CODE . '<h([1-6])(?=[\s>])(?![^>]*\baria-level=)~is',
			function ( $tag ) use ( &$above ) {
				$level = (int) $tag[1];
				while ( $above && array_key_last( $above ) >= $level ) {
					array_pop( $above );
				}
				$above[ $level ] = min( $level, $above ? end( $above ) + 1 : 2 );
				return $tag[0] . ( $above[ $level ] === $level ? '' : ' aria-level="' . $above[ $level ] . '"' );
			},
			$html
		);
	}
}

add_action(
	'template_redirect',
	function () {
		if ( ! is_feed() ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( new Wpshop_Accessible(), 'page' ) );
		}
	}
);
