<?php
/**
 * Routes wp_mail() through the Bulko SMTP relay.
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PHPMailer configuration.
 */
final class Bulko_SMTP_Mailer {

	/**
	 * Debug lines captured while a test email is sent, or null when not capturing.
	 *
	 * @var array|null
	 */
	private static $capture = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'configure' ), 20 );
		add_filter( 'wp_mail_from', array( __CLASS__, 'filter_from_email' ), 20 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'filter_from_name' ), 20 );
	}

	/**
	 * Start capturing the SMTP conversation for the next send.
	 *
	 * @return void
	 */
	public static function start_capture() {
		self::$capture = array();
	}

	/**
	 * Stop capturing and return the lines, with secrets removed.
	 *
	 * @return array
	 */
	public static function stop_capture() {
		$lines         = is_array( self::$capture ) ? self::$capture : array();
		self::$capture = null;
		return self::redact( $lines );
	}

	/**
	 * Remove credentials from captured lines.
	 *
	 * @param array $lines Raw lines.
	 * @return array
	 */
	private static function redact( array $lines ) {
		$secrets = array_filter(
			array(
				Bulko_SMTP_Settings::pass(),
				base64_encode( Bulko_SMTP_Settings::pass() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used to hide the encoded password in debug output.
				base64_encode( Bulko_SMTP_Settings::user() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used to hide the encoded username in debug output.
			),
			'strlen'
		);

		$clean = array();
		foreach ( $lines as $line ) {
			foreach ( $secrets as $secret ) {
				$line = str_replace( $secret, '[hidden]', $line );
			}
			// Any other base64 blob sent by the client during AUTH.
			$line    = preg_replace( '/^(CLIENT -> SERVER: )[A-Za-z0-9+\/=]{12,}$/', '$1[hidden]', $line );
			$line    = preg_replace( '/^(CLIENT -> SERVER: AUTH (?:PLAIN|LOGIN) )[A-Za-z0-9+\/=]+$/', '$1[hidden]', $line );
			$clean[] = $line;
		}
		return $clean;
	}

	/**
	 * Configure PHPMailer.
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
	 * @return void
	 */
	public static function configure( $phpmailer ) {
		if ( ! Bulko_SMTP_Settings::is_active() ) {
			return;
		}

		$connection = Bulko_SMTP_Settings::connection();

		$phpmailer->isSMTP();
		$phpmailer->Host       = Bulko_SMTP_Settings::host();
		$phpmailer->Port       = $connection['port'];
		$phpmailer->SMTPSecure = $connection['secure'];
		$phpmailer->SMTPAuth   = true;
		$phpmailer->Username   = Bulko_SMTP_Settings::user();
		$phpmailer->Password   = Bulko_SMTP_Settings::pass();
		// Do not leave a visitor waiting for minutes when the port is blocked.
		$phpmailer->Timeout = 30;

		if ( null !== self::$capture ) {
			$phpmailer->Timeout     = 20;
			$phpmailer->SMTPDebug   = 2;
			$phpmailer->Debugoutput = function ( $message ) {
				self::$capture[] = trim( (string) $message );
			};
		}
	}

	/**
	 * Effective From address for the settings.
	 *
	 * @return string
	 */
	public static function effective_from_email() {
		$email = (string) Bulko_SMTP_Settings::get( 'from_email' );
		if ( '' !== $email ) {
			return $email;
		}
		return 'wordpress@' . self::site_domain();
	}

	/**
	 * Domain of this site without a leading www.
	 *
	 * @return string
	 */
	public static function site_domain() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';
		return preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Filter the From address.
	 *
	 * @param string $email Current From address.
	 * @return string
	 */
	public static function filter_from_email( $email ) {
		if ( ! Bulko_SMTP_Settings::is_active() ) {
			return $email;
		}
		$wanted = (string) Bulko_SMTP_Settings::get( 'from_email' );
		if ( '' === $wanted ) {
			return $email;
		}
		if ( ! empty( Bulko_SMTP_Settings::get( 'force_from' ) ) || 0 === strpos( (string) $email, 'wordpress@' ) ) {
			return $wanted;
		}
		return $email;
	}

	/**
	 * Filter the From name.
	 *
	 * @param string $name Current From name.
	 * @return string
	 */
	public static function filter_from_name( $name ) {
		if ( ! Bulko_SMTP_Settings::is_active() ) {
			return $name;
		}
		$wanted = (string) Bulko_SMTP_Settings::get( 'from_name' );
		if ( '' === $wanted ) {
			return $name;
		}
		if ( ! empty( Bulko_SMTP_Settings::get( 'force_from' ) ) || 'WordPress' === $name ) {
			return $wanted;
		}
		return $name;
	}
}
