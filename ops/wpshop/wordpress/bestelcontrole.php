<?php
/**
 * Plugin Name: Bestelcontrole van de shop
 * Description: Controleert elk kwartier of een klant kan afrekenen, en telt PHP-fouten waar bezoekers op stuiten. De statusmonitor leest dat.
 *
 * Mounted as a must-use plugin by ops/wpshop/compose.yaml. Writes in the file of mailcontrole.php, for the same monitor (Melding: TAK-0607):
 * - like a visitor: a product goes into a cart, the checkout page opens with its form, and a payment method is offered. It stops there:
 *   no order and no payment, and the cart is removed afterwards;
 * - fatal PHP errors on pages of the shop. Only the time and the plugin or theme are kept; the rest is in the log of PHP.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpshop_Order_Watch {
	const AGENT = 'Shop-Status/1';
	/** Errors on other pages than those for ordering, within an hour, before it is a warning: one can be a robot with a strange address. */
	const MANY = 3;

	/** @var Wpshop_Mail_Watch */
	private $store;
	/** @var int seconds before the second try */
	private $pause;

	public function __construct( $store, $pause = 20 ) {
		$this->store = $store;
		$this->pause = $pause;
	}

	public function hooks() {
		// After the check of the mail: that one tells the monitor that the background tasks run.
		add_action( Wpshop_Mail_Watch::HOOK, array( $this, 'check' ), 20 );
		register_shutdown_function( array( $this, 'crash' ) );
	}

	/** Every quarter. A second try right away, so that a restart is no warning and a real fault does not wait for the next quarter. */
	public function check() {
		// The monitor looks at the age of the last result, so a check that dies halfway is seen, also the very first one.
		$this->store->change(
			function ( $state ) {
				$state['order'] += array( 'at' => time() );
				return $state;
			}
		);
		if ( ! function_exists( 'wc_get_products' ) ) {
			$this->keep( self::result( false, 'WooCommerce staat uit.' ) );
			return;
		}
		$before = $this->store->read( 'order' );
		$result = $this->visit( $before );
		if ( ! $result['ok'] || $this->gone( $before, $result ) ) {
			sleep( $this->pause );
			$result = $this->visit( $before );
		}
		$this->keep( $result );
	}

	/** What a visitor does until the button to pay. */
	private function visit( $before ) {
		$last     = isset( $before['product'] ) ? (int) $before['product'] : 0;
		$stock    = wc_get_products( array( 'type' => 'simple', 'status' => 'publish', 'stock_status' => 'instock', 'orderby' => 'ID', 'order' => 'ASC', 'limit' => 50 ) );
		$products = $this->products( $stock, $last );
		if ( ! $products ) {
			// It could before: then a plugin or setting stops every sale.
			return $stock && $last ? self::result( false, 'Geen enkel artikel op voorraad is te bestellen.' ) : self::result( true, 'Niet gecontroleerd: er is geen los artikel dat te bestellen is.' );
		}
		$cookies = array();
		$added   = 0;
		foreach ( $products as $id ) {
			$answer = $this->ask( '/?wc-ajax=add_to_cart', $cookies, array( 'product_id' => $id, 'quantity' => 1 ) );
			$json   = json_decode( $answer['body'], true );
			if ( 200 === $answer['status'] && ! empty( $json['cart_hash'] ) ) {
				$added = $id;
				break;
			}
			if ( 200 !== $answer['status'] ) {
				break; // Not about this product.
			}
		}
		if ( ! $added ) {
			$result = self::result( false, 'Een artikel gaat niet in het winkelmandje' . self::code( $answer['status'] ) );
		} else {
			$page = $this->ask( (string) wp_parse_url( wc_get_checkout_url(), PHP_URL_PATH ), $cookies );
			preg_match_all( '/<input[^>]*\bname="payment_method"[^>]*\bvalue="([\w-]+)"/', $page['body'], $found );
			if ( 200 !== $page['status'] || false === strpos( $page['body'], 'name="checkout"' ) || false === strpos( $page['body'], 'id="place_order"' ) ) {
				$result = self::result( false, 'De afrekenpagina opent niet met een artikel in het mandje' . self::code( $page['status'] ) );
			} elseif ( ! $found[1] ) {
				$result = self::result( false, 'Op de afrekenpagina staat geen enkele betaalmethode.' );
			} else {
				$result = array( 'product' => $added, 'methods' => array_values( array_unique( $found[1] ) ) ) + self::result( true, '' );
			}
		}
		$this->clean( $cookies );
		return $result;
	}

	/** The product of the last time first, so that the payment methods can be compared. Some cannot be ordered, so a few more. */
	private function products( $found, $last ) {
		if ( $last ) {
			array_unshift( $found, wc_get_product( $last ) );
		}
		$ids = array();
		foreach ( $found as $product ) {
			if ( $product && $product->is_purchasable() && $product->is_in_stock() && $product->get_price() > 0 && $product->is_visible() ) {
				$ids[] = $product->get_id();
			}
		}
		return array_slice( array_values( array_unique( $ids ) ), 0, 3 );
	}

	/** A request to WordPress itself, past the page cache and Cloudflare. */
	private function ask( $path, &$cookies, $body = null ) {
		$pairs  = array_map(
			function ( $name, $value ) {
				return $name . '=' . rawurlencode( $value );
			},
			array_keys( $cookies ),
			$cookies
		);
		$answer = wp_remote_request(
			'http://127.0.0.1' . $path,
			array(
				'method'      => null === $body ? 'GET' : 'POST',
				'timeout'     => 20,
				'redirection' => 0,
				'user-agent'  => self::AGENT,
				// By hand: WordPress sends a cookie of the shop only to the address of the shop.
				'headers'     => array( 'Host' => (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'X-Forwarded-Proto' => 'https' ) + ( $pairs ? array( 'Cookie' => implode( '; ', $pairs ) ) : array() ),
				'body'        => $body,
			)
		);
		foreach ( wp_remote_retrieve_cookies( $answer ) as $cookie ) {
			$cookies[ $cookie->name ] = $cookie->value;
		}
		return array( 'status' => (int) wp_remote_retrieve_response_code( $answer ), 'body' => (string) wp_remote_retrieve_body( $answer ) );
	}

	/** The cart is a row in the database that would stay for two days. */
	private function clean( $cookies ) {
		foreach ( $cookies as $name => $value ) {
			// Only a visitor without an account: "t_" and a random number.
			if ( 0 === strpos( $name, 'wp_woocommerce_session_' ) && preg_match( '/^t_[0-9a-f]+/', $value, $match ) ) {
				( new WC_Session_Handler() )->delete_session( $match[0] );
			}
		}
	}

	private function keep( $result ) {
		$this->store->change(
			function ( $state ) use ( $result ) {
				$before = $state['order'];
				$gone   = $this->gone( $before, $result );
				if ( ! $result['ok'] ) {
					// The start in the fingerprint: a new fault on the same day is a new warning.
					$result['since'] = isset( $before['ok'], $before['since'] ) && ! $before['ok'] ? $before['since'] : time();
					$state           = Wpshop_Mail_Watch::log( $state, 'winkel.afrekenen.' . $result['since'], 'Klanten kunnen niet bestellen. ' . $result['detail'], true );
				} elseif ( $gone ) {
					$state = Wpshop_Mail_Watch::log( $state, 'winkel.betaalmethode.' . implode( '-', $gone ), 'Niet meer op de afrekenpagina: ' . implode( ', ', $gone ) . '. Heb je die betaalmethode zelf uitgezet, dan hoef je niets te doen.', true );
				}
				// What was offered stays known during a fault or without a product.
				$state['order'] = array( 'at' => time() ) + $result + ( is_array( $before ) ? array_intersect_key( $before, array( 'product' => 1, 'methods' => 1 ) ) : array() );
				return $state;
			}
		);
	}

	/** Payment methods that the same product had the last time. A more expensive one can have others. */
	private function gone( $before, $result ) {
		return isset( $before['methods'], $result['methods'] ) && $before['product'] === $result['product'] ? array_values( array_diff( $before['methods'], $result['methods'] ) ) : array();
	}

	/** At the end of every request. WordPress shows its error page before this. */
	public function crash() {
		$error = error_get_last();
		if ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) || ! $this->visitor() ) {
			return;
		}
		// Room to write it down when the memory was full.
		wp_raise_memory_limit( 'admin' );
		$order = $this->ordering();
		$where = preg_match( '#/(plugins|mu-plugins|themes)/([\w.-]+)#', $error['file'], $match ) ? ( 'themes' === $match[1] ? 'thema ' : 'plugin ' ) . $match[2] : 'WordPress zelf';
		$this->store->change(
			function ( $state ) use ( $order, $where ) {
				$state['crashed'][] = time();
				$recent             = array_filter(
					$state['crashed'],
					function ( $time ) {
						return $time > time() - 3600;
					}
				);
				if ( $order ) {
					$state = Wpshop_Mail_Watch::log( $state, 'winkel.fout-bestellen', 'Een klant kreeg een foutpagina bij het bestellen. Oorzaak: ' . $where . '.', true );
				} elseif ( count( $recent ) >= self::MANY ) {
					$state = Wpshop_Mail_Watch::log( $state, 'winkel.fout', 'Bezoekers krijgen foutpagina\'s in de shop: ' . count( $recent ) . ' in het afgelopen uur. Oorzaak: ' . $where . '.', true );
				}
				return $state;
			}
		);
	}

	/** Not the admin (also its requests to the REST API), a background task or the monitor itself, which tells it in its own way. */
	private function visitor() {
		$from = isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : ''; // phpcs:ignore
		$task = isset( $_REQUEST['action'] ) ? $_REQUEST['action'] : ''; // phpcs:ignore
		return 'cli' !== PHP_SAPI && ! wp_doing_cron() && false === strpos( $from, '/wp-admin/' )
			// The queue of WooCommerce is a request of the shop to itself.
			&& ( ! is_admin() || ( wp_doing_ajax() && 'as_async_request_queue_runner' !== $task ) )
			&& ( ! isset( $_SERVER['HTTP_USER_AGENT'] ) || self::AGENT !== $_SERVER['HTTP_USER_AGENT'] );
	}

	/** Cart, checkout, and the requests of those pages in the background. */
	private function ordering() {
		return isset( $_GET['wc-ajax'] ) // phpcs:ignore
			|| ( did_action( 'wp' ) && function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() ) );
	}

	private static function result( $ok, $detail ) {
		return array( 'ok' => $ok, 'detail' => $detail );
	}

	private static function code( $status ) {
		return 200 === $status ? '.' : ( $status ? ' (HTTP ' . $status . ').' : ': geen antwoord binnen 20 seconden.' );
	}
}

if ( ! defined( 'WPSHOP_MAIL_WATCH_TEST' ) ) {
	// Must-use plugins load by name, so mailcontrole.php comes after this one.
	add_action(
		'muplugins_loaded',
		function () {
			if ( class_exists( 'Wpshop_Mail_Watch' ) ) {
				( new Wpshop_Order_Watch( new Wpshop_Mail_Watch() ) )->hooks();
			}
		}
	);
}
