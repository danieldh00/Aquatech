<?php
/**
 * Plugin Name: Paginacache van de shop
 * Description: Leegt de paginacache van nginx zodra er iets in de shop verandert. Hoort bij de server, niet bij het thema.
 *
 * nginx (ops/wpshop/edge/nginx.conf) keeps pages for 8 hours, so every change has to be reported here. Mounted as a must-use plugin
 * by ops/wpshop/compose.yaml. Two kinds of changes:
 * - what only the page of one product or post shows (the stock count, a review): that page goes at once;
 * - what other pages show as well (price, sold out, text, menu, setting): everything goes. At once for the first change, then at
 *   most once per 5 minutes, so an import or stock sync does not keep the cache empty; per 30 seconds for a person at work.
 * Each time again after 2 minutes: a page that was being made during the change can still hold the old text.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpshop_Page_Cache {
	const DIR        = '/var/cache/shop';
	const MANY       = 300;
	const PERSON     = 30;
	const AGAIN      = 120;
	const COMPARE    = 600;
	const VISIBLE    = array( '_price', '_regular_price', '_sale_price', '_stock_status', '_backorders', '_tax_class', '_tax_status', '_thumbnail_id', '_product_image_gallery', '_product_attributes', '_upsell_ids', '_crosssell_ids', '_elementor_data', '_elementor_page_settings', '_wp_page_template' );
	const POST_PARTS = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'post_password', 'menu_order', 'comment_status' );
	const SETTINGS   = array( 'stylesheet', 'template', 'sidebars_widgets', 'active_plugins', 'permalink_structure', 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'woocommerce_coming_soon', 'woocommerce_store_pages_only', 'woocommerce_demo_store', 'woocommerce_demo_store_notice' );

	/** @var string */
	private $dir;
	/** @var array<string,bool> paths of single pages that changed in this request */
	private $pages = array();
	/** @var bool */
	private $all = false;
	/** @var bool */
	private $person = false;

	public function __construct( $dir = self::DIR ) {
		$this->dir = $dir;
	}

	public function hooks() {
		// Prices and stock. WordPress only calls these when the value really changed; WooCommerce writes the count itself.
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'meta' ), 10, 3 );
		}
		add_action( 'woocommerce_updated_product_stock', array( $this, 'page' ) );
		// Pages, products, news, menus and templates.
		add_action( 'post_updated', array( $this, 'post' ), 10, 3 );
		add_action( 'transition_post_status', array( $this, 'status' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'deleted' ) );
		add_action( 'set_object_terms', array( $this, 'terms' ), 10, 6 );
		foreach ( array( 'created_term', 'edited_term', 'delete_term', 'wp_update_nav_menu', 'customize_save_after', 'switch_theme', 'activated_plugin', 'deactivated_plugin', 'upgrader_process_complete', 'woocommerce_settings_saved' ) as $hook ) {
			add_action( $hook, array( $this, 'everything' ), 10, 0 );
		}
		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $hook ) {
			add_action( $hook, array( $this, 'option' ) );
		}
		add_action( 'wp_update_comment_count', array( $this, 'page' ) );
		add_action( 'shutdown', array( $this, 'finish' ), 1000 );
	}

	public function meta( $ids, $post_id, $key ) {
		if ( ! $this->is_public( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		if ( '_stock' === $key ) {
			$this->page( $post_id );
		} elseif ( in_array( $key, self::VISIBLE, true ) || ( 0 !== strpos( $key, '_edit_' ) && $this->at_work() ) ) {
			$this->everything();
		}
	}

	public function post( $post_id, $after, $before ) {
		if ( ! $this->is_public( $post_id ) || ! in_array( 'publish', array( $after->post_status, $before->post_status ), true ) ) {
			return;
		}
		foreach ( self::POST_PARTS as $part ) {
			if ( $after->$part !== $before->$part ) {
				$this->everything();
				return;
			}
		}
	}

	public function status( $new, $old, $post ) {
		if ( $new !== $old && in_array( 'publish', array( $new, $old ), true ) && $this->is_public( $post->ID ) ) {
			$this->everything();
		}
	}

	public function deleted( $post_id ) {
		if ( 'publish' === get_post_status( $post_id ) && $this->is_public( $post_id ) ) {
			$this->everything();
		}
	}

	public function terms( $post_id, $terms, $new, $taxonomy, $append, $old ) {
		$added = array_diff( array_map( 'intval', $new ), array_map( 'intval', $old ) );
		$gone  = $append ? array() : array_diff( array_map( 'intval', $old ), array_map( 'intval', $new ) );
		if ( ( $added || $gone ) && $this->is_public( $post_id ) ) {
			$this->everything();
		}
	}

	public function option( $name ) {
		if ( in_array( $name, self::SETTINGS, true ) || preg_match( '/^(theme_mods_|widget_)/', $name ) ) {
			$this->everything();
		} elseif ( ! preg_match( '/^(_transient_|_site_transient_|cron$|action_scheduler_)/', $name ) && $this->at_work() ) {
			$this->everything();
		}
	}

	/** The page of one product or post, for a variation that of its product. */
	public function page( $post_id ) {
		if ( ! $this->is_public( $post_id ) ) {
			return;
		}
		$parent = 'product_variation' === get_post_type( $post_id ) ? wp_get_post_parent_id( $post_id ) : 0;
		$path   = wp_parse_url( (string) get_permalink( $parent ? $parent : $post_id ), PHP_URL_PATH );
		if ( $path ) {
			$this->pages[ self::clean( $path ) ] = true;
		}
	}

	public function everything() {
		$this->all    = true;
		$this->person = $this->person || $this->at_work();
	}

	/** Orders, log lines and the like are not public and never empty the cache. */
	private function is_public( $post_id ) {
		$type = get_post_type( $post_id );
		return in_array( $type, array( 'product_variation', 'nav_menu_item', 'elementor_library', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles' ), true ) || ( $type && is_post_type_viewable( $type ) );
	}

	/** Somebody of the shop saves something. Browsing the admin or the heartbeat of an open tab is no change. */
	private function at_work() {
		// phpcs:ignore WordPress.Security.NonceVerification -- only read to recognise the heartbeat.
		$heartbeat = isset( $_REQUEST['action'] ) && 'heartbeat' === $_REQUEST['action'];
		$method    = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
		// A plugin can save an option while it is loaded, and WordPress only knows the visitor after that.
		return 'GET' !== $method && ! $heartbeat && function_exists( 'wp_get_current_user' ) && current_user_can( 'edit_posts' );
	}

	/** At the end of every request: clear what changed, and what was still waiting. */
	public function finish( $now = null ) {
		$now  = $now ? $now : time();
		$file = @fopen( $this->dir . '/wijzigingen.json', 'c+' ); // phpcs:ignore
		if ( ! $file || ! flock( $file, LOCK_EX ) ) {
			if ( $this->all || $this->pages ) {
				error_log( 'Paginacache: de map is niet schrijfbaar, dus gewijzigde pagina\'s blijven tot 8 uur oud' ); // phpcs:ignore
			}
			return;
		}
		$state = json_decode( (string) stream_get_contents( $file ), true );
		$start = $state = array_merge( array( 'last' => 0, 'due' => 0, 'twice' => false, 'pages' => array(), 'compared' => 0, 'prices' => '' ), is_array( $state ) ? $state : array() );

		if ( $now - $state['compared'] >= self::COMPARE ) {
			$prices    = $this->prices();
			$this->all = $this->all || ( '' !== $state['prices'] && $prices !== $state['prices'] );
			$state     = array_merge( $state, array( 'compared' => $now, 'prices' => $prices ) );
		}
		$clear = false;
		if ( $this->all ) {
			$wait = $state['last'] + ( $this->person ? self::PERSON : self::MANY );
			// An earlier change whose moment has come is not put off by this one.
			if ( $wait <= $now || ( $state['twice'] && $state['due'] <= $now ) ) {
				$clear = true;
				$again = $now + self::AGAIN;
			} else {
				$again = $wait;
			}
			// Already waiting: the first moment counts. A change that waits gets its second round when the first is over.
			$state['due']   = ! $clear && $state['twice'] && $state['due'] > $now ? min( $state['due'], $again ) : $again;
			$state['twice'] = ! $clear;
		} elseif ( $state['due'] && $state['due'] <= $now ) {
			$clear          = true;
			$state['due']   = $state['twice'] ? $now + self::AGAIN : 0;
			$state['twice'] = false;
		}
		$pages = $this->pages;
		foreach ( $state['pages'] as $path => $due ) {
			if ( $due <= $now ) {
				$pages[ $path ] = true;
				unset( $state['pages'][ $path ] );
			}
		}
		foreach ( array_keys( $this->pages ) as $path ) {
			$state['pages'][ $path ] = $now + self::AGAIN;
		}
		if ( $clear ) {
			$state['last'] = $now;
		}
		if ( $state !== $start ) {
			ftruncate( $file, 0 );
			rewind( $file );
			fwrite( $file, (string) json_encode( $state ) ); // phpcs:ignore
			fflush( $file );
		}
		flock( $file, LOCK_UN );
		fclose( $file ); // phpcs:ignore
		$this->all   = false;
		$this->pages = array();
		if ( $clear ) {
			$this->remove( null );
		} elseif ( $pages ) {
			$this->remove( $pages );
		}
	}

	/** Prices and sold-out states in one value: finds what a sync plugin wrote straight into the database. */
	private function prices() {
		global $wpdb;
		return (string) $wpdb->get_var( "SELECT CONCAT(COUNT(*), '-', COALESCE(SUM(CRC32(CONCAT_WS('|', post_id, meta_key, meta_value))), 0)) FROM {$wpdb->postmeta} WHERE meta_key IN ('_price', '_stock_status')" ); // phpcs:ignore
	}

	private static function clean( $path ) {
		return rtrim( rawurldecode( $path ), '/' );
	}

	/** @param array<string,bool>|null $pages paths, or null for every page */
	private function remove( $pages ) {
		foreach ( (array) glob( $this->dir . '/paginas/?/??/*' ) as $file ) {
			if ( null !== $pages ) {
				// nginx writes the key near the start of the file: "KEY: <host><path> <device> <country>".
				$head = (string) @file_get_contents( $file, false, null, 0, 2048 ); // phpcs:ignore
				if ( ! preg_match( '#\nKEY: [^/ \n]*(/[^ \n]*) #', $head, $match ) || ! isset( $pages[ self::clean( $match[1] ) ] ) ) {
					continue;
				}
			}
			@unlink( $file ); // phpcs:ignore -- nginx may have removed it in the meantime
		}
	}
}

if ( ! defined( 'WPSHOP_PAGE_CACHE_TEST' ) ) {
	( new Wpshop_Page_Cache() )->hooks();
}
