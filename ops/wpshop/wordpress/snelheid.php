<?php
/**
 * Plugin Name: Lichtere pagina's
 * Description: Toont foto's als WebP en laat in de winkel en op gewone pagina's weg wat daar niets doet: de slider, de muiszoom op telefoons en Stripe bij uitverkocht.
 *
 * A product page was 5.9 MB on a phone (measured 2026-12-30); about 3.9 MB of it goes. Mounted as a must-use plugin by
 * ops/wpshop/compose.yaml. On product, category and shop pages, the home page and ordinary pages such as "Over ons".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Not cart, checkout and account: nothing changes where somebody pays or is signed in. */
function wpshop_is_light_page() {
	return function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_front_page() || is_page() ) && ! is_cart() && ! is_checkout() && ! is_account_page();
}

/** Copies of pictures in WebP, made at the first page that shows them. The originals stay as they are. */
final class Wpshop_Webp {
	const QUALITY = 82;
	/** A bigger picture takes too much memory next to the other visitors. WordPress makes nothing over 2560 x 2560 for a page. */
	const PIXELS  = 7000000;
	/** Seconds one page may spend on new copies; the next one goes on where this one stopped. */
	const BUDGET  = 1.5;

	/** @var float|null */
	private $until = null;

	/** Only in <img>, the thumbnails of the gallery and backgrounds: links, product data and previews for social media keep the original. */
	public function page( $html ) {
		$html = $this->replace(
			'~<img\b[^>]*>|\sdata-thumb(?:-srcset)?="[^"]*"~i',
			function ( $part ) {
				return $this->addresses( $part[0] );
			},
			$html
		);
		return $this->replace( '~<link\b[^>]*\bid=(["\'])elementor-post-(\d+)-css\1[^>]*>~i', array( $this, 'backgrounds' ), $html );
	}

	/**
	 * Elementor keeps the background photos of a page in a stylesheet of its own. That goes into the page itself, with the copies in it.
	 * The photos of the footer wait until the page is there: they are out of sight and took the line from the photos that are not.
	 */
	private function backgrounds( $link ) {
		$uploads = wp_get_upload_dir();
		$file    = $uploads['basedir'] . '/elementor/css/post-' . $link[2] . '.css';
		$css     = is_file( $file ) && filesize( $file ) < 100000 ? file_get_contents( $file ) : ''; // phpcs:ignore
		$photo   = '~url\((["\']?)[^"\')]*/uploads/[^"\')]+\1\)~i';
		if ( ! preg_match( $photo, $css ) || false !== stripos( $css, '</' ) || ! preg_match( '~\bmedia=(["\'])all\1~i', $link[0] ) ) {
			return $link[0];
		}
		$css = $this->addresses( $css );
		if ( (int) $link[2] === get_queried_object_id() ) {
			return "<style>$css</style>";
		}
		return '<style>' . preg_replace( $photo, 'none', $css ) . "</style><style media=\"not all\">$css</style>"
			. '<script>addEventListener("load",function(s){return function(){s.media="all"}}(document.currentScript.previousElementSibling))</script>';
	}

	private function replace( $pattern, $call, $text ) {
		$result = preg_replace_callback( $pattern, $call, $text );
		return null === $result ? $text : $result;
	}

	/** The text with the address of the copy for every photo that has one. */
	private function addresses( $text ) {
		$uploads = wp_get_upload_dir();
		$base    = preg_quote( preg_replace( '/^https?:/', '', $uploads['baseurl'] ), '~' );
		return $this->replace(
			'~(?:https?:)?' . $base . '(/[^\s"\'<>?&,]+\.(?:png|jpe?g))(?=[\s"\',)]|$)~i',
			function ( $url ) use ( $uploads ) {
				return $url[0] . ( $this->has_copy( $uploads['basedir'] . rawurldecode( $url[1] ) ) ? '.webp' : '' );
			},
			$text
		);
	}

	/** Whether there is a copy to show, made now when it is missing or older than the picture. An empty copy says: use the original. */
	public function has_copy( $file ) {
		if ( false !== strpos( $file, '..' ) || ! is_file( $file ) ) {
			return false;
		}
		$copy = $file . '.webp';
		if ( ! is_file( $copy ) || filemtime( $copy ) < filemtime( $file ) ) {
			$this->until = null === $this->until ? microtime( true ) + self::BUDGET : $this->until;
			if ( microtime( true ) > $this->until ) {
				$this->not_in_cache();
				return false;
			}
			$this->make( $file, $copy );
			clearstatcache( true, $copy );
		}
		if ( is_file( $copy ) && filesize( $copy ) > 0 ) {
			return true;
		}
		// An empty copy of just now can be the work of another visitor that is not finished.
		if ( is_file( $copy ) && time() - filemtime( $copy ) < 60 ) {
			$this->not_in_cache();
		}
		return false;
	}

