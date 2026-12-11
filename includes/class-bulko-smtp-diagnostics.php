<?php
/**
 * Test email, error hints and DNS check.
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Diagnostics helpers.
 */
final class Bulko_SMTP_Diagnostics {

	/**
	 * Error message captured from wp_mail_failed during a test.
	 *
	 * @var string
	 */
	private static $last_error = '';

	/**
	 * Callback for wp_mail_failed during a test.
	 *
	 * @param WP_Error $error Error.
	 * @return void
	 */
	public static function capture_error( $error ) {
		if ( is_wp_error( $error ) ) {
			self::$last_error = $error->get_error_message();
		}
	}

	/**
	 * Send a test email and describe the result.
	 *
	 * @param string $to Recipient.
	 * @return array {ok:bool, to:string, error:string, hint:string, transcript:array}
	 */
	public static function send_test( $to ) {
		$result = array(
			'kind'       => 'test',
			'ok'         => false,
			'to'         => $to,
			'error'      => '',
			'hint'       => '',
			'transcript' => array(),
		);

		if ( ! Bulko_SMTP_Settings::is_active() ) {
			$result['error'] = __( 'Bulko SMTP is not active. Enter your SMTP username and password and turn on "Send through Bulko", then save the settings.', 'bulko-smtp' );
			return $result;
		}

		self::$last_error = '';
		Bulko_SMTP_Mailer::start_capture();
		add_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );

		$subject = sprintf(
			/* translators: %s: site name. */
			__( 'Bulko SMTP test from %s', 'bulko-smtp' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
		$body = sprintf(
			/* translators: %s: site URL. */
			__( "This is a test email sent by the Bulko SMTP plugin on %s.\n\nIf you can read this, WordPress can hand mail to the Bulko relay.", 'bulko-smtp' ),
			home_url()
		);

		$sent = wp_mail( $to, $subject, $body );

		remove_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );
		$result['transcript'] = Bulko_SMTP_Mailer::stop_capture();

		if ( $sent ) {
			$result['ok'] = true;
			return $result;
		}

		$result['error'] = '' !== self::$last_error ? self::$last_error : __( 'The mail could not be sent.', 'bulko-smtp' );
		$result['hint']  = self::hint( $result['error'], $result['transcript'] );
		return $result;
	}

	/**
	 * Turn an SMTP error into a plain hint.
	 *
	 * @param string $error      Error message.
	 * @param array  $transcript Debug lines.
	 * @return string
	 */
	public static function hint( $error, array $transcript = array() ) {
		$codes = array();
		foreach ( $transcript as $line ) {
			if ( preg_match( '/^SERVER -> CLIENT: ([45]\d\d)[ -](\d\.\d\.\d)?/', $line, $m ) ) {
				$codes[] = $m[1] . ( ! empty( $m[2] ) ? ' ' . $m[2] : '' );
			}
		}
		$haystack = $error . ' ' . implode( ' ', $codes );

		if ( preg_match( '/\b554 5\.7\.1\b/', $haystack ) ) {
			return __( 'Bulko rejected the message content (554 5.7.1). The AI content filter blocks messages that look like phishing or malware. No credit is used for rejected messages. Check the subject and body of the email.', 'bulko-smtp' );
		}
		if ( preg_match( '/\b530\b/', $haystack ) ) {
			return __( 'The relay asked for a login (530 Authentication required). Make sure the SMTP username and password are filled in and that authentication is not switched off by another plugin.', 'bulko-smtp' );
		}
		if ( preg_match( '/\b550 5\.1\.1\b/', $haystack ) || false !== stripos( $error, 'suppressed' ) ) {
			return __( 'The recipient is on your suppression list (550 5.1.1), for example after a hard bounce, complaint or unsubscribe. Bulko does not send to suppressed addresses. Try a different recipient.', 'bulko-smtp' );
		}
		if ( preg_match( '/\b535\b/', $haystack ) || false !== stripos( $error, 'could not authenticate' ) ) {
			return __( 'Wrong credentials (535). Copy the SMTP username (smtp_...) and password again from the Bulko dashboard, SMTP Access page.', 'bulko-smtp' );
		}
		if ( preg_match( '/\b(550|553)\b/', $haystack ) || false !== stripos( $error, 'not verified' ) ) {
			return __( 'The sender address was refused (550/553). Bulko sends only from your own verified domain. Verify the domain of your From address in Bulko (DKIM and Return-Path records) and use a From address on that domain.', 'bulko-smtp' );
		}
		if ( preg_match( '/could not connect|connection timed out|timed out|connection refused|network is unreachable|failed to connect/i', $haystack ) ) {
			return __( 'The server could not reach smtp.bulko.io. Your host probably blocks this port. Choose port 2525 (STARTTLS) in the settings and try again. If it still fails, ask your hosting provider to allow outgoing SMTP connections.', 'bulko-smtp' );
		}
		if ( preg_match( '/\b(421|450|451|452)\b|limit|quota/i', $haystack ) ) {
			return __( 'The relay refused the message for now. The SMTP account may have reached its daily limit (2,000 emails per day by default) or may have no credits left. Check your Bulko dashboard.', 'bulko-smtp' );
		}
		if ( preg_match( '/certificate|ssl|tls|starttls/i', $haystack ) ) {
			return __( 'The secure connection failed. Port 465 needs SSL/TLS, ports 587 and 2525 need STARTTLS. Make sure the port and the encryption in the settings belong together.', 'bulko-smtp' );
		}
		return __( 'No specific hint for this error. Open the SMTP transcript below for the full conversation with the server.', 'bulko-smtp' );
	}

	/**
	 * Look up DNS records for the sending domain, using the local resolver only.
	 *
	 * @param string $domain Domain.
	 * @return array
	 */
	public static function check_dns( $domain ) {
		$result = array(
			'kind'      => 'dns',
			'domain'    => $domain,
			'available' => function_exists( 'dns_get_record' ),
			'dkim'      => array(),
			'bnc'       => array(),
		);
		if ( ! $result['available'] || '' === $domain ) {
			return $result;
		}

		$txt = self::dns_lookup( 'bk1._domainkey.' . $domain, DNS_TXT );
		foreach ( $txt as $record ) {
			if ( isset( $record['txt'] ) ) {
				$result['dkim'][] = (string) $record['txt'];
			} elseif ( isset( $record['entries'] ) && is_array( $record['entries'] ) ) {
				$result['dkim'][] = implode( '', $record['entries'] );
			}
		}

		$cname = self::dns_lookup( 'bnc.' . $domain, DNS_CNAME );
		foreach ( $cname as $record ) {
			if ( isset( $record['target'] ) ) {
				$result['bnc'][] = (string) $record['target'];
			}
		}
		return $result;
	}

	/**
	 * Wrapper around dns_get_record that never raises warnings.
	 *
	 * @param string $name Host name.
	 * @param int    $type DNS_* constant.
	 * @return array
	 */
	private static function dns_lookup( $name, $type ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Keep resolver warnings out of the admin page.
		set_error_handler( '__return_true' );
		$records = dns_get_record( $name, $type );
		restore_error_handler();
		return is_array( $records ) ? $records : array();
	}
}
