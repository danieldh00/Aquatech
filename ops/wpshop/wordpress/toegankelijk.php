<?php
/**
 * Plugin Name: Toegankelijkheid
 * Description: Maakt de shop bruikbaar voor wie inzoomt, een schermlezer gebruikt of met het toetsenbord werkt, en kleine teksten net donker genoeg om te lezen.
 *
 * Works on the finished page, so theme and plugins stay as they are. Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpshop_Accessible {
	/** An iPhone zooms in by itself at a tap on a field with smaller letters. The theme prevented that by forbidding all zooming. */
	const FIELDS = '<style id="wpshop-invulvelden">@supports (-webkit-touch-callout:none){input:not([type="submit"]):not([type="button"]),select,textarea{font-size:16px!important}}</style>';

	/**
	 * Small text needs a contrast of 4.5 with what is behind it. The greens and greys here are the nearest to those of the theme that
	 * reach it: on white or the grey behind the text, and the lighter green on the dark blue of the home page. The logo, large headings
	 * and all other green keep their colour.
	 * The last line makes the eye in a password field large enough for a finger.
	 */
	const COLOURS = <<<'CSS'
#page [class*="stock_color"],#page [class*="backorder_color"],#page .availability-text{color:#00884b!important}
:is(.current-menu-item,.current-menu-parent)>a>.menu-label,:is(#left-sidebar,#right-sidebar) h3.widget-title{color:#00884b}
label,p>label,.wpcf7 p,.woocommerce table.shop_table th,#page .wc-block-grid__product-title,.woocommerce div.product .woocommerce-tabs ul.tabs li.active a,.woocommerce div.product .woocommerce-tabs ul.tabs li:hover a{color:#00884b}
body:not(.home) #page .product-category .category-name a,#page .cat-item.current-cat>a,#page .team-info .name a,#page .ts-testimonial-wrapper .author a{color:#00884b}
.filter-widget-area-button>a,.attribute-search-heading,.search-table .search-button:not(:hover){background-color:#00884b}
.search-table .search-button input{color:#fff}
#page .sku-wrapper .sku,#page .woocommerce-form-row>label,#page .woocommerce-form__label>span,#page .woocommerce-widget-layered-nav-list__item .count{color:#767676}
#page :is(.vcard,.cats-link,.cats-portfolio,.show-author .author)>span,#page .date-time,#page .short-content p,#page .member-role,#page .ts-testimonial-wrapper .content,#page .track_order label,#page .not-found p{color:#767676}
#page .elementor-widget-text-editor blockquote p{color:#886767}
#page .woocommerce-product-attributes-item__label{color:#007a43}
#page .product-label .out-of-stock{background:#767676}
.home #page .elementor-image-box-title{color:#00ba66}
#page .show-password-input{min-width:24px;min-height:24px}
CSS;

	/** Parts of a page that hold code or text for later; what looks like a tag in there is none. */
	const CODE = '<(?:script|style|template|textarea|noscript)\b.*?</(?:script|style|template|textarea|noscript)>(*SKIP)(*FAIL)|<!--.*?-->(*SKIP)(*FAIL)|';

	public function page( $html ) {
		foreach ( array( 'zoom', 'main', 'double_links', 'quantity', 'headings', 'script_links', 'dutch' ) as $step ) {
			$result = $this->$step( $html );
			$html   = null === $result ? $html : $result;
		}
		return $html;
	}

	public function colours() {
		echo '<style id="wpshop-leesbaar">' . self::COLOURS . "</style>\n"; // phpcs:ignore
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

	/**
	 * Google cannot follow a link to "javascript:". These two get a place in the page; the script of the theme still does the work at a
	 * click: it scrolls up, or opens and closes a filter.
	 */
	private function script_links( $html ) {
		return preg_replace(
			array( '~(<a class="scroll-button" href=")javascript:void\(0\)(?=")~', '~(<a class="block-control" href=")javascript:void\(0\)"~' ),
			array( '$1#page', '$1#main" aria-label="Filter openen of sluiten"' ),
			$html
		);
	}

	/** Texts that the theme has only in English. */
	private function dutch( $html ) {
		return preg_replace(
			array( '~(<a class="scroll-button"[^>]*) title="Back to Top">Back to Top<~', '~(<span class="out-of-stock"><span>)Sold out<~' ),
			array( '$1 title="Naar boven">Naar boven<', '$1Uitverkocht<' ),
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

add_action( 'wp_head', array( new Wpshop_Accessible(), 'colours' ), 1000 ); // After the stylesheets of the theme.