	/** Out of the page cache (`$keep_out` in nginx.conf), or everybody would get the heavy page for 8 hours. */
	private function not_in_cache() {
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, max-age=0' );
		}
	}

	private function make( $file, $copy ) {
		if ( is_file( $copy ) ) {
			@unlink( $copy ); // phpcs:ignore
		}
		// The empty file comes first: a second visitor does not make the same copy, and a picture that breaks PHP is tried only once.
		$claim = @fopen( $copy, 'x' ); // phpcs:ignore
		if ( ! $claim ) {
			return;
		}
		fclose( $claim ); // phpcs:ignore
		$size = @getimagesize( $file ); // phpcs:ignore
		// Four channels is a picture for print (CMYK), which gets other colours; a turned photo would lose its direction.
		if ( ! $size || $size[0] * $size[1] > self::PIXELS || 4 === ( $size['channels'] ?? 3 ) || $this->is_turned( $file, $size[2] ) ) {
			return;
		}
		$image = false;
		if ( IMAGETYPE_PNG === $size[2] ) {
			$image = @imagecreatefrompng( $file ); // phpcs:ignore
		} elseif ( IMAGETYPE_JPEG === $size[2] ) {
			$image = @imagecreatefromjpeg( $file ); // phpcs:ignore
		}
		if ( ! $image ) {
			return;
		}
		imagepalettetotruecolor( $image );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		$new = $copy . '.' . getmypid() . '.nieuw'; // Its own file per request, so two never write in the same one.
		// Only worth it when it is clearly smaller.
		if ( @imagewebp( $image, $new, self::QUALITY ) && filesize( $new ) > 0 && filesize( $new ) < 0.9 * filesize( $file ) ) { // phpcs:ignore
			rename( $new, $copy ); // phpcs:ignore
		} elseif ( is_file( $new ) ) {
			unlink( $new ); // phpcs:ignore
		}
	}

	private function is_turned( $file, $type ) {
		$exif = IMAGETYPE_JPEG === $type && function_exists( 'exif_read_data' ) ? @exif_read_data( $file ) : array(); // phpcs:ignore
		return ( $exif['Orientation'] ?? 1 ) > 1;
	}

	/** WordPress removes a picture or one of its sizes. */
	public function deleted( $file ) {
		if ( is_string( $file ) && preg_match( '/\.(png|jpe?g)$/i', $file ) && is_file( $file . '.webp' ) ) {
			@unlink( $file . '.webp' ); // phpcs:ignore
		}
		return $file;
	}
}

$wpshop_webp = new Wpshop_Webp();
add_filter( 'wp_delete_file', array( $wpshop_webp, 'deleted' ) );
add_action(
	'template_redirect',
	function () use ( $wpshop_webp ) {
		if ( wpshop_is_light_page() && ! is_feed() && function_exists( 'imagewebp' ) ) {
			// WordPress collects the page itself as soon as somebody listens to this filter.
			add_filter( 'wp_template_enhancement_output_buffer', array( $wpshop_webp, 'page' ) );
		}
	}
);

// The zoom follows the mouse, which a phone does not have, and fetches the original photo. The page cache keeps a page per kind of
// device with the same test as wp_is_mobile(). Without it there is no magnifier: WooCommerce then opens the photo large at a tap.
add_filter(
	'woocommerce_single_product_zoom_enabled',
	function ( $enabled ) {
		return wp_is_mobile() ? false : $enabled;
	}
);

// Right before the styles and scripts are printed, so after every plugin.
function wpshop_skip_slider() {
	// No slider is in use (2026-12-30). To show one again, remove this function and its two lines below.
	if ( wpshop_is_light_page() ) {
		wp_dequeue_style( 'sr7css' );
		wp_dequeue_script( 'sr7' );
		wp_dequeue_script( 'tp-tools' );
	}
}
add_action( 'wp_print_styles', 'wpshop_skip_slider', 1000 );
add_action( 'wp_print_scripts', 'wpshop_skip_slider', 1000 );

// No button of Apple Pay or Google Pay on product pages (owner, 2026-12-31): then nothing of Stripe either, which placed cookies there
// before a visitor chose. Stripe only asks this while that button is off, so switching it on again needs no change here.
add_filter( 'wc_stripe_load_scripts_on_product_page_when_prbs_disabled', '__return_false' );

// Sold out: no cart button, so no button of Apple Pay or Google Pay either, and nothing for Stripe (1.8 MB) to do. At the end of the
// page, where its scripts are printed: Stripe adds the second one only after the head.
add_action(
	'wp_print_footer_scripts',
	function () {
		$product = function_exists( 'is_product' ) && is_product() ? wc_get_product( get_queried_object_id() ) : null;
		if ( $product && ! $product->is_in_stock() ) {
			wp_dequeue_script( 'wc_stripe_express_checkout' );
			wp_dequeue_script( 'wc-stripe-upe-classic' );
		}
	},
	1
);
