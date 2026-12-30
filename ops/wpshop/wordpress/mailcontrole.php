<?php
/**
 * Plugin Name: Mailcontrole van de shop
 * Description: Controleert elk kwartier of de shop mail kan versturen en onthoudt welke mails mislukten of terugkwamen. De statusmonitor leest dat.
 *
 * Mounted as a must-use plugin by ops/wpshop/compose.yaml; status/status.php gives the result to the status monitor of the owner,
 * which warns with its own mail (Melding: TAK-0604). Three things:
 * - does the mail service accept the login of WP Mail SMTP? Asked without sending a mail;
 * - mails that WordPress could not hand over (wp_mail_failed);
 * - mails that came back later (bounces), when the mail service is SMTP2GO and the key of the shop may read them.
 * No address, name or subject is ever stored: only a time, a number and the cause. bestelcontrole.php keeps its results in the same file.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpshop_Mail_Watch {
	const FILE    = '/var/cache/shop/mail.json';
	const HOOK    = 'wpshop_mailcontrole';
	const API     = 'https://api.smtp2go.com/v3/';
	const DAY     = 86400;
	const ENTRIES = 100;
	/** Seconds that a time of a failed or returned mail is kept, and the most of them. */
	const KEEP = 172800;
	const MOST = 500;

	/** @var string */
	private $file;

	public function __construct( $file = self::FILE ) {
		$this->file = $file;
	}

	public function hooks() {
		add_filter( 'cron_schedules', array( $this, 'schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval -- a quarter is enough
		add_action( 'init', array( $this, 'plan' ) );
		add_action( self::HOOK, array( $this, 'check' ) );
		add_action( 'wp_mail_failed', array( $this, 'failed' ) );
	}

	public function schedule( $schedules ) {
		$schedules['wpshop_kwartier'] = array( 'interval' => 900, 'display' => 'Elk kwartier' );
		return $schedules;
	}

	public function plan() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), 'wpshop_kwartier', self::HOOK );
		}
	}

	/** WordPress could not hand a mail to the mail service. */
	public function failed( $error ) {
		$cause = self::clean( is_wp_error( $error ) ? $error->get_error_message() : '' );
		$this->change(
			function ( $state ) use ( $cause ) {
				$state['failed'][] = time();
				return self::log( $state, 'mail.verzenden', 'De shop kon een mail niet versturen. ' . $cause . ' Welke mail: WP Mail SMTP > Tools > Debug Events.' );
			}
		);
	}

	/** Every quarter, by WP-Cron. That this runs at all is what the monitor calls background tasks. */
	public function check() {
		$started = time();
		$login   = $this->login();
		// Twenty-four hours each time: an event can reach the list of the mail service later than it happened.
		$bounces = 'smtp2go' === $login['mailer'] && $login['ok'] ? $this->bounces( $started - self::DAY ) : null;
		$this->change(
			function ( $state ) use ( $started, $login, $bounces ) {
				$before         = isset( $state['login']['wrong'] ) ? (int) $state['login']['wrong'] : 0;
				$login['wrong'] = $login['ok'] ? 0 : $before + 1;
				$state['login'] = $login;
				$state['at']    = $started;
				// Once can be a hiccup of the connection.
				if ( $login['wrong'] >= 2 ) {
					$state = self::log( $state, 'mail.inlog', 'De shop kan geen mail versturen. ' . $login['detail'], true );
				}
				// No answer says nothing about what the key may do.
				if ( null !== $bounces ) {
					$state['bounces_read'] = is_array( $bounces );
				}
				$new = 0;
				foreach ( is_array( $bounces ) ? $bounces : array() as $id => $time ) {
					if ( ! isset( $state['bounced'][ $id ] ) ) {
						++$new;
						$state['bounced'][ $id ] = $time;
					}
				}
				if ( $new ) {
					$state = self::log( $state, 'mail.teruggekomen', ( 1 === $new ? 'Een mail van de shop is' : $new . ' mails van de shop zijn' ) . ' niet aangekomen bij de ontvanger. Welke mail en waarom: SMTP2GO > Reports > Activity.' );
				}
				return $state;
			}
		);
	}

	/** @return array{ok: bool, mailer: string, detail: string} */
	private function login() {
		if ( ! class_exists( 'WPMailSMTP\Options' ) ) {
			return self::result( false, '', 'De plugin WP Mail SMTP staat uit.' );
		}
		$options = WPMailSMTP\Options::init();
		$mailer  = (string) $options->get( 'mail', 'mailer' );
		if ( $options->get( 'general', 'do_not_send' ) ) {
			return self::result( false, $mailer, 'In WP Mail SMTP staat het versturen van mail uit.' );
		}
		if ( '' === $mailer || 'mail' === $mailer ) {
			return self::result( false, 'mail', 'In WP Mail SMTP is geen maildienst gekozen.' );
		}
		if ( 'smtp2go' === $mailer ) {
			// Every key may ask for its own rights; nothing is sent.
			$answer = $this->ask( 'api_keys/permissions', array() );
			if ( 200 === $answer['status'] ) {
				return self::result( true, $mailer, '' );
			}
			return self::result( false, $mailer, in_array( $answer['status'], array( 400, 401, 403 ), true ) ? 'SMTP2GO weigert de API-sleutel van de shop.' : 'SMTP2GO geeft geen antwoord.' );
		}
		if ( 'smtp' === $mailer ) {
			return $this->smtp( $options );
		}
		return self::result( true, $mailer, 'De inlog bij deze maildienst is niet te controleren; mislukte mails wel.' );
	}

	/** Connects and signs in like a mail that is sent, and stops there. */
	private function smtp( $options ) {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		$mail              = new PHPMailer\PHPMailer\PHPMailer( true );
		$secure            = (string) $options->get( 'smtp', 'encryption' );
		$mail->Host        = (string) $options->get( 'smtp', 'host' ); // phpcs:disable WordPress.NamingConventions.ValidVariableName
		$mail->Port        = (int) $options->get( 'smtp', 'port' );
		$mail->SMTPSecure  = in_array( $secure, array( 'ssl', 'tls' ), true ) ? $secure : '';
		$mail->SMTPAutoTLS = (bool) $options->get( 'smtp', 'autotls' );
		$mail->SMTPAuth    = (bool) $options->get( 'smtp', 'auth' );
		$mail->Username    = (string) $options->get( 'smtp', 'user' );
		$mail->Password    = (string) $options->get( 'smtp', 'pass' );
		$mail->Timeout     = 10; // phpcs:enable
		try {
			$ok = $mail->smtpConnect();
			$mail->smtpClose();
			return self::result( $ok, 'smtp', $ok ? '' : 'De mailserver geeft geen antwoord.' );
		} catch ( Throwable $e ) {
			$mail->smtpClose();
			// PHPMailer has no code for this, and its texts are English unless somebody sets a language.
			return self::result( false, 'smtp', false !== stripos( $e->getMessage(), 'authenticate' ) ? 'De mailserver weigert de inlog van de shop.' : 'De mailserver geeft geen antwoord.' );
		}
	}

	/**
	 * What did not arrive. SMTP2GO does not try these again, also not after a soft bounce.
	 *
	 * @return array<string,int>|false|null time per event, false when this key may not read them, null without an answer
	 */
	private function bounces( $since ) {
		$answer = $this->ask(
			'activity/search',
			array(
				'start_date'  => gmdate( 'Y-m-d\TH:i:s\Z', $since ),
				'event_types' => array( 'hard-bounced', 'soft-bounced', 'rejected' ),
				'limit'       => self::MOST,
			)
		);
		if ( 200 !== $answer['status'] || ! isset( $answer['data']['events'] ) || ! is_array( $answer['data']['events'] ) ) {
			return in_array( $answer['status'], array( 400, 401, 403 ), true ) ? false : null;
		}
		$found = array();
		foreach ( $answer['data']['events'] as $event ) {
			$time = strtotime( isset( $event['date'] ) ? (string) $event['date'] : '' );
			$who  = array( isset( $event['email_id'] ) ? $event['email_id'] : '', isset( $event['event'] ) ? $event['event'] : '', isset( $event['recipient'] ) ? $event['recipient'] : '' );
			// A keyed hash, so that nobody can find an address back in the file.
			$found[ substr( wp_hash( (string) wp_json_encode( $who ) ), 0, 16 ) ] = $time ? $time : time();
		}
		return $found;
	}

	/** @return array{status: int, data: array} */
	private function ask( $path, $body ) {
		$answer = wp_remote_post(
			self::API . $path,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'      => 'application/json',
					'Accept'            => 'application/json',
					'X-Smtp2go-Api-Key' => (string) WPMailSMTP\Options::init()->get( 'smtp2go', 'api_key' ),
				),
				'body'        => wp_json_encode( (object) $body ),
			)
		);
		$json   = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $answer ),
			'data'   => isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array(),
		);
	}

	private static function result( $ok, $mailer, $detail ) {
		return array( 'ok' => (bool) $ok, 'mailer' => $mailer, 'detail' => $detail );
	}

	/** The cause without who it was about. PHPMailer puts the field and the address at the end: "(to): somebody". */
	private static function clean( $text ) {
		$text = preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES ) );
		$text = preg_replace( '/\((?:to|cc|bcc|from|sender|reply-to)\):.*/i', '', $text );
		$text = preg_replace( '/\S*@\S*|\b[\w+\/=-]{24,}/', '[weg]', $text );
		// Digits can be a phone or order number; a code of the mail server has three.
		$text = preg_replace( '/\d{4,}/', '#', $text );
		$text = trim( mb_substr( trim( $text ), 0, 200 ), ' .' );
		return '' === $text ? 'De oorzaak is niet bekend.' : 'Oorzaak: ' . $text . '.';
	}

	/**
	 * A line that makes the dashboard send a warning. It warns once per fingerprint, so the date in it gives one warning per day per
	 * kind; the times and numbers of a day are in the checks.
	 */
	public static function log( $state, $kind, $message, $once = false ) {
		$print = $kind . '.' . wp_date( 'Y-m-d' );
		if ( $once && in_array( $print, array_column( $state['entries'], 'fingerprint' ), true ) ) {
			return $state;
		}
		// Milliseconds, so the number also goes up after the file was removed by a restore.
		$state['last']      = max( $state['last'] + 1, (int) ( microtime( true ) * 1000 ) );
		$state['entries'][] = array( 'id' => (string) $state['last'], 'level' => 'critical', 'time' => gmdate( 'Y-m-d\TH:i:s\Z' ), 'message' => $message, 'fingerprint' => $print );
		return $state;
	}

	private static function whole( $state ) {
		return array_merge( array( 'at' => 0, 'last' => 0, 'login' => array(), 'failed' => array(), 'bounced' => array(), 'bounces_read' => null, 'order' => array(), 'crashed' => array(), 'entries' => array() ), is_array( $state ) ? $state : array() );
	}

	/** One part of what is kept, to look at. */
	public function read( $part ) {
		return self::whole( json_decode( (string) @file_get_contents( $this->file ), true ) )[ $part ]; // phpcs:ignore
	}

	public function change( $how ) {
		$file = @fopen( $this->file, 'c+' ); // phpcs:ignore
		if ( ! $file || ! flock( $file, LOCK_EX ) ) {
			error_log( 'Mailcontrole: de map is niet schrijfbaar, dus de statusmonitor ziet geen mislukte mails en fouten' ); // phpcs:ignore
			return;
		}
		$state = $how( self::whole( json_decode( (string) stream_get_contents( $file ), true ) ) );
		$old   = time() - self::KEEP;
		$young = function ( $time ) use ( $old ) {
			return $time > $old;
		};
		$state['failed']  = array_slice( array_filter( $state['failed'], $young ), -self::MOST );
		$state['bounced'] = array_slice( array_filter( $state['bounced'], $young ), -self::MOST * 2, null, true );
		$state['crashed'] = array_slice( array_filter( $state['crashed'], $young ), -self::MOST );
		$state['entries'] = array_slice( $state['entries'], -self::ENTRIES );
		ftruncate( $file, 0 );
		rewind( $file );
		fwrite( $file, (string) wp_json_encode( $state ) ); // phpcs:ignore
		fflush( $file );
		flock( $file, LOCK_UN );
		fclose( $file ); // phpcs:ignore
	}
}

if ( ! defined( 'WPSHOP_MAIL_WATCH_TEST' ) ) {
	( new Wpshop_Mail_Watch() )->hooks();
}
