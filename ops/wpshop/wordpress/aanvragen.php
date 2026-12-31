<?php
/**
 * Plugin Name: Aanvragen naar de Hub
 * Description: Stuurt wat bezoekers met de formulieren vragen (contact en zakelijk account) ook naar de AquaTech Hub. Is de Hub weg, dan probeert de shop het elk kwartier opnieuw. De mails en Flamingo blijven zoals ze zijn.
 *
 * Off until the address and the token of the Hub are in Settings > AquaTech Hub (Melding: TAK-0623, ADR 0191). A form that passed the
 * checks of Contact Form 7 is first kept here, in an option of its own, and goes to the Hub in the background: the visitor never waits.
 * Each has its own key and the Hub takes a key once, so sending twice makes no second one. It is removed here when the Hub has it.
 * Mounted as a must-use plugin by ops/wpshop/compose.yaml.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wpshop_Hub_Inquiries {
	const PATH     = '/api/site-inquiries/aquatechshop';
	const SETTINGS = 'wpshop_hub';
	const WAITING  = 'wpshop_aanvraag_';
	const NOW      = 'wpshop_aanvragen_nu';
	const HOOK     = 'wpshop_aanvragen';
	const PAGE     = 'wpshop-hub';
	/** The most that wait here, so a flood does not fill the database; each is in Flamingo and the mail too. */
	const MOST = 1000;
	/** Seconds after which it stops trying (45 days); the Hub takes the moment of sending from the last 60 days. */
	const KEEP = 3888000;
	/** Seconds that one waits before the status monitor hears of it. */
	const LATE = 7200;
	/** Seconds that one round may take. */
	const ROUND = 60;

	public function hooks() {
		add_filter( 'cron_schedules', array( $this, 'schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval -- a quarter is enough
		add_action( 'init', array( $this, 'plan' ) );
		add_action( self::HOOK, array( $this, 'send' ) );
		add_action( self::NOW, array( $this, 'send' ) );
		// After the check for robots and before the mail, so a mail that fails costs nothing.
		add_action( 'wpcf7_before_send_mail', array( $this, 'keep' ), 1 );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_' . self::PAGE, array( $this, 'save' ) );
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

	/** Nothing here may stop the form itself. */
	public function keep() {
		try {
			$form    = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
			$inquiry = $form && $this->is_on() ? self::inquiry( (array) $form->get_posted_data() ) : null;
			if ( ! $inquiry ) {
				return;
			}
			if ( count( $this->waiting() ) >= self::MOST ) {
				error_log( 'Aanvragen: er wachten er te veel op de Hub, deze staat alleen in Flamingo' ); // phpcs:ignore
				return;
			}
			$inquiry['key']     = wp_generate_uuid4();
			$inquiry['sent_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
			// Not autoloaded: otherwise every page of the shop would read it.
			add_option( self::WAITING . $inquiry['key'], $inquiry, '', false );
			wp_schedule_single_event( time(), self::NOW );
		} catch ( Throwable $e ) {
			error_log( 'Aanvragen: een aanvraag gaat niet naar de Hub, hij staat wel in Flamingo (' . get_class( $e ) . ')' ); // phpcs:ignore
		}
	}

	/** By the names of the fields: the contact page has your-…, the form for a business account in the footer has bedrijfsnaam. */
	private static function inquiry( $fields ) {
		$text = function ( $name, $most = 250 ) use ( $fields ) {
			$value = isset( $fields[ $name ] ) ? $fields[ $name ] : '';
			return mb_substr( trim( is_array( $value ) ? implode( ', ', $value ) : (string) $value ), 0, $most );
		};
		if ( '' !== $text( 'bedrijfsnaam' ) ) {
			$message = $text( 'bericht', 15000 );
			$inquiry = array(
				'kind'    => 'zakelijk',
				'name'    => $text( 'bedrijfsnaam' ),
				'email'   => $text( 'email' ),
				'phone'   => $text( 'telefoon' ),
				'message' => '' === $message ? 'Vraagt een zakelijk account aan, zonder bericht.' : $message,
			);
		} else {
			$subject = $text( 'your-subject' );
			$inquiry = array(
				'kind'    => 'aanvraag',
				'name'    => $text( 'your-name' ),
				'email'   => $text( 'your-email' ),
				'message' => trim( ( '' === $subject ? '' : "Onderwerp: $subject\n\n" ) . $text( 'your-message', 15000 ) ),
			);
		}
		// Another form, or one with other fields: that one only mails.
		return '' !== $inquiry['name'] && '' !== $inquiry['email'] && '' !== $inquiry['message'] ? $inquiry : null;
	}

	/** Right after a form and every quarter, by WP-Cron. */
	public function send() {
		$end = time() + self::ROUND;
		foreach ( $this->waiting() as $option ) {
			$inquiry = get_option( $option );
			$age     = time() - (int) strtotime( isset( $inquiry['sent_at'] ) ? $inquiry['sent_at'] : '' );
			if ( $age > self::KEEP ) {
				delete_option( $option );
				continue;
			}
			if ( ! $this->is_on() || time() >= $end ) {
				break;
			}
			$settings = $this->settings();
			$problem  = $this->ask( $settings['address'], $settings['token'], $inquiry );
			if ( 'geweigerd' === $problem ) {
				// The next attempt gives the same answer, and it may not hold up the others.
				delete_option( $option );
				$this->warn( 'hub.geweigerd', 'De Hub neemt een aanvraag uit de shop niet aan. Hij staat in Flamingo > Inbound Messages.' );
			} elseif ( '' === $problem ) {
				delete_option( $option );
			} else {
				if ( $age > self::LATE ) {
					$this->warn( 'hub.wacht', 'Aanvragen uit de shop komen niet in de Hub. ' . $problem . ' De shop blijft het proberen.' );
				}
				break;
			}
		}
	}

	/** @return string empty when the Hub has it, 'geweigerd' when it will never take this one, otherwise what is wrong */
	private function ask( $address, $token, $inquiry ) {
		$answer = wp_safe_remote_post(
			$address,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'        => wp_json_encode( (object) $inquiry ),
			)
		);
		$status = (int) wp_remote_retrieve_response_code( $answer );
		$body   = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		if ( in_array( $status, array( 200, 201 ), true ) && ! empty( $body['number'] ) ) {
			return '';
		}
		if ( 422 === $status ) {
			return 'geweigerd';
		}
		if ( 401 === $status ) {
			return 'De Hub kent het token niet.';
		}
		return 0 === $status ? 'De Hub geeft geen antwoord.' : "De Hub geeft een fout ($status).";
	}

	/** To the status monitor, once a day per kind; mailcontrole.php keeps its list. */
	private function warn( $kind, $text ) {
		error_log( 'Aanvragen: ' . $text ); // phpcs:ignore
		if ( class_exists( 'Wpshop_Mail_Watch' ) ) {
			( new Wpshop_Mail_Watch() )->change(
				function ( $state ) use ( $kind, $text ) {
					return Wpshop_Mail_Watch::log( $state, $kind, $text, true );
				}
			);
		}
	}

	/** @return string[] the names of the options, oldest first */
	private function waiting() {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id LIMIT %d", $wpdb->esc_like( self::WAITING ) . '%', self::MOST ) ); // phpcs:ignore WordPress.DB
	}

	/** @return array{address: string, token: string} */
	private function settings() {
		$kept = get_option( self::SETTINGS );
		return array_merge( array( 'address' => '', 'token' => '' ), is_array( $kept ) ? $kept : array() );
	}

	private function is_on() {
		return ! in_array( '', $this->settings(), true );
	}

	public function menu() {
		add_options_page( 'AquaTech Hub', 'AquaTech Hub', 'manage_options', self::PAGE, array( $this, 'page' ) );
	}

	public function page() {
		$notes   = array(
			'aan'   => array( 'success', 'De koppeling werkt en is opgeslagen.' ),
			'uit'   => array( 'success', 'De koppeling staat uit. De formulieren mailen zoals altijd.' ),
			'adres' => array( 'error', 'Niet opgeslagen: kopieer het hele adres uit de Hub. Het begint met https:// en eindigt op ' . self::PATH . '.' ),
			'token' => array( 'error', 'Niet opgeslagen: kopieer het hele token uit de Hub, zonder spaties.' ),
			'kent'  => array( 'error', 'Niet opgeslagen: de Hub kent dit token niet. Maak in de Hub een nieuw token.' ),
			'fout'  => array( 'error', 'Niet opgeslagen: op dit adres geeft de Hub geen goed antwoord.' ),
		);
		$note    = isset( $_GET['stand'] ) && is_string( $_GET['stand'] ) && isset( $notes[ $_GET['stand'] ] ) ? $notes[ $_GET['stand'] ] : null; // phpcs:ignore WordPress.Security
		$waiting = count( $this->waiting() );
		?>
<div class="wrap">
	<h1>AquaTech Hub</h1>
		<?php if ( $note ) : ?>
	<div class="notice notice-<?php echo esc_attr( $note[0] ); ?>"><p><?php echo esc_html( $note[1] ); ?></p></div>
		<?php endif; ?>
	<p>Wat bezoekers vragen met het contactformulier en het formulier voor een zakelijk account komt ook in de Hub, bij Aanvragen &gt; Aquatechshop. De mails blijven komen.</p>
	<p><strong><?php echo $this->is_on() ? 'De koppeling staat aan.' : 'De koppeling staat uit.'; ?></strong>
		<?php echo esc_html( $waiting ? "Er wachten nu $waiting aanvragen op de Hub; de shop probeert het elk kwartier." : '' ); ?></p>
	<ol>
		<li>Open in de Hub Beheer &gt; Koppelingen &gt; Websites.</li>
		<li>Klik bij Aquatechshop op Token aanmaken.</li>
		<li>Kopieer het adres en het token hierheen. Bij opslaan wordt de koppeling eerst geprobeerd.</li>
	</ol>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( self::PAGE ); ?>">
		<?php wp_nonce_field( self::PAGE ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="hub-address">Adres</label></th><td><input id="hub-address" name="address" type="url" class="large-text" value="<?php echo esc_attr( $this->settings()['address'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="hub-token">Token</label></th><td><input id="hub-token" name="token" type="password" class="large-text" autocomplete="off"></td></tr>
		</table>
		<p class="submit">
			<button class="button button-primary" name="doel" value="opslaan">Proberen en opslaan</button>
			<button class="button" name="doel" value="uit">Uitzetten</button>
		</p>
	</form>
</div>
		<?php
	}

	public function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Geen toegang.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::PAGE );
		$text = function ( $name ) {
			return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? trim( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security
		};
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&stand=' . $this->connect( $text( 'doel' ), $text( 'address' ), $text( 'token' ) ) ) );
		exit;
	}

	/** @return string the note for the screen */
	public function connect( $goal, $address, $token ) {
		if ( 'uit' === $goal ) {
			// What waits goes after a new connection.
			delete_option( self::SETTINGS );
			return 'uit';
		}
		if ( ! preg_match( '#^https://[a-z0-9.-]+\.[a-z]{2,}' . preg_quote( self::PATH, '#' ) . '$#D', $address ) ) {
			return 'adres';
		}
		if ( ! preg_match( '/^[0-9a-f]{64}$/D', $token ) ) {
			return 'token';
		}
		// An empty request makes nothing in the Hub; that it is refused shows that the token is right.
		$problem = $this->ask( $address, $token, array() );
		if ( 'geweigerd' !== $problem ) {
			return 'De Hub kent het token niet.' === $problem ? 'kent' : 'fout';
		}
		update_option( self::SETTINGS, array( 'address' => $address, 'token' => $token ), false );
		wp_schedule_single_event( time(), self::NOW );
		return 'aan';
	}
}

if ( ! defined( 'WPSHOP_HUB_TEST' ) ) {
	( new Wpshop_Hub_Inquiries() )->hooks();
}
