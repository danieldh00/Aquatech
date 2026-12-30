<?php
/**
 * Plugin Name: Meting van het beheer (tijdelijk)
 * Description: Laat een beheerder zien waar de tijd van een beheerpagina blijft. Doet niets zonder ?wpshop_meting=1 in het adres.
 *
 * Temporary: find what keeps every admin page at 2 seconds, then remove this file and its line in ops/wpshop/compose.yaml.
 * Stores nothing. Shows times, counts, names of plugins and functions and the host of outgoing calls: no query texts or data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! isset( $_GET['wpshop_meting'] ) || ! is_admin() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )
	|| in_array( basename( $_SERVER['SCRIPT_NAME'] ?? '' ), array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
	return;
}
// WordPress then keeps the duration and the caller of every query, for this request only.
defined( 'SAVEQUERIES' ) || define( 'SAVEQUERIES', true );

final class Wpshop_Meting {
	// Only hooks without arguments by reference: the wrapper cannot pass those on.
	const HOOKS = array( 'plugins_loaded', 'setup_theme', 'after_setup_theme', 'init', 'wp_loaded', 'admin_menu', 'admin_init', 'current_screen', 'admin_enqueue_scripts', 'admin_print_styles', 'admin_print_scripts', 'admin_head', 'admin_notices', 'all_admin_notices', 'admin_footer', 'admin_print_footer_scripts' );

	private $start;
	private $marks   = array();
	private $files   = array();
	private $owners  = array();
	private $calls   = array();
	private $http    = array();
	private $running = array();
	private $last;

	public function __construct() {
		$this->start = (float) $_SERVER['REQUEST_TIME_FLOAT'];
		$this->last  = microtime( true );
		$this->mark( 'WordPress zelf geladen' );
		add_action( 'plugin_loaded', array( $this, 'plugin_loaded' ) );
		foreach ( self::HOOKS as $hook ) {
			add_action( $hook, array( $this, 'wrap' ), PHP_INT_MIN );
			add_action( $hook, array( $this, 'mark_hook' ), PHP_INT_MAX );
		}
		add_filter( 'pre_http_request', array( $this, 'http_start' ), PHP_INT_MAX, 3 );
		add_action( 'http_api_debug', array( $this, 'http_end' ), 10, 5 );
		// Before WordPress sends its buffers (priority 1).
		add_action( 'shutdown', array( $this, 'report' ), 0 );
	}

	private function mark( $name ) {
		$this->marks[] = array( $name, microtime( true ) - $this->start );
	}

	public function mark_hook() {
		$this->mark( current_filter() );
	}

	public function plugin_loaded( $file ) {
		$now                                   = microtime( true );
		$this->files[ self::owner( $file ) ]   = $now - $this->last;
		$this->last                            = $now;
	}

	/** The plugin or theme a file belongs to. */
	private static function owner( $file ) {
		$file = str_replace( '\\', '/', (string) $file );
		return preg_match( '#/wp-content/(plugins|mu-plugins|themes)/([^/]+)#', $file, $m ) ? ( 'themes' === $m[1] ? 'thema ' : '' ) . $m[2] : 'WordPress';
	}

	private static function describe( $call ) {
		try {
			if ( is_string( $call ) && strpos( $call, '::' ) ) {
				$call = explode( '::', $call );
			}
			if ( is_array( $call ) ) {
				$ref  = new ReflectionMethod( $call[0], $call[1] );
				$name = ( is_object( $call[0] ) ? get_class( $call[0] ) : $call[0] ) . '::' . $call[1];
			} elseif ( is_object( $call ) && ! $call instanceof Closure ) {
				$ref  = new ReflectionMethod( $call, '__invoke' );
				$name = get_class( $call );
			} else {
				$ref  = new ReflectionFunction( $call );
				$name = $call instanceof Closure ? 'closure regel ' . $ref->getStartLine() : $call;
			}
			// An anonymous class has the path of its file in its name.
			return array( self::owner( $ref->getFileName() ), strtok( $name, "\0" ) );
		} catch ( ReflectionException $e ) {
			return array( 'onbekend', 'onbekend' );
		}
	}

	/** Puts a stopwatch around everything that is still to run on this hook. The keys stay, so remove_action keeps working. */
	public function wrap( $arg = null ) {
		global $wp_filter;
		$hook = current_filter();
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $list ) {
			foreach ( $list as $id => $item ) {
				$call = $item['function'];
				if ( is_array( $call ) && $call[0] === $this ) {
					continue;
				}
				$wp_filter[ $hook ]->callbacks[ $priority ][ $id ]['function'] = function ( ...$args ) use ( $call, $hook ) {
					$this->running[] = 0.0;
					$from            = microtime( true );
					try {
						return $call( ...$args );
					} finally {
						$took   = microtime( true ) - $from;
						$own    = $took - array_pop( $this->running );
						$parent = array_key_last( $this->running );
						if ( null !== $parent ) {
							$this->running[ $parent ] += $took;
						}
						list( $owner, $name )    = self::describe( $call );
						$this->owners[ $owner ]  = ( $this->owners[ $owner ] ?? 0 ) + $own;
						$key                     = "$owner: $name ($hook)";
						$this->calls[ $key ]     = ( $this->calls[ $key ] ?? 0 ) + $own;
					}
				};
			}
		}
		return $arg;
	}

	public function http_start( $answer, $args, $url ) {
		if ( false === $answer ) {
			$this->http[] = array( (string) wp_parse_url( $url, PHP_URL_HOST ), microtime( true ), null );
		}
		return $answer;
	}

	public function http_end( $response, $context, $class, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		foreach ( array_reverse( array_keys( $this->http ) ) as $i ) {
			if ( null === $this->http[ $i ][2] && $host === $this->http[ $i ][0] ) {
				$this->http[ $i ][2] = microtime( true ) - $this->http[ $i ][1];
				return;
			}
		}
	}

	private static function top( $title, array $list, $max ) {
		arsort( $list );
		$out = "\n$title\n";
		foreach ( array_slice( $list, 0, $max, true ) as $name => $seconds ) {
			$out .= sprintf( "%7d ms  %s\n", round( $seconds * 1000 ), $name );
		}
		return $out;
	}

	public function report() {
		global $wpdb;
		if ( ! did_action( 'admin_footer' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$total = microtime( true ) - $this->start;
		$usage = getrusage();
		$cpu   = $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] + ( $usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec'] ) / 1e6 - WPSHOP_METING_CPU;
		$db    = 0.0;
		$by    = array();
		foreach ( (array) $wpdb->queries as $query ) {
			$db    += $query[1];
			$parts  = explode( ', ', $query[2] );
			// Without the arguments that WordPress adds to some names, such as a path or the name of a hook.
			$name        = preg_replace( '/\(.*/s', '', end( $parts ) );
			$by[ $name ] = ( $by[ $name ] ?? 0 ) + $query[1];
		}
		$http  = array();
		$calls = 0.0;
		foreach ( $this->http as $call ) {
			$took              = $call[2] ?? 0;
			$calls            += $took;
			$http[ $call[0] ]  = ( $http[ $call[0] ] ?? 0 ) + $took;
		}
		// How fast is this processor: the same small sum everywhere.
		$from = microtime( true );
		for ( $i = 0, $x = 0; $i < 1000000; $i++ ) {
			$x = ( $x + $i * 7 ) % 1000003;
		}
		$speed = microtime( true ) - $from;

		$out = sprintf(
			"METING VAN DEZE PAGINA\n%7d ms  totaal\n%7d ms  rekentijd van de processor sinds het laden van deze meting\n%7d ms  database (%d vragen)\n%7d ms  andere diensten (%d aanroepen)\n%7d ms  proefsom (snelheid van de processor)\n%7d MB  geheugen\n",
			$total * 1000, $cpu * 1000, $db * 1000, count( (array) $wpdb->queries ), $calls * 1000, count( $this->http ), $speed * 1000, memory_get_peak_usage( true ) / 1048576
		);
		$out .= "\nVERLOOP (tijd sinds het begin)\n";
		foreach ( $this->marks as $mark ) {
			$out .= sprintf( "%7d ms  %s\n", $mark[1] * 1000, $mark[0] );
		}
		$out .= self::top( 'LADEN VAN DE BESTANDEN PER PLUGIN', $this->files, 20 );
		$out .= self::top( 'WERK PER PLUGIN OP DE GEMETEN MOMENTEN', $this->owners, 25 );
		$out .= self::top( 'ZWAARSTE FUNCTIES', $this->calls, 40 );
		$out .= self::top( 'DATABASE PER FUNCTIE', $by, 20 );
		$out .= self::top( 'ANDERE DIENSTEN', $http, 20 );
		echo '<pre id="wpshop-meting" style="position:relative;z-index:99999;margin:0;padding:20px;background:#fff;color:#111;white-space:pre-wrap">' . esc_html( $out ) . '</pre>';
	}
}

$wpshop_usage = getrusage();
define( 'WPSHOP_METING_CPU', $wpshop_usage['ru_utime.tv_sec'] + $wpshop_usage['ru_stime.tv_sec'] + ( $wpshop_usage['ru_utime.tv_usec'] + $wpshop_usage['ru_stime.tv_usec'] ) / 1e6 );
unset( $wpshop_usage );
new Wpshop_Meting();
